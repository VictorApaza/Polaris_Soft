@extends('layouts.app')
@section('title', 'Auxiliares de control')

@section('content')
    <nav class="crumb" aria-label="Ruta">
        <a href="{{ url('/dashboard') }}">Inicio</a> › <a href="{{ route('examenes.index') }}">Exámenes</a> › <b>Auxiliares de control</b>
    </nav>

    <div class="head">
        <div>
            <h1>Auxiliares de control</h1>
            <p>{{ $examen->nombre }} · {{ $examen->carrera }} · {{ $examen->fecha->format('d/m/Y') }} {{ $examen->hora }} · Aula {{ $examen->ambiente }}</p>
            <p style="margin-top:2px">Solo se puede asignar personal de control activo. Ellos verán este examen en su inicio para verificar ingresos.</p>
        </div>
    </div>

    @include('partials.flash')
    @if ($errors->any()) <div class="flash err" role="alert">{{ $errors->first() }}</div> @endif

    <section class="card" style="margin-top:18px;padding:16px">
        <form method="POST" action="{{ route('examenes.auxiliares.store', $examen) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div class="field" style="min-width:260px;flex:1">
                <label for="aux-user">Personal de control</label>
                <select id="aux-user" name="user_id" required>
                    <option value="">Elige una persona…</option>
                    @foreach ($disponibles as $u)
                        <option value="{{ $u->id }}">{{ $u->name }} · {{ $u->email }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn" type="submit" @disabled($disponibles->isEmpty())>Asignar como auxiliar</button>
        </form>
        @if ($disponibles->isEmpty())
            <p class="muted" style="margin-top:10px">No hay más personal de control activo para asignar. El administrador puede crear cuentas con ese rol.</p>
        @endif
    </section>

    <section class="card" style="margin-top:18px">
        <div class="scroll">
            <table>
                <thead><tr><th>Auxiliar</th><th>Correo</th><th class="t-right">Acción</th></tr></thead>
                <tbody>
                @forelse ($asignados as $u)
                    <tr>
                        <td class="strong">{{ $u->name }}</td>
                        <td>{{ $u->email }}</td>
                        <td class="t-right">
                            <form method="POST" action="{{ route('examenes.auxiliares.destroy', [$examen, $u]) }}">
                                @csrf @method('DELETE')
                                <button class="btn-mini" type="submit">Quitar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">Todavía no hay auxiliares asignados a este examen.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="foot"><span>{{ $asignados->count() }} auxiliar(es)</span></div>
    </section>
@endsection
