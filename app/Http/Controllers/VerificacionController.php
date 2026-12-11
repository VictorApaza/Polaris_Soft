<?php

namespace App\Http\Controllers;

use App\Models\Ambiente;
use App\Models\Estudiante;
use App\Models\Examen;
use App\Models\Expulsion;
use App\Models\Habilitacion;
use App\Models\Incidencia;
use App\Models\Ingreso;
use App\Models\IntentoIngreso;
use App\Models\NormaParticular;
use App\Models\TransparenciaIngreso;
use App\Models\Verificacion;
use App\Services\AulaExamenService;
use App\Services\ExamenNoCorrespondeService;
use App\Services\IngresoService;
use App\Services\QrEstudianteService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VerificacionController extends Controller
{
    /** RQ12: detecta y describe el ingreso a un examen que no le corresponde al estudiante. */
    public function __construct(private ExamenNoCorrespondeService $noCorresponde, private AulaExamenService $aulas)
    {
    }

    public function index(Request $request)
    {
        $examenes = Examen::with(['materia', 'asignatura'])
            ->deDocente($request->user())
            ->whereNotIn('estado', ['finalizado', 'cancelado'])   // un examen cancelado tampoco se lista
            ->orderBy('fecha')
            ->orderBy('hora_inicio')
            ->get()
            // No se listan los que ya terminaron ni los que todavía no abren el control de ingreso.
            ->reject(fn ($e) => $e->ya_paso || now()->lt($e->ingreso_abre_en))
            ->values();
        $ambientes = Ambiente::orderBy('nombre')->get();

        return view('verificacion.index', compact('examenes', 'ambientes'));
    }

    /** Atajos de las rutas del plan del sprint: POST /verificar/codigo, /verificar/ci y /verificar/qr. */
    public function verificarCodigo(Request $request, QrEstudianteService $qr): JsonResponse
    {
        $request->merge(['metodo_verificacion' => 'CODIGO_UNIV']);

        return $this->verificar($request, $qr);
    }

    public function verificarCi(Request $request, QrEstudianteService $qr): JsonResponse
    {
        $request->merge(['metodo_verificacion' => 'CI']);

        return $this->verificar($request, $qr);
    }

    public function verificarQr(Request $request, QrEstudianteService $qr): JsonResponse
    {
        $request->merge(['metodo_verificacion' => 'QR']);

        return $this->verificar($request, $qr);
    }

    /** Equivalencia entre el método de la pantalla y el tipo guardado en `verificacion` / `intento_ingreso`. */
    private const TIPO_BITACORA = [
        'CODIGO_UNIV' => 'CODIGO_UNIVERSITARIO',
        'CI' => 'DOCUMENTO_IDENTIDAD',
        'QR' => 'CODIGO_QR',
    ];

    public function verificar(Request $request, QrEstudianteService $qr): JsonResponse
    {
        $metodo = strtoupper(trim((string) ($request->input('metodo_verificacion') ?: 'CODIGO_UNIV')));

        $reglas = [
            'id_examen' => ['required', 'integer', 'exists:examenes,id'],
            'metodo_verificacion' => ['required', Rule::in(['CODIGO_UNIV', 'CI', 'QR'])],
            'ambiente_control_id' => ['nullable', 'integer', 'exists:ambientes,id'],
        ];

        if ($metodo === 'CODIGO_UNIV') {
            $reglas['codigo_universitario'] = ['required', 'digits:9'];
        } elseif ($metodo === 'CI') {
            $reglas['documento_identidad'] = ['required', 'digits_between:5,10'];
            $reglas['ci_complemento'] = ['nullable', 'max:2'];
        } else {
            $reglas['token_qr'] = ['required', 'string', 'max:1000'];
        }

        $data = $request->validate($reglas, [
            'id_examen.required' => 'Selecciona un examen antes de verificar.',
            'id_examen.exists' => 'El examen seleccionado no existe.',
            'metodo_verificacion.required' => 'Selecciona un método de verificación.',
            'codigo_universitario.required' => 'Ingresa el código universitario.',
            'codigo_universitario.digits' => 'El código universitario debe tener 9 dígitos.',
            'documento_identidad.required' => 'Ingresa la cédula de identidad.',
            'documento_identidad.digits_between' => 'La cédula debe tener entre 5 y 10 dígitos.',
            'token_qr.required' => 'No se recibió el contenido del código QR.',
        ]);

        $examen = Examen::findOrFail($data['id_examen']);
        if (! $examen->permiteA($request->user())) {
            return response()->json(['message' => 'Ese examen no es de una de tus materias.'], 403);
        }
        if ($examen->ya_paso) {
            $mensaje = 'Este examen ya terminó ('.$examen->fin->format('d/m/Y H:i').'): no se puede verificar ingresos.';

            return response()->json(['tipo' => 'examen_pasado', 'mensaje' => $mensaje, 'motivo' => $mensaje], 422);
        }
        if ($bloqueo = $this->bloqueoDeExamen($examen)) {
            return response()->json(['tipo' => $bloqueo[0], 'mensaje' => $bloqueo[1], 'motivo' => $bloqueo[1]], 422);
        }
        $ambienteElegido = $request->filled('ambiente_control_id')
            ? Ambiente::findOrFail((int) $data['ambiente_control_id'])
            : null;
        $tipoBitacora = self::TIPO_BITACORA[$metodo];

        // ---- 1) Identificar al estudiante según el método ----
        if ($metodo === 'CODIGO_UNIV') {
            $dato = trim((string) $data['codigo_universitario']);
            $estudiante = Estudiante::where('codigo_universitario', $dato)->first();
            $msgNoExiste = 'No existe un estudiante registrado con ese código universitario.';
        } elseif ($metodo === 'CI') {
            $dato = trim((string) $data['documento_identidad']);
            $complemento = strtoupper(trim((string) ($data['ci_complemento'] ?? '')));

            $query = Estudiante::where('documento_identidad', $dato);
            if ($complemento === '') {
                $query->where(function ($q) {
                    $q->whereNull('ci_complemento')->orWhere('ci_complemento', '');
                });
            } else {
                $query->where('ci_complemento', $complemento);
            }

            $estudiante = $query->first();
            $msgNoExiste = 'No existe un estudiante registrado con esa cédula de identidad.';
        } else {
            $dato = Str::limit(trim((string) $data['token_qr']), 60, '…');
            $estudiante = $qr->validarToken($data['token_qr']);
            $msgNoExiste = 'Código QR no válido o alterado.';
        }

        // Aula que le corresponde a ESTE estudiante: la que le tocó si el docente dividió el examen en aulas; si no, la del examen.
        $ambienteAsignado = $estudiante ? $this->aulas->ambienteDe($examen, $estudiante) : $this->ambienteAsignadoDe($examen);
        $ambienteControl = $ambienteElegido ?? $ambienteAsignado;
        $ambienteCoincide = $ambienteAsignado && $ambienteControl
            ? $ambienteAsignado->is($ambienteControl)
            : false;
        $aulaNombre = $ambienteAsignado?->nombre ?? (string) $examen->ambiente;

        // Cierra la verificación: la deja en la bitácora (y como intento si fue negativa) y arma la respuesta JSON.
        $ambienteId = $ambienteControl?->id ?? $this->ambienteIdDe($examen);

        $cerrar = function (string $resultado, string $tipoRespuesta, string $mensaje, int $http, ?Estudiante $est, array $extra = [], bool $esIntento = true) use ($request, $examen, $tipoBitacora, $dato, $ambienteId): JsonResponse {
            $comunes = [
                'estudiante_id' => $est?->getKey(),
                'examen_id' => $examen->id,
                'controlador_id' => $request->user()->id,
                'tipo' => $tipoBitacora,
                'dato_verificado' => $dato,
                'fecha_hora' => now(),
            ];

            try {
                Verificacion::create($comunes + ['resultado' => $resultado]);
                if ($esIntento) {
                    IntentoIngreso::create($comunes + [
                        'ambiente_id' => $ambienteId,
                        'resultado' => 'RECHAZADO',
                        'motivo' => Str::limit($mensaje, 255, ''),
                    ]);
                }
            } catch (\Throwable $e) {
                // La bitácora nunca debe impedir que el controlador vea el resultado en pantalla.
                report($e);
            }

            return response()->json(['tipo' => $tipoRespuesta, 'mensaje' => $mensaje] + $extra, $http);
        };

        if (! $estudiante) {
            return $cerrar($metodo === 'QR' ? 'QR_INVALIDO' : 'NO_REGISTRADO', 'codigo_no_registrado', $msgNoExiste, 404, null);
        }

        $resumen = ['estudiante' => $this->resumenEstudiante($estudiante)];

        // ---- 2) Estado del estudiante ----
        if (strtoupper((string) $estudiante->estado) !== 'ACTIVO') {
            $estadoActual = strtoupper((string) $estudiante->estado);

            return $cerrar('INACTIVO', 'inactivo', "El estudiante no se encuentra activo para rendir el examen (estado: {$estadoActual}).", 422, $estudiante,
                ['motivo' => "Estado del estudiante: {$estadoActual}"] + $resumen);
        }

        // ---- RQ20: ¿fue expulsado de este examen? No puede volver a entrar (se evalúa antes de "ya ingresó") ----
        if ($expulsion = Expulsion::de((int) $estudiante->id_estudiante, (int) $examen->id)) {
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodo, 'ESTUDIANTE_EXPULSADO', $ambienteControl);

            return $cerrar('EXPULSADO', 'expulsado', 'El estudiante fue expulsado de este examen y no puede volver a ingresar.', 409, $estudiante, [
                'motivo' => $expulsion->motivo,
                'fecha_hora' => $expulsion->fecha_hora->toIso8601String(),
                'fecha_hora_local' => $expulsion->fecha_hora_local,
                'ambiente' => $aulaNombre,
                'hora_intento' => now()->toIso8601String(),
                'alerta' => true,
            ] + $resumen, esIntento: false);
        }

        // ---- 3) ¿Ya ingresó a este examen? (RQ11) ----
        $ingresoPrevio = $this->ingresoPrevio((int) $estudiante->id_estudiante, (int) $examen->id);

        if ($ingresoPrevio) {
            // RQ11: el intento repetido queda en intento_ingreso con el motivo INGRESO_DUPLICADO.
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodo, 'INGRESO_DUPLICADO', $ambienteControl);

            // Segundo intento con el mismo código / CI / QR: queda como INCIDENCIA con la hora exacta del intento
            // y la hora en que ingresó la primera vez, para que el docente la vea en el reporte.
            $incidenciaId = null;
            try {
                $incidenciaId = Incidencia::create([
                    'examen_id' => $examen->id,
                    'estudiante_id' => $estudiante->getKey(),
                    'tipo' => 'INTENTO_DUPLICADO',
                    'metodo' => $tipoBitacora,
                    'detalle' => 'Intentó ingresar otra vez al mismo examen (posible suplantación o uso compartido del código).',
                    'controlador_id' => $request->user()->id,
                    'ingreso_original_at' => $ingresoPrevio->fecha_hora_ingreso,
                    'fecha_hora' => now(),
                    'estado' => 'ABIERTA',
                ])->id;
            } catch (\Throwable $e) {
                report($e);
            }

            return $cerrar('YA_INGRESO', 'ya_ingreso', 'El estudiante ya registró ingreso para este examen.', 409, $estudiante, [
                'fecha_hora' => $ingresoPrevio->fecha_hora_ingreso->toIso8601String(),
                'fecha_hora_local' => $ingresoPrevio->fecha_hora_local,
                'ambiente' => $this->ambienteDelIngreso($ingresoPrevio, $examen),
                'hora_intento' => now()->toIso8601String(),
                'incidencia_id' => $incidenciaId,
                'alerta' => true,
            ] + $resumen, esIntento: false);
        }

        // ---- 4) Habilitación para este examen (RQ3 / RQ4 / RQ9) ----
        $habilitacion = Habilitacion::with('motivo')
            ->where('estudiante_id', $estudiante->id_estudiante)
            ->where('examen_id', $examen->id)
            ->first();

        if (! $habilitacion) {
            // RQ12: no está habilitado Y tampoco está inscrito en la materia del examen => el examen no le corresponde.
            // Queda en intento_ingreso (motivo EXAMEN_NO_CORRESPONDE) y la pantalla muestra una alerta inmediata.
            if ($this->noCorresponde->noLeCorresponde($examen, $estudiante)) {
                $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodo, ExamenNoCorrespondeService::MOTIVO, $ambienteControl);

                return $cerrar(ExamenNoCorrespondeService::MOTIVO, 'no_corresponde', ExamenNoCorrespondeService::MENSAJE, 422, $estudiante, [
                    'motivo' => ExamenNoCorrespondeService::MENSAJE,
                    'ambiente' => $aulaNombre,
                    'hora_intento' => now()->toIso8601String(),
                    'alerta' => true,
                ] + $this->noCorresponde->datosDeAlerta($examen, $estudiante) + $resumen, esIntento: false);
            }

            return $cerrar('NO_HABILITADO', 'no_habilitado', 'El estudiante no tiene habilitación registrada para este examen.', 422, $estudiante,
                ['motivo' => 'No tiene habilitación registrada para este examen.'] + $resumen);
        }

        if ($habilitacion->estado !== 'habilitado') {
            $motivo = $habilitacion->motivo?->descripcion;

            return $cerrar('NO_HABILITADO', 'no_habilitado', $motivo ?? 'El estudiante está inhabilitado para este examen.', 422, $estudiante,
                ['motivo_inhabilitacion' => $motivo, 'motivo' => $motivo ?? 'Inhabilitado para este examen.'] + $resumen);
        }

        // ---- 5) La foto es obligatoria: sin foto válida no se puede dejar entrar (no hay con qué comprobar su identidad) ----
        if (! $estudiante->foto_valida) {
            $esObservada = $estudiante->foto_estado === 'OBSERVADA';
            $mensaje = $esObservada
                ? 'La foto del estudiante fue observada y no se corrigió. No puede ingresar hasta tener una foto válida.'
                : 'El estudiante no tiene foto registrada. No puede ingresar hasta subir una foto válida.';
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodo, 'SIN_FOTO_VALIDA', $ambienteControl);

            return $cerrar('SIN_FOTO', 'sin_foto', $mensaje, 422, $estudiante, ['motivo' => $mensaje, 'ambiente' => $aulaNombre, 'alerta' => true] + $resumen, esIntento: false);
        }

        return $cerrar('HABILITADO', 'habilitado', 'Estudiante habilitado para este examen.', 200, $estudiante, [
            'codigo' => $estudiante->codigo_universitario,
            'id_habilitacion' => $habilitacion->id,
            'ambiente' => $aulaNombre,
            'ambiente_coincide' => $ambienteCoincide,
            'ambiente_control' => $this->datosDeAmbiente($ambienteControl),
            'ambiente_asignado' => $this->datosDeAmbiente($ambienteAsignado, $aulaNombre),
            // Normas del examen (generales) y norma particular de este estudiante, para que el control las vea al verificar.
            'normas' => [
                'admision' => $examen->normas_admision ?: null,
                'salida' => $examen->normas_salida ?: null,
                'particular' => NormaParticular::textoDe($estudiante->id_estudiante, $examen->id),
            ],
        ] + $resumen, esIntento: false);
    }

    /**
     * El servidor no se fía de lo que muestre la pantalla: un examen cancelado, finalizado o que todavía no abre
     * el control de ingreso no admite verificaciones ni ingresos, aunque la solicitud se envíe directamente.
     *
     * @return array{0: string, 1: string}|null  [tipo, mensaje]
     */
    private function bloqueoDeExamen(Examen $examen): ?array
    {
        if ($examen->estado === 'cancelado') {
            return ['examen_cancelado', 'Este examen fue cancelado: no se puede verificar ni registrar ingresos.'];
        }
        if ($examen->estado === 'finalizado') {
            return ['examen_finalizado', 'Este examen está finalizado: no se puede verificar ni registrar ingresos.'];
        }
        if (now()->lt($examen->ingreso_abre_en)) {
            return ['examen_no_abierto', 'Todavía no se puede registrar ingresos a este examen: el control abre a las '
                .$examen->ingreso_abre_en->format('d/m/Y H:i').'.'];
        }

        return null;
    }

    public function ingreso(Request $request, IngresoService $servicio): JsonResponse
    {
        $data = $request->validate([
            'id_estudiante' => ['required_without:estudiante_id', 'integer', 'exists:estudiante,id_estudiante'],
            'estudiante_id' => ['required_without:id_estudiante', 'integer', 'exists:estudiante,id_estudiante'],
            'id_examen' => ['required_without:examen_id', 'integer', 'exists:examenes,id'],
            'examen_id' => ['required_without:id_examen', 'integer', 'exists:examenes,id'],
            'codigo_universitario' => ['nullable', 'digits:9'],
            'metodo' => ['nullable', Rule::in(['CODIGO_UNIV', 'CI', 'QR'])],
            'ambiente_control_id' => ['nullable', 'integer', 'exists:ambientes,id'],
        ], [
            'id_estudiante.required_without' => 'Falta el identificador del estudiante.',
            'id_examen.required_without' => 'Falta el identificador del examen.',
            'codigo_universitario.digits' => 'El código universitario debe tener 9 dígitos.',
        ]);

        $estudianteId = (int) ($data['id_estudiante'] ?? $data['estudiante_id']);
        $examenId = (int) ($data['id_examen'] ?? $data['examen_id']);
        $estudiante = Estudiante::findOrFail($estudianteId);
        $examen = Examen::findOrFail($examenId);

        if (! $examen->permiteA($request->user())) {
            return response()->json(['mensaje' => 'Ese examen no es de una de tus materias.'], 403);
        }
        if ($examen->ya_paso) {
            $mensaje = 'Este examen ya terminó: no se puede autorizar ingresos.';

            return response()->json(['tipo' => 'examen_pasado', 'mensaje' => $mensaje, 'motivo' => $mensaje], 422);
        }

        if ($bloqueo = $this->bloqueoDeExamen($examen)) {
            return response()->json(['tipo' => $bloqueo[0], 'mensaje' => $bloqueo[1], 'motivo' => $bloqueo[1]], 422);
        }

        $ambienteAsignado = $this->aulas->ambienteDe($examen, $estudiante);
        $ambienteControl = $request->filled('ambiente_control_id')
            ? Ambiente::findOrFail((int) $data['ambiente_control_id'])
            : $ambienteAsignado;
        if ($request->filled('ambiente_control_id')
            && (! $ambienteAsignado || ! $ambienteControl || ! $ambienteAsignado->is($ambienteControl))) {
            // Intentó entrar a un aula que no es la suya: queda en los reportes como intento rechazado.
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $data['metodo'] ?? 'CODIGO_UNIV', 'AMBIENTE_INCORRECTO', $ambienteControl);

            return response()->json([
                'tipo' => 'ambiente_incorrecto',
                'mensaje' => 'AMBIENTE INCORRECTO. El estudiante debe dirigirse al ambiente asignado.',
                'ambiente_asignado' => $this->datosDeAmbiente($ambienteAsignado, (string) ($ambienteAsignado?->nombre ?? $examen->ambiente)),
            ], 422);
        }

        if ($request->filled('codigo_universitario')
            && trim((string) $request->codigo_universitario) !== trim((string) $estudiante->codigo_universitario)) {
            return response()->json([
                'mensaje' => 'El código universitario no coincide con el estudiante.',
            ], 422);
        }

        $metodoIngreso = $data['metodo'] ?? 'CODIGO_UNIV';

        // RQ9: se repite la validación aunque el frontend no la haya impedido (HTTP 422 + intento registrado).
        if (strtoupper((string) $estudiante->estado) !== 'ACTIVO') {
            $estadoActual = strtoupper((string) $estudiante->estado);
            $mensaje = "El estudiante no se encuentra activo para rendir el examen (estado: {$estadoActual}).";
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, $mensaje, $ambienteControl);

            return response()->json([
                'tipo' => 'inactivo',
                'mensaje' => $mensaje,
                'motivo' => "Estado del estudiante: {$estadoActual}",
            ], 422);
        }

        $habilitacion = Habilitacion::with('motivo')
            ->where('estudiante_id', $estudianteId)
            ->where('examen_id', $examenId)
            ->first();

        // RQ12: el examen no le corresponde (sin habilitación y fuera de la materia): 422 + intento registrado.
        if (! $habilitacion && $this->noCorresponde->noLeCorresponde($examen, $estudiante)) {
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, ExamenNoCorrespondeService::MOTIVO, $ambienteControl);

            return response()->json([
                'tipo' => 'no_corresponde',
                'mensaje' => ExamenNoCorrespondeService::MENSAJE,
                'motivo' => ExamenNoCorrespondeService::MENSAJE,
            ] + $this->noCorresponde->datosDeAlerta($examen, $estudiante), 422);
        }

        if (! $habilitacion || $habilitacion->estado !== 'habilitado') {
            $detalle = $habilitacion?->motivo?->descripcion;
            $mensaje = $habilitacion
                ? 'El estudiante está inhabilitado para este examen'.($detalle ? ': '.$detalle.'.' : '.')
                : 'El estudiante no tiene habilitación registrada para este examen.';
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, $mensaje, $ambienteControl);

            return response()->json([
                'tipo' => 'no_habilitado',
                'mensaje' => $mensaje,
                'motivo' => $detalle ?? ($habilitacion ? 'Inhabilitado para este examen.' : 'No tiene habilitación registrada para este examen.'),
            ], 422);
        }

        // RQ20: un estudiante expulsado de este examen no puede volver a registrar su ingreso.
        if ($expulsion = Expulsion::de($estudianteId, $examenId)) {
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, 'ESTUDIANTE_EXPULSADO', $ambienteControl);

            return response()->json([
                'tipo' => 'expulsado',
                'mensaje' => 'El estudiante fue expulsado de este examen y no puede volver a ingresar.',
                'motivo' => $expulsion->motivo,
                'fecha_hora_local' => $expulsion->fecha_hora_local,
            ], 409);
        }

        if ($previo = $this->ingresoPrevio($estudianteId, $examenId)) {
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, 'INGRESO_DUPLICADO', $ambienteControl);

            return $this->respuestaYaRegistrado($previo, $estudiante, $examen);
        }

        // La foto es obligatoria también al registrar el ingreso (el servidor no confía en lo que muestre la pantalla).
        if (! $estudiante->foto_valida) {
            $mensaje = 'El estudiante no tiene una foto válida registrada, por eso no se puede autorizar su ingreso.';
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, 'SIN_FOTO_VALIDA', $ambienteControl);

            return response()->json(['tipo' => 'sin_foto', 'mensaje' => $mensaje, 'motivo' => $mensaje], 422);
        }

        // La fecha y la hora las pone el servidor (America/La_Paz); cualquier fecha enviada por el cliente se ignora.
        // `ingreso` y `transparencia_ingreso` se guardan juntas en una transacción: o quedan las dos o ninguna.
        try {
            $resultado = $servicio->registrar(
                $estudiante,
                $examen,
                $request->user(),
                $metodoIngreso,
                $request,
                $ambienteControl
            );
        } catch (UniqueConstraintViolationException $e) {
            // Índice único (estudiante, examen): otro clic (o un reintento tras perder la respuesta) llegó primero.
            $this->registrarIntentoRechazado($request, $examen, $estudiante, $metodoIngreso, 'INGRESO_DUPLICADO', $ambienteControl);
            $previo = $this->ingresoPrevio($estudianteId, $examenId);

            return $previo
                ? $this->respuestaYaRegistrado($previo, $estudiante, $examen)
                : response()->json(['mensaje' => 'El estudiante ya registró ingreso para este examen.'], 409);
        } catch (\Throwable $e) {
            // Cualquier otro fallo al guardar (base caída, tabla sin migrar…): no se guardó nada y se puede reintentar.
            report($e);

            return response()->json([
                'tipo' => 'error_guardado',
                'mensaje' => 'No se pudo guardar el ingreso. Revisa la conexión e inténtalo de nuevo.',
                'reintentar' => true,
            ], 500);
        }

        /** @var Ingreso $ingreso */
        $ingreso = $resultado['ingreso'];

        return response()->json([
            'mensaje' => 'Ingreso registrado correctamente.',
            'registro' => $this->datosDeRegistro($ingreso, $estudiante, $resultado['transparencia']->examen_descripcion, $resultado['transparencia']->ambiente_nombre),
        ], 201);
    }

    /** Ingreso ya guardado de ese estudiante en ese examen (tabla `ingreso`, o la bitácora RQ8 si es anterior a ella). */
    private function ingresoPrevio(int $estudianteId, int $examenId): Ingreso|TransparenciaIngreso|null
    {
        return Ingreso::where('estudiante_id', $estudianteId)->where('examen_id', $examenId)->first()
            ?? TransparenciaIngreso::where('estudiante_id', $estudianteId)->where('examen_id', $examenId)->first();
    }

    /** 409 que además devuelve la hora del ingreso ya registrado (así un reintento tras perder la respuesta se confirma solo). */
    private function respuestaYaRegistrado(Ingreso|TransparenciaIngreso $previo, Estudiante $estudiante, Examen $examen): JsonResponse
    {
        return response()->json([
            'tipo' => 'ya_registrado',
            'mensaje' => 'El estudiante ya registró ingreso para este examen.',
            'registro' => $this->datosDeRegistro($previo, $estudiante, null, $this->ambienteDelIngreso($previo, $examen)),
        ], 409);
    }

    /** Aula en la que se registró el ingreso anterior (si no se puede saber, la del examen). */
    private function ambienteDelIngreso(Ingreso|TransparenciaIngreso $previo, Examen $examen): string
    {
        if ($previo instanceof TransparenciaIngreso && filled($previo->ambiente_nombre)) {
            return (string) $previo->ambiente_nombre;
        }

        $nombre = $previo->ambiente_id ? Ambiente::find($previo->ambiente_id)?->nombre : null;

        return (string) ($nombre ?: $examen->ambiente);
    }

    /** Hora registrada: ISO 8601 con desfase (-04:00) y el texto listo para mostrar (dd/mm/aaaa HH:mm:ss). */
    private function datosDeRegistro(Ingreso|TransparenciaIngreso $registro, Estudiante $estudiante, ?string $examen = null, ?string $ambiente = null): array
    {
        return [
            'id' => $registro->id,
            'fecha_hora' => $registro->fecha_hora_ingreso->toIso8601String(),
            'fecha_hora_local' => $registro->fecha_hora_local,
            'estudiante' => $estudiante->nombre_completo,
            'examen' => $examen ?? $registro->getAttribute('examen_descripcion'),
            'ambiente' => $ambiente,
        ];
    }

    /** Aula (tabla ambientes) que tiene asignado el examen; null si no está registrada. */
    private function ambienteIdDe(Examen $examen): ?int
    {
        return Ambiente::where('nombre', (string) $examen->ambiente)->value('id');
    }

    private function ambienteAsignadoDe(Examen $examen): ?Ambiente
    {
        return Ambiente::where('nombre', (string) $examen->ambiente)->first();
    }

    private function datosDeAmbiente(?Ambiente $ambiente, ?string $nombreFallback = null): ?array
    {
        if (! $ambiente && ! $nombreFallback) {
            return null;
        }

        return [
            'id' => $ambiente?->id,
            'nombre' => $ambiente?->nombre ?: $nombreFallback,
            'ubicacion' => $ambiente?->ubicacion,
        ];
    }

    /** Guarda en intento_ingreso un ingreso rechazado (estudiante no habilitado o no activo). Nunca rompe la respuesta. */
    private function registrarIntentoRechazado(Request $request, Examen $examen, Estudiante $estudiante, string $metodo, string $motivo, ?Ambiente $ambiente = null): void
    {
        try {
            IntentoIngreso::create([
                'estudiante_id' => $estudiante->getKey(),
                'examen_id' => $examen->id,
                'ambiente_id' => $ambiente?->id ?? $this->ambienteIdDe($examen),
                'controlador_id' => $request->user()->id,
                'tipo' => self::TIPO_BITACORA[$metodo] ?? 'CODIGO_UNIVERSITARIO',
                'dato_verificado' => (string) $estudiante->codigo_universitario,
                'resultado' => 'RECHAZADO',
                'motivo' => Str::limit($motivo, 255, ''),
                'fecha_hora' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function resumenEstudiante(Estudiante $estudiante): array
    {
        return [
            'id' => $estudiante->id_estudiante,
            'nombres' => $estudiante->nombres,
            'apellidos' => $estudiante->apellidos,
            'codigo' => $estudiante->codigo_universitario,
            'carnet' => $estudiante->carnet_completo,
            'carrera' => $estudiante->carrera,
            'documento_identidad' => $estudiante->documento_identidad,
            'ci_complemento' => $estudiante->ci_complemento,
            'estado' => $estudiante->estado,
            'foto_url' => $estudiante->foto_url,
            'foto_estado' => $estudiante->foto_estado ?: 'SIN_FOTO',
            'foto_estado_etiqueta' => $estudiante->foto_estado_etiqueta,
            'foto_observacion' => $estudiante->foto_observacion,
        ];
    }
}
