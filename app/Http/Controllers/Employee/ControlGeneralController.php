<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Asesor;
use App\Models\ControlGeneral;
use App\Models\Logs;
use App\Models\ParametroControlGeneral;
use App\Models\PersonaCampo;
use App\Services\ControlGeneralClasificador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Control General (Internas · TC · Habilitación): una pantalla con una
 * pestaña por hoja del Excel "Control General CLB - C&C.xlsm", solo con las
 * columnas que la usuaria mira a diario, filtro por empresa (CLB / C&C) y
 * edición en la misma tabla (se guarda al cambiar cada celda).
 */
class ControlGeneralController extends Controller
{
    /** Lo que se puede editar en cada etapa (columnas amarillas del Excel). */
    private const EDITABLES = [
        // fecha_aprobacion: el portal no siempre trae la real, se puede corregir.
        ControlGeneral::APROBADA => ['fecha_aprobacion', 'construida', 'asesor_id', 'cuadrilla_id', 'accion', 'observacion'],
        ControlGeneral::TC_CONSTRUIDA => ['fecha_aprobacion', 'resultado_tc', 'observacion', 'fecha_observacion', 'contratista_id', 'asesor_id', 'cuadrilla_id'],
        ControlGeneral::HABILITACION => ['fecha_programacion', 'tecnico_id', 'observado', 'habilitado', 'asesor_id', 'cuadrilla_id', 'fecha_ultima_visita', 'observacion'],
        ControlGeneral::ANULACION => ['accion', 'estado_tramite', 'observacion'],
        ControlGeneral::HABILITADA => ['habilitado', 'fecha_habilitacion', 'observacion'],
    ];

    public function index(Request $request)
    {
        $etapa = $request->query('etapa');
        if (!array_key_exists($etapa, ControlGeneral::ETAPAS)) {
            $etapa = ControlGeneral::APROBADA;
        }
        $empresa = in_array($request->query('empresa'), ['CLB', 'CYC'], true) ? $request->query('empresa') : null;
        $filtro = $request->query('filtro') ?: null;
        $diasLimite = (int) (ParametroControlGeneral::actual()->dias_limite_aprobacion ?: 20);

        $terminos = $this->terminos($request);
        $distritos = collect((array) $request->query('distritos', []))
            ->map(fn ($d) => trim((string) $d))->filter()->unique()->values();
        $buscando = $terminos->isNotEmpty() || $distritos->isNotEmpty();

        $base = ControlGeneral::query()
            ->when($empresa, fn ($q) => $q->whereHas('solicitud.empresa', fn ($e) => $e->where('codigo', $empresa)))
            ->when($terminos->isNotEmpty(), fn ($q) => $this->aplicarBusqueda($q, $terminos))
            ->when($distritos->isNotEmpty(), fn ($q) => $q->whereHas('solicitud.ubicacion', fn ($u) => $u->whereIn('distrito', $distritos->all())));

        $conteos = (clone $base)->selectRaw('etapa, count(*) as total')->groupBy('etapa')->pluck('total', 'etapa');

        // Buscando sin pestaña elegida (p. ej. desde "Ver en Control General"
        // del detalle de la solicitud) o si la pestaña actual quedó vacía:
        // abrir la primera pestaña que tenga resultados.
        if ($buscando && !$conteos->get($etapa)) {
            $etapa = collect(array_keys(ControlGeneral::ETAPAS))->first(fn ($e) => $conteos->get($e)) ?? $etapa;
        }

        $enEtapa = (clone $base)->where('etapa', $etapa);
        $subconteos = $this->subconteos($etapa, $enEtapa, $diasLimite);

        $registros = (clone $enEtapa)
            ->when($filtro, fn ($q) => $this->aplicarFiltro($q, $etapa, $filtro, $diasLimite))
            ->with(['solicitud.empresa', 'solicitud.solicitante', 'solicitud.ubicacion', 'solicitud.proyecto', 'solicitud.instalacion', 'solicitud.estadoPortal', 'asesor', 'cuadrilla', 'tecnico', 'contratista'])
            ->tap(fn ($q) => $this->ordenar($q, $etapa))
            ->paginate(20)
            ->appends($request->query());

        return view('employee.pages.control-general.index', [
            'registros' => $registros,
            'etapa' => $etapa,
            'empresa' => $empresa,
            'filtro' => $filtro,
            'conteos' => $conteos,
            'subconteos' => $subconteos,
            'diasLimite' => $diasLimite,
            'duplicados' => $etapa === ControlGeneral::HABILITACION ? $this->suministrosDuplicados() : [],
            'opciones' => $this->opciones(),
            'editables' => self::EDITABLES[$etapa],
            'ultimaCarga' => Logs::where('estado', 'completado')->latest()->first(),
            'terminos' => $terminos->all(),
            'distritos' => $distritos->all(),
            'distritosDisponibles' => $this->distritosDisponibles(),
            'noEncontrados' => $this->noEncontrados($terminos),
        ]);
    }

    /**
     * Lo que se busca: los recuadros del buscador (terminos[]) más "search"
     * (enlaces). Se pueden pegar varios suministros o N° de solicitud de una
     * columna del Excel: se separan por espacios, saltos de línea, comas o ;.
     */
    private function terminos(Request $request)
    {
        return collect((array) $request->query('terminos', []))
            ->merge($request->filled('search') ? [$request->query('search')] : [])
            ->flatMap(fn ($t) => preg_split('/[\s,;]+/u', trim((string) $t)))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => $t !== '')
            ->unique()
            ->values();
    }

    /**
     * Números (suministro, N° de solicitud o DNI): basta que coincida UNO de
     * ellos — así se ve una lista completa de una vez. Si es un solo número,
     * coincidencia parcial; si son varios, exacta. Textos (nombre del
     * cliente o distrito): cada uno debe aparecer. Los distritos elegidos de
     * la lista van aparte (distritos[]): basta que coincida uno.
     */
    private function aplicarBusqueda(Builder $q, $terminos): void
    {
        [$numeros, $textos] = $terminos->partition(fn ($t) => ctype_digit($t));

        $q->whereHas('solicitud', function ($s) use ($numeros, $textos) {
            if ($numeros->count() === 1) {
                $n = '%' . $numeros->first() . '%';
                $s->where(fn ($w) => $w->whereLike('numero_solicitud', $n)
                    ->orWhereLike('numero_suministro', $n)
                    ->orWhereHas('solicitante', fn ($p) => $p->whereLike('numero_documento', $n)));
            } elseif ($numeros->count() > 1) {
                $lista = $numeros->values()->all();
                $s->where(fn ($w) => $w->whereIn('numero_solicitud', $lista)
                    ->orWhereIn('numero_suministro', $lista)
                    ->orWhereHas('solicitante', fn ($p) => $p->whereIn('numero_documento', $lista)));
            }

            foreach ($textos as $texto) {
                $t = '%' . $texto . '%';
                $s->where(fn ($w) => $w->whereLike('numero_solicitud', $t)
                    ->orWhereLike('numero_suministro', $t)
                    ->orWhereHas('solicitante', fn ($p) => $p->whereLike('nombre', $t))
                    ->orWhereHas('ubicacion', fn ($u) => $u->whereLike('distrito', $t)));
            }
        });
    }

    /**
     * Distritos que existen en Control General, para la lista del buscador
     * (al escribir "la vic" sugiere LA VICTORIA y queda como un solo recuadro).
     */
    private function distritosDisponibles(): array
    {
        return ControlGeneral::query()
            ->join('ubicacions', 'ubicacions.solicitud_id', '=', 'control_generales.solicitud_id')
            ->whereNotNull('ubicacions.distrito')
            ->distinct()
            ->orderBy('ubicacions.distrito')
            ->pluck('ubicacions.distrito')
            ->all();
    }

    /**
     * Con una lista de varios números: cuáles no están en Control General
     * (en ninguna etapa), para avisarle a la usuaria.
     */
    private function noEncontrados($terminos): array
    {
        $numeros = $terminos->filter(fn ($t) => ctype_digit($t))->values();
        if ($numeros->count() < 2) {
            return [];
        }

        $encontrados = ControlGeneral::query()
            ->join('solicituds', 'solicituds.id', '=', 'control_generales.solicitud_id')
            ->leftJoin('solicitantes', 'solicitantes.id', '=', 'solicituds.solicitante_id')
            ->where(fn ($w) => $w->whereIn('solicituds.numero_solicitud', $numeros)
                ->orWhereIn('solicituds.numero_suministro', $numeros)
                ->orWhereIn('solicitantes.numero_documento', $numeros))
            ->get(['solicituds.numero_solicitud', 'solicituds.numero_suministro', 'solicitantes.numero_documento'])
            ->flatMap(fn ($r) => [$r->numero_solicitud, $r->numero_suministro, $r->numero_documento])
            ->filter()
            ->map(fn ($v) => (string) $v)
            ->unique();

        return $numeros->diff($encontrados)->values()->all();
    }

    /**
     * Guarda una celda. Si la marca mueve la fila de etapa (Construida = Sí,
     * TC Concluida, Habilitado = Sí, Anular/Reingresar...), se mueve al toque.
     */
    public function update(Request $request, ControlGeneral $controlGeneral)
    {
        $editables = self::EDITABLES[$controlGeneral->etapa] ?? [];

        if ($request->has('campos')) {
            $this->actualizarVarios($request, $controlGeneral, $editables);
        } else {
            $datos = $request->validate([
                'campo' => ['required', Rule::in($editables)],
                'valor' => ['nullable'],
            ]);

            $campo = $datos['campo'];
            $valor = $this->normalizar($campo, $request->input('valor'));

            $controlGeneral->{$campo} = $valor;
            $this->marcarFechaObservacion($controlGeneral, $campo, $valor);
            $this->marcarFechaAprobacion($controlGeneral, $campo, $valor);
            $controlGeneral->save();
        }

        $nueva = ControlGeneralClasificador::aplicarMovimientos($controlGeneral);

        $diasLimite = (int) (ParametroControlGeneral::actual()->dias_limite_aprobacion ?: 20);

        return response()->json([
            'ok' => true,
            'movida' => (bool) $nueva,
            'etapa' => $controlGeneral->etapa,
            'mensaje' => $nueva ? 'Pasó a ' . ControlGeneral::ETAPAS[$nueva] : 'Guardado',
            'situacion' => $controlGeneral->situacion(),
            'fecha_observacion' => $controlGeneral->fecha_observacion?->toDateString(),
            // Se recalculan al corregir la fecha de aprobación.
            'dias' => $controlGeneral->diasDesdeAprobacion(),
            'plazo' => $controlGeneral->controlPlazo($diasLimite, $controlGeneral->solicitud?->estadoPortal?->codigo),
        ]);
    }

    /**
     * Hoja "Resumen" del Excel: conteos por etapa y empresa.
     */
    public function resumen()
    {
        $diasLimite = (int) (ParametroControlGeneral::actual()->dias_limite_aprobacion ?: 20);

        $porEmpresa = function (callable $filtro) {
            $fila = ['CLB' => 0, 'CYC' => 0];
            foreach (['CLB', 'CYC'] as $codigo) {
                $q = ControlGeneral::query()->whereHas('solicitud.empresa', fn ($e) => $e->where('codigo', $codigo));
                $filtro($q);
                $fila[$codigo] = $q->count();
            }
            $fila['total'] = $fila['CLB'] + $fila['CYC'];
            return $fila;
        };
        $en = fn (string $etapa, ?callable $extra = null) => $porEmpresa(function ($q) use ($etapa, $extra) {
            $q->where('etapa', $etapa);
            if ($extra) {
                $extra($q);
            }
        });

        $secciones = [
            '1. Redes aprobadas (Estado 02)' => [
                'Total aprobadas' => $en(ControlGeneral::APROBADA),
                'En plazo' => $en(ControlGeneral::APROBADA, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::APROBADA, ControlGeneral::PLAZO_EN_PLAZO, $diasLimite)),
                "EN DESFASE (más de {$diasLimite} días)" => $en(ControlGeneral::APROBADA, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::APROBADA, ControlGeneral::PLAZO_DESFASE, $diasLimite)),
                'Sin fecha de aprobación' => $en(ControlGeneral::APROBADA, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::APROBADA, ControlGeneral::PLAZO_SIN_FECHA, $diasLimite)),
                'Avanzaron en portal (revisar)' => $en(ControlGeneral::APROBADA, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::APROBADA, ControlGeneral::PLAZO_AVANZO, $diasLimite)),
            ],
            '2. Construidas – TC pendiente de concluir' => [
                'Total' => $en(ControlGeneral::TC_CONSTRUIDA),
                'Rechazada' => $en(ControlGeneral::TC_CONSTRUIDA, fn ($q) => $q->where('resultado_tc', 'Rechazada')),
                'Pendiente' => $en(ControlGeneral::TC_CONSTRUIDA, fn ($q) => $q->where('resultado_tc', 'Pendiente')),
                'Sin registro de TC' => $en(ControlGeneral::TC_CONSTRUIDA, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::TC_CONSTRUIDA, 'Sin registro', $diasLimite)),
            ],
            '3. TC concluida – habilitación' => [
                'Total por habilitar' => $en(ControlGeneral::HABILITACION),
                'Por programar' => $en(ControlGeneral::HABILITACION, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::HABILITACION, 'Por programar', $diasLimite)),
                'Programado' => $en(ControlGeneral::HABILITACION, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::HABILITACION, 'Programado', $diasLimite)),
                'Observado' => $en(ControlGeneral::HABILITACION, fn ($q) => $this->aplicarFiltro($q, ControlGeneral::HABILITACION, 'Observado', $diasLimite)),
            ],
            '4. Anulaciones y reingresos' => [
                'Total' => $en(ControlGeneral::ANULACION),
                'Reingresar' => $en(ControlGeneral::ANULACION, fn ($q) => $q->where('accion', 'Reingresar')),
                'Anular' => $en(ControlGeneral::ANULACION, fn ($q) => $q->where('accion', 'Anular')),
            ] + collect(ControlGeneral::ESTADOS_TRAMITE)->mapWithKeys(fn ($estado) => [
                "Trámite: {$estado}" => $en(ControlGeneral::ANULACION, fn ($q) => $q->where('estado_tramite', $estado)),
            ])->all(),
            '5. Habilitadas' => [
                'Total habilitadas' => $en(ControlGeneral::HABILITADA),
                'Habilitadas este mes' => $en(ControlGeneral::HABILITADA, fn ($q) => $q->whereBetween('fecha_habilitacion', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])),
            ],
        ];

        return view('employee.pages.control-general.resumen', [
            'secciones' => $secciones,
            'diasLimite' => $diasLimite,
            'ultimaCarga' => Logs::where('estado', 'completado')->latest()->first(),
        ]);
    }

    /**
     * Guarda varias celdas de una sola vez (modal de Asesor / Cuadrilla /
     * Observaciones): las 3 deben ser editables en la etapa actual. Ninguna
     * mueve de etapa, así que basta un solo save().
     */
    private function actualizarVarios(Request $request, ControlGeneral $controlGeneral, array $editables): void
    {
        $campos = $request->validate(['campos' => ['required', 'array', 'min:1']])['campos'];

        foreach (array_keys($campos) as $campo) {
            if (!in_array($campo, $editables, true)) {
                abort(422, "No se puede editar \"{$campo}\" en esta etapa.");
            }
        }

        foreach ($campos as $campo => $valor) {
            $valor = $this->normalizar($campo, $valor);
            $controlGeneral->{$campo} = $valor;
            $this->marcarFechaObservacion($controlGeneral, $campo, $valor);
            $this->marcarFechaAprobacion($controlGeneral, $campo, $valor);
        }

        $controlGeneral->save();
    }

    /**
     * Una fecha de aprobación puesta a mano queda marcada para que la próxima
     * carga del portal no la pise. Si se borra, vuelve a tomarse del portal.
     */
    private function marcarFechaAprobacion(ControlGeneral $controlGeneral, string $campo, $valor): void
    {
        if ($campo === 'fecha_aprobacion') {
            $controlGeneral->fecha_aprobacion_manual = (int) ($valor !== null);
        }
    }

    private function marcarFechaObservacion(ControlGeneral $controlGeneral, string $campo, $valor): void
    {
        if ($campo === 'observacion' && $controlGeneral->etapa === ControlGeneral::TC_CONSTRUIDA && $valor && !$controlGeneral->fecha_observacion) {
            $controlGeneral->fecha_observacion = now()->toDateString();
        }
    }

    private function reglas(string $campo): array
    {
        return match ($campo) {
            'construida', 'observado', 'habilitado' => ['nullable', 'integer', 'in:0,1'],
            'fecha_aprobacion', 'fecha_observacion', 'fecha_programacion', 'fecha_ultima_visita', 'fecha_habilitacion' => ['nullable', 'date'],
            'accion' => ['nullable', Rule::in(ControlGeneral::ACCIONES)],
            'estado_tramite' => ['nullable', Rule::in(ControlGeneral::ESTADOS_TRAMITE)],
            'resultado_tc' => ['nullable', Rule::in(ControlGeneral::RESULTADOS_TC)],
            'observacion' => ['nullable', 'string', 'max:2000'],
            'asesor_id' => ['nullable', 'integer', Rule::exists('asesores', 'id')->whereNull('deleted_at')],
            'cuadrilla_id', 'tecnico_id' => ['nullable', 'integer', Rule::exists('personas_campo', 'id')->whereNull('deleted_at')],
            'contratista_id' => ['nullable', 'integer', Rule::exists('personas_campo', 'id')->whereNull('deleted_at')->where('tipo', PersonaCampo::TIPO_CONTRATISTA)],
            default => ['nullable', 'string', 'max:255'],
        };
    }

    private function normalizar(string $campo, $valor)
    {
        $valor = validator(['valor' => $valor], ['valor' => $this->reglas($campo)])->validate()['valor'] ?? null;

        if (in_array($campo, ['construida', 'observado', 'habilitado'], true)) {
            return (int) $valor;
        }

        if (str_ends_with($campo, '_id')) {
            return $valor === null || $valor === '' ? null : (int) $valor;
        }

        $valor = is_string($valor) ? trim($valor) : $valor;

        return $valor === '' ? null : $valor;
    }

    private function aplicarFiltro(Builder $q, string $etapa, string $filtro, int $diasLimite): void
    {
        $limite = now()->subDays($diasLimite)->toDateString();
        $estado02 = fn ($s) => $s->where('codigo', 'like', '02%');

        match ($etapa) {
            ControlGeneral::APROBADA => match ($filtro) {
                ControlGeneral::PLAZO_SIN_FECHA => $q->whereNull('fecha_aprobacion'),
                ControlGeneral::PLAZO_AVANZO => $q->whereNotNull('fecha_aprobacion')->whereDoesntHave('solicitud.estadoPortal', $estado02),
                ControlGeneral::PLAZO_DESFASE => $q->where('fecha_aprobacion', '<', $limite)->whereHas('solicitud.estadoPortal', $estado02),
                ControlGeneral::PLAZO_EN_PLAZO => $q->where('fecha_aprobacion', '>=', $limite)->whereHas('solicitud.estadoPortal', $estado02),
                default => null,
            },
            ControlGeneral::TC_CONSTRUIDA => $filtro === 'Sin registro'
                ? $q->where(fn ($w) => $w->whereNull('resultado_tc')->orWhere('resultado_tc', 'Sin registro'))
                : $q->where('resultado_tc', $filtro),
            ControlGeneral::HABILITACION => match ($filtro) {
                'Observado' => $q->where('observado', 1),
                'Programado' => $q->where('observado', 0)->whereNotNull('fecha_programacion'),
                'Por programar' => $q->where('observado', 0)->whereNull('fecha_programacion'),
                default => null,
            },
            ControlGeneral::ANULACION => in_array($filtro, ControlGeneral::ACCIONES, true)
                ? $q->where('accion', $filtro)
                : $q->where('estado_tramite', $filtro),
            default => null,
        };
    }

    /** Chips de filtro de cada pestaña, con su contador. */
    private function subconteos(string $etapa, Builder $enEtapa, int $diasLimite): array
    {
        $opciones = match ($etapa) {
            ControlGeneral::APROBADA => ControlGeneral::CONTROLES_PLAZO,
            ControlGeneral::TC_CONSTRUIDA => ['Sin registro', 'Pendiente', 'Rechazada'],
            ControlGeneral::HABILITACION => ControlGeneral::SITUACIONES,
            ControlGeneral::ANULACION => ControlGeneral::ESTADOS_TRAMITE,
            default => [],
        };

        $conteos = [];
        foreach ($opciones as $opcion) {
            $q = clone $enEtapa;
            $this->aplicarFiltro($q, $etapa, $opcion, $diasLimite);
            $conteos[$opcion] = $q->count();
        }

        return $conteos;
    }

    private function ordenar(Builder $q, string $etapa): void
    {
        // Sin `NULLS LAST/FIRST` (solo existe en PostgreSQL): `IS NULL` /
        // `IS NOT NULL` ordena los vacíos igual en PostgreSQL y MySQL/MariaDB.
        match ($etapa) {
            ControlGeneral::APROBADA, ControlGeneral::TC_CONSTRUIDA => $q->orderByRaw('fecha_aprobacion IS NULL')->orderBy('fecha_aprobacion'),
            ControlGeneral::HABILITACION => $q->orderByRaw('fecha_programacion IS NOT NULL')->orderBy('fecha_programacion')->orderBy('fecha_ingreso_etapa'),
            ControlGeneral::ANULACION => $q->orderByDesc('fecha_marca'),
            default => $q->orderByDesc('fecha_habilitacion'),
        };
        $q->orderBy('id');
    }

    /** Columna "Duplicado" de 3-Habilitación: mismo suministro más de una vez. */
    private function suministrosDuplicados(): array
    {
        return ControlGeneral::query()
            ->where('etapa', ControlGeneral::HABILITACION)
            ->join('solicituds', 'solicituds.id', '=', 'control_generales.solicitud_id')
            ->whereNotNull('solicituds.numero_suministro')
            ->groupBy('solicituds.numero_suministro')
            ->havingRaw('count(*) > 1')
            ->pluck('solicituds.numero_suministro')
            ->all();
    }

    /**
     * Listas para elegir (no se escribe): asesores y personal de campo
     * activos, como [{id, nombre, tipo}]. `tipo` solo lo tiene el personal de
     * campo (Personal directo / Contratista). Contratista solo ofrece a los
     * de tipo CONTRATISTA; cuadrilla y técnico, a todo el personal de campo.
     */
    private function opciones(): array
    {
        $personas = PersonaCampo::query()
            ->where('estado', PersonaCampo::ESTADO_ACTIVO)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'tipo'])
            ->map(fn ($p) => ['id' => $p->id, 'nombre' => trim($p->nombre), 'tipo' => $p->tipo]);

        $asesores = Asesor::query()
            ->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', 'activo'))
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn ($a) => ['id' => $a->id, 'nombre' => trim($a->nombre), 'tipo' => null]);

        return [
            'asesor_id' => $asesores->values()->all(),
            'cuadrilla_id' => $personas->values()->all(),
            'tecnico_id' => $personas->values()->all(),
            'contratista_id' => $personas->where('tipo', PersonaCampo::TIPO_CONTRATISTA)->values()->all(),
        ];
    }
}
