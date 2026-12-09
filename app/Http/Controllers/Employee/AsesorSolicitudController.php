<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Employee\Concerns\ListaSolicitudesParaAsignar;
use App\Models\Asesor;
use App\Models\Auditoria;
use App\Models\ControlGeneral;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Asignar solicitudes a un asesor (misma pantalla que la de técnicos). Una
 * solicitud tiene un solo asesor (solicituds.asesor_id) y es independiente
 * del técnico: no cambia su estado ni aparece en la app.
 */
class AsesorSolicitudController extends Controller
{
    use ListaSolicitudesParaAsignar;

    public function index($asesorId, Request $request)
    {
        $asesor = Asesor::findOrFail($asesorId);

        // Por asignar: en curso en Control General y sin asesor (o con uno
        // que ya se eliminó).
        $listado = $this->disponibles($request, fn ($q) => $q
            ->whereExists($this->enCursoEnControlGeneral())
            ->where(fn ($w) => $w->whereNull('s.asesor_id')
                ->orWhereNotIn('s.asesor_id', DB::table('asesores')->whereNull('deleted_at')->select('id'))));

        $solicitudesAsignadas = $this->consultaSolicitudes()
            ->where('s.asesor_id', $asesor->id)
            ->orderBy('s.numero_solicitud', 'DESC')
            ->paginate(10, ['*'], 'asignadas_page')
            ->appends($request->all());

        return view('employee.pages.solicitudesTecnico.index', $listado + [
            'solicitudesAsignadas' => $solicitudesAsignadas,
            'reemplazos' => $this->reemplazos($asesor, $listado['solicitudesDisponibles']->pluck('id')->all()),
            'pantalla' => [
                'rol' => 'asesor',
                'lista' => 'asesores',
                'nombre' => $asesor->nombre,
                'activo' => $asesor->estaActivo(),
                'estado' => 'INACTIVO',
                'volver' => route('employee.advisers.index'),
                'urlIndex' => route('employee.advisers.requests.index', $asesor->id),
                'urlAsignar' => route('employee.advisers.requests.store', $asesor->id),
                'urlQuitarVarias' => route('employee.advisers.requests.bulk-delete', $asesor->id),
            ],
        ]);
    }

    public function store(Request $request, $asesorId)
    {
        $asesor = Asesor::findOrFail($asesorId);
        if (!$asesor->estaActivo()) {
            return response()->json([
                'success' => false,
                'message' => "{$asesor->nombre} está INACTIVO: no se le pueden asignar solicitudes.",
            ], 422);
        }

        $ids = $request->has('solicitudes') ? (array) $request->solicitudes : [$request->solicitud_id];

        DB::transaction(function () use ($asesor, $ids) {
            Solicitud::whereIn('id', $ids)->update(['asesor_id' => $asesor->id]);
            // Las habilitadas se dejan como historial.
            ControlGeneral::whereIn('solicitud_id', $ids)
                ->where('etapa', '<>', ControlGeneral::HABILITADA)
                ->update(['asesor_id' => $asesor->id]);

            // Updates masivos (sin eventos de modelo): se audita a mano.
            $numeros = $this->numerosSolicitud($ids);
            Auditoria::registrar(
                'asignado',
                'Asignó ' . count($numeros) . ' solicitud(es) al asesor ' . $asesor->nombre . ': ' . implode(', ', $numeros),
                $asesor,
                null,
                ['solicitudes' => $numeros],
            );
        });

        return response()->json([
            'success' => true,
            'message' => count($ids) > 1 ? 'Solicitudes asignadas correctamente' : 'Solicitud asignada correctamente',
        ]);
    }

    public function destroy($asesorId, $solicitudId)
    {
        return $this->quitar($asesorId, [$solicitudId]);
    }

    public function destroyMultiple($asesorId, Request $request)
    {
        return $this->quitar($asesorId, (array) $request->input('solicitudes', []));
    }

    private function quitar($asesorId, array $ids)
    {
        $asesor = Asesor::findOrFail($asesorId);
        $propias = Solicitud::whereIn('id', $ids)->where('asesor_id', $asesor->id)->pluck('id')->all();

        if (!$propias) {
            return response()->json(['success' => false, 'message' => 'No hay solicitudes de este asesor para quitar'], 400);
        }

        DB::transaction(function () use ($asesor, $propias) {
            Solicitud::whereIn('id', $propias)->update(['asesor_id' => null]);
            ControlGeneral::whereIn('solicitud_id', $propias)
                ->where('asesor_id', $asesor->id)
                ->where('etapa', '<>', ControlGeneral::HABILITADA)
                ->update(['asesor_id' => null]);

            $numeros = $this->numerosSolicitud($propias);
            Auditoria::registrar(
                'desasignado',
                'Quitó ' . count($numeros) . ' solicitud(es) al asesor ' . $asesor->nombre . ': ' . implode(', ', $numeros),
                $asesor,
                ['solicitudes' => $numeros],
                null,
            );
        });

        return response()->json(['success' => true, 'message' => 'Se quitaron ' . count($propias) . ' solicitudes.']);
    }

    /**
     * Por asignar que en Control General muestran a otro asesor (escrito antes
     * o importado del Excel): [solicitud_id => {numero, actual}].
     */
    private function reemplazos(Asesor $asesor, array $solicitudIds): array
    {
        return ControlGeneral::with(['asesor', 'solicitud'])
            ->whereIn('solicitud_id', $solicitudIds)
            ->where('etapa', '<>', ControlGeneral::HABILITADA)
            ->get()
            ->filter(fn ($cg) => $cg->asesor && $cg->asesor->id !== $asesor->id)
            ->mapWithKeys(fn ($cg) => [$cg->solicitud_id => ['numero' => $cg->solicitud?->numero_solicitud, 'actual' => $cg->asesor->nombre]])
            ->all();
    }
}
