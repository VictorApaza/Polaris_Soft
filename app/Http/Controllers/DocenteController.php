<?php

namespace App\Http\Controllers;

use App\Mail\CredencialesUsuario;
use App\Models\Docente;
use App\Models\User;
use App\Support\Grados;
use App\Support\LectorTabla;
use App\Support\Plantillas;
use App\Support\Texto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocenteController extends Controller
{
    /** Letras, espacios, acentos y ñ (sin números ni símbolos). */
    private const REGEX_ALFABETICO = '/^[\pL\s]+$/u';

    /** Carnet de identidad: solo dígitos, entre 5 y 10. */
    private const REGEX_CARNET = '/^[0-9]{5,10}$/';

    /** Complemento opcional del CI: hasta 2 caracteres, letras y/o números. */
    private const REGEX_COMPLEMENTO = '/^[A-Za-z0-9]{1,2}$/';

    public function index()
    {
        $docentes = Docente::with(['usuario', 'grupos.materia'])->withCount('grupos')->orderBy('nombre')->get();

        // Facultades y carreras en las que da clases cada docente (se deducen de las materias de sus grupos).
        $ensenanza = $docentes->mapWithKeys(fn ($d) => [$d->id => [
            'facultades' => $d->grupos->map(fn ($g) => $g->materia?->facultad)->filter()->unique()->sort()->values()->all(),
            'carreras' => $d->grupos->map(fn ($g) => $g->materia?->carrera)->filter()->unique()->sort()->values()->all(),
        ]]);
        $facultades = $ensenanza->pluck('facultades')->flatten()->unique()->sort()->values();
        $carreras = $ensenanza->pluck('carreras')->flatten()->unique()->sort()->values();

        return view('docentes.index', [
            'ensenanza' => $ensenanza,
            'facultades' => $facultades,
            'carreras' => $carreras,
            'docentes' => $docentes,
            'grados' => Grados::OPCIONES,
            'usuariosDocentes' => User::where('rol', 'docente')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);
        $correo = $data['correo'] ?? null;
        unset($data['correo']);

        // Si escribió su correo (sin elegir una cuenta existente), se vincula o se crea su cuenta de acceso.
        $aviso = '';
        if ($correo && empty($data['user_id'])) {
            [$usuario, $aviso] = $this->cuentaParaCorreo($correo, $data);
            $data['user_id'] = $usuario->id;
        }

        Docente::create($data);

        return back()->with('success', 'Docente registrado correctamente.'.$aviso);
    }

    public function update(Request $request, Docente $docente)
    {
        $data = $this->validar($request, $docente);
        $correo = $data['correo'] ?? null;
        unset($data['correo']);

        $aviso = '';
        if ($correo && empty($data['user_id']) && ! $docente->user_id) {
            [$usuario, $aviso] = $this->cuentaParaCorreo($correo, $data);
            $data['user_id'] = $usuario->id;
        }

        $docente->update($data);

        return back()->with('success', 'Docente actualizado correctamente.'.$aviso);
    }

    /**
     * El docente escribe su correo (el normal, no hace falta uno institucional): si ya hay una cuenta de docente con
     * ese correo se vincula; si no existe, se crea la cuenta y se le envía su contraseña por correo.
     *
     * @return array{0: User, 1: string}  la cuenta y un texto para el mensaje de pantalla
     */
    private function cuentaParaCorreo(string $correo, array $datos): array
    {
        $correo = strtolower(trim($correo));
        $existente = User::where('email', $correo)->first();

        if ($existente) {
            if ($existente->rol !== 'docente') {
                throw ValidationException::withMessages(['correo' => 'Ese correo ya pertenece a una cuenta que no es de docente.']);
            }

            return [$existente, " Se vinculó con la cuenta existente {$correo}."];
        }

        $contrasena = Str::random(10);
        $usuario = User::create([
            'name' => trim($datos['nombre'].' '.$datos['apellido']),
            'nombre' => $datos['nombre'],
            'apellido' => $datos['apellido'],
            'grado' => $datos['grado'],
            'email' => $correo,
            'password' => $contrasena,
            'rol' => 'docente',
            'estado' => 'activo',
        ]);

        try {
            Mail::to($correo)->send(new CredencialesUsuario($usuario, $contrasena, false));

            return [$usuario, " Se creó su cuenta y se enviaron las credenciales a {$correo}."];
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar las credenciales al docente '.$correo.': '.$e->getMessage());

            return [$usuario, " Se creó su cuenta ({$correo}) pero no se pudo enviar el correo: define su contraseña desde Usuarios."];
        }
    }

    public function destroy(Docente $docente)
    {
        $docente->delete();
        return back()->with('success', 'Docente eliminado.');
    }

    // ==================================================================
    //  Importación masiva (CSV o Excel) — solo administrador
    // ==================================================================

    /** Descarga la plantilla CSV con el formato exacto que espera la importación. */
    public function plantilla()
    {
        return Plantillas::csv('plantilla_docentes.csv',
            ['nombres', 'apellidos', 'grado', 'ci', 'ci_complemento', 'correo'],
            [
                ['María', 'Ramos Quiroga', 'Doctor(a)', '4521367', '', 'maria.ramos@ejemplo.com'],
                ['Luis', 'Fernández Rojas', 'Ingeniero(a)', '5123890', '1A', ''],
            ]);
    }

    /**
     * Valida TODAS las filas primero (todo o nada). Si todo está bien, crea los docentes.
     * Columnas: nombres, apellidos, grado, ci, ci_complemento (opcional), correo (opcional: vincula su cuenta de usuario).
     */
    public function importar(Request $request)
    {
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048'],
        ], [
            'archivo.required' => 'Elige el archivo CSV o Excel con los docentes.',
            'archivo.mimes' => 'El archivo debe ser CSV o Excel (.xlsx).',
        ]);

        $filas = LectorTabla::leer($request->file('archivo'));

        if ($filas === null) {
            return back()->withErrors(['importacion' => ['No se pudo leer el archivo. Usa la plantilla (CSV) o un Excel .xlsx con las columnas: nombres, apellidos, grado, ci, ci_complemento, correo.']]);
        }
        if (empty($filas)) {
            return back()->withErrors(['importacion' => ['El archivo no contiene filas de datos.']]);
        }

        $errores = [];
        $validas = [];
        $cisEnArchivo = [];
        $correosEnArchivo = [];

        foreach ($filas as $i => $fila) {
            $n = $i + 2; // fila 1 = encabezado
            $nombre = Texto::nombrePropio($fila['nombres'] ?? ($fila['nombre'] ?? ''));
            $apellido = Texto::nombrePropio($fila['apellidos'] ?? ($fila['apellido'] ?? ''));
            $grado = $this->normalizarGrado((string) ($fila['grado'] ?? ''));
            $ci = trim((string) ($fila['ci'] ?? ''));
            $complemento = strtoupper(trim((string) ($fila['ci_complemento'] ?? ''))) ?: null;
            $correo = strtolower(trim((string) ($fila['correo'] ?? '')));

            if ($nombre === '' || ! preg_match(self::REGEX_ALFABETICO, $nombre)) {
                $errores[] = "Fila {$n}, columna 'nombres': es obligatorio y solo puede contener letras.";
            }
            if ($apellido === '' || ! preg_match(self::REGEX_ALFABETICO, $apellido)) {
                $errores[] = "Fila {$n}, columna 'apellidos': es obligatorio y solo puede contener letras.";
            }
            if ($grado === null) {
                $errores[] = "Fila {$n}, columna 'grado': usa uno de estos: ".implode(', ', array_keys(Grados::OPCIONES)).'.';
            }
            if (! preg_match(self::REGEX_CARNET, $ci)) {
                $errores[] = "Fila {$n}, columna 'ci': debe ser numérico, entre 5 y 10 dígitos.";
            } elseif (isset($cisEnArchivo[$ci.'|'.$complemento])) {
                $errores[] = "Fila {$n}, columna 'ci': el CI {$ci}".($complemento ? "-{$complemento}" : '')." está repetido en el archivo (fila {$cisEnArchivo[$ci.'|'.$complemento]}).";
            } elseif (Docente::where('ci', $ci)->where(fn ($q) => $complemento === null
                ? $q->whereNull('ci_complemento')->orWhere('ci_complemento', '')
                : $q->where('ci_complemento', $complemento))->exists()) {
                $errores[] = "Fila {$n}, columna 'ci': el CI {$ci}".($complemento ? "-{$complemento}" : '').' ya está registrado en el sistema.';
            } else {
                $cisEnArchivo[$ci.'|'.$complemento] = $n;
            }
            if ($complemento !== null && ! preg_match(self::REGEX_COMPLEMENTO, $complemento)) {
                $errores[] = "Fila {$n}, columna 'ci_complemento': máximo 2 caracteres, letras y/o números.";
            }

            $userId = null;
            if ($correo !== '') {
                if (! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    $errores[] = "Fila {$n}, columna 'correo': {$correo} no es un correo válido.";
                } elseif (isset($correosEnArchivo[$correo])) {
                    $errores[] = "Fila {$n}, columna 'correo': el correo {$correo} está repetido en el archivo (fila {$correosEnArchivo[$correo]}).";
                } else {
                    $correosEnArchivo[$correo] = $n;
                    $cuenta = User::where('email', $correo)->first();
                    if ($cuenta && $cuenta->rol !== 'docente') {
                        $errores[] = "Fila {$n}, columna 'correo': {$correo} ya pertenece a una cuenta que no es de docente.";
                    }
                    $userId = $cuenta?->id;   // si no existe, se crea la cuenta al importar
                }
            }

            $validas[] = [
                'nombre' => $nombre, 'apellido' => $apellido, 'grado' => $grado,
                'ci' => $ci, 'ci_complemento' => $complemento, 'user_id' => $userId, 'correo' => $correo,
            ];
        }

        if ($errores) {
            return back()->withErrors(['importacion' => $errores]);
        }

        $porAvisar = [];   // cuentas nuevas a las que hay que enviar su contraseña (después de guardar todo)

        DB::transaction(function () use ($validas, &$porAvisar) {
            foreach ($validas as $datos) {
                $correo = $datos['correo'];
                unset($datos['correo']);

                if ($correo !== '' && ! $datos['user_id']) {
                    $contrasena = Str::random(10);
                    $usuario = User::create([
                        'name' => trim($datos['nombre'].' '.$datos['apellido']),
                        'nombre' => $datos['nombre'], 'apellido' => $datos['apellido'], 'grado' => $datos['grado'],
                        'email' => $correo, 'password' => $contrasena, 'rol' => 'docente', 'estado' => 'activo',
                    ]);
                    $datos['user_id'] = $usuario->id;
                    $porAvisar[] = [$usuario, $contrasena];
                }

                Docente::create($datos);
            }
        });

        $enviados = 0;
        foreach ($porAvisar as [$usuario, $contrasena]) {
            try {
                Mail::to($usuario->email)->send(new CredencialesUsuario($usuario, $contrasena, false));
                $enviados++;
            } catch (\Throwable $e) {
                Log::warning('No se pudo enviar las credenciales al docente '.$usuario->email.': '.$e->getMessage());
            }
        }

        $mensaje = 'Se importaron '.count($validas).' docentes correctamente.';
        if ($porAvisar) {
            $mensaje .= ' Se crearon '.count($porAvisar).' cuenta(s) de acceso y se enviaron '.$enviados.' correo(s) con las credenciales.'
                .($enviados < count($porAvisar) ? ' Los que no recibieron correo pueden pedir su contraseña desde "¿Olvidó su contraseña?".' : '');
        }

        return back()->with('success', $mensaje);
    }

    /** "lic", "Ing." o "doctor" -> el valor oficial de Grados::OPCIONES (null si no se reconoce). */
    private function normalizarGrado(string $texto): ?string
    {
        $clave = LectorTabla::normalizarColumna($texto);
        if ($clave === '') {
            return null;
        }

        foreach (array_keys(Grados::OPCIONES) as $oficial) {
            if (LectorTabla::normalizarColumna($oficial) === $clave) {
                return $oficial;
            }
        }

        return [
            'lic' => 'Licenciado(a)', 'licenciado' => 'Licenciado(a)', 'licenciada' => 'Licenciado(a)',
            'ing' => 'Ingeniero(a)', 'ingeniero' => 'Ingeniero(a)', 'ingeniera' => 'Ingeniero(a)',
            'dr' => 'Doctor(a)', 'dra' => 'Doctor(a)', 'doctor' => 'Doctor(a)', 'doctora' => 'Doctor(a)',
            'mg' => 'Magíster', 'msc' => 'Magíster', 'magister' => 'Magíster',
            'tec' => 'Técnico', 'tecnico' => 'Técnico', 'bach' => 'Bachiller',
        ][$clave] ?? null;
    }

    private function validar(Request $request, ?Docente $actual = null): array
    {
        $request->merge([
            'nombre' => Texto::nombrePropio($request->input('nombre')),
            'apellido' => Texto::nombrePropio($request->input('apellido')),
            'ci_complemento' => strtoupper(trim((string) $request->input('ci_complemento'))) ?: null,
            'user_id' => $request->input('user_id') ?: null,
        ]);

        return $request->validate([
            'nombre' => ['required', 'string', 'max:80', 'regex:'.self::REGEX_ALFABETICO],
            'apellido' => ['required', 'string', 'max:80', 'regex:'.self::REGEX_ALFABETICO],
            'grado' => ['required', Rule::in(array_keys(Grados::OPCIONES))],
            'ci' => [
                'required', 'regex:'.self::REGEX_CARNET,
                // Dos personas pueden tener el mismo número de CI con complementos distintos (TC-051 / TC-058):
                // solo es duplicado si coinciden el número Y el complemento.
                function ($atributo, $valor, $fallar) use ($request, $actual) {
                    $complemento = $request->input('ci_complemento');
                    $existe = Docente::where('ci', $valor)
                        ->where(fn ($q) => $complemento === null
                            ? $q->whereNull('ci_complemento')->orWhere('ci_complemento', '')
                            : $q->where('ci_complemento', $complemento))
                        ->when($actual, fn ($q) => $q->where('id', '<>', $actual->id))
                        ->exists();
                    if ($existe) {
                        $fallar('Ya existe un docente con ese CI y complemento.');
                    }
                },
            ],
            'ci_complemento' => ['nullable', 'regex:'.self::REGEX_COMPLEMENTO],
            'correo' => ['nullable', 'email', 'max:150'],
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('rol', 'docente')],
        ], [
            'nombre.regex' => 'El nombre solo puede contener letras.',
            'apellido.regex' => 'El apellido solo puede contener letras.',
            'ci.regex' => 'El carnet debe ser numérico, entre 5 y 10 dígitos.',
            'ci.unique' => 'Ya existe un docente con ese CI.',
            'ci_complemento.regex' => 'El complemento admite máximo 2 caracteres (letras y/o números).',
        ]);
    }
}
