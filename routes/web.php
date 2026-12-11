<?php

use App\Http\Controllers\AccesoLogController;
use App\Http\Controllers\AsignacionController;
use App\Http\Controllers\AmbienteController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BuscadorEstudiantesController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ControlEnVivoController;
use App\Http\Controllers\DocenteController;
use App\Http\Controllers\DocenteEstudiantesController;
use App\Http\Controllers\ExamenAulaController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\DocenteExamenController;
use App\Http\Controllers\DocenteMateriaController;
use App\Http\Controllers\EstudianteController;
use App\Http\Controllers\EstudiantePortalController;
use App\Http\Controllers\EstudianteQrController;
use App\Http\Controllers\ExamenAuxiliarController;
use App\Http\Controllers\ExamenController;
use App\Http\Controllers\ExpulsionController;
use App\Http\Controllers\FotoEstudianteController;
use App\Http\Controllers\GrupoController;
use App\Http\Controllers\HistorialOperacionController;
use App\Http\Controllers\HabilitacionController;
use App\Http\Controllers\FotoCargaController;
use App\Http\Controllers\IncidenciaController;
use App\Http\Controllers\IntentoIngresoController;
use App\Http\Controllers\MateriaController;
use App\Http\Controllers\NormaParticularController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ReporteExamenController;
use App\Http\Controllers\RespaldoController;
use App\Http\Controllers\SaludController;
use App\Http\Controllers\SituacionExcepcionalController;
use App\Http\Controllers\TransparenciaIngresoController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VerificacionController;
use Illuminate\Support\Facades\Route;

// --- Login / Logout ---
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest');

// --- Recuperación de contraseña ---
// Disponibilidad del sistema (monitoreo): pública, sin datos sensibles.
Route::get('/salud', SaludController::class)->name('salud');

Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// --- Inicio: login para invitados y dashboard por rol para usuarios autenticados ---
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');
Route::view('/home', 'welcome')->name('welcome');
Route::get('/dashboard', [DashboardController::class, 'redirigir'])->middleware('auth')->name('dashboard');

// --- Administrador ---
Route::middleware(['auth', 'role:administrador'])->group(function () {
    Route::get('/admin/dashboard', [DashboardController::class, 'admin'])->name('admin.dashboard');
    Route::get('/historial-operaciones', [HistorialOperacionController::class, 'index'])->name('historial-operaciones.index');
    Route::get('/historial-operaciones/exportar', [HistorialOperacionController::class, 'exportar'])->name('historial-operaciones.exportar');

    // Respaldos de la información (RQ26): crear, descargar, verificar, restaurar y eliminar.
    Route::prefix('respaldos')->name('respaldos.')->group(function () {
        Route::get('/', [RespaldoController::class, 'index'])->name('index');
        Route::post('/', [RespaldoController::class, 'store'])->name('store');
        Route::get('/{nombre}/descargar', [RespaldoController::class, 'descargar'])->name('descargar');
        Route::post('/{nombre}/verificar', [RespaldoController::class, 'verificar'])->name('verificar');
        Route::post('/{nombre}/restaurar', [RespaldoController::class, 'restaurar'])->name('restaurar');
        Route::delete('/{nombre}', [RespaldoController::class, 'destroy'])->name('destroy');
    });

    Route::resource('estudiantes', EstudianteController::class)->except(['create', 'show', 'edit']);
    Route::post('/estudiantes/{estudiante}/restablecer-password', [EstudianteController::class, 'restablecerPassword'])->name('estudiantes.password.restablecer');

    // Código QR del estudiante (RQ7)
    Route::get('/estudiantes/{estudiante}/qr', [EstudianteQrController::class, 'ver'])->name('estudiantes.qr');

    // Materias, docentes y grupos (RQ27)
    Route::resource('materias', MateriaController::class)->only(['index', 'store', 'update', 'destroy']);
    // Docentes: importación masiva (CSV / Excel) + plantilla
    Route::get('/docentes-plantilla', [DocenteController::class, 'plantilla'])->name('docentes.plantilla');
    Route::post('/docentes-importar', [DocenteController::class, 'importar'])->name('docentes.importar');
    Route::resource('docentes', DocenteController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('grupos', GrupoController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('ambientes', AmbienteController::class)->only(['index', 'store', 'update', 'destroy']);

    // Asignar materia + grupo + docente a un estudiante (RQ27)
    Route::get('/estudiantes/{estudiante}/asignaciones', [AsignacionController::class, 'create'])->name('asignaciones.create');
    Route::post('/estudiantes/{estudiante}/asignaciones', [AsignacionController::class, 'store'])->name('asignaciones.store');
    Route::delete('/asignaciones/{asignacion}', [AsignacionController::class, 'destroy'])->name('asignaciones.destroy');

    Route::resource('usuarios', UsuarioController::class)
        ->parameters(['usuarios' => 'usuario'])
        ->only(['index', 'store', 'update']);
    Route::patch('/usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])->name('usuarios.estado');
});

// --- Habilitar / inhabilitar estudiantes por examen (RQ3 + RQ4): administrador y docente ---
Route::middleware(['auth', 'role:administrador,docente'])->group(function () {
    Route::get('/examenes/{examen}/habilitados', [HabilitacionController::class, 'index'])->name('habilitaciones.index');
    Route::post('/examenes/{examen}/habilitados', [HabilitacionController::class, 'habilitarMasiva'])->name('habilitaciones.masiva');
    Route::post('/examenes/{examen}/habilitados/{estudiante}/inhabilitar', [HabilitacionController::class, 'inhabilitar'])->name('habilitaciones.inhabilitar');
    Route::delete('/examenes/{examen}/habilitados/{estudiante}', [HabilitacionController::class, 'quitar'])->name('habilitaciones.quitar');
    // Norma particular de un estudiante en este examen (requerimiento general 2)
    Route::put('/examenes/{examen}/habilitados/{estudiante}/norma', [NormaParticularController::class, 'guardar'])->name('normas.guardar');
    // Enviar por correo el QR a los habilitados de un examen (RQ7)
    Route::post('/examenes/{examen}/habilitados-enviar-qr', [EstudianteQrController::class, 'enviarHabilitados'])->name('habilitaciones.enviar_qr');
});

// --- Importar estudiantes (CSV / Excel): administrador y docente (el docente solo a sus propios grupos) ---
Route::middleware(['auth', 'role:administrador,docente'])->group(function () {
    Route::get('/estudiantes-plantilla', [EstudianteController::class, 'plantilla'])->name('estudiantes.plantilla');
    Route::get('/estudiantes-importar', [EstudianteController::class, 'importarForm'])->name('estudiantes.importar.form');
    Route::post('/estudiantes-importar', [EstudianteController::class, 'importar'])->name('estudiantes.importar');
});

// Página del QR que abre el estudiante desde el enlace firmado de su correo (sin iniciar sesión).
Route::get('/qr/{estudiante}', [EstudianteQrController::class, 'publico'])->middleware('signed')->name('qr.publico');

// --- Docente ---
Route::middleware(['auth', 'role:docente'])->group(function () {
    Route::get('/docente/dashboard', [DashboardController::class, 'docente'])->name('docente.dashboard');
    Route::get('/docente/examenes', [DocenteExamenController::class, 'index'])->name('docente.examenes');
    // Gestión de exámenes (crear, editar, eliminar): ahora es del docente, solo para las materias que dicta.
    Route::resource('examenes', ExamenController::class)
        ->parameters(['examenes' => 'examen'])
        ->except(['create', 'show', 'edit']);
    Route::get('/docente/materias', [DocenteMateriaController::class, 'index'])->name('docente.materias');
    // «Mis estudiantes»: lista de los estudiantes de sus grupos (con buscador, filtros y orden por apellido).
    Route::get('/docente/estudiantes', [DocenteEstudiantesController::class, 'index'])->name('docente.estudiantes');
    // Cambiar el aula del examen (antes o durante el examen) avisando a los estudiantes.
    Route::post('/examenes/{examen}/cambiar-ambiente', [ExamenController::class, 'cambiarAmbiente'])->name('examenes.cambiar-ambiente');
    // Dividir los estudiantes de un examen en grupos de distintas aulas.
    Route::get('/examenes/{examen}/aulas', [ExamenAulaController::class, 'index'])->name('examenes.aulas');
    Route::post('/examenes/{examen}/aulas', [ExamenAulaController::class, 'dividir'])->name('examenes.aulas.dividir');
    Route::post('/examenes/{examen}/aulas/mover', [ExamenAulaController::class, 'mover'])->name('examenes.aulas.mover');
    Route::delete('/examenes/{examen}/aulas', [ExamenAulaController::class, 'deshacer'])->name('examenes.aulas.deshacer');
    // TIS 23/11: el docente asigna personal de control como auxiliar de su examen.
    Route::get('/examenes/{examen}/auxiliares', [ExamenAuxiliarController::class, 'index'])->name('examenes.auxiliares');
    Route::post('/examenes/{examen}/auxiliares', [ExamenAuxiliarController::class, 'store'])->name('examenes.auxiliares.store');
    Route::delete('/examenes/{examen}/auxiliares/{usuario}', [ExamenAuxiliarController::class, 'destroy'])->name('examenes.auxiliares.destroy');
});

// --- Edición en concurrencia: huella barata de los datos de una pantalla (la consulta live.js cada pocos segundos) ---
Route::middleware(['auth', 'role:administrador,control,docente'])->group(function () {
    Route::get('/live/huella', [LiveController::class, 'huella'])->name('live.huella');
});

// --- Personal de control ---
Route::middleware(['auth', 'role:control'])->group(function () {
    Route::get('/control/dashboard', [DashboardController::class, 'control'])->name('control.dashboard');
});

// --- Verificación de ingreso: SOLO el personal de control (indicación de la ingeniera, 16/11).
//     Ni el docente ni el administrador verifican ingresos: ellos hacen el seguimiento desde Reportes (Control en vivo). ---
Route::middleware(['auth', 'role:control'])->group(function () {
    Route::get('/verificacion', [VerificacionController::class, 'index'])->name('verificacion.index');
    Route::post('/verificacion/verificar', [VerificacionController::class, 'verificar'])->name('verificacion.verificar');
    Route::post('/verificacion/ingreso', [VerificacionController::class, 'ingreso'])->name('verificacion.ingreso');

    // Rutas cortas del plan del Sprint 2 (HU-008/009/010).
    Route::post('/verificar/codigo', [VerificacionController::class, 'verificarCodigo'])->name('verificar.codigo');
    Route::post('/verificar/ci', [VerificacionController::class, 'verificarCi'])->name('verificar.ci');
    Route::post('/verificar/qr', [VerificacionController::class, 'verificarQr'])->name('verificar.qr');
});

// Alias antiguo de la verificación: ahora también exige rol (antes cualquier usuario logueado podía usarlo).
Route::middleware(['auth', 'role:control'])->group(function () {
    Route::get('/control-ingreso', [VerificacionController::class, 'index'])->name('ingreso.index');
    Route::post('/control-ingreso/verificar', [VerificacionController::class, 'verificar'])->name('ingreso.verificar');
    Route::post('/control-ingreso/ingreso', [VerificacionController::class, 'ingreso'])->name('ingreso.ingreso');
});

// --- Control en vivo (RQ14 ingresaron, RQ15 pendientes) e intentos rechazados (RQ12) ---
Route::middleware(['auth', 'role:administrador,control,docente'])->group(function () {
    Route::get('/control-ingreso/en-vivo', [ControlEnVivoController::class, 'vista'])->name('en-vivo.index');
    Route::get('/control-ingreso/examen/{examen}/en-vivo', [ControlEnVivoController::class, 'vista'])->name('en-vivo.examen');
    Route::get('/control-ingreso/examen/{examen}/ingresados', [ControlEnVivoController::class, 'ingresados'])->name('ingreso.ingresados');
    Route::get('/control-ingreso/examen/{examen}/pendientes', [ControlEnVivoController::class, 'pendientes'])->name('ingreso.pendientes');
    Route::get('/intentos-ingreso/examen/{examen}', [IntentoIngresoController::class, 'porExamen'])->name('intentos.examen');
    // RQ20: expulsar a un estudiante que ya ingresó y listar los expulsados del examen.
    Route::post('/control-ingreso/expulsiones', [ExpulsionController::class, 'store'])->name('ingreso.expulsar');
    Route::get('/control-ingreso/examen/{examen}/expulsados', [ExpulsionController::class, 'porExamen'])->name('ingreso.expulsados');
    // RQ21: situaciones excepcionales (problemas de identificación, cambios de ambiente…): registrar, listar y marcar como revisadas.
    Route::post('/control-ingreso/situaciones', [SituacionExcepcionalController::class, 'store'])->name('ingreso.situaciones.store');
    Route::get('/control-ingreso/examen/{examen}/situaciones', [SituacionExcepcionalController::class, 'porExamen'])->name('ingreso.situaciones');
    Route::patch('/control-ingreso/situaciones/{situacion}/revisar', [SituacionExcepcionalController::class, 'revisar'])->name('ingreso.situaciones.revisar');
});

// --- Fotos (RQ29): cargar (individual o ZIP) y consultar por código, CI o QR ---
Route::middleware(['auth', 'role:administrador,docente'])->group(function () {
    Route::get('/fotos/cargar', [FotoCargaController::class, 'index'])->name('fotos.cargar');
    Route::post('/fotos/individual', [FotoCargaController::class, 'individual'])->name('fotos.individual');
    Route::post('/fotos/zip', [FotoCargaController::class, 'zip'])->name('fotos.zip');
});
Route::middleware(['auth', 'role:administrador,control,docente'])->group(function () {
    Route::get('/fotos/consultar', [FotoCargaController::class, 'consultar'])->name('fotos.consultar');
});

// --- Transparencia de ingreso (RQ8) ---
// Bitácora inmutable de autorizaciones: auditoría en tiempo real (solo lectura) y registro de la autorización.
Route::middleware(['auth', 'role:administrador,control,docente'])->group(function () {
    Route::get('/transparencia', [TransparenciaIngresoController::class, 'index'])->name('transparencia.index');
    Route::get('/transparencia/datos', [TransparenciaIngresoController::class, 'datos'])->name('transparencia.datos');
});
Route::middleware(['auth', 'role:administrador,control'])->group(function () {
    Route::post('/transparencia/autorizar', [TransparenciaIngresoController::class, 'registrar'])->name('transparencia.registrar');
});

// --- Transparencia de accesos al sistema (quién entró y quién falló la contraseña): solo administrador ---
Route::middleware(['auth', 'role:administrador'])->group(function () {
    Route::get('/transparencia/accesos', [AccesoLogController::class, 'index'])->name('transparencia.accesos');
});

// --- Fotos de los estudiantes ---
// Ver la foto: cualquier personal con sesión (verificación, docentes, administrador).
Route::middleware(['auth', 'role:administrador,docente,control'])->group(function () {
    Route::get('/estudiantes/{estudiante}/foto', [FotoEstudianteController::class, 'ver'])->name('estudiantes.foto');

    // Reportar una incidencia desde la puerta (foto no coincide, suplantación, trampa…)
    Route::post('/incidencias', [IncidenciaController::class, 'store'])->name('incidencias.store');
    // Foto de prueba o del suplantador guardada en una incidencia ($cual = evidencia | suplantador)
    // Agregar la foto de prueba después de registrada la incidencia o el intento de ingreso
    Route::post('/incidencias/{incidencia}/evidencia', [IncidenciaController::class, 'agregarEvidencia'])->name('incidencias.evidencia.store');
    Route::get('/intentos-ingreso/{intento}/evidencia', [IntentoIngresoController::class, 'evidencia'])->name('intentos.evidencia');
    Route::post('/intentos-ingreso/{intento}/evidencia', [IntentoIngresoController::class, 'agregarEvidencia'])->name('intentos.evidencia.store');
    Route::get('/incidencias/{incidencia}/archivo/{cual}', [IncidenciaController::class, 'archivo'])->whereIn('cual', ['evidencia', 'suplantador'])->name('incidencias.archivo');
});

// Revisión de fotos, reportes e incidencias, buscador de estudiantes: administrador y docente.
Route::middleware(['auth', 'role:administrador,docente'])->group(function () {
    Route::get('/examenes/{examen}/fotos', [FotoEstudianteController::class, 'revision'])->name('examenes.fotos');
    Route::post('/examenes/{examen}/fotos/inhabilitar-sin-foto', [FotoEstudianteController::class, 'inhabilitarSinFoto'])->name('examenes.fotos.inhabilitar');
    Route::post('/fotos/{estudiante}/aprobar', [FotoEstudianteController::class, 'aprobar'])->name('fotos.aprobar');
    Route::post('/fotos/{estudiante}/observar', [FotoEstudianteController::class, 'observar'])->name('fotos.observar');

    Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
    Route::get('/reportes/examen/{examen}', [ReporteController::class, 'show'])->name('reportes.show');
    // RQ18: cantidades por examen con filtro de fechas y de QR / sistema (reporte general).
    Route::get('/reportes/cantidades', [ReporteController::class, 'cantidades'])->name('reportes.cantidades');
    Route::post('/incidencias/{incidencia}/revisar', [IncidenciaController::class, 'revisar'])->name('incidencias.revisar');

    Route::get('/buscar-estudiantes', [BuscadorEstudiantesController::class, 'index'])->name('buscador.index');
    Route::get('/buscar-estudiantes/{estudiante}', [BuscadorEstudiantesController::class, 'show'])->name('buscador.show');
});

// --- TIS 23/11: reportes DETALLADOS de cada examen: solo el docente del examen.
//     El administrador solo ve los reportes generales (/reportes, /reportes/cantidades y el reporte general de cada examen).
//     Para volver a darle acceso al administrador, cambia 'role:docente' por 'role:administrador,docente'.
Route::middleware(['auth', 'role:docente'])->group(function () {
    Route::get('/reportes/examen/{examen}/asistencia', [ReporteExamenController::class, 'asistencia'])->name('reportes.asistencia');
    Route::get('/reportes/examen/{examen}/ausentes', [ReporteExamenController::class, 'ausentes'])->name('reportes.ausentes');
    Route::get('/reportes/examen/{examen}/horarios', [ReporteExamenController::class, 'horarios'])->name('reportes.horarios');
    Route::get('/reportes/examen/{examen}/intentos-indebidos', [ReporteExamenController::class, 'intentos'])->name('reportes.intentos');
});

// --- Portal del estudiante (entra con código universitario + cédula; se abre 72 h antes del examen) ---
Route::prefix('estudiante')->group(function () {
    Route::get('/login', [EstudiantePortalController::class, 'showLogin'])->name('estudiante.login');
    Route::post('/login', [EstudiantePortalController::class, 'login'])->name('estudiante.login.enviar');

    Route::middleware('estudiante.auth')->group(function () {
        Route::get('/', [EstudiantePortalController::class, 'panel'])->name('estudiante.panel');
        Route::post('/foto', [EstudiantePortalController::class, 'subirFoto'])->name('estudiante.foto.subir');
        Route::get('/foto', [EstudiantePortalController::class, 'fotoPropia'])->name('estudiante.foto.ver');
        Route::get('/qr', [EstudiantePortalController::class, 'qr'])->name('estudiante.qr');
        Route::post('/password', [EstudiantePortalController::class, 'cambiarPassword'])->name('estudiante.password');
        Route::post('/datos', [EstudiantePortalController::class, 'guardarDatos'])->name('estudiante.datos');
        Route::post('/salir', [EstudiantePortalController::class, 'logout'])->name('estudiante.logout');
    });
});
