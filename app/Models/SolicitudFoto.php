<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/** Foto de la instalación de una solicitud. */
class SolicitudFoto extends Model
{
    use SoftDeletes;

    protected $table = 'solicitud_fotos';

    protected $fillable = ['solicitud_id', 'nombre_original', 'ruta', 'mime', 'tamano', 'subido_por'];

    protected static function booted(): void
    {
        // Quitarla de la lista solo la oculta (soft delete); el archivo se
        // borra del disco únicamente si el registro se elimina de verdad.
        static::forceDeleted(fn (self $f) => Storage::disk('local')->delete($f->ruta));
    }

    public function solicitud()
    {
        return $this->belongsTo(Solicitud::class);
    }
}
