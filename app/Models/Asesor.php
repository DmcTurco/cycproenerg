<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asesor extends Model
{
    use Auditable;

    protected string $auditModuloNombre = 'Asesor';

    use HasFactory, SoftDeletes;

    protected $table = 'asesores';
    
    protected $fillable = [
        'company_id',
        'nombre',
        'tipo_documento',
        'numero_documento_identificacion',
        'telefono',
        'email',
        'direccion',
        'fecha_contratacion',
        'comision',
        'total_ventas',
        'numero_ventas',
        'estado',
        'observaciones',
    ];

    /** Sin estado definido cuenta como activo. */
    public function estaActivo(): bool
    {
        return $this->estado !== 'inactivo';
    }
}
