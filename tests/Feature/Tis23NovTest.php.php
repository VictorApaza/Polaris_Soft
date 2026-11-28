<?php

namespace Tests\Feature;

use App\Models\Ambiente;
use App\Models\Asignatura;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\User;
use App\Services\ConflictoHorarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Correcciones del Sprint 5 y de la reunión TIS del 23/11:
 * hora pasada en exámenes, grupos duplicados, exámenes a la misma hora, auxiliares de control, datos del estudiante.
 *
 * Usa DatabaseTransactions (no deja datos). Requiere haber corrido: php artisan migrate
 */
class Tis23NovTest extends TestCase
{
    use DatabaseTransactions;

    private User $docente;
    private Materia $materia;
    private Asignatura $asig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->docente = $this->usuario('docente', 'doc');
        $this->materia = Materia::create(['nombre' => 'Materia T23', 'sigla' => 'T23-A']);
        $this->asig = Asignatura::create(['codigo' => 'T23-A', 'nombre' => 'Materia T23 A']);
        $perfil = Docente::create(['nombre' => 'Doc', 'apellido' => 'T23', 'ci' => '8800001', 'user_id' => $this->docente->id]);
        Grupo::create(['nombre' => 'G1', 'materia_id' => $this->materia->id, 'docente_id' => $perfil->id]);
        Ambiente::create(['nombre' => 'Aula T23', 'capacidad' => 50]);
    }

    private function usuario(string $rol, string $clave, string $estado = 'activo'): User
    {
        return User::create([
            'name' => 'Usuario '.$clave, 'nombre' => 'Usuario', 'apellido' => $clave,
            'email' => "{$clave}.t23@test.local", 'password' => bcrypt('x'), 'rol' => $rol, 'estado' => $estado,
        ]);
    }

    private function estudiante(string $codigo, Asignatura ...$asignaturas): Estudiante
    {
        $e = Estudiante::create([
            'codigo_universitario' => $codigo, 'documento_identidad' => '88'.substr($codigo, -5), 'nombres' => 'Nom'.substr($codigo, -1),
            'apellidos' => 'Ape'.substr($codigo, -1), 'carrera' => 'Carrera T23', 'estado' => 'ACTIVO',
        ]);
        foreach ($asignaturas as $a) {
            \DB::table('estudiante_asignatura')->insert([
                'id_estudiante' => $e->id_estudiante, 'id_asignatura' => $a->id_asignatura, 'gestion' => '2026-II', 'estado' => 'ACTIVO',
            ]);
        }

        return $e;
    }

    private function examen(Asignatura $asig, string $fecha, string $hora, int $min = 120): Examen
    {
        return Examen::create([
            'asignatura_id' => $asig->id_asignatura, 'carrera' => 'Carrera T23',
            'fecha' => $fecha, 'hora_inicio' => $hora, 'duracion_min' => $min,
            'ambiente' => 'Aula T23', 'capacidad' => 50, 'estado' => 'programado',
        ]);
    }

    // ---------------- Bug 1-1 Exámenes ----------------

    public function test_no_se_programa_un_examen_en_una_hora_que_ya_paso(): void
    {
        $this->estudiante('880000001', $this->asig);
        $datos = [
            'asignatura_id' => $this->asig->id_asignatura, 'carrera' => 'Carrera T23', 'fecha' => now()->toDateString(),
            'hora_inicio' => '00:00', 'duracion_min' => 60, 'ambiente' => 'Aula T23', 'estado' => 'programado',
        ];

        $this->actingAs($this->docente)->post('/examenes', $datos)->assertSessionHasErrors('hora_inicio');
        $this->assertSame(0, Examen::where('asignatura_id', $this->asig->id_asignatura)->count());

        // Mañana a la misma hora sí se puede.
        $datos['fecha'] = now()->addDay()->toDateString();
        $this->actingAs($this->docente)->post('/examenes', $datos)->assertSessionHasNoErrors();
        $this->assertSame(1, Examen::where('asignatura_id', $this->asig->id_asignatura)->count());
    }

    // ---------------- Bug 1-1 Materias ----------------

    public function test_no_se_repite_un_grupo_en_la_misma_materia(): void
    {
        $admin = $this->usuario('administrador', 'adm');

        $this->actingAs($admin)->post('/grupos', ['nombre' => '  g1 ', 'materia_id' => $this->materia->id])
            ->assertSessionHasErrors('nombre');
        $this->assertSame(1, Grupo::where('materia_id', $this->materia->id)->count());

        // Un nombre nuevo sí; el mismo nombre en OTRA materia también.
        $this->actingAs($admin)->post('/grupos', ['nombre' => 'G2', 'materia_id' => $this->materia->id])->assertSessionHasNoErrors();
        $otra = Materia::create(['nombre' => 'Otra T23', 'sigla' => 'T23-B']);
        $this->actingAs($admin)->post('/grupos', ['nombre' => 'G1', 'materia_id' => $otra->id])->assertSessionHasNoErrors();
        $this->assertSame(2, Grupo::where('materia_id', $this->materia->id)->count());
    }

    // ---------------- Exámenes a la misma hora ----------------

    public function test_detecta_estudiantes_con_dos_examenes_a_la_misma_hora(): void
    {
        $otraAsig = Asignatura::create(['codigo' => 'T23-C', 'nombre' => 'Materia T23 C']);
        $fecha = now()->addDays(3)->toDateString();

        $a = $this->examen($this->asig, $fecha, '08:00', 120);       // 08:00 - 10:00
        $b = $this->examen($otraAsig, $fecha, '09:00', 60);          // 09:00 - 10:00  (se cruza)
        $c = $this->examen($otraAsig, $fecha, '10:00', 60);          // 10:00 - 11:00  (empieza cuando termina A: NO se cruza)

        $en_ambos = $this->estudiante('880000011', $this->asig, $otraAsig);
        $this->estudiante('880000012', $this->asig);                  // solo A

        $servicio = app(ConflictoHorarioService::class);

        $this->assertTrue(ConflictoHorarioService::seSolapan($a, $b));
        $this->assertFalse(ConflictoHorarioService::seSolapan($a, $c));

        $conflictos = $servicio->estudiantesEnConflicto($a);
        $this->assertSame([$en_ambos->id_estudiante], array_keys($conflictos));
        $this->assertStringContainsString('1 estudiante', (string) $servicio->avisoParaDocente($a));

        $pares = $servicio->paresQueSeCruzan(collect([$a, $b, $c]));
        $this->assertCount(1, $pares);
    }

    public function test_el_docente_ve_el_aviso_y_el_estudiante_tambien_en_su_portal(): void
    {
        $otraAsig = Asignatura::create(['codigo' => 'T23-D', 'nombre' => 'Materia T23 D']);
        $fecha = now()->addDay()->toDateString();   // dentro de las 72 h en que el portal del estudiante muestra el examen
        $this->examen($this->asig, $fecha, '08:00');
        $this->examen($otraAsig, $fecha, '09:00');
        $est = $this->estudiante('880000021', $this->asig, $otraAsig);

        $this->actingAs($this->docente)->get('/examenes')->assertOk()->assertSee('tienen otro examen a esta misma hora');

        $this->withSession(['estudiante_id' => $est->id_estudiante])->get(route('estudiante.panel'))
            ->assertOk()->assertSee('Tienes dos exámenes a la misma hora');
    }

    // ---------------- Auxiliares de control ----------------

    public function test_el_docente_solo_asigna_personal_de_control_activo_como_auxiliar(): void
    {
        $this->estudiante('880000031', $this->asig);
        $examen = $this->examen($this->asig, now()->addDays(2)->toDateString(), '08:00');
        $control = $this->usuario('control', 'ctl');
        $inactivo = $this->usuario('control', 'ctl2', 'inactivo');
        $otroDocente = $this->usuario('docente', 'doc2');

        $this->actingAs($this->docente)->get(route('examenes.auxiliares', $examen))->assertOk();

        // Solo control activo.
        $this->actingAs($this->docente)->post(route('examenes.auxiliares.store', $examen), ['user_id' => $otroDocente->id])->assertSessionHasErrors('user_id');
        $this->actingAs($this->docente)->post(route('examenes.auxiliares.store', $examen), ['user_id' => $inactivo->id])->assertSessionHasErrors('user_id');
        $this->assertSame(0, $examen->auxiliares()->count());

        $this->actingAs($this->docente)->post(route('examenes.auxiliares.store', $examen), ['user_id' => $control->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $examen->auxiliares()->count());

        // El control asignado lo ve en su inicio.
        $this->actingAs($control)->get('/control/dashboard')->assertOk()->assertSee('Exámenes donde eres auxiliar');

        // Un docente ajeno no puede tocar ese examen.
        $this->actingAs($otroDocente)->post(route('examenes.auxiliares.store', $examen), ['user_id' => $control->id])->assertForbidden();

        $this->actingAs($this->docente)->delete(route('examenes.auxiliares.destroy', [$examen, $control]))->assertRedirect();
        $this->assertSame(0, $examen->auxiliares()->count());
    }

    // ---------------- Estudiante llena sus datos ----------------

    public function test_el_estudiante_confirma_sus_datos_una_sola_vez(): void
    {
        $est = $this->estudiante('880000041', $this->asig);
        $otro = $this->estudiante('880000042', $this->asig);

        // Carnets al azar para no chocar con estudiantes reales que ya existan en la base de datos.
        $ci = (string) random_int(7000000, 7499999);
        $ciNuevo = (string) random_int(7500000, 7999999);

        // Carnet de otra persona: rechazado.
        $this->withSession(['estudiante_id' => $est->id_estudiante])
            ->post('/estudiante/datos', ['documento_identidad' => $otro->documento_identidad, 'confirmo' => '1'])
            ->assertSessionHasErrors('documento_identidad');

        // Sin marcar la casilla: rechazado.
        $this->withSession(['estudiante_id' => $est->id_estudiante])
            ->post('/estudiante/datos', ['documento_identidad' => $ci])
            ->assertSessionHasErrors('confirmo');

        $this->withSession(['estudiante_id' => $est->id_estudiante])
            ->post('/estudiante/datos', ['documento_identidad' => $ci, 'ci_complemento' => '1a', 'confirmo' => '1'])
            ->assertSessionHasNoErrors();

        $est->refresh();
        $this->assertSame($ci, $est->documento_identidad);
        $this->assertSame('1A', $est->ci_complemento);
        $this->assertNotNull($est->datos_confirmados_at);

        // Ya confirmado: no se puede cambiar otra vez.
        $this->withSession(['estudiante_id' => $est->id_estudiante])
            ->post('/estudiante/datos', ['documento_identidad' => $ciNuevo, 'confirmo' => '1'])
            ->assertSessionHas('error');
        $this->assertSame($ci, $est->fresh()->documento_identidad);
    }
}
