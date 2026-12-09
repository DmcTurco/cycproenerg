<?php

namespace App\Http\Controllers\Employee;

use App\Models\SolicitudTecnico;
use App\Models\PersonaCampo;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employee\Concerns\ListaSolicitudesParaAsignar;
use App\Models\EstadoInterno;
use App\Models\Historial;
use App\Models\Auditoria;
use App\Models\ControlGeneral;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SolicitudTecnicoController extends Controller
{
    use ListaSolicitudesParaAsignar;

    public function index($tecnicoId, Request $request)
    {
        $tecnico = PersonaCampo::findOrFail($tecnicoId);

        // Por asignar: pendientes o reasignadas y, sin estado interno, las que
        // siguen en curso en Control General (TC, Habilitación...).
        $listado = $this->disponibles($request, fn ($q) => $q
            ->whereIn('ei.estado_const_id', [$this->estadoId('pendiente'), $this->estadoId('reasignado')])
            ->orWhere(fn ($sinEstado) => $sinEstado
                ->whereNull('ei.estado_const_id')
                ->whereExists($this->enCursoEnControlGeneral())));

        // Solicitudes asignadas
        $solicitudesAsignadas = $this->consultaSolicitudes()
            ->join('solicitud_tecnico as st', 's.id', '=', 'st.solicitud_id')
            ->where('st.tecnico_id', $tecnicoId)
            ->whereNull('st.deleted_at')
            ->orderBy('s.numero_solicitud', 'DESC')
            ->paginate(10, ['*'], 'asignadas_page')
            ->appends($request->all());

        return view('employee.pages.solicitudesTecnico.index', $listado + [
            'solicitudesAsignadas' => $solicitudesAsignadas,
            'reemplazos' => $this->reemplazos($tecnico, $listado['solicitudesDisponibles']->pluck('id')->all()),
            'pantalla' => [
                'rol' => 'técnico',
                'lista' => 'personal',
                'nombre' => $tecnico->nombre,
                'activo' => $tecnico->estaActivo(),
                'estado' => $tecnico->estado,
                'volver' => route('employee.technicals.index', ['tipo' => $tecnico->tipo]),
                'urlIndex' => route('employee.technicals.requests.index', $tecnico->id),
                'urlAsignar' => route('employee.technicals.requests.store', $tecnico->id),
                'urlQuitarVarias' => route('employee.technicals.requests.bulk-delete', $tecnico->id),
            ],
        ]);
    }

    /**
     * De las solicitudes por asignar, las que en Control General muestran a
     * otra persona como cuadrilla (se va a reemplazar):
     * [solicitud_id => {numero, actual}].
     */
    private function reemplazos(PersonaCampo $tecnico, array $solicitudIds): array
    {
        return ControlGeneral::with(['cuadrilla', 'solicitud.tecnico'])
            ->whereIn('solicitud_id', $solicitudIds)
            ->where('etapa', '<>', ControlGeneral::HABILITADA)
            ->get()
            ->mapWithKeys(function (ControlGeneral $cg) use ($tecnico) {
                $actual = $cg->cuadrillaEfectiva();

                return $actual && $actual->id !== $tecnico->id
                    ? [$cg->solicitud_id => ['numero' => $cg->solicitud?->numero_solicitud, 'actual' => $actual->nombre]]
                    : [];
            })
            ->all();
    }


    public function store(Request $request, $tecnicoId)
    {
        if (!Auth::check()) {
            return redirect()->route('login')->with('error', 'Debe iniciar sesión para continuar.');
        }

        $empleadoID = Auth::id();

        // Solo se asignan solicitudes a personal ACTIVO.
        $tecnico = PersonaCampo::findOrFail($tecnicoId);
        if (!$tecnico->estaActivo()) {
            return response()->json([
                'success' => false,
                'message' => "{$tecnico->nombre} está {$tecnico->estado}: no se le pueden asignar solicitudes.",
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Verificar si es una asignación múltiple o individual
            $solicitudIds = $request->has('solicitudes') ? $request->solicitudes : [$request->solicitud_id];

            foreach ($solicitudIds as $solicitudId) {
                $tecnico->solicitudes()->attach($solicitudId);

                // La app y la pantalla de asignación necesitan el estado interno:
                // las que ya vinieron avanzadas no lo tienen y se crea acá.
                if (EstadoInterno::where('solicitud_id', $solicitudId)->exists()) {
                    EstadoInterno::where('solicitud_id', $solicitudId)->update(['estado_const_id' => 2]);
                } else {
                    EstadoInterno::create(['solicitud_id' => $solicitudId, 'estado_const_id' => 2]);
                }

                Historial::create([
                    'solicitud_id' => $solicitudId,
                    'tecnico_id' => $tecnico->id,
                    'estado_const_id' => 2, // Estado "asignado"
                    'descripcion' => 'Solicitud asignada al técnico ' . $tecnico->nombre,
                    'employee_id' => $empleadoID,
                ]);
            }

            // En Control General queda como cuadrilla, aunque antes hubiera otra
            // elegida. Las habilitadas se dejan como historial.
            ControlGeneral::whereIn('solicitud_id', $solicitudIds)
                ->where('etapa', '<>', ControlGeneral::HABILITADA)
                ->update(['cuadrilla_id' => $tecnico->id]);

            // La asignación es un attach + update masivo (no dispara eventos de
            // modelo), se audita a mano.
            $numeros = $this->numerosSolicitud($solicitudIds);
            Auditoria::registrar(
                'asignado',
                'Asignó ' . count($numeros) . ' solicitud(es) a ' . $tecnico->nombre . ': ' . implode(', ', $numeros),
                $tecnico,
                null,
                ['solicitudes' => $numeros],
            );

            DB::commit();
            return response()->json([
                'success' => true,
                'redirect' => route('employee.technicals.requests.index', $tecnicoId),
                'message' => count($solicitudIds) > 1 ? 'Solicitudes asignadas correctamente' : 'Solicitud asignada correctamente'
            ]);
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error al asignar solicitud(es): ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error al asignar solicitud(es)'], 500);
        }
    }
    // Método original para eliminación individual
    public function destroy($tecnicoId, $solicitudId)
    {
        try {
            DB::beginTransaction();

            $estadoInterno = EstadoInterno::where('solicitud_id', $solicitudId)->first();
            // Verificar si la solicitud está asignada al técnico
            $asignacion = SolicitudTecnico::where('tecnico_id', $tecnicoId)
                ->where('solicitud_id', $solicitudId)
                ->exists();

            if (!$asignacion) {
                return response()->json([
                    'success' => false,
                    'message' => 'La solicitud no está asignada a este técnico'
                ], 400);
            }

            if ($estadoInterno && $estadoInterno->estado_const_id === 2) {
                // Eliminar la relación entre el técnico y la solicitud usando el modelo de la tabla pivote
                SolicitudTecnico::where('tecnico_id', $tecnicoId)
                    ->where('solicitud_id', $solicitudId)
                    ->delete(); // Esto realiza la eliminación lógica en la tabla pivote

                // Actualizar estado a pendiente (1) en la tabla estado_internos
                EstadoInterno::where('solicitud_id', $solicitudId)
                    ->update(['estado_const_id' => 1]);

                Historial::where('tecnico_id', $tecnicoId)
                    ->where('solicitud_id', $solicitudId)
                    ->delete();

                $this->quitarDeControlGeneral($tecnicoId, [$solicitudId]);

                $tecnico = PersonaCampo::withTrashed()->find($tecnicoId);
                $numeros = $this->numerosSolicitud([$solicitudId]);
                Auditoria::registrar(
                    'desasignado',
                    'Quitó la solicitud ' . implode(', ', $numeros) . ' a ' . ($tecnico->nombre ?? "técnico #{$tecnicoId}"),
                    $tecnico,
                    ['solicitudes' => $numeros],
                    null,
                );

                DB::commit();
                return response()->json([
                    'success' => true,
                    'redirect' => route('employee.technicals.requests.index', $tecnicoId),
                    'message' => 'La solicitud ha sido eliminada.'
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'La solicitud no se puede eliminar porque no está en estado asignado'
            ], 400);
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error al eliminar solicitud: ' . $e->getMessage());
            return response()->json(['success' => false], 500);
        }
    }

    // Nuevo método para eliminación múltiple
    public function destroyMultiple($tecnicoId, Request $request)
    {
        try {
            DB::beginTransaction();

            $solicitudIds = $request->input('solicitudes', []);
            if (empty($solicitudIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se seleccionaron solicitudes para eliminar'
                ], 400);
            }

            // Obtener solo las solicitudes en estado 2 (asignado)
            $solicitudesAsignadas = EstadoInterno::whereIn('solicitud_id', $solicitudIds)
                ->where('estado_const_id', 2)
                ->pluck('solicitud_id')
                ->toArray();

            if (empty($solicitudesAsignadas)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ninguna de las solicitudes seleccionadas está en estado asignado'
                ], 400);
            }

            // Proceder con la eliminación solo de las solicitudes en estado asignado
            SolicitudTecnico::where('tecnico_id', $tecnicoId)
                ->whereIn('solicitud_id', $solicitudesAsignadas)
                ->delete();

            EstadoInterno::whereIn('solicitud_id', $solicitudesAsignadas)
                ->update(['estado_const_id' => 1]);

            Historial::where('tecnico_id', $tecnicoId)
                ->whereIn('solicitud_id', $solicitudesAsignadas)
                ->delete();

            $this->quitarDeControlGeneral($tecnicoId, $solicitudesAsignadas);

            $tecnico = PersonaCampo::withTrashed()->find($tecnicoId);
            $numeros = $this->numerosSolicitud($solicitudesAsignadas);
            Auditoria::registrar(
                'desasignado',
                'Quitó ' . count($numeros) . ' solicitud(es) a ' . ($tecnico->nombre ?? "técnico #{$tecnicoId}") . ': ' . implode(', ', $numeros),
                $tecnico,
                ['solicitudes' => $numeros],
                null,
            );

            DB::commit();

            $eliminadas = count($solicitudesAsignadas);
            $noEliminadas = count($solicitudIds) - $eliminadas;

            $mensaje = "Se eliminaron $eliminadas solicitudes.";
            if ($noEliminadas > 0) {
                $mensaje .= " $noEliminadas solicitudes no se pudieron eliminar por no estar en estado asignado.";
            }

            return response()->json([
                'success' => true,
                'redirect' => route('employee.technicals.requests.index', $tecnicoId),
                'message' => $mensaje
            ]);
        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Error al eliminar solicitudes: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar las solicitudes'
            ], 500);
        }
    }

    /** Al quitar la asignación, la persona deja de figurar en Control General. */
    private function quitarDeControlGeneral($tecnicoId, array $solicitudIds): void
    {
        ControlGeneral::whereIn('solicitud_id', $solicitudIds)
            ->where('cuadrilla_id', $tecnicoId)
            ->where('etapa', '<>', ControlGeneral::HABILITADA)
            ->update(['cuadrilla_id' => null]);
    }
}
