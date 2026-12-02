<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Solo lo BASE para que el sistema arranque (roles, cuentas del panel y
     * datos reales de las empresas). No carga datos de ejemplo.
     *
     * Para desarrollo/pruebas, con datos de ejemplo (técnicos, asesores y el
     * Excel de Control de Materiales):
     *
     *   php artisan db:seed --class=DemoSeeder
     */
    public function run(): void
    {
        $this->call(CompanySeeder::class);
        $this->call(EmpresaSeeder::class);
        $this->call(EmployeeSeeder::class);
        $this->call(RolesPermisosSeeder::class);
        $this->call(RolInternasAlmacenSeeder::class);
        $this->call(EmpleadoInternasSeeder::class);
    }
}
