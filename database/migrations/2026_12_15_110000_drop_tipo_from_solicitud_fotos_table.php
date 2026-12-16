<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Las fotos ya no se clasifican por tipo: es cualquier foto de la instalación. */
    public function up(): void
    {
        Schema::table('solicitud_fotos', function (Blueprint $table) {
            $table->dropColumn(['tipo', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::table('solicitud_fotos', function (Blueprint $table) {
            $table->string('tipo', 30)->default('otro')->after('solicitud_id');
            $table->string('nombre', 100)->nullable()->after('tipo');
        });
    }
};
