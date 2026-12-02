<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('solicituds', function (Blueprint $table) {
            $table->id();
            $table->string('numero_solicitud')->nullable()->index();
            $table->string('numero_suministro')->nullable();
            $table->string('numero_contrato_suministro')->nullable();
            // "Número de Instalación" del Excel del portal: los documentos de
            // habilitación (acta, certificado) lo usan como valor por defecto.
            $table->string('numero_instalacion', 30)->nullable();
            $table->date('fecha_aprobacion_contrato')->nullable();
            $table->date('fecha_registro_portal')->nullable();
            $table->unsignedBigInteger('estado_portal_id')->nullable()->index();
            $table->unsignedBigInteger('solicitante_id')->nullable()->index();
            $table->unsignedBigInteger('empresa_id')->nullable()->index();
            $table->unsignedBigInteger('concesionaria_id')->nullable()->index();
            $table->unsignedBigInteger('asesor_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicituds');
    }
};
