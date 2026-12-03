<?php

namespace Tests\Feature\ControlGeneral;

use App\Models\ControlGeneral;
use App\Models\ControlGeneralArchivo;
use App\Models\Employee;
use App\Models\Empresa;
use App\Models\EstadoPortal;
use App\Models\Instalacion;
use App\Models\PersonaCampo;
use App\Models\Proyecto;
use App\Models\Solicitante;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use App\Support\Permisos;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * Documentos de habilitación de una solicitud (acta, declaraciones juradas,
 * certificado y anexos): vista previa, datos manuales en JSON, ZIP y la
 * pantalla de Empresas (logo y sello).
 */
class ControlGeneralDocumentosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesPermisosSeeder::class);
        Storage::fake('public');

        $this->empresa = Empresa::create([
            'codigo' => 'CLB', 'nombre' => 'CLB INGENIERIA Y PROYECTOS', 'numero_documento' => '20610320032',
            'registro_gas_natural' => '7265', 'categoria' => 'IG 3', 'direccion' => 'Av. Prolongación Chillón', 'distrito' => 'COMAS',
            'telefono' => '999 055 486', 'correo' => 'clb@mail.com', 'numero_poliza' => '15153416',
        ]);
    }

    private function empleado(array $permisos): Employee
    {
        $e = Employee::create(['name' => 'Usuaria', 'email' => uniqid() . '@cyc.com', 'password' => Hash::make('x')]);
        $rol = Role::firstOrCreate(['name' => 'Docs ' . uniqid(), 'guard_name' => Permisos::GUARD]);
        $rol->syncPermissions($permisos);
        $e->assignRole($rol);

        return $e;
    }

    private function habilitacion(string $categoria = 'Residencial', bool $conInstalador = true): ControlGeneral
    {
        $estado = EstadoPortal::firstOrCreate(['codigo' => '10'], ['nombre' => 'Estado 10', 'abreviatura' => 'E']);
        $cliente = Solicitante::create(['numero_documento' => '45781236', 'tipo_documento' => 1, 'nombre' => 'MARIA LOPEZ DIAZ', 'celular' => '987654321', 'correo_electronico' => 'maria@mail.com']);
        $s = Solicitud::create([
            'numero_solicitud' => '3800001', 'numero_suministro' => '6195509', 'empresa_id' => $this->empresa->id,
            'solicitante_id' => $cliente->id, 'estado_portal_id' => $estado->id, 'fecha_registro_portal' => '2026-10-05',
        ]);
        Ubicacion::create(['solicitud_id' => $s->id, 'direccion' => 'Av. Los Olivos 123 Piso 4 Int. A', 'distrito' => 'LOS OLIVOS', 'provincia' => 'LIMA', 'departamento' => 'LIMA']);
        Proyecto::create(['solicitud_id' => $s->id, 'categoria_proyecto' => $categoria]);
        Instalacion::create(['solicitud_id' => $s->id, 'tipo_instalacion' => 'Empotrada', 'numero_puntos_instalacion' => 2]);

        $datos = ['solicitud_id' => $s->id, 'etapa' => ControlGeneral::HABILITACION];
        if ($conInstalador) {
            $datos['tecnico_id'] = PersonaCampo::create([
                'nombre' => 'JIAN CARLO CASTRO LAIME', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO,
                'numero_documento' => '70000001', 'numero_registro' => '5051', 'categoria' => 'IG 2',
            ])->id;
        }

        return ControlGeneral::create($datos);
    }

    public function test_la_pantalla_lista_los_documentos_y_avisa_lo_que_falta(): void
    {
        $cg = $this->habilitacion('Residencial', false);

        $this->actingAs($this->empleado(['control_general.ver']), 'employee')
            ->get(route('employee.control-general.documentos', $cg))
            ->assertOk()
            // Los títulos viajan en el JSON de la pantalla (con las tildes escapadas),
            // por eso se busca solo la parte sin tildes.
            ->assertSee('F-GEA-007', false)
            ->assertSee('Certificado de garant', false)
            ->assertSee('Descargar todo (ZIP)')
            ->assertSee('No hay técnico elegido')
            ->assertSee('sello del representante legal');
    }

    public function test_cada_documento_sale_en_pdf(): void
    {
        $cg = $this->habilitacion();
        $usuaria = $this->empleado(['control_general.ver']);

        foreach (array_keys(config('documentos_habilitacion.documentos')) as $clave) {
            $r = $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.documentos.pdf', [$cg, $clave]));
            $r->assertOk();
            $this->assertSame('application/pdf', $r->headers->get('Content-Type'), $clave);
            $this->assertStringStartsWith('%PDF', $r->getContent(), $clave);
        }

        $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.documentos.pdf', [$cg, 'inventado']))->assertNotFound();
    }

    public function test_el_numero_de_instalacion_del_portal_sale_solo_y_lo_manual_manda(): void
    {
        $cg = $this->habilitacion();
        $cg->solicitud->update(['numero_instalacion' => '551468943']);
        $servicio = app(\App\Services\DocumentosHabilitacion::class);

        $this->assertSame('551468943', $servicio->datos($cg->fresh())['n_instalacion'], 'sin nada guardado sale el del portal');

        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);
        $this->actingAs($usuaria, 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), ['n_instalacion' => '884455'])
            ->assertOk()
            ->assertJsonPath('datos.n_instalacion', '884455');

        $this->assertSame('884455', $servicio->datos($cg->fresh())['n_instalacion'], 'lo escrito a mano manda sobre el portal');
    }

    public function test_el_acta_residencial_llena_sola_un_renglon_por_punto(): void
    {
        $cg = $this->habilitacion();
        $servicio = app(\App\Services\DocumentosHabilitacion::class);

        $puntos = $servicio->datos($cg->fresh())['puntos'];
        $this->assertCount(2, $puntos);
        $this->assertSame(['Conectado', '11'], [$puntos[1]['estado'], $puntos[1]['potencia']]);

        // Una lista vacía guardada (el formulario la manda al guardar otra cosa) no lo apaga.
        $cg->update(['datos_documentos' => ['puntos' => []]]);
        $this->assertCount(2, $servicio->datos($cg->fresh())['puntos']);

        // Lo escrito a mano manda.
        $cg->update(['datos_documentos' => ['puntos' => [['estado' => 'Pendiente']]]]);
        $this->assertSame([['estado' => 'Pendiente']], $servicio->datos($cg->fresh())['puntos']);
    }

    public function test_el_acta_de_comercio_no_llena_los_puntos(): void
    {
        $cg = $this->habilitacion('Comercio');

        $this->assertSame([], app(\App\Services\DocumentosHabilitacion::class)->datos($cg->fresh())['puntos']);
    }

    public function test_el_certificado_muestra_el_artefacto_en_comercio_o_si_se_escribio(): void
    {
        $cg = $this->habilitacion();
        $servicio = app(\App\Services\DocumentosHabilitacion::class);
        $html = fn () => view('employee.pages.control-general.documentos.pdf.certificado', $servicio->contexto($cg->fresh()))->render();

        $this->assertStringNotContainsString('>Artefacto<', $html(), 'residencial sin artefactos: formato de siempre');

        $cg->update(['datos_documentos' => ['items' => [['artefacto' => 'TERMA', 'inst' => 'EMPOTRADO']]]]);
        $this->assertStringContainsString('>Artefacto<', $html());
        $this->assertStringContainsString('TERMA', $html());

        $cg->update(['datos_documentos' => null]);
        $cg->solicitud->proyecto->update(['categoria_proyecto' => 'Comercio']);
        $this->assertStringContainsString('>Artefacto<', $html(), 'comercio siempre lo pide');
    }

    public function test_guardar_los_datos_manuales_en_json_y_se_ven_en_el_documento(): void
    {
        $cg = $this->habilitacion();
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), [
                'n_instalacion' => '884455',
                'material' => 'COBRE',
                'items' => [['artefacto' => 'TERMA', 'inst' => 'EMPOTRADO', 'tipo' => 'A', 'potencia' => '11KW'], ['artefacto' => '', 'inst' => '', 'tipo' => '', 'potencia' => '']],
                'puntos' => [['artefacto' => 'COCINA', 'estado' => 'Conectado', 'confinado' => 'NO']],
                'anexos' => ['residencial_b1'],
            ])
            ->assertOk()
            ->assertJsonPath('datos.n_instalacion', '884455');

        $json = $cg->fresh()->datos_documentos;
        $this->assertSame('COBRE', $json['material']);
        $this->assertCount(1, $json['items'], 'la fila vacía no se guarda');
        $this->assertSame('TERMA', $json['items'][0]['artefacto']);
        $this->assertSame(['residencial_b1'], $json['anexos']);

        // Una segunda guardada mezcla, no borra lo anterior.
        $this->actingAs($usuaria, 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), ['lugar' => 'LIMA'])
            ->assertOk();
        $this->assertSame('884455', $cg->fresh()->datos_documentos['n_instalacion']);
        $this->assertSame('LIMA', $cg->fresh()->datos_documentos['lugar']);
    }

    public function test_no_acepta_valores_fuera_de_las_listas_ni_sin_permiso(): void
    {
        $cg = $this->habilitacion();
        $editora = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($editora, 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), ['material' => 'MADERA'])
            ->assertStatus(422);
        $this->actingAs($editora, 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), ['anexos' => ['no_existe']])
            ->assertStatus(422);

        $this->actingAs($this->empleado(['control_general.ver']), 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), ['lugar' => 'X'])
            ->assertForbidden();
    }

    public function test_se_suben_ven_y_eliminan_documentos(): void
    {
        Storage::fake('local');
        $cg = $this->habilitacion();
        $editora = $this->empleado(['control_general.ver', 'control_general.editar']);

        $respuesta = $this->actingAs($editora, 'employee')
            ->postJson(route('employee.control-general.documentos.archivos.subir', $cg), [
                'archivo' => UploadedFile::fake()->create('acta firmada.pdf', 100, 'application/pdf'),
                'nombre' => 'Acta firmada',
            ])
            ->assertOk()
            ->assertJsonPath('archivos.0.nombre', 'Acta firmada');

        $archivo = $cg->archivos()->first();
        Storage::disk('local')->assertExists($archivo->ruta);
        $this->assertMatchesRegularExpression('#/3800001-acta-firmada-\d{8}-\d{6}\.pdf$#', $archivo->ruta);

        $this->actingAs($editora, 'employee')
            ->get(route('employee.control-general.documentos.archivos.ver', [$cg, $archivo->id]))
            ->assertOk();

        // Tipos no permitidos y sin permiso de editar.
        $this->actingAs($editora, 'employee')
            ->postJson(route('employee.control-general.documentos.archivos.subir', $cg), ['archivo' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertStatus(422);
        $this->actingAs($this->empleado(['control_general.ver']), 'employee')
            ->postJson(route('employee.control-general.documentos.archivos.subir', $cg), ['archivo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertForbidden();

        $this->actingAs($editora, 'employee')
            ->deleteJson(route('employee.control-general.documentos.archivos.eliminar', [$cg, $archivo->id]))
            ->assertOk();
        $this->assertSame(0, $cg->archivos()->count());
        // Soft delete: el registro queda oculto (recuperable) y el archivo
        // sigue en el disco; solo se borra al eliminar el registro de verdad.
        $this->assertSoftDeleted('control_general_archivos', ['id' => $archivo->id]);
        Storage::disk('local')->assertExists($archivo->ruta);

        ControlGeneralArchivo::withTrashed()->find($archivo->id)->forceDelete();
        Storage::disk('local')->assertMissing($archivo->ruta);
    }

    public function test_el_zip_trae_todos_los_documentos_y_el_anexo_solo_si_se_eligio(): void
    {
        $cg = $this->habilitacion('Comercio');
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $nombres = function () use ($cg, $usuaria) {
            $respuesta = $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.documentos.zip', $cg));
            $respuesta->assertOk();
            $ruta = tempnam(sys_get_temp_dir(), 'zip');
            file_put_contents($ruta, $respuesta->baseResponse->getFile()->getContent());
            $zip = new ZipArchive();
            $zip->open($ruta);
            $lista = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $lista[] = $zip->getNameIndex($i);
            }
            $zip->close();
            @unlink($ruta);

            return $lista;
        };

        $this->assertCount(4, $nombres(), 'sin diseño elegido no va el anexo');

        $this->actingAs($usuaria, 'employee')
            ->putJson(route('employee.control-general.documentos.guardar', $cg), ['anexos' => ['comercio_1p', 'comercio_2p']])
            ->assertOk();
        $this->assertCount(5, $nombres());
    }

    public function test_empresas_se_editan_con_logo_y_sello(): void
    {
        $admin = $this->empleado(['empresas.ver', 'empresas.editar']);

        $this->actingAs($admin, 'employee')->get(route('employee.empresas.index'))->assertOk()->assertSee('CLB INGENIERIA');

        $this->actingAs($admin, 'employee')
            ->put(route('employee.empresas.update', $this->empresa), [
                'telefono' => '01 555 0000',
                'numero_poliza' => '777',
                'logo' => UploadedFile::fake()->image('logo.png', 200, 100),
                'sello' => UploadedFile::fake()->image('sello.png', 200, 100),
            ])
            ->assertRedirect(route('employee.empresas.index'));

        $e = $this->empresa->fresh();
        $this->assertSame('01 555 0000', $e->telefono);
        Storage::disk('public')->assertExists($e->logo);
        Storage::disk('public')->assertExists($e->sello);
        $this->actingAs($admin, 'employee')->get(route('employee.empresas.imagen', [$e, 'logo']))->assertOk();

        // Quitar el sello borra el archivo.
        $sello = $e->sello;
        $this->actingAs($admin, 'employee')->put(route('employee.empresas.update', $e), ['quitar_sello' => '1'])->assertRedirect();
        $this->assertNull($e->fresh()->sello);
        Storage::disk('public')->assertMissing($sello);
    }

    public function test_solo_ver_no_puede_editar_empresas(): void
    {
        $consulta = $this->empleado(['empresas.ver']);

        $this->actingAs($consulta, 'employee')->get(route('employee.empresas.index'))->assertOk();
        $this->actingAs($consulta, 'employee')->put(route('employee.empresas.update', $this->empresa), ['telefono' => '1'])->assertForbidden();
    }
}
