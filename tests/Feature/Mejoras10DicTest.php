<?php

namespace Tests\Feature;

use App\Mail\CambioAmbienteMail;
use App\Models\Ambiente;
use App\Models\Asignatura;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\ExamenAulaEstudiante;
use App\Models\ExamenCambioAmbiente;
use App\Models\Grupo;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\IntentoIngreso;
use App\Models\Materia;
use App\Models\User;
use App\Services\AulaExamenService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Mejoras del 10/12 para el docente: filtros de docentes, lista de lo importado, división en aulas, cambio de aula con aviso,
 * habilitar durante el examen con motivo, reporte de intentos de ingreso, PDF y lista en vivo.
 */
class Mejoras10DicTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $docente;
    private User $control;
    private Examen $examen;
    private Asignatura $asig;
    private Ambiente $aulaA;
    private Ambiente $aulaB;
    private array $est = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->usuario('administrador', 'adm');
        $this->control = $this->usuario('control', 'ctl');
        $this->docente = $this->usuario('docente', 'doc');

        $materia = Materia::create(['nombre' => 'Cálculo M10', 'sigla' => 'M10-A', 'facultad' => 'Facultad M10', 'carrera' => 'Carrera M10']);
        $perfil = Docente::create(['nombre' => 'Usuario', 'apellido' => 'doc', 'ci' => '9100099', 'user_id' => $this->docente->id]);
        Grupo::create(['nombre' => 'G1', 'materia_id' => $materia->id, 'docente_id' => $perfil->id]);

        $this->aulaA = Ambiente::create(['nombre' => 'Aula M10-A', 'ubicacion' => 'Bloque Uno', 'capacidad' => 2]);
        $this->aulaB = Ambiente::create(['nombre' => 'Aula M10-B', 'ubicacion' => 'Bloque Dos', 'capacidad' => 5]);

        $this->asig = Asignatura::create(['codigo' => 'M10-A', 'nombre' => 'Cálculo M10']);
        // Empezó hace un rato y dura casi todo el día: es un examen "en curso".
        $this->examen = Examen::create([
            'asignatura_id' => $this->asig->id_asignatura, 'carrera' => 'Carrera M10',
            'fecha' => now()->toDateString(), 'hora_inicio' => '00:00', 'duracion_min' => 1430,
            'ambiente' => 'Aula M10-Principal', 'capacidad' => 50, 'estado' => 'abierto',
        ]);

        foreach (['Zeta', 'Alfa', 'Mora'] as $i => $apellido) {
            $e = Estudiante::create([
                'codigo_universitario' => '91000000'.$i, 'documento_identidad' => '9100'.$i.'00', 'nombres' => 'Nom'.$i,
                'apellidos' => $apellido, 'carrera' => 'Carrera M10', 'estado' => 'ACTIVO',
                'correo_institucional' => "m10.{$i}@est.test",
            ]);
            \DB::table('estudiante_asignatura')->insert([
                'id_estudiante' => $e->id_estudiante, 'id_asignatura' => $this->asig->id_asignatura, 'gestion' => '2026-II', 'estado' => 'ACTIVO',
            ]);
            \DB::table('asignaciones')->insert([
                'estudiante_id' => $e->id_estudiante, 'materia_id' => $materia->id, 'grupo_id' => Grupo::where('nombre', 'G1')->where('materia_id', $materia->id)->value('id'),
                'docente_id' => $perfil->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->est[$apellido] = $e;
        }
    }

    private function usuario(string $rol, string $clave): User
    {
        return User::create([
            'name' => 'Usuario '.$clave, 'nombre' => 'Usuario', 'apellido' => $clave,
            'email' => "{$clave}.m10@test.local", 'password' => bcrypt('x'), 'rol' => $rol, 'estado' => 'activo',
        ]);
    }

    private function habilitarTodos(): void
    {
        Habilitacion::habilitar($this->examen, collect($this->est)->pluck('id_estudiante')->all());
    }

    /* ---------------- 1. Docentes: facultad y carrera ---------------- */

    public function test_la_lista_de_docentes_muestra_facultad_y_carrera_en_las_que_da_clases(): void
    {
        $this->actingAs($this->admin)->get(route('docentes.index'))
            ->assertOk()->assertSee('Facultad M10')->assertSee('Carrera M10')
            ->assertSee('filtro-facultad', false)->assertSee('filtro-carrera', false);
    }

    /* ---------------- 2, 5, 10. Mis estudiantes: lista, buscador, orden por apellido ---------------- */

    public function test_mis_estudiantes_ordena_por_apellido_y_busca(): void
    {
        $r = $this->actingAs($this->docente)->get(route('docente.estudiantes'))->assertOk();
        $r->assertSeeInOrder(['Alfa', 'Mora', 'Zeta']);

        $this->actingAs($this->docente)->get(route('docente.estudiantes', ['orden' => 'desc']))
            ->assertSeeInOrder(['Zeta', 'Mora', 'Alfa']);

        $this->actingAs($this->docente)->get(route('docente.estudiantes', ['buscar' => 'Mora']))
            ->assertSee('Mora')->assertDontSee('Zeta');
        $this->actingAs($this->docente)->get(route('docente.estudiantes', ['buscar' => '910000001']))
            ->assertSee('Alfa')->assertDontSee('Mora');
        $this->actingAs($this->docente)->get(route('docente.estudiantes', ['letra' => 'Z']))
            ->assertSee('Zeta')->assertDontSee('Alfa');
    }

    public function test_lo_que_se_acaba_de_importar_aparece_en_pantalla_en_el_momento(): void
    {
        $lista = [['estado' => 'nuevo', 'codigo' => '999000111', 'ci' => '7000111', 'nombres' => 'Rita', 'apellidos' => 'Importada']];

        $this->actingAs($this->docente)->withSession(['importados' => $lista, 'status' => 'Importación lista.'])
            ->get(route('docente.estudiantes'))
            ->assertOk()->assertSee('Importación lista: 1 estudiante(s)')->assertSee('Importada, Rita');
    }

    public function test_al_importar_el_docente_ve_la_lista_importada_y_los_estudiantes_aparecen_para_habilitar(): void
    {
        $grupo = Grupo::where('nombre', 'G1')->first();
        $csv = "codigo_universitario,ci,ci_complemento,nombres,apellidos\n"
            ."202600777,7000777,,Rita Maria,Nueva Uno\n"
            .$this->est['Alfa']->codigo_universitario.",9100100,,Nombre,Alfa\n";   // este ya cursa la materia

        $r = $this->actingAs($this->docente)->post(route('estudiantes.importar'), [
            'materia_id' => $grupo->materia_id, 'grupo_id' => $grupo->id,
            'archivo' => UploadedFile::fake()->createWithContent('lista.csv', $csv),
        ]);

        $r->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStringContainsString('/docente/estudiantes', $r->headers->get('Location'));

        $pagina = $this->actingAs($this->docente)->get($r->headers->get('Location'));
        $pagina
            ->assertOk()->assertSee('Importación lista')->assertSee('Uno, Rita Maria')->assertSee('Nuevo')->assertSee('Ya cursaba la materia');

        // El nuevo estudiante ya aparece en la lista de habilitación del examen de esa materia.
        $this->actingAs($this->docente)->get(route('habilitaciones.index', $this->examen))->assertOk()->assertSee('202600777');
    }

    /* ---------------- 3. Dividir en aulas ---------------- */

    public function test_el_docente_divide_el_examen_en_aulas_segun_capacidad(): void
    {
        Mail::fake();
        $this->habilitarTodos();

        $this->actingAs($this->docente)->post(route('examenes.aulas.dividir', $this->examen), [
            'ambientes' => [$this->aulaA->id, $this->aulaB->id], 'modo' => 'capacidad', 'notificar' => 1,
        ])->assertRedirect(route('examenes.aulas', $this->examen));

        // Capacidad A = 2: los dos primeros por apellido (Alfa, Mora) van al aula A y Zeta al aula B.
        $this->assertSame($this->aulaA->id, (int) ExamenAulaEstudiante::where('estudiante_id', $this->est['Alfa']->id_estudiante)->value('ambiente_id'));
        $this->assertSame($this->aulaA->id, (int) ExamenAulaEstudiante::where('estudiante_id', $this->est['Mora']->id_estudiante)->value('ambiente_id'));
        $this->assertSame($this->aulaB->id, (int) ExamenAulaEstudiante::where('estudiante_id', $this->est['Zeta']->id_estudiante)->value('ambiente_id'));
        Mail::assertSent(CambioAmbienteMail::class, 3);

        $this->actingAs($this->docente)->get(route('examenes.aulas', $this->examen))->assertOk()->assertSee('Reparto actual');
    }

    public function test_no_se_divide_si_las_aulas_no_alcanzan(): void
    {
        $this->habilitarTodos();

        $this->actingAs($this->docente)->post(route('examenes.aulas.dividir', $this->examen), [
            'ambientes' => [$this->aulaA->id], 'modo' => 'capacidad',
        ])->assertSessionHasErrors('ambientes');

        $this->assertSame(0, ExamenAulaEstudiante::where('examen_id', $this->examen->id)->count());
    }

    public function test_el_reparto_equitativo_y_mover_a_un_estudiante(): void
    {
        Mail::fake();
        $this->habilitarTodos();
        $svc = app(AulaExamenService::class);

        $plan = $svc->plan($this->examen, [$this->aulaB->id, $this->aulaA->id], 'equitativo');
        $this->assertSame([2, 1], array_values(array_map('count', $plan)));   // 3 estudiantes en 2 aulas: 2 + 1

        $svc->aplicar($this->examen, $plan);
        $this->actingAs($this->docente)->post(route('examenes.aulas.mover', $this->examen), [
            'estudiante_id' => $this->est['Zeta']->id_estudiante, 'ambiente_id' => $this->aulaB->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->aulaB->id, ExamenAulaEstudiante::ambienteDe($this->examen->id, $this->est['Zeta']->id_estudiante)->id);
        $this->assertSame('Aula M10-B', $svc->nombreDeAula($this->examen, $this->est['Zeta']));
    }

    public function test_un_estudiante_dividido_se_verifica_en_su_aula(): void
    {
        $this->habilitarTodos();
        app(AulaExamenService::class)->aplicar($this->examen, [$this->aulaA->id => [$this->est['Alfa']->id_estudiante]]);
        $this->est['Alfa']->forceFill(['foto_path' => 'fotos_estudiantes/x.jpg', 'foto_estado' => 'APROBADA'])->save();

        // En el aula del examen (principal) NO debe poder entrar: su aula es la A.
        $this->actingAs($this->control)->postJson('/verificacion/verificar', [
            'id_examen' => $this->examen->id, 'metodo_verificacion' => 'CODIGO_UNIV', 'codigo_universitario' => $this->est['Alfa']->codigo_universitario,
            'ambiente_control_id' => $this->aulaB->id,
        ])->assertOk()->assertJsonPath('ambiente_coincide', false)->assertJsonPath('ambiente_asignado.nombre', 'Aula M10-A');

        $this->actingAs($this->control)->postJson('/verificacion/verificar', [
            'id_examen' => $this->examen->id, 'metodo_verificacion' => 'CODIGO_UNIV', 'codigo_universitario' => $this->est['Alfa']->codigo_universitario,
            'ambiente_control_id' => $this->aulaA->id,
        ])->assertOk()->assertJsonPath('ambiente_coincide', true);
    }

    /* ---------------- 11. Cambiar de aula con aviso ---------------- */

    public function test_cambiar_el_aula_avisa_a_los_estudiantes_y_queda_en_el_historial(): void
    {
        Mail::fake();
        $this->habilitarTodos();

        $this->actingAs($this->docente)->post(route('examenes.cambiar-ambiente', $this->examen), [
            'ambiente' => 'Aula M10-B', 'motivo' => 'Se fue la luz',
        ])->assertRedirect(route('examenes.index'))->assertSessionHas('status');

        $this->assertSame('Aula M10-B', $this->examen->fresh()->ambiente);
        $this->assertSame(5, (int) $this->examen->fresh()->capacidad);
        Mail::assertSent(CambioAmbienteMail::class, 3);
        $this->assertSame(3, (int) ExamenCambioAmbiente::where('examen_id', $this->examen->id)->value('avisados'));
    }

    public function test_el_aula_ocupada_no_se_puede_elegir(): void
    {
        Examen::create([
            'asignatura_id' => Asignatura::create(['codigo' => 'M10-Z', 'nombre' => 'Otra'])->id_asignatura, 'carrera' => 'Otra',
            'fecha' => now()->toDateString(), 'hora_inicio' => '00:00', 'duracion_min' => 1430,
            'ambiente' => 'Aula M10-B', 'capacidad' => 5, 'estado' => 'abierto',
        ]);

        $this->actingAs($this->docente)->post(route('examenes.cambiar-ambiente', $this->examen), ['ambiente' => 'Aula M10-B'])
            ->assertSessionHasErrors('ambiente');
        $this->assertSame('Aula M10-Principal', $this->examen->fresh()->ambiente);
    }

    public function test_el_estudiante_ve_su_aula_y_el_aviso_del_cambio_en_su_portal(): void
    {
        Mail::fake();
        $this->habilitarTodos();
        // El portal se abre 72 h antes del examen: este examen es de hoy, así que está abierto.
        app(AulaExamenService::class)->aplicar($this->examen, [$this->aulaB->id => [$this->est['Alfa']->id_estudiante]]);

        $this->withSession(['estudiante_id' => $this->est['Alfa']->id_estudiante])->get(route('estudiante.panel'))
            ->assertOk()->assertSee('Aula M10-B');

        // Los que no fueron divididos van al aula del examen y ven el aviso cuando el docente la cambia.
        $this->actingAs($this->docente)->delete(route('examenes.aulas.deshacer', $this->examen))->assertSessionHasNoErrors();
        $this->actingAs($this->docente)->post(route('examenes.cambiar-ambiente', $this->examen), ['ambiente' => 'Aula M10-A', 'motivo' => 'Aire acondicionado roto']);

        $this->withSession(['estudiante_id' => $this->est['Mora']->id_estudiante])->get(route('estudiante.panel'))
            ->assertOk()->assertSee('Cambió el aula de este examen')->assertSee('Aire acondicionado roto')->assertSee('Aula M10-A');
    }

    public function test_la_pantalla_general_de_reportes_tiene_los_botones_de_pdf(): void
    {
        foreach ([$this->docente, $this->admin] as $u) {
            $this->actingAs($u)->get(route('reportes.index'))->assertOk()->assertSee('formato=pdf', false);
        }
    }

    /* ---------------- 9. Habilitar durante el examen con motivo ---------------- */

    public function test_habilitar_con_el_examen_empezado_exige_motivo_y_queda_en_el_reporte(): void
    {
        $id = $this->est['Alfa']->id_estudiante;

        $this->actingAs($this->docente)->post(route('habilitaciones.masiva', $this->examen), ['estudiante_ids' => [$id]])
            ->assertSessionHasErrors('motivo_habilitacion');
        $this->assertNull(Habilitacion::where('examen_id', $this->examen->id)->where('estudiante_id', $id)->first());

        $this->actingAs($this->docente)->post(route('habilitaciones.masiva', $this->examen), [
            'estudiante_ids' => [$id], 'motivo_habilitacion' => 'Presentó su comprobante a tiempo',
        ])->assertSessionHasNoErrors();

        $h = Habilitacion::where('examen_id', $this->examen->id)->where('estudiante_id', $id)->first();
        $this->assertSame('habilitado', $h->estado);
        $this->assertTrue($h->durante_examen);
        $this->assertSame($this->docente->id, (int) $h->habilitado_por);

        $this->actingAs($this->docente)->get(route('reportes.show', $this->examen))
            ->assertOk()->assertSee('Habilitados durante el examen')->assertSee('Presentó su comprobante a tiempo');
    }

    /* ---------------- 7, 8. Intentos de ingreso ---------------- */

    public function test_el_reporte_de_intentos_incluye_qr_sistema_suplantacion_y_foto_no_coincide(): void
    {
        $desconocido = IntentoIngreso::create([
            'estudiante_id' => null, 'examen_id' => $this->examen->id, 'controlador_id' => $this->control->id,
            'tipo' => 'CODIGO_QR', 'dato_verificado' => 'QR-INVALIDO', 'resultado' => 'RECHAZADO', 'motivo' => 'QR no válido', 'fecha_hora' => now(),
        ]);
        IntentoIngreso::create([   // estudiante NO habilitado y sin foto
            'estudiante_id' => $this->est['Mora']->id_estudiante, 'examen_id' => $this->examen->id, 'controlador_id' => $this->control->id,
            'tipo' => 'DOCUMENTO_IDENTIDAD', 'dato_verificado' => '910100', 'resultado' => 'RECHAZADO', 'motivo' => 'ESTUDIANTE_NO_HABILITADO', 'fecha_hora' => now(),
        ]);
        Incidencia::create([
            'examen_id' => $this->examen->id, 'estudiante_id' => $this->est['Zeta']->id_estudiante, 'tipo' => 'FOTO_NO_COINCIDE',
            'metodo' => 'CODIGO_UNIVERSITARIO', 'detalle' => 'La foto no coincide con la persona.', 'controlador_id' => $this->control->id,
            'fecha_hora' => now(), 'estado' => 'ABIERTA',
        ]);
        Incidencia::create([
            'examen_id' => $this->examen->id, 'estudiante_id' => $this->est['Alfa']->id_estudiante, 'tipo' => 'SUPLANTACION_CONFIRMADA',
            'metodo' => 'CODIGO_QR', 'detalle' => 'Confirmada.', 'suplantador_nombre' => 'Juan Falso', 'suplantador_ci' => '123',
            'controlador_id' => $this->control->id, 'fecha_hora' => now(), 'estado' => 'ABIERTA',
        ]);

        $r = $this->actingAs($this->docente)->get(route('reportes.show', $this->examen))->assertOk();
        $r->assertSee('Intentos de ingreso')->assertSee('No identificado')->assertSee('Foto no coincide')
            ->assertSee('Suplantación confirmada')->assertSee('Juan Falso')->assertSee('Cédula de identidad');

        // También lo ve el administrador (reporte general del examen).
        $this->actingAs($this->admin)->get(route('reportes.show', $this->examen))->assertOk()->assertSee('Foto no coincide');
        $this->assertNotNull($desconocido);
    }

    public function test_se_puede_agregar_una_foto_al_intento_y_a_la_incidencia(): void
    {
        Storage::fake('local');
        $intento = IntentoIngreso::create([
            'estudiante_id' => null, 'examen_id' => $this->examen->id, 'controlador_id' => $this->control->id,
            'tipo' => 'CODIGO_UNIV', 'dato_verificado' => '000', 'resultado' => 'RECHAZADO', 'motivo' => 'No registrado', 'fecha_hora' => now(),
        ]);
        $incidencia = Incidencia::create([
            'examen_id' => $this->examen->id, 'estudiante_id' => $this->est['Zeta']->id_estudiante, 'tipo' => 'FOTO_NO_COINCIDE',
            'controlador_id' => $this->control->id, 'fecha_hora' => now(), 'estado' => 'ABIERTA',
        ]);

        $this->actingAs($this->docente)->post(route('intentos.evidencia.store', $intento), ['evidencia' => UploadedFile::fake()->image('a.jpg', 300, 300)])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->control)->post(route('incidencias.evidencia.store', $incidencia), ['evidencia' => UploadedFile::fake()->image('b.jpg', 300, 300)])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($intento->fresh()->evidencia_path);
        $this->assertNotNull($incidencia->fresh()->evidencia_path);
        Storage::disk('local')->assertExists($intento->fresh()->evidencia_path);
        $this->actingAs($this->docente)->get(route('intentos.evidencia', $intento))->assertOk();
    }

    /* ---------------- 12. PDF para administrador y docente ---------------- */

    public function test_los_reportes_se_exportan_en_pdf_para_admin_y_docente_y_no_para_otros(): void
    {
        $this->habilitarTodos();

        foreach ([$this->docente, $this->admin] as $u) {
            $this->actingAs($u)->get(route('reportes.show', [$this->examen, 'formato' => 'pdf']))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->actingAs($u)->get(route('reportes.index', ['formato' => 'pdf']))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }

        $this->actingAs($this->control)->get(route('reportes.show', [$this->examen, 'formato' => 'pdf']))->assertForbidden();
        auth()->logout();
        $this->get(route('reportes.show', [$this->examen, 'formato' => 'pdf']))->assertRedirect();
    }

    /* ---------------- 4, 6. Buscadores ---------------- */

    public function test_habilitados_tiene_buscador_orden_y_boton_de_aulas(): void
    {
        $this->habilitarTodos();

        $this->actingAs($this->docente)->get(route('habilitaciones.index', $this->examen))
            ->assertOk()->assertSee('buscar-estudiante', false)->assertSee('Apellido A → Z')->assertSee('Dividir en aulas')
            ->assertSeeInOrder(['Alfa', 'Mora', 'Zeta']);
        $this->actingAs($this->docente)->get(route('habilitaciones.index', [$this->examen, 'orden' => 'desc']))
            ->assertSeeInOrder(['Zeta', 'Mora', 'Alfa']);
        $this->actingAs($this->docente)->get(route('habilitaciones.index', [$this->examen, 'letra' => 'M']))
            ->assertSee('Mora')->assertDontSee('Zeta');
    }

    public function test_el_formulario_de_examenes_tiene_buscador_de_ambiente(): void
    {
        $this->actingAs($this->docente)->get(route('examenes.index'))
            ->assertOk()->assertSee('x-amb-buscar', false)->assertSee('modal-cambiar-aula', false);
    }

    /* ---------------- 13. Lista en vivo ---------------- */

    public function test_la_huella_cambia_cuando_alguien_modifica_los_datos_del_examen(): void
    {
        $antes = $this->actingAs($this->docente)->getJson(route('live.huella', ['scope' => 'examen', 'id' => $this->examen->id]))
            ->assertOk()->json('huella');

        Incidencia::create([
            'examen_id' => $this->examen->id, 'tipo' => 'OTRO', 'detalle' => 'Algo', 'controlador_id' => $this->control->id,
            'fecha_hora' => now(), 'estado' => 'ABIERTA',
        ]);

        $despues = $this->actingAs($this->docente)->getJson(route('live.huella', ['scope' => 'examen', 'id' => $this->examen->id]))->json('huella');
        $this->assertNotSame($antes, $despues);

        $this->actingAs($this->docente)->getJson(route('live.huella', ['scope' => 'estudiantes']))->assertOk()->assertJsonStructure(['huella']);
    }

    public function test_la_huella_de_un_examen_ajeno_esta_prohibida(): void
    {
        $otro = $this->usuario('docente', 'otro');
        $this->actingAs($otro)->getJson(route('live.huella', ['scope' => 'examen', 'id' => $this->examen->id]))->assertForbidden();
    }
}
