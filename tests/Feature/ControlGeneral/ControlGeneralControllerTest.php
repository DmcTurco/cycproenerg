<?php

namespace Tests\Feature\ControlGeneral;

use App\Models\Asesor;
use App\Models\ControlGeneral;
use App\Models\PersonaCampo;
use App\Models\Employee;
use App\Models\Empresa;
use App\Models\EstadoInterno;
use App\Models\EstadoPortal;
use App\Models\Solicitante;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use App\Support\Permisos;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ControlGeneralControllerTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $clb;
    private Empresa $cyc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesPermisosSeeder::class);

        $this->clb = Empresa::create(['codigo' => 'CLB', 'nombre' => 'CLB INGENIERIA', 'numero_documento' => '20610320032']);
        $this->cyc = Empresa::create(['codigo' => 'CYC', 'nombre' => 'C & C PROYECTOS', 'numero_documento' => '20604329397']);
    }

    private function empleado(array $permisos): Employee
    {
        $e = Employee::create(['name' => 'Usuaria', 'email' => uniqid() . '@cyc.com', 'password' => Hash::make('x')]);
        $rol = Role::firstOrCreate(['name' => 'Internas ' . uniqid(), 'guard_name' => Permisos::GUARD]);
        $rol->syncPermissions($permisos);
        $e->assignRole($rol);

        return $e;
    }

    private function registro(string $etapa, Empresa $empresa, array $datos = [], string $estado = '02'): ControlGeneral
    {
        static $n = 0;
        $n++;
        $estadoPortal = EstadoPortal::firstOrCreate(['codigo' => $estado], ['nombre' => 'Estado ' . $estado, 'abreviatura' => 'E']);
        $cliente = Solicitante::create(['numero_documento' => (string) (40000000 + $n), 'tipo_documento' => 1, 'nombre' => "CLIENTE {$n}", 'celular' => '999888777']);
        $s = Solicitud::create([
            'numero_solicitud' => (string) (3800000 + $n),
            'numero_suministro' => (string) (6200000 + $n),
            'empresa_id' => $empresa->id,
            'solicitante_id' => $cliente->id,
            'estado_portal_id' => $estadoPortal->id,
        ]);
        Ubicacion::create(['solicitud_id' => $s->id, 'distrito' => 'ATE', 'provincia' => 'LIMA', 'ubicacion' => '-12.0,-77.0']);

        return ControlGeneral::create(array_merge(['solicitud_id' => $s->id, 'etapa' => $etapa], $datos));
    }

    public function test_lista_por_etapa_y_filtra_por_empresa(): void
    {
        $a = $this->registro(ControlGeneral::APROBADA, $this->clb, ['fecha_aprobacion' => now()->subDays(30)->toDateString()]);
        $b = $this->registro(ControlGeneral::APROBADA, $this->cyc, ['fecha_aprobacion' => now()->subDays(2)->toDateString()]);
        $this->registro(ControlGeneral::HABILITACION, $this->cyc);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.index'))
            ->assertOk()
            ->assertSee($a->solicitud->numero_solicitud)
            ->assertSee($b->solicitud->numero_solicitud)
            ->assertSee('EN DESFASE')
            ->assertSee('En plazo');

        $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.index', ['empresa' => 'CLB']))
            ->assertOk()
            ->assertSee($a->solicitud->numero_solicitud)
            ->assertDontSee($b->solicitud->numero_solicitud);

        $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.index', ['filtro' => ControlGeneral::PLAZO_DESFASE]))
            ->assertOk()
            ->assertSee($a->solicitud->numero_solicitud)
            ->assertDontSee($b->solicitud->numero_solicitud);
    }

    public function test_todas_las_pestanas_y_el_resumen_cargan(): void
    {
        foreach (array_keys(ControlGeneral::ETAPAS) as $etapa) {
            $this->registro($etapa, $this->cyc, ['accion' => $etapa === ControlGeneral::ANULACION ? 'Anular' : null]);
        }
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        foreach (array_keys(ControlGeneral::ETAPAS) as $etapa) {
            $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.index', ['etapa' => $etapa]))->assertOk();
        }

        $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.resumen'))
            ->assertOk()
            ->assertSee('Total aprobadas');
    }

    private function persona(string $nombre, string $estado = PersonaCampo::ESTADO_ACTIVO): PersonaCampo
    {
        return PersonaCampo::create(['nombre' => $nombre, 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => $estado]);
    }

    public function test_sin_asignacion_la_cuadrilla_tampoco_se_elige_en_control_general(): void
    {
        $fredy = $this->persona('FREDY');
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $this->actingAs($this->empleado(['control_general.ver', 'control_general.editar']), 'employee');

        $this->patchJson(route('employee.control-general.update', $cg), ['campos' => ['cuadrilla_id' => $fredy->id]])
            ->assertStatus(422)
            ->assertJson(['message' => 'La cuadrilla se asigna desde Técnicos, en Asignar solicitudes.']);

        $this->assertNull($cg->fresh()->cuadrilla_id);
        $this->assertSame(0, $fredy->solicitudes()->count());
    }

    public function test_desde_la_cuadrilla_se_llega_a_asignar_solicitudes(): void
    {
        $fredy = $this->persona('FREDY');
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $numero = $cg->solicitud->numero_solicitud;
        $this->actingAs($this->empleado(['control_general.ver', 'control_general.editar', 'personal.ver', 'personal.asignar']), 'employee');

        // Sin asignar: lleva al personal, y de ahí la solicitud ya sale buscada.
        $this->get(route('employee.control-general.index'))
            ->assertSee(route('employee.technicals.index', ['solicitud' => $numero]), false)
            ->assertSee('target="_blank"', false);
        $this->get(route('employee.technicals.index', ['solicitud' => $numero]))
            ->assertOk()
            ->assertSee(route('employee.technicals.requests.index', [$fredy->id, 'terminos' => [$numero]]));

        // Asignada: lleva directo a las solicitudes de esa persona.
        $fredy->solicitudes()->attach($cg->solicitud_id);
        $this->get(route('employee.control-general.index'))
            ->assertSee(route('employee.technicals.requests.index', $fredy->id), false)
            ->assertSee('Ir a Asignar solicitudes');

        // Sin permiso para asignar no hay enlace.
        $this->actingAs($this->empleado(['control_general.ver', 'control_general.editar']), 'employee')
            ->get(route('employee.control-general.index'))
            ->assertOk()
            ->assertDontSee('Ir a Asignar solicitudes');
    }

    public function test_el_asesor_se_asigna_desde_asesores_y_control_general_solo_lo_muestra(): void
    {
        $ana = Asesor::create(['company_id' => 1, 'nombre' => 'ANA PEREZ']);
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $numero = $cg->solicitud->numero_solicitud;
        $this->actingAs($this->empleado(['control_general.ver', 'control_general.editar', 'asesores.ver', 'asesores.editar']), 'employee');

        $this->patchJson(route('employee.control-general.update', $cg), ['campos' => ['asesor_id' => $ana->id]])
            ->assertStatus(422)
            ->assertJson(['message' => 'El asesor se asigna desde Asesores, en Asignar solicitudes.']);
        $this->get(route('employee.control-general.index'))
            ->assertSee(route('employee.advisers.index', ['solicitud' => $numero]), false);
        $this->get(route('employee.advisers.index', ['solicitud' => $numero]))
            ->assertOk()
            ->assertSee(route('employee.advisers.requests.index', [$ana->id, 'terminos' => [$numero]]));

        $disponibles = fn () => $this->get(route('employee.advisers.requests.index', $ana->id))
            ->assertOk()
            ->viewData('solicitudesDisponibles')->pluck('id')->all();
        $this->assertSame([$cg->solicitud_id], $disponibles());

        $this->postJson(route('employee.advisers.requests.store', $ana->id), ['solicitud_id' => $cg->solicitud_id])->assertOk();
        $this->assertSame($ana->id, (int) $cg->solicitud->fresh()->asesor_id);
        $this->assertSame($ana->id, (int) $cg->fresh()->asesor_id);
        $this->assertNull($cg->fresh()->cuadrilla_id);
        $this->assertSame(0, EstadoInterno::count());
        $this->assertSame([], $disponibles());
        $this->get(route('employee.control-general.index'))->assertSee('title="La solicitud está asignada al asesor ANA PEREZ.', false);

        $this->deleteJson(route('employee.advisers.requests.destroy', [$ana->id, $cg->solicitud_id]))->assertOk();
        $this->assertNull($cg->solicitud->fresh()->asesor_id);
        $this->assertNull($cg->fresh()->asesor_id);
    }

    public function test_el_detalle_de_la_solicitud_muestra_asesor_y_tecnico(): void
    {
        $fredy = $this->persona('FREDY');
        $ana = Asesor::create(['company_id' => 1, 'nombre' => 'ANA PEREZ']);
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $this->actingAs($this->empleado(['clientes.ver']), 'employee');
        $detalle = fn () => $this->getJson(route('employee.getFullSolicitudDetails', $cg->solicitud_id))->assertOk();

        $detalle()->assertJson(['data' => ['asesor_nombre' => null, 'tecnico_nombre' => null]]);

        $cg->solicitud->update(['asesor_id' => $ana->id]);
        $fredy->solicitudes()->attach($cg->solicitud_id);

        $detalle()->assertJson(['data' => ['asesor_nombre' => 'ANA PEREZ', 'tecnico_nombre' => 'FREDY']])
            ->assertJsonMissingPath('data.password');
    }

    public function test_se_busca_asesores_por_nombre_documento_o_correo(): void
    {
        $ana = Asesor::create(['company_id' => 1, 'nombre' => 'ANA PEREZ', 'numero_documento_identificacion' => 45678912, 'email' => 'ana@cyc.com']);
        Asesor::create(['company_id' => 1, 'nombre' => 'LUIS ROJAS', 'numero_documento_identificacion' => 11111111, 'email' => 'luis@cyc.com']);
        $this->actingAs($this->empleado(['asesores.ver']), 'employee');

        foreach (['perez', '5678', 'ana@'] as $texto) {
            $this->get(route('employee.advisers.index', ['search' => $texto]))
                ->assertOk()
                ->assertViewHas('asesores', fn ($a) => $a->pluck('id')->all() === [$ana->id]);
        }
    }

    public function test_a_inactivos_no_se_les_asigna(): void
    {
        $tecnico = $this->persona('JUAN', PersonaCampo::ESTADO_INACTIVO);
        $asesor = Asesor::create(['company_id' => 1, 'nombre' => 'ANA', 'estado' => 'inactivo']);
        $cg = $this->registro(ControlGeneral::HABILITACION, $this->clb);
        $this->actingAs($this->empleado(['control_general.editar', 'personal.asignar', 'asesores.ver', 'asesores.editar']), 'employee');
        $pedido = ['solicitud_id' => $cg->solicitud_id];

        $this->postJson(route('employee.technicals.requests.store', $tecnico->id), $pedido)->assertStatus(422);
        $this->postJson(route('employee.advisers.requests.store', $asesor->id), $pedido)->assertStatus(422);
        $this->patchJson(route('employee.control-general.update', $cg), ['campo' => 'tecnico_id', 'valor' => $tecnico->id])->assertStatus(422);

        $this->assertSame(0, $tecnico->solicitudes()->count());
        $this->assertNull($cg->solicitud->fresh()->asesor_id);
        $this->assertNull($cg->fresh()->tecnico_id);
        $this->get(route('employee.advisers.index'))->assertSee('INACTIVO: no se le pueden asignar solicitudes');
    }

    public function test_la_cuadrilla_de_una_solicitud_asignada_no_se_puede_cambiar(): void
    {
        $asignado = PersonaCampo::create(['nombre' => 'FREDY', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO]);
        $otro = PersonaCampo::create(['nombre' => 'EMILIO', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO]);
        // Fila que ya quedó con otra cuadrilla elegida a mano.
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb, ['cuadrilla_id' => $otro->id]);
        $asignado->solicitudes()->attach($cg->solicitud_id);
        $this->actingAs($this->empleado(['control_general.ver', 'control_general.editar']), 'employee');

        $this->get(route('employee.control-general.index'))
            ->assertOk()
            ->assertSee('🔒')
            ->assertSee('La solicitud está asignada a FREDY en Técnicos.')
            ->assertViewHas('registros', fn ($r) => $r->first()->cuadrillaEfectiva()->nombre === 'FREDY');

        $this->patchJson(route('employee.control-general.update', $cg), ['campo' => 'cuadrilla_id', 'valor' => $otro->id])
            ->assertStatus(422);
        $this->patchJson(route('employee.control-general.update', $cg), ['campos' => ['cuadrilla_id' => null]])
            ->assertStatus(422);

        // El resto del modal se sigue guardando.
        $this->patchJson(route('employee.control-general.update', $cg), ['campos' => ['observacion' => 'ok']])
            ->assertOk();
    }

    public function test_el_asignado_acompana_a_la_solicitud_hasta_habilitadas(): void
    {
        $tecnico = $this->persona('FREDY', PersonaCampo::ESTADO_INACTIVO);
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $tecnico->solicitudes()->attach($cg->solicitud_id);
        $this->actingAs($this->empleado(['control_general.ver', 'control_general.editar']), 'employee');

        $avances = [
            ['construida', 1, ControlGeneral::TC_CONSTRUIDA],
            ['resultado_tc', 'Concluida', ControlGeneral::HABILITACION],
            ['habilitado', 1, ControlGeneral::HABILITADA],
        ];
        foreach ($avances as [$campo, $valor, $etapa]) {
            $this->patchJson(route('employee.control-general.update', $cg), ['campo' => $campo, 'valor' => $valor])
                ->assertOk()
                ->assertJson(['etapa' => $etapa]);

            // Inactivo: no está en las listas para elegir, solo puede salir en la fila.
            $this->get(route('employee.control-general.index', ['etapa' => $etapa]))
                ->assertOk()
                ->assertSee('FREDY');
        }
    }

    public function test_las_avanzadas_sin_estado_interno_se_pueden_asignar(): void
    {
        $tecnico = PersonaCampo::create(['nombre' => 'JUAN TECNICO', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO]);
        $construida = $this->registro(ControlGeneral::TC_CONSTRUIDA, $this->clb, [], '05');
        $habilitacion = $this->registro(ControlGeneral::HABILITACION, $this->clb, [], '07');
        $this->registro(ControlGeneral::HABILITADA, $this->clb, [], '09');
        $this->actingAs($this->empleado(['personal.asignar']), 'employee');

        $disponibles = fn (array $filtro = []) => $this->get(route('employee.technicals.requests.index', [$tecnico->id] + $filtro))
            ->assertOk()
            ->viewData('solicitudesDisponibles')->pluck('id')->sort()->values()->all();
        $esperadas = [$construida->solicitud_id, $habilitacion->solicitud_id];

        $this->assertSame($esperadas, $disponibles());
        $this->assertSame($esperadas, $disponibles(['terminos' => ['pendiente']]));

        $this->postJson(route('employee.technicals.requests.store', $tecnico->id), ['solicitud_id' => $habilitacion->solicitud_id])
            ->assertOk();

        $this->assertSame(2, (int) EstadoInterno::where('solicitud_id', $habilitacion->solicitud_id)->value('estado_const_id'));
        $this->assertSame($tecnico->id, (int) $habilitacion->fresh()->cuadrilla_id);
        $this->assertSame([$construida->solicitud_id], $disponibles());
    }

    public function test_asignar_y_quitar_en_tecnicos_actualiza_control_general(): void
    {
        $otro = PersonaCampo::create(['nombre' => 'OTRO', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO]);
        $tecnico = PersonaCampo::create(['nombre' => 'JUAN TECNICO', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO]);
        $cg = $this->registro(ControlGeneral::HABILITACION, $this->clb, ['tecnico_id' => $otro->id, 'cuadrilla_id' => $otro->id]);
        $habilita = $otro->id;
        EstadoInterno::create(['solicitud_id' => $cg->solicitud_id, 'estado_const_id' => 1]);
        $this->actingAs($this->empleado(['personal.asignar']), 'employee');

        // Antes de asignar, la pantalla sabe a quién va a reemplazar.
        $this->get(route('employee.technicals.requests.index', $tecnico->id))
            ->assertOk()
            ->assertViewHas('reemplazos', [$cg->solicitud_id => ['numero' => $cg->solicitud->numero_solicitud, 'actual' => 'OTRO']]);

        $this->postJson(route('employee.technicals.requests.store', $tecnico->id), ['solicitud_id' => $cg->solicitud_id])
            ->assertOk();
        $this->assertSame($habilita, (int) $cg->fresh()->tecnico_id);
        $this->assertSame($tecnico->id, (int) $cg->fresh()->cuadrilla_id);

        $this->deleteJson(route('employee.technicals.requests.destroy', [$tecnico->id, $cg->solicitud_id]))
            ->assertOk();
        $this->assertSame($habilita, (int) $cg->fresh()->tecnico_id);
        $this->assertNull($cg->fresh()->cuadrilla_id);
    }

    public function test_guardar_una_celda_y_mover_de_etapa(): void
    {
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'observacion', 'valor' => 'Visitar'])
            ->assertOk()
            ->assertJson(['movida' => false]);
        $this->assertSame('Visitar', $cg->fresh()->observacion);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'construida', 'valor' => '1'])
            ->assertOk()
            ->assertJson(['movida' => true, 'etapa' => ControlGeneral::TC_CONSTRUIDA]);
    }

    public function test_no_se_puede_editar_un_campo_de_otra_etapa_ni_un_valor_invalido(): void
    {
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'habilitado', 'valor' => '1'])
            ->assertStatus(422);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'accion', 'valor' => 'Borrar'])
            ->assertStatus(422);

        $this->assertSame(ControlGeneral::APROBADA, $cg->fresh()->etapa);
    }

    public function test_solo_ver_no_puede_editar(): void
    {
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $consulta = $this->empleado(['control_general.ver']);

        $this->actingAs($consulta, 'employee')->get(route('employee.control-general.index'))->assertOk();
        $this->actingAs($consulta, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'asesor_id', 'valor' => 1])
            ->assertForbidden();
    }

    public function test_buscar_abre_la_pestana_donde_esta_la_solicitud(): void
    {
        $cg = $this->registro(ControlGeneral::HABILITACION, $this->cyc);
        $usuaria = $this->empleado(['control_general.ver']);

        $this->actingAs($usuaria, 'employee')
            ->get(route('employee.control-general.index', ['search' => $cg->solicitud->numero_solicitud]))
            ->assertOk()
            ->assertViewHas('etapa', ControlGeneral::HABILITACION)
            ->assertSee($cg->solicitud->numero_solicitud);
    }

    public function test_buscar_varios_suministros_o_solicitudes_a_la_vez(): void
    {
        $a = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $b = $this->registro(ControlGeneral::APROBADA, $this->cyc);
        $c = $this->registro(ControlGeneral::APROBADA, $this->cyc);
        $usuaria = $this->empleado(['control_general.ver']);

        // Pegado de una columna del Excel: suministro de A, N° solicitud de B y uno que no existe.
        $pegado = $a->solicitud->numero_suministro . "\n" . $b->solicitud->numero_solicitud . "\n9999999";

        $this->actingAs($usuaria, 'employee')
            ->get(route('employee.control-general.index', ['terminos' => [$pegado]]))
            ->assertOk()
            ->assertSee($a->solicitud->numero_solicitud)
            ->assertSee($b->solicitud->numero_solicitud)
            ->assertDontSee($c->solicitud->numero_solicitud)
            ->assertViewHas('noEncontrados', ['9999999'])
            ->assertViewHas('terminos', [$a->solicitud->numero_suministro, $b->solicitud->numero_solicitud, '9999999']);
    }

    public function test_buscar_por_distrito_con_espacios(): void
    {
        $a = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $b = $this->registro(ControlGeneral::APROBADA, $this->clb);
        $a->solicitud->ubicacion->update(['distrito' => 'LA VICTORIA']);
        $usuaria = $this->empleado(['control_general.ver']);

        $this->actingAs($usuaria, 'employee')
            ->get(route('employee.control-general.index', ['distritos' => ['LA VICTORIA']]))
            ->assertOk()
            ->assertSee($a->solicitud->numero_solicitud)
            ->assertDontSee($b->solicitud->numero_solicitud)
            ->assertViewHas('distritosDisponibles', fn ($d) => in_array('LA VICTORIA', $d, true));

        // Escrito como texto libre también lo encuentra (busca en el distrito).
        $this->actingAs($usuaria, 'employee')
            ->get(route('employee.control-general.index', ['terminos' => ['victoria']]))
            ->assertSee($a->solicitud->numero_solicitud)
            ->assertDontSee($b->solicitud->numero_solicitud);
    }

    public function test_guardar_contratista_y_observacion_juntos_desde_el_modal(): void
    {
        $cg = $this->registro(ControlGeneral::TC_CONSTRUIDA, $this->clb);
        $contrata = PersonaCampo::create(['nombre' => 'CONTRATA SAC', 'tipo' => PersonaCampo::TIPO_CONTRATISTA, 'estado' => PersonaCampo::ESTADO_ACTIVO]);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), [
                'campos' => ['contratista_id' => $contrata->id, 'observacion' => 'Pendiente de visita'],
            ])
            ->assertOk()
            ->assertJson(['movida' => false]);

        $cg->refresh();
        $this->assertSame('CONTRATA SAC', $cg->contratista->nombre);
        $this->assertSame('Pendiente de visita', $cg->observacion);
    }

    public function test_el_modal_no_deja_guardar_un_campo_que_no_es_editable_en_la_etapa(): void
    {
        $cg = $this->registro(ControlGeneral::ANULACION, $this->clb);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), [
                'campos' => ['asesor_id' => 1],
            ])
            ->assertStatus(422);
    }

    public function test_no_se_puede_guardar_un_id_que_no_existe_ni_un_contratista_que_no_lo_es(): void
    {
        $cg = $this->registro(ControlGeneral::HABILITACION, $this->clb);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);
        $directo = PersonaCampo::create(['nombre' => 'DIRECTO', 'tipo' => PersonaCampo::TIPO_PERSONAL_DIRECTO, 'estado' => PersonaCampo::ESTADO_ACTIVO]);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'tecnico_id', 'valor' => 99999])
            ->assertStatus(422);

        // Un técnico sí puede ser personal directo...
        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'tecnico_id', 'valor' => $directo->id])
            ->assertOk();
        $this->assertSame($directo->id, $cg->fresh()->tecnico_id);

        $this->assertNull($cg->fresh()->contratista_id);
    }

    public function test_el_log_guarda_el_nombre_de_quien_se_eligio(): void
    {
        $cg = $this->registro(ControlGeneral::HABILITACION, $this->clb);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);
        $luis = $this->persona('LUIS');

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'tecnico_id', 'valor' => $luis->id])
            ->assertOk();

        $log = \App\Models\Auditoria::where('auditable_type', $cg->getMorphClass())->where('auditable_id', $cg->id)->where('accion', 'actualizado')->latest('id')->first();
        $this->assertSame('LUIS', $log->despues['tecnico']);
        $this->assertArrayNotHasKey('tecnico_id', $log->despues);
    }

    public function test_corregir_la_fecha_de_aprobacion_recalcula_los_dias_y_queda_en_la_auditoria(): void
    {
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb, ['fecha_aprobacion' => now()->subDays(21)->toDateString()]);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->assertSame(ControlGeneral::PLAZO_DESFASE, $cg->controlPlazo(20, '02'));

        // El portal traía 21 días, pero se aprobó 3 días después: son 18.
        $nueva = now()->subDays(18)->toDateString();
        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'fecha_aprobacion', 'valor' => $nueva])
            ->assertOk()
            ->assertJson(['dias' => 18, 'plazo' => ControlGeneral::PLAZO_EN_PLAZO]);

        $cg = $cg->fresh();
        $this->assertSame($nueva, $cg->fecha_aprobacion->toDateString());
        $this->assertSame(1, $cg->fecha_aprobacion_manual);

        // Queda registrado quién la cambió y de qué a qué.
        $log = \App\Models\Auditoria::where('auditable_type', $cg->getMorphClass())->where('auditable_id', $cg->id)->where('accion', 'actualizado')->latest('id')->first();
        $this->assertSame($nueva, \Illuminate\Support\Carbon::parse($log->despues['fecha_aprobacion'])->toDateString());
    }

    public function test_borrar_la_fecha_corregida_devuelve_el_control_al_portal(): void
    {
        $cg = $this->registro(ControlGeneral::APROBADA, $this->clb, ['fecha_aprobacion' => '2026-11-10', 'fecha_aprobacion_manual' => 1]);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $cg), ['campo' => 'fecha_aprobacion', 'valor' => null])
            ->assertOk()
            ->assertJson(['dias' => null, 'plazo' => ControlGeneral::PLAZO_SIN_FECHA]);

        $this->assertNull($cg->fresh()->fecha_aprobacion);
        $this->assertSame(0, $cg->fresh()->fecha_aprobacion_manual);
    }

    public function test_la_fecha_de_aprobacion_solo_se_corrige_en_aprobadas_y_construidas(): void
    {
        $habilitacion = $this->registro(ControlGeneral::HABILITACION, $this->clb);
        $construida = $this->registro(ControlGeneral::TC_CONSTRUIDA, $this->clb);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $habilitacion), ['campo' => 'fecha_aprobacion', 'valor' => '2026-11-13'])
            ->assertStatus(422);

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $construida), ['campo' => 'fecha_aprobacion', 'valor' => '2026-11-13'])
            ->assertOk();

        $this->actingAs($usuaria, 'employee')
            ->patchJson(route('employee.control-general.update', $construida), ['campo' => 'fecha_aprobacion', 'valor' => 'no-es-fecha'])
            ->assertStatus(422);
    }

    public function test_parametros_se_guardan_y_requieren_permiso(): void
    {
        $admin = $this->empleado(['control_general.ver', 'control_general.parametros']);
        $usuaria = $this->empleado(['control_general.ver', 'control_general.editar']);

        $this->actingAs($usuaria, 'employee')->get(route('employee.control-general.parametros.edit'))->assertForbidden();

        $this->actingAs($admin, 'employee')->get(route('employee.control-general.parametros.edit'))->assertOk();
        $this->actingAs($admin, 'employee')
            ->put(route('employee.control-general.parametros.update'), ['dias_limite_aprobacion' => 30, 'ambito_departamentos' => ['LIMA']])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('employee.control-general.parametros.edit'));

        $p = \App\Models\ParametroControlGeneral::actual();
        $this->assertSame(30, $p->dias_limite_aprobacion);
        $this->assertSame(['LIMA'], $p->ambito_departamentos);
    }

    public function test_sin_permiso_no_entra(): void
    {
        $otro = $this->empleado(['ingresos.ver']);

        $this->actingAs($otro, 'employee')->get(route('employee.control-general.index'))->assertForbidden();
    }
}
