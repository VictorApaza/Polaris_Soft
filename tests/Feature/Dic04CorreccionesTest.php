<?php

namespace Tests\Feature;

use App\Models\Ambiente;
use App\Models\Asignatura;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Grupo;
use App\Models\Habilitacion;
use App\Models\Materia;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Correcciones del 04/12 (matriz QA): bloqueos de integridad, verificación en el servidor, QR, sesiones, login,
 * docentes (CI con complemento y correo) y correo @est.umss.edu.
 *
 * Usa DatabaseTransactions (no deja datos). Requiere haber corrido: php artisan migrate
 */
class Dic04CorreccionesTest extends TestCase
{
    use DatabaseTransactions;

    private User $docente;
    private User $otroDocente;
    private User $admin;
    private User $control;
    private Materia $materia;
    private Asignatura $asig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->docente = $this->usuario('docente', 'doc');
        $this->otroDocente = $this->usuario('docente', 'otro');
        $this->admin = $this->usuario('administrador', 'adm');
        $this->control = $this->usuario('control', 'ctl');

        $this->materia = Materia::create(['nombre' => 'Materia D04', 'sigla' => 'D04-A']);
        $this->asig = Asignatura::create(['codigo' => 'D04-A', 'nombre' => 'Materia D04 A']);
        $perfil = Docente::create(['nombre' => 'Doc', 'apellido' => 'D04', 'ci' => '8800004', 'user_id' => $this->docente->id]);
        Grupo::create(['nombre' => 'G1', 'materia_id' => $this->materia->id, 'docente_id' => $perfil->id]);
        Ambiente::create(['nombre' => 'Aula D04', 'capacidad' => 50]);
    }

    private function usuario(string $rol, string $clave, string $estado = 'activo'): User
    {
        return User::create([
            'name' => 'Usuario '.$clave, 'nombre' => 'Usuario', 'apellido' => $clave,
            'email' => "{$clave}.d04@test.local", 'password' => bcrypt('clave-segura-1'), 'rol' => $rol, 'estado' => $estado,
        ]);
    }

    private function estudiante(string $codigo, string $estado = 'ACTIVO'): Estudiante
    {
        $e = Estudiante::create([
            'codigo_universitario' => $codigo, 'documento_identidad' => '77'.substr($codigo, -5), 'nombres' => 'Nom',
            'apellidos' => 'Ape', 'carrera' => 'Carrera D04', 'estado' => $estado,
        ]);
        \DB::table('estudiante_asignatura')->insert([
            'id_estudiante' => $e->id_estudiante, 'id_asignatura' => $this->asig->id_asignatura, 'gestion' => '2026-II', 'estado' => 'ACTIVO',
        ]);

        return $e;
    }

    private function examen(string $estado = 'programado', ?string $fecha = null, string $hora = '08:00'): Examen
    {
        return Examen::create([
            'asignatura_id' => $this->asig->id_asignatura, 'carrera' => 'Carrera D04',
            'fecha' => $fecha ?? now()->addDays(2)->toDateString(), 'hora_inicio' => $hora, 'duracion_min' => 90,
            'ambiente' => 'Aula D04', 'capacidad' => 50, 'estado' => $estado,
        ]);
    }

    // ---------------- Eliminar examen (TC-102 / TC-103) ----------------

    public function test_no_se_elimina_un_examen_con_estudiantes_habilitados(): void
    {
        $examen = $this->examen();
        $est = $this->estudiante('770000001');
        Habilitacion::habilitar($examen, [$est->id_estudiante]);

        $this->actingAs($this->docente)->delete("/examenes/{$examen->id}")->assertSessionHas('error');
        $this->assertNotNull(Examen::find($examen->id));
    }

    public function test_se_elimina_un_examen_sin_registros(): void
    {
        $examen = $this->examen();

        $this->actingAs($this->docente)->delete("/examenes/{$examen->id}")->assertSessionHas('status');
        $this->assertNull(Examen::find($examen->id));
    }

    // ---------------- Habilitación (TC-115 / TC-120) ----------------

    public function test_no_se_habilita_a_un_estudiante_inactivo(): void
    {
        $examen = $this->examen();
        $inactivo = $this->estudiante('770000002', 'INACTIVO');

        $this->actingAs($this->admin)->post("/examenes/{$examen->id}/habilitados", ['estudiante_ids' => [$inactivo->id_estudiante]])
            ->assertSessionHasErrors('estudiante_ids');
        $this->assertSame(0, Habilitacion::where('examen_id', $examen->id)->count());
    }

    public function test_no_se_habilita_cuando_el_examen_esta_finalizado_o_cancelado(): void
    {
        $est = $this->estudiante('770000003');

        foreach (['finalizado' => '08:00', 'cancelado' => '10:00'] as $estado => $hora) {
            $examen = $this->examen($estado, now()->addDays(3)->toDateString(), $hora);
            $this->actingAs($this->admin)->post("/examenes/{$examen->id}/habilitados", ['estudiante_ids' => [$est->id_estudiante]])
                ->assertSessionHasErrors('estudiante_ids');
            $this->assertSame(0, Habilitacion::where('examen_id', $examen->id)->count());
        }
    }

    public function test_se_habilita_a_un_estudiante_activo_en_un_examen_programado(): void
    {
        $examen = $this->examen();
        $est = $this->estudiante('770000004');

        $this->actingAs($this->admin)->post("/examenes/{$examen->id}/habilitados", ['estudiante_ids' => [$est->id_estudiante]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Habilitacion::where('examen_id', $examen->id)->where('estado', 'habilitado')->count());
    }

    // ---------------- Verificación en el servidor (TC-163 / TC-167 / TC-168) ----------------

    public function test_el_servidor_rechaza_verificar_en_un_examen_finalizado_o_cancelado(): void
    {
        $hora = 7;
        foreach (['finalizado' => 'examen_finalizado', 'cancelado' => 'examen_cancelado'] as $estado => $tipo) {
            $examen = $this->examen($estado, null, sprintf('%02d:00', $hora++));
            $this->actingAs($this->control)->postJson('/verificacion/verificar', [
                'id_examen' => $examen->id, 'metodo_verificacion' => 'CODIGO_UNIV', 'codigo_universitario' => '770000009',
            ])->assertStatus(422)->assertJsonPath('tipo', $tipo);
        }
    }

    public function test_el_servidor_rechaza_verificar_antes_de_la_hora_de_ingreso(): void
    {
        config(['sciem.ingreso_abre_minutos' => 60]);
        $examen = $this->examen('programado', now()->addDays(2)->toDateString());

        $this->actingAs($this->control)->postJson('/verificacion/verificar', [
            'id_examen' => $examen->id, 'metodo_verificacion' => 'CODIGO_UNIV', 'codigo_universitario' => '770000009',
        ])->assertStatus(422)->assertJsonPath('tipo', 'examen_no_abierto');
    }

    // ---------------- Envío de QR (TC-254) ----------------

    public function test_un_docente_no_envia_los_qr_de_un_examen_ajeno(): void
    {
        $ajena = Asignatura::create(['codigo' => 'D04-X', 'nombre' => 'Materia ajena D04']);
        $examenAjeno = Examen::create([
            'asignatura_id' => $ajena->id_asignatura, 'carrera' => 'Carrera D04', 'fecha' => now()->addDays(2)->toDateString(),
            'hora_inicio' => '10:00', 'duracion_min' => 60, 'ambiente' => 'Aula D04', 'capacidad' => 50, 'estado' => 'programado',
        ]);

        $this->actingAs($this->docente)->post("/examenes/{$examenAjeno->id}/habilitados-enviar-qr")->assertForbidden();
    }

    // ---------------- Fecha máxima de programación (punto 15) ----------------

    public function test_no_se_programa_un_examen_a_mas_de_un_anio(): void
    {
        $this->estudiante('770000005');
        $datos = [
            'asignatura_id' => $this->asig->id_asignatura, 'carrera' => 'Carrera D04', 'hora_inicio' => '09:00',
            'duracion_min' => 60, 'ambiente' => 'Aula D04', 'estado' => 'programado',
        ];

        $this->actingAs($this->docente)->post('/examenes', $datos + ['fecha' => '2050-05-20'])->assertSessionHasErrors('fecha');
        $this->actingAs($this->docente)->post('/examenes', $datos + ['fecha' => now()->addDays(10)->toDateString()])->assertSessionHasNoErrors();
    }

    // ---------------- Estados (TC-107) ----------------

    public function test_un_examen_vencido_pasa_solo_a_finalizado(): void
    {
        $viejo = $this->examen('programado', now()->subDays(2)->toDateString());
        $futuro = $this->examen('programado', now()->addDays(2)->toDateString(), '11:00');

        Examen::actualizarVencidos();

        $this->assertSame('finalizado', $viejo->fresh()->estado);
        $this->assertSame('programado', $futuro->fresh()->estado);
    }

    // ---------------- Login y sesiones (TC-003 / TC-012 / TC-023) ----------------

    public function test_el_login_no_revela_si_el_correo_existe_o_esta_inactivo(): void
    {
        $this->usuario('docente', 'inact', 'inactivo');

        $noExiste = $this->from('/login')->post('/login', ['email' => 'nadie.d04@test.local', 'password' => 'x'])->assertSessionHasErrors('email');
        $mensajeA = session('errors')->first('email');

        $inactivo = $this->from('/login')->post('/login', ['email' => 'inact.d04@test.local', 'password' => 'clave-segura-1'])->assertSessionHasErrors('email');
        $mensajeB = session('errors')->first('email');

        $this->assertStringContainsString('Correo o contraseña incorrectos', $mensajeA);
        $this->assertStringContainsString('Correo o contraseña incorrectos', $mensajeB);
    }

    public function test_a_un_usuario_desactivado_se_le_cierra_la_sesion(): void
    {
        $this->actingAs($this->docente)->get('/examenes')->assertOk();

        $this->docente->update(['estado' => 'inactivo']);

        $this->actingAs($this->docente->fresh())->get('/examenes')->assertRedirect('/login');
    }

    public function test_al_cambiar_la_contrasena_se_cierra_la_sesion_abierta_de_esa_cuenta(): void
    {
        $this->actingAs($this->docente)->get('/examenes')->assertOk();

        // Otra persona (administrador) le cambia la contraseña a la cuenta mientras la sesión sigue abierta.
        $this->docente->update(['password' => bcrypt('otra-clave-nueva-2')]);

        $this->actingAs($this->docente->fresh())->get('/examenes')->assertRedirect('/login');
    }

    // ---------------- Docentes (TC-050 / TC-051 / TC-058) ----------------

    public function test_el_ci_de_un_docente_solo_es_duplicado_si_coincide_tambien_el_complemento(): void
    {
        $base = ['nombre' => 'Ana', 'apellido' => 'Pérez', 'grado' => 'Ingeniero(a)', 'ci' => '6600001'];

        $this->actingAs($this->admin)->post('/docentes', $base + ['ci_complemento' => '1A'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/docentes', $base + ['ci_complemento' => '2B'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/docentes', $base + ['ci_complemento' => '1A'])->assertSessionHasErrors('ci');

        $this->assertSame(2, Docente::where('ci', '6600001')->count());
    }

    public function test_al_crear_un_docente_con_correo_se_crea_y_vincula_su_cuenta(): void
    {
        $this->actingAs($this->admin)->post('/docentes', [
            'nombre' => 'Luis', 'apellido' => 'Rojas', 'grado' => 'Doctor(a)', 'ci' => '6600002', 'correo' => 'luis.rojas.d04@example.com',
        ])->assertSessionHasNoErrors();

        $usuario = User::where('email', 'luis.rojas.d04@example.com')->first();
        $this->assertNotNull($usuario);
        $this->assertSame('docente', $usuario->rol);
        $this->assertSame($usuario->id, Docente::where('ci', '6600002')->value('user_id'));
    }

    // ---------------- Reportes (TC-193) ----------------

    public function test_los_reportes_no_aceptan_fechas_futuras(): void
    {
        $this->actingAs($this->admin)->get('/reportes/cantidades?desde=2099-01-01')->assertSessionHasErrors('desde');
    }

    // ---------------- Correo de estudiantes ----------------

    public function test_el_correo_del_estudiante_es_codigo_arroba_est_umss_edu(): void
    {
        $this->assertSame('201801594@est.umss.edu', Estudiante::correoPara('201801594'));
    }
}
