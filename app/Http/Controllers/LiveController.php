<?php

namespace App\Http\Controllers;

use App\Models\Examen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Edición en concurrencia (punto 13): devuelve una "huella" barata de los datos que muestra una pantalla.
 * El navegador la consulta cada pocos segundos (public/js/live.js); si cambió porque otra persona (u otra pestaña)
 * agregó estudiantes, incidencias, habilitaciones, etc., la pantalla recarga solo sus tablas, sin perder lo que
 * el usuario está escribiendo en los buscadores.
 *
 * No devuelve datos: solo un texto que cambia cuando cambia algo.
 */
class LiveController extends Controller
{
    /** GET /live/huella?scope=examen&id=5 | estudiantes | docentes | examenes */
    public function huella(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:examen,estudiantes,docentes,examenes'],
            'id' => ['nullable', 'integer'],
        ]);

        $partes = match ($data['scope']) {
            'examen' => $this->examen($request, (int) ($data['id'] ?? 0)),
            'estudiantes' => $this->estudiantes(),
            'docentes' => $this->docentes(),
            default => $this->examenes(),
        };

        return response()->json(['huella' => sha1(json_encode($partes))])
            ->header('Cache-Control', 'no-store');
    }

    private function examen(Request $request, int $id): array
    {
        $examen = Examen::findOrFail($id);
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');

        return [
            $this->tabla('examenes', 'id', true, fn ($q) => $q->where('id', $id)),
            $this->tabla('habilitacion', 'id_habilitacion', true, fn ($q) => $q->where('examen_id', $id)),
            $this->tabla('ingreso', 'id', false, fn ($q) => $q->where('examen_id', $id)),
            $this->tabla('intento_ingreso', 'id', false, fn ($q) => $q->where('examen_id', $id), 'SUM(CASE WHEN evidencia_path IS NULL THEN 0 ELSE 1 END)'),
            $this->tabla('incidencia', 'id', false, fn ($q) => $q->where('examen_id', $id), "SUM(CASE WHEN estado = 'ABIERTA' THEN 1 ELSE 0 END), SUM(CASE WHEN evidencia_path IS NULL THEN 0 ELSE 1 END)"),
            $this->tabla('expulsion', 'id', false, fn ($q) => $q->where('examen_id', $id)),
            $this->tabla('examen_aula_estudiante', 'id', true, fn ($q) => $q->where('examen_id', $id)),
            $this->tabla('examen_cambio_ambiente', 'id', false, fn ($q) => $q->where('examen_id', $id)),
            // Quién puede ser candidato del examen y en qué estado está (activo, foto) también cambia las listas.
            $this->tabla('estudiante', 'id_estudiante', false, null, "SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END), SUM(CASE WHEN foto_path IS NULL THEN 0 ELSE 1 END)"),
            $this->tabla('estudiante_asignatura', 'id_estudiante', false),
            $this->tabla('asignaciones', 'id', true),
        ];
    }

    private function estudiantes(): array
    {
        return [
            $this->tabla('asignaciones', 'id', true),
            $this->tabla('estudiante', 'id_estudiante', false, null, "SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END), SUM(CASE WHEN foto_path IS NULL THEN 0 ELSE 1 END)"),
            $this->tabla('grupos', 'id', true),
        ];
    }

    private function docentes(): array
    {
        return [
            $this->tabla('docentes', 'id', true),
            $this->tabla('grupos', 'id', true),
            $this->tabla('materias', 'id', true),
        ];
    }

    private function examenes(): array
    {
        return [
            $this->tabla('examenes', 'id', true),
            $this->tabla('habilitacion', 'id_habilitacion', true),
            $this->tabla('examen_cambio_ambiente', 'id', false),
        ];
    }

    /**
     * Resumen barato de una tabla: cuántas filas hay, la última (id o fecha de modificación) y, opcionalmente, otra suma.
     *
     * @param  bool  $conFechas  la tabla tiene updated_at (así también se nota una fila que solo se modificó)
     */
    private function tabla(string $tabla, string $pk, bool $conFechas, ?callable $filtro = null, ?string $extra = null): array
    {
        $columnas = "COUNT(*) as n, MAX({$pk}) as ultimo".($conFechas ? ', MAX(updated_at) as modif' : '');
        if ($extra) {
            $columnas .= ', '.$extra.' as extra';
        }

        $consulta = DB::table($tabla)->selectRaw($columnas);
        if ($filtro) {
            $filtro($consulta);
        }

        return (array) $consulta->first();
    }
}
