<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Solicitud;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Fotos de la instalación de una solicitud. Los límites (peso, formato,
 * mínimo y máximo) están en config/fotos_solicitud.php; se validan aquí y
 * también en la pantalla, pero esta validación es la que manda.
 *
 * Las fotos llegan en un solo envío: o se guardan todas o ninguna.
 */
class FotoSolicitudController extends Controller
{
    public function index(Solicitud $solicitud)
    {
        $cfg = config('fotos_solicitud');

        return view('employee.pages.solicitudes.fotos', [
            'solicitud' => $solicitud->load('solicitante'),
            'js' => [
                'maxKb' => $cfg['max_kb'],
                'formatos' => $cfg['formatos'],
                'minimo' => $cfg['min_por_solicitud'],
                'maxTotal' => $cfg['max_por_solicitud'],
                'maxEnvio' => $cfg['max_por_envio'],
                'fotos' => $this->fotosJs($solicitud),
                'puedeEditar' => Permisos::puedeRuta('employee.solicitudes.fotos.subir'),
                'urlSubir' => route('employee.solicitudes.fotos.subir', $solicitud),
                'urlFoto' => route('employee.solicitudes.fotos.eliminar', [$solicitud, '__ID__']),
            ],
        ]);
    }

    public function subir(Request $request, Solicitud $solicitud)
    {
        $cfg = config('fotos_solicitud');
        $existentes = $solicitud->fotos()->count();
        $minimo = max(1, $cfg['min_por_solicitud'] - $existentes);
        $maximo = max(0, min($cfg['max_por_solicitud'] - $existentes, $cfg['max_por_envio']));

        $request->validate([
            'fotos' => ['required', 'array', "min:{$minimo}", "max:{$maximo}"],
            'fotos.*' => ['file', 'mimes:' . implode(',', $cfg['formatos']), 'max:' . $cfg['max_kb']],
        ], [
            'fotos.required' => 'Elige las fotos.',
            'fotos.min' => $existentes
                ? "Faltan fotos: la solicitud necesita al menos {$cfg['min_por_solicitud']} y tiene {$existentes}. Sube como mínimo {$minimo}."
                : "Sube al menos {$cfg['min_por_solicitud']} fotos.",
            'fotos.max' => $maximo
                ? "Solo puedes subir {$maximo} fotos en este envío (máximo {$cfg['max_por_solicitud']} por solicitud)."
                : "Esta solicitud ya tiene el máximo de {$cfg['max_por_solicitud']} fotos.",
            'fotos.*.mimes' => 'La foto :position no es válida: solo ' . strtoupper(implode(', ', $cfg['formatos'])) . '.',
            'fotos.*.max' => 'La foto :position pesa más de ' . round($cfg['max_kb'] / 1024) . ' MB.',
            'fotos.*.uploaded' => 'No se pudo subir la foto :position (¿pesa más de lo que admite el servidor?).',
        ]);

        foreach ($request->file('fotos') as $file) {
            $solicitud->fotos()->create([
                'nombre_original' => $file->getClientOriginalName(),
                'ruta' => $file->store("solicitudes/{$solicitud->id}/fotos", 'local'),
                'mime' => $file->getMimeType(),
                'tamano' => $file->getSize(),
                'subido_por' => $request->user('employee')?->id,
            ]);
        }

        return response()->json(['ok' => true, 'fotos' => $this->fotosJs($solicitud)]);
    }

    public function ver(Solicitud $solicitud, int $foto)
    {
        $f = $solicitud->fotos()->findOrFail($foto);
        abort_unless(Storage::disk('local')->exists($f->ruta), 404);

        return Storage::disk('local')->response($f->ruta, $f->nombre_original, ['Content-Type' => $f->mime ?: 'image/jpeg'], 'inline');
    }

    public function eliminar(Solicitud $solicitud, int $foto)
    {
        $solicitud->fotos()->findOrFail($foto)->delete();

        return response()->json(['ok' => true, 'fotos' => $this->fotosJs($solicitud)]);
    }

    private function fotosJs(Solicitud $solicitud): array
    {
        return $solicitud->fotos()->orderBy('id')->get()->map(fn ($f) => [
            'id' => $f->id,
            'original' => $f->nombre_original,
            'tamano' => $f->tamano,
            'fecha' => $f->created_at?->format('d/m/Y H:i'),
            'url' => route('employee.solicitudes.fotos.ver', [$solicitud, $f->id]),
        ])->all();
    }
}
