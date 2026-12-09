<?php

namespace App\Http\Controllers\Employee\Concerns;

use App\Helpers\TipoDocumentoHelper;
use App\Models\ControlGeneral;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Listado y buscador de la pantalla "Asignar solicitudes", que comparten
 * Técnicos y Asesores. Cada uno dice cuáles están por asignar.
 */
trait ListaSolicitudesParaAsignar
{
    private function estadoId(string $nombre): int
    {
        return collect(Config::get('const.tipo_estado'))->firstWhere('name', $nombre)['id'];
    }

    /** El estado interno; las que ya vinieron avanzadas no tienen: pendientes. */
    private function estadoSql(): string
    {
        return "COALESCE(ei.estado_const_id, {$this->estadoId('pendiente')})";
    }

    private function consultaSolicitudes()
    {
        $estadoSql = $this->estadoSql();
        $estadosCase = TipoDocumentoHelper::buildEstadosCase($estadoSql);

        return DB::table('solicituds as s')
            ->select([
                's.*',
                DB::raw("{$estadoSql} as estado_const_id"),
                'ep.abreviatura',
                DB::raw($estadosCase['nombre']),
                DB::raw($estadosCase['badge']),
                'sol.numero_documento',
                'sol.nombre as solicitante_nombre', // Usamos el nombre del solicitante de la tabla solicitantes
                'u.direccion',
                'u.departamento',
                'u.provincia',
                'u.distrito',
                'u.ubicacion',
                'p.categoria_proyecto',
            ])
            ->leftJoin('estado_internos as ei', 's.id', '=', 'ei.solicitud_id')
            ->join('estado_portals as ep', 's.estado_portal_id', '=', 'ep.id')
            ->leftJoin('solicitantes as sol', 's.solicitante_id', '=', 'sol.id')
            ->leftJoin('ubicacions as u', 's.id', '=', 'u.solicitud_id')
            ->leftJoin('proyectos as p', 's.id', '=', 'p.solicitud_id');
    }

    /** Condición "sigue en curso en Control General" (Aprobadas, TC, Habilitación). */
    private function enCursoEnControlGeneral(): Closure
    {
        return fn ($cg) => $cg->selectRaw('1')
            ->from('control_generales as cg')
            ->whereColumn('cg.solicitud_id', 's.id')
            ->whereIn('cg.etapa', [ControlGeneral::APROBADA, ControlGeneral::TC_CONSTRUIDA, ControlGeneral::HABILITACION])
            ->whereNull('cg.deleted_at');
    }

    /**
     * Solicitudes por asignar, filtradas y paginadas, más lo que necesita el
     * buscador. $porAsignar agrega la condición de cada pantalla.
     */
    private function disponibles(Request $request, Closure $porAsignar): array
    {
        $consulta = $this->consultaSolicitudes()->where($porAsignar);

        // Términos de texto: los chips del buscador (terminos[]) más lo que
        // venga en "search" (enlaces viejos). Cada término debe coincidir con
        // algún campo (AND entre términos).
        $terminos = array_values(array_filter(array_map(
            fn ($t) => trim((string) $t),
            (array) $request->input('terminos', [])
        ), fn ($t) => $t !== ''));
        $searchWords = array_merge(
            $terminos,
            $request->filled('search') ? preg_split('/\s+/', trim($request->search)) : []
        );

        // El ESTADO se muestra calculado (pendiente/reasignado…), así que un
        // término que sea un nombre de estado filtra por su id.
        $estadosPorNombre = collect(Config::get('const.tipo_estado'))
            ->mapWithKeys(fn ($e) => [mb_strtolower($e['name'], 'UTF-8') => $e['id']]);
        $estadoSql = $this->estadoSql();

        foreach ($searchWords as $word) {
            $consulta->where(function ($q) use ($word, $estadosPorNombre, $estadoSql) {
                $estadoId = $estadosPorNombre[mb_strtolower($word, 'UTF-8')] ?? null;
                if ($estadoId !== null) {
                    $q->orWhereRaw("{$estadoSql} = ?", [$estadoId]);
                }
                $like = '%' . mb_strtolower($word, 'UTF-8') . '%';
                foreach (['s.numero_solicitud', 'u.distrito', 'p.categoria_proyecto', 'sol.nombre', 'u.departamento', 'u.provincia'] as $columna) {
                    $q->orWhereRaw("LOWER({$columna}) LIKE ?", [$like]);
                }
            });
        }

        // Lista de distritos para el selector de chips (solo los que tienen
        // solicitudes disponibles, sin tener en cuenta los filtros actuales).
        $distritosDisponibles = $this->consultaSolicitudes()
            ->where($porAsignar)
            ->whereNotNull('u.distrito')
            ->where('u.distrito', '<>', '')
            ->select('u.distrito')
            ->distinct()
            ->orderBy('u.distrito')
            ->pluck('u.distrito');

        // Filtro por distritos (chips): muestra las de CUALQUIERA de los
        // distritos elegidos, y se combina con la búsqueda de texto.
        $distritos = array_values(array_filter((array) $request->input('distritos', []), fn ($d) => trim((string) $d) !== ''));
        if (!empty($distritos)) {
            $consulta->whereIn(
                DB::raw('UPPER(u.distrito)'),
                array_map(fn ($d) => mb_strtoupper(trim($d), 'UTF-8'), $distritos)
            );
        }

        $solicitudesDisponibles = $consulta
            ->orderBy('s.numero_solicitud', 'DESC')
            ->paginate(10, ['*'], 'disponibles_page')
            ->appends($request->all());

        return compact('solicitudesDisponibles', 'distritosDisponibles', 'distritos', 'searchWords');
    }

    /** N° de solicitud (lo que ve el usuario) de una lista de ids. */
    private function numerosSolicitud(array $ids): array
    {
        return DB::table('solicituds')->whereIn('id', $ids)->orderBy('numero_solicitud')->pluck('numero_solicitud')->all();
    }
}
