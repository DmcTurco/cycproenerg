<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;

/**
 * Usuaria que trabaja Control General y Materiales (rol "Internas, TC,
 * Habilitación y Almacén": sube el Excel del portal, sin eliminar, sin
 * parámetros y sin cierre de mes).
 *
 * Idempotente. La clave es fija (como la del administrador en EmployeeSeeder):
 *  - Si el correo no existe, crea la cuenta.
 *  - Si ya existe, solo asegura el rol y NO toca la clave (por si la cambió
 *    desde el sistema).
 *
 *   php artisan db:seed --class=EmpleadoInternasSeeder --force
 */
class EmpleadoInternasSeeder extends Seeder
{
    private const CORREO = 'internas&habilitación@clb-ingenieria.com';

    private const NOMBRE = 'Internas y Habilitación';

    private const CLAVE = 'clb#2026';

    public function run(): void
    {
        // Garantiza que el rol exista (también crea sus permisos).
        $this->call(RolInternasAlmacenSeeder::class);

        $empleado = Employee::where('email', self::CORREO)->first();

        if ($empleado) {
            $empleado->syncRoles(RolInternasAlmacenSeeder::ROL);
            $this->command?->info('El usuario ' . self::CORREO . ' ya existía: se dejó con el rol (la clave no se tocó).');

            return;
        }

        $empleado = Employee::create([
            'name' => self::NOMBRE,
            'email' => self::CORREO,
            'password' => self::CLAVE,
        ]);
        $empleado->assignRole(RolInternasAlmacenSeeder::ROL);

        $this->command?->info('Usuario creado: ' . self::CORREO);
    }
}
