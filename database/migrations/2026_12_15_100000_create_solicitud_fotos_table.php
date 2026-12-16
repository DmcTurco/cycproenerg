<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Fotos de la instalación de una solicitud (el archivo va al disco privado). */
    public function up(): void
    {
        Schema::create('solicitud_fotos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('solicitud_id')->index();
            $table->string('tipo', 30)->comment('Clave de config/fotos_solicitud.php');
            $table->string('nombre', 100)->nullable()->comment('Solo para el tipo "otro"');
            $table->string('nombre_original', 255);
            $table->string('ruta', 255);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('tamano')->default(0);
            $table->unsignedBigInteger('subido_por')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitud_fotos');
    }
};
