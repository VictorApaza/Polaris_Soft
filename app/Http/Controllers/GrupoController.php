<?php

namespace App\Http\Controllers;

use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GrupoController extends Controller
{
    public function index()
    {
        $grupos = Grupo::with(['materia', 'docente'])->orderBy('nombre')->get();
        $materias = Materia::orderBy('nombre')->get();
        $docentes = Docente::orderBy('nombre')->get();

        return view('grupos.index', compact('grupos', 'materias', 'docentes'));
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);

        Grupo::create($data);

        return back()->with('success', 'Grupo registrado correctamente.');
    }

    public function update(Request $request, Grupo $grupo)
    {
        $data = $this->validar($request, $grupo);

        $grupo->update($data);

        return back()->with('success', 'Grupo actualizado correctamente.');
    }

    public function destroy(Grupo $grupo)
    {
        $grupo->delete();
        return back()->with('success', 'Grupo eliminado.');
    }

    /**
     * Bug 1-1 (Sprint 5): no puede haber dos grupos con el mismo nombre dentro de una misma materia
     * (sin importar mayúsculas ni espacios de más).
     */
    private function validar(Request $request, ?Grupo $actual = null): array
    {
        $request->merge(['nombre' => preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre')))]);

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:50'],
            'materia_id' => ['required', 'exists:materias,id'],
            'docente_id' => ['nullable', 'exists:docentes,id'],
        ]);

        $repetido = Grupo::where('materia_id', $data['materia_id'])
            ->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower($data['nombre'])])
            ->when($actual, fn ($q) => $q->where('id', '<>', $actual->id))
            ->exists();

        if ($repetido) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'nombre' => 'Ya existe un grupo con este nombre en la materia seleccionada.',
            ]);
        }

        return $data;
    }
}
