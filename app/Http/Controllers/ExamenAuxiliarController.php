<?php

namespace App\Http\Controllers;

use App\Models\Examen;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * TIS 23/11 · El docente asigna personal de control como AUXILIAR de su examen.
 * Solo se pueden asignar cuentas con rol "control" y estado activo; el docente solo gestiona los exámenes de sus materias.
 */
class ExamenAuxiliarController extends Controller
{
    public function index(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);
        $examen->loadMissing(['asignatura', 'materia']);

        $asignados = $examen->auxiliares()->orderBy('users.name')->get();
        $disponibles = User::where('rol', 'control')->where('estado', 'activo')
            ->whereNotIn('id', $asignados->pluck('id'))
            ->orderBy('name')->get();

        return view('examenes.auxiliares', compact('examen', 'asignados', 'disponibles'));
    }

    public function store(Request $request, Examen $examen)
    {
        $this->autorizar($request, $examen);

        $data = $request->validate([
            'user_id' => [
                'required', 'integer',
                Rule::exists('users', 'id')->where('rol', 'control')->where('estado', 'activo'),
            ],
        ], [
            'user_id.required' => 'Elige a la persona de control que será auxiliar.',
            'user_id.exists' => 'Solo se puede asignar personal de control activo como auxiliar.',
        ]);

        $examen->auxiliares()->syncWithoutDetaching([
            $data['user_id'] => ['asignado_por' => $request->user()->id],
        ]);

        return redirect()->route('examenes.auxiliares', $examen)->with('status', 'Auxiliar asignado correctamente.');
    }

    public function destroy(Request $request, Examen $examen, User $usuario)
    {
        $this->autorizar($request, $examen);
        $examen->auxiliares()->detach($usuario->id);

        return redirect()->route('examenes.auxiliares', $examen)->with('status', 'Auxiliar quitado del examen.');
    }

    private function autorizar(Request $request, Examen $examen): void
    {
        abort_unless($examen->permiteA($request->user()), 403, 'Ese examen no es de una de tus materias.');
    }
}
