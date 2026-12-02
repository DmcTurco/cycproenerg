<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Línea de una Cotizacion (hoja oculta COTIZ_DETALLE del Excel).
 */
class CotizacionDetalle extends Model
{
    use SoftDeletes;

    protected $table = 'cotizacion_detalles';

    protected $fillable = [
        'cotizacion_id',
        'material_id',
        'cantidad',
        'precio_unitario',
        'total',
    ];

    protected $casts = [
        'cantidad' => 'float',
        'precio_unitario' => 'float',
        'total' => 'float',
    ];

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
