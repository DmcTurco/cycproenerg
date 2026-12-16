<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Solicitud;
use App\Support\Permisos;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Fotos de la solicitud: mínimo/máximo, peso, formato (todo o nada) y permisos. */
class SolicitudFotosTest extends TestCase
{
    use RefreshDatabase;

    private Solicitud $solicitud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesPermisosSeeder::class);
        Storage::fake('local');
        $this->solicitud = Solicitud::create(['numero_solicitud' => '3800001']);
    }

    private function empleado(array $permisos): Employee
    {
        $e = Employee::create(['name' => 'Usuaria', 'email' => uniqid() . '@cyc.com', 'password' => Hash::make('x')]);
        $rol = Role::firstOrCreate(['name' => 'Fotos ' . uniqid(), 'guard_name' => Permisos::GUARD]);
        $rol->syncPermissions($permisos);
        $e->assignRole($rol);

        return $e;
    }

    private function imagenes(int $n): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, $n));
    }

    private function subir(array $fotos, ?Employee $e = null)
    {
        $e ??= $this->empleado(['clientes.ver', 'clientes.subir_fotos']);

        return $this->actingAs($e, 'employee')->postJson(route('employee.solicitudes.fotos.subir', $this->solicitud), ['fotos' => $fotos]);
    }

    public function test_sube_cinco_fotos_en_un_envio(): void
    {
        $this->subir($this->imagenes(5))->assertOk();

        $this->assertSame(5, $this->solicitud->fotos()->count());
        Storage::disk('local')->assertExists($this->solicitud->fotos()->first()->ruta);
    }

    public function test_rechaza_menos_del_minimo_y_no_guarda_nada(): void
    {
        $this->subir($this->imagenes(4))->assertJsonValidationErrors('fotos');
        $this->assertSame(0, $this->solicitud->fotos()->count());
    }

    public function test_con_el_minimo_cubierto_basta_una_foto_mas(): void
    {
        $this->subir($this->imagenes(5))->assertOk();
        $this->subir($this->imagenes(1))->assertOk();

        $this->assertSame(6, $this->solicitud->fotos()->count());
    }

    public function test_si_ya_hay_algunas_solo_exige_las_que_faltan(): void
    {
        config(['fotos_solicitud.min_por_solicitud' => 5]);
        $this->subir($this->imagenes(5))->assertOk();
        $this->solicitud->fotos()->limit(2)->get()->each->delete(); // quedan 3

        $this->subir($this->imagenes(1))->assertJsonValidationErrors('fotos');
        $this->subir($this->imagenes(2))->assertOk();
    }

    public function test_una_foto_mala_rechaza_todo_el_envio(): void
    {
        $fotos = $this->imagenes(4);
        $fotos[] = UploadedFile::fake()->image('grande.jpg')->size(config('fotos_solicitud.max_kb') + 1);

        $this->subir($fotos)->assertJsonValidationErrors('fotos.4');
        $this->assertSame(0, $this->solicitud->fotos()->count());
    }

    public function test_rechaza_formatos_que_no_son_foto(): void
    {
        $fotos = $this->imagenes(4);
        $fotos[] = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');

        $this->subir($fotos)->assertJsonValidationErrors('fotos.4');
    }

    public function test_respeta_el_maximo_por_envio_y_por_solicitud(): void
    {
        config(['fotos_solicitud.max_por_envio' => 6]);
        $this->subir($this->imagenes(7))->assertJsonValidationErrors('fotos');

        config(['fotos_solicitud.max_por_solicitud' => 6, 'fotos_solicitud.max_por_envio' => 20]);
        $this->subir($this->imagenes(6))->assertOk();
        $this->subir($this->imagenes(1))->assertJsonValidationErrors('fotos');
        $this->assertSame(6, $this->solicitud->fotos()->count());
    }

    public function test_quien_solo_puede_ver_no_sube(): void
    {
        $soloVer = $this->empleado(['clientes.ver']);

        $this->actingAs($soloVer, 'employee')->get(route('employee.solicitudes.fotos', $this->solicitud))->assertOk();
        $this->subir($this->imagenes(5), $soloVer)->assertForbidden();
    }

    public function test_elimina_una_foto(): void
    {
        $this->subir($this->imagenes(5));
        $foto = $this->solicitud->fotos()->first();

        $this->actingAs($this->empleado(['clientes.ver', 'clientes.subir_fotos']), 'employee')
            ->deleteJson(route('employee.solicitudes.fotos.eliminar', [$this->solicitud, $foto->id]))->assertOk();
        $this->assertSame(4, $this->solicitud->fotos()->count());
    }
}
