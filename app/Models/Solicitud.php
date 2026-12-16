<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Solicitud extends Model
{
    use Auditable;

    protected string $auditModuloNombre = 'Solicitud';

    use HasFactory;
    use SoftDeletes;

    protected $table = 'solicituds';

    protected $fillable = [
        'solicitante_id',
        'ubicacion_id',
        'proyecto_id',
        'numero_solicitud',
        'numero_suministro',
        'numero_contrato_suministro',
        'numero_instalacion',
        'fecha_aprobacion_contrato',
        'fecha_registro_portal',
        'estado_portal_id',
        'solicitante_id',
        'empresa_id',
        'concesionaria_id',
        'asesor_id',
    ];

    protected $casts = [
        'fecha_aprobacion_contrato' => 'date',
        'fecha_registro_portal' => 'date',
    ];

    public function fotos()
    {
        return $this->hasMany(SolicitudFoto::class);
    }

    /**
     * Get the solicitante associated with the Solicitud.
     */
    public function solicitante()
    {
        return $this->belongsTo(Solicitante::class, 'solicitante_id');
    }

    /**
     * Get the empresa associated with the Solicitud.
     */
    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Get the concesionaria associated with the Solicitud.
     */
    public function concesionaria()
    {
        return $this->belongsTo(Concesionaria::class, 'concesionaria_id');
    }

    public function estadoPortal()
    {
        return $this->belongsTo(EstadoPortal::class, 'estado_portal_id');
    }

    // Modelo Solicitud
    public function estadoSolicitud()
    {
        return $this->hasOne(EstadoInterno::class, 'solicitud_id');
    }

    /**
     * Control General (Internas · TC · Habilitación) — ver ControlGeneral.
     */
    public function controlGeneral()
    {
        return $this->hasOne(ControlGeneral::class);
    }


    /**
     * Get the asesor associated with the Solicitud.
     */
    public function asesor()
    {
        return $this->belongsTo(Asesor::class, 'asesor_id');
    }

    public function tecnico()
    {
        // Nota: no usar withPivot('categoria') — esa columna nunca existió en
        // la tabla solicitud_tecnico (bug preexistente encontrado el 13/09/2026
        // al usar esta relación por primera vez desde Control Interno; el
        // módulo de Asignación a Técnicos nunca pasaba por acá, siempre usaba
        // PersonaCampo::solicitudes() o el modelo SolicitudTecnico directamente).
        // Se excluyen asignaciones eliminadas (soft delete), igual que hace
        // PersonaCampo::solicitudes(), para que ambos lados de la relación coincidan.
        return $this->belongsToMany(PersonaCampo::class, 'solicitud_tecnico', 'solicitud_id', 'tecnico_id')
            ->withPivot('id')
            ->withTimestamps()
            ->whereNull('solicitud_tecnico.deleted_at');
    }

    public function ubicacion()
    {
        return $this->hasOne(Ubicacion::class);
    }

    public function instalacion()
    {
        return $this->hasOne(Instalacion::class);
    }

    public function proyecto()
    {
        // Bug preexistente encontrado el 13/09/2026 usando Control Interno
        // (CI-9): estaba como belongsTo, pero la llave foránea real
        // (solicitud_id) vive en `proyectos`, no en `solicituds` — igual que
        // ubicacion()/instalacion() arriba. Con belongsTo, Laravel buscaba
        // una columna `proyecto_id` en `solicituds` que nunca existió, así
        // que $solicitud->proyecto daba siempre null (categoría vacía en el
        // listado) aunque el dato estuviera bien guardado en `proyectos`. El
        // módulo de Asignación a Técnicos nunca lo notó porque usa `DB::table`
        // con join manual, no esta relación.
        return $this->hasOne(Proyecto::class);
    }
}
