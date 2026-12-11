<?php

namespace App\Services;

use App\Models\Examen;
use App\Models\Incidencia;
use App\Models\IntentoIngreso;
use App\Models\TransparenciaIngreso;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reporte «Intentos de ingreso»: TODO lo que no fue un ingreso normal en la puerta del examen, con la forma en que
 * se intentó (QR o sistema) y de qué se trató (rechazo, foto que no coincide, suplantación…).
 * Aparece igual aunque el estudiante no esté habilitado, no tenga foto o ni siquiera esté registrado.
 */
class IntentosDeIngresoService
{
    public const MOTIVOS = [
        'EXAMEN_NO_CORRESPONDE' => 'Intentó entrar a un examen que no le corresponde',
        'INGRESO_DUPLICADO' => 'Intentó ingresar otra vez (ya estaba registrado)',
        'SIN_FOTO_VALIDA' => 'No tiene una foto válida',
        'ESTUDIANTE_EXPULSADO' => 'Estudiante expulsado del examen',
        'AMBIENTE_INCORRECTO' => 'Intentó entrar a un aula que no es la suya',
    ];

    private const INCIDENCIAS_DE_INGRESO = [
        'FOTO_NO_COINCIDE' => 'Foto no coincide',
        'SUPLANTACION_SOSPECHADA' => 'Sospecha de suplantación',
        'SUPLANTACION_CONFIRMADA' => 'Suplantación confirmada',
    ];

    /**
     * @return Collection<int, array<string, mixed>>  del más reciente al más antiguo
     */
    public function para(Examen $examen, ?string $via = null, ?string $tipo = null): Collection
    {
        $zona = TransparenciaIngreso::zonaHoraria();

        $intentos = DB::table('intento_ingreso as i')
            ->leftJoin('estudiante as e', 'e.id_estudiante', '=', 'i.estudiante_id')
            ->leftJoin('ambientes as a', 'a.id', '=', 'i.ambiente_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.controlador_id')
            ->where('i.examen_id', $examen->id)
            ->get(['i.id', 'i.tipo', 'i.dato_verificado', 'i.motivo', 'i.fecha_hora', 'i.evidencia_path',
                'e.id_estudiante', 'e.codigo_universitario', 'e.documento_identidad', 'e.ci_complemento', 'e.nombres', 'e.apellidos',
                'a.nombre as ambiente', 'u.name as controlador'])
            ->map(function ($f) use ($zona) {
                [$via, $detalleVia] = $this->via((string) $f->tipo);

                return [
                    'origen' => 'intento',
                    'id' => (int) $f->id,
                    'fecha' => \Carbon\Carbon::parse($f->fecha_hora, config('app.timezone'))->setTimezone($zona),
                    'estudiante_id' => $f->id_estudiante ? (int) $f->id_estudiante : null,
                    'nombre' => $f->id_estudiante ? trim($f->apellidos.', '.$f->nombres) : 'No identificado',
                    'codigo' => $f->codigo_universitario ?: ($f->dato_verificado ?: '—'),
                    'ci' => $f->documento_identidad ? $f->documento_identidad.($f->ci_complemento ? '-'.$f->ci_complemento : '') : '—',
                    'via' => $via,
                    'via_detalle' => $detalleVia,
                    'tipo' => 'Ingreso rechazado',
                    'tipo_clave' => 'RECHAZADO',
                    'detalle' => self::MOTIVOS[$f->motivo] ?? ($f->motivo ?: '—'),
                    'ambiente' => $f->ambiente ?: '—',
                    'controlador' => $f->controlador ?: '—',
                    'tiene_foto' => (bool) $f->evidencia_path,
                    'foto_url' => $f->evidencia_path ? route('intentos.evidencia', $f->id) : null,
                    'foto_suplantador_url' => null,
                    'agregar_foto_url' => route('intentos.evidencia.store', $f->id),
                ];
            });

        $incidencias = Incidencia::with(['estudiante', 'controlador'])
            ->where('examen_id', $examen->id)
            ->whereIn('tipo', array_keys(self::INCIDENCIAS_DE_INGRESO))
            ->get()
            ->map(function (Incidencia $i) use ($zona) {
                $detalle = trim((string) $i->detalle);
                if ($i->suplantador_nombre) {
                    $detalle .= ($detalle ? ' · ' : '').'Suplantador: '.$i->suplantador_nombre.($i->suplantador_ci ? ' (CI '.$i->suplantador_ci.')' : '');
                }
                [$via, $detalleVia] = $this->viaDeIncidencia((string) $i->metodo);
                $e = $i->estudiante;

                return [
                    'origen' => 'incidencia',
                    'id' => (int) $i->id,
                    'fecha' => $i->fecha_hora->copy()->setTimezone($zona),
                    'estudiante_id' => $e?->id_estudiante,
                    'nombre' => $e ? trim($e->apellidos.', '.$e->nombres) : 'No identificado',
                    'codigo' => $e?->codigo_universitario ?: '—',
                    'ci' => $e?->carnet_completo ?: '—',
                    'via' => $via,
                    'via_detalle' => $detalleVia,
                    'tipo' => self::INCIDENCIAS_DE_INGRESO[$i->tipo] ?? $i->tipo,
                    'tipo_clave' => str_starts_with($i->tipo, 'SUPLANTACION') ? 'SUPLANTACION' : 'FOTO_NO_COINCIDE',
                    'detalle' => $detalle ?: '—',
                    'ambiente' => '—',
                    'controlador' => $i->controlador->name ?? '—',
                    'tiene_foto' => (bool) $i->evidencia_path,
                    'foto_url' => $i->evidencia_url,
                    'foto_suplantador_url' => $i->suplantador_foto_url,
                    'agregar_foto_url' => route('incidencias.evidencia.store', $i->id),
                ];
            });

        return $intentos->concat($incidencias)
            ->when($via, fn ($c) => $c->where('via', $via))
            ->when($tipo, fn ($c) => $c->where('tipo_clave', $tipo))
            ->sortByDesc(fn ($f) => $f['fecha']->getTimestamp())
            ->values();
    }

    /** @return array{0:string,1:string} [vía (QR o Sistema), detalle] */
    private function via(string $tipo): array
    {
        return match (strtoupper($tipo)) {
            'CODIGO_QR', 'QR' => ['QR', 'Código QR'],
            'DOCUMENTO_IDENTIDAD', 'CI' => ['Sistema', 'Cédula de identidad'],
            'CODIGO_UNIVERSITARIO', 'CODIGO', 'CODIGO_UNIV' => ['Sistema', 'Código universitario'],
            default => ['Sistema', $tipo ?: '—'],
        };
    }

    private function viaDeIncidencia(string $metodo): array
    {
        return match (strtoupper($metodo)) {
            'CODIGO_QR', 'QR' => ['QR', 'Código QR'],
            'DOCUMENTO_IDENTIDAD', 'CI' => ['Sistema', 'Cédula de identidad'],
            'CODIGO_UNIVERSITARIO', 'CODIGO', 'CODIGO_UNIV' => ['Sistema', 'Código universitario'],
            default => ['—', '—'],
        };
    }
}
