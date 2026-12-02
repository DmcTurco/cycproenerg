<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos de EJEMPLO para desarrollo/pruebas. No usar en producción: los
 * técnicos de ejemplo tienen clave "0000" para la app móvil.
 *
 * Requiere haber corrido antes el DatabaseSeeder (empresas y roles):
 *
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PersonaCampoSeeder::class);
        $this->call(AsesorSeeder::class);
        // Control de Materiales: datos reales del Excel rev 03
        // (reemplaza a los antiguos MaterialSeeder y HerramientaSeeder).
        $this->call(ControlMaterialesExcelSeeder::class);
    }
}
