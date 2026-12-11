@extends('layouts.app')
@section('title', 'Dividir en aulas')

@section('content')
    <nav class="crumb" aria-label="Ruta">
        <a href="{{ url('/dashboard') }}">Inicio</a> › <a href="{{ route('examenes.index') }}">Exámenes</a> › <b>Dividir en aulas</b>
    </nav>

    <div class="head">
        <div>
            <h1>Dividir en aulas</h1>
            <p>{{ $examen->nombre }}{{ $examen->carrera ? ' · '.$examen->carrera : '' }} · {{ $examen->fecha->format('d/m/Y') }} {{ $examen->hora }} · Aula principal: {{ $examen->ambiente }}</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn ghost" href="{{ route('habilitaciones.index', $examen) }}">Habilitados</a>
            <a class="btn ghost" href="{{ route('examenes.index') }}">‹ Volver a exámenes</a>
        </div>
    </div>

    @include('partials.flash')
    @if ($errors->any())
        <div class="flash err" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="aviso info" role="note">
        Se reparte a los <b>{{ $estudiantes->count() }}</b> estudiante(s) habilitados en orden alfabético por apellido (si todavía no hay habilitados, a todos los inscritos).
        Cada estudiante verá su aula en su portal y recibirá un correo; el personal de control verificará que entre al aula que le tocó.
    </div>

    {{-- ================= REPARTO ACTUAL ================= --}}
    @if ($dividido)
        <section class="seccion">
            <h2>Reparto actual</h2>
            <div class="card">
                <div class="scroll">
                    <table>
                        <thead><tr><th>Aula</th><th>Ubicación</th><th class="t-right">Estudiantes</th><th class="t-right">Capacidad</th><th>Apellidos</th></tr></thead>
                        <tbody>
                        @foreach ($resumen as $r)
                            <tr>
                                <td class="strong">{{ $r['nombre'] }}</td>
                                <td>{{ $r['ubicacion'] ?: '—' }}</td>
                                <td class="num t-right">{{ $r['cantidad'] }}</td>
                                <td class="num t-right">{{ $r['capacidad'] }}</td>
                                <td>{{ $r['desde'] }} — {{ $r['hasta'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="foot">
                    <span>{{ array_sum(array_column($resumen, 'cantidad')) }} estudiante(s) en {{ count($resumen) }} aula(s)</span>
                    <form method="POST" action="{{ route('examenes.aulas.deshacer', $examen) }}" onsubmit="return confirm('¿Deshacer la división? Todos volverán al aula principal del examen.')">
                        @csrf @method('DELETE')
                        <button class="btn ghost" type="submit">Deshacer la división</button>
                    </form>
                </div>
            </div>
        </section>
    @endif

    {{-- ================= DIVIDIR ================= --}}
    <section class="seccion">
        <h2>{{ $dividido ? 'Volver a repartir' : 'Elegir las aulas' }}</h2>
        <form class="card" method="POST" action="{{ route('examenes.aulas.dividir', $examen) }}" style="padding:18px;display:grid;gap:14px">
            @csrf
            <div class="field">
                <label for="buscar-aula">Buscar aula <i>por nombre, ubicación o capacidad</i></label>
                <input id="buscar-aula" type="search" placeholder="Ej.: 101, Edificio, 40…" autocomplete="off">
            </div>

            <div class="scroll" style="max-height:300px;overflow:auto">
                <table id="tabla-aulas">
                    <thead><tr><th style="width:36px"></th><th>Aula</th><th>Ubicación</th><th class="t-right">Capacidad</th><th>Disponibilidad</th></tr></thead>
                    <tbody>
                    @foreach ($ambientes as $a)
                        @php $ocupada = $ocupadas[$a->id] ?? null; @endphp
                        <tr data-aula data-texto="{{ mb_strtolower($a->nombre.' '.$a->ubicacion.' '.$a->capacidad) }}">
                            <td><input type="checkbox" name="ambientes[]" value="{{ $a->id }}" data-cap="{{ $a->capacidad }}" @disabled($ocupada) @checked(in_array($a->id, (array) old('ambientes', []), true))></td>
                            <td class="strong">{{ $a->nombre }}</td>
                            <td>{{ $a->ubicacion ?: '—' }}</td>
                            <td class="num t-right">{{ $a->capacidad }}</td>
                            <td>@if ($ocupada)<span class="badge inhabilitado">Ocupada: {{ $ocupada }}</span>@else<span class="badge activo">Libre</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted" id="resumen-cap">Aulas marcadas: 0 · Lugares: 0 · Estudiantes: {{ $estudiantes->count() }}</p>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;align-items:end">
                <div class="field">
                    <label for="modo">Cómo repartir</label>
                    <select id="modo" name="modo">
                        @foreach ($modos as $valor => $texto)
                            <option value="{{ $valor }}" @selected(old('modo', 'capacidad') === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                <label style="display:flex;gap:8px;align-items:center"><input type="hidden" name="notificar" value="0"><input type="checkbox" name="notificar" value="1" checked> Avisar por correo a cada estudiante su aula</label>
            </div>
            <div><button class="btn" type="submit" @disabled($estudiantes->isEmpty())><svg class="i sm"><use href="#i-check"/></svg> {{ $dividido ? 'Repartir de nuevo' : 'Dividir en aulas' }}</button></div>
        </form>
    </section>

    {{-- ================= ESTUDIANTES Y SU AULA ================= --}}
    <section class="seccion" data-live-region="estudiantes-aula">
        <h2>Estudiantes y su aula <span class="n">{{ $estudiantes->count() }}</span></h2>
        <div class="card">
            <div style="padding:12px 16px">
                <input id="buscar-est" type="search" placeholder="Buscar por nombre, apellido o código…" autocomplete="off" style="width:100%;max-width:420px;padding:10px 12px;border:1px solid var(--line);border-radius:9px">
            </div>
            <div class="scroll">
                <table>
                    <thead><tr><th>Código</th><th>Estudiante</th><th>Aula</th><th class="t-right">Cambiar de aula</th></tr></thead>
                    <tbody>
                    @forelse ($estudiantes as $e)
                        @php $amb = $asignaciones->get($e->id_estudiante); @endphp
                        <tr data-est data-texto="{{ mb_strtolower($e->apellidos.' '.$e->nombres.' '.$e->codigo_universitario) }}">
                            <td class="num">{{ $e->codigo_universitario }}</td>
                            <td class="strong">{{ $e->apellidos }}, {{ $e->nombres }}</td>
                            <td>{{ $amb ? ($ambientes->firstWhere('id', $amb)->nombre ?? '—') : $examen->ambiente.' (principal)' }}</td>
                            <td class="t-right">
                                @if ($dividido)
                                    <form method="POST" action="{{ route('examenes.aulas.mover', $examen) }}" style="display:inline-flex;gap:6px">
                                        @csrf
                                        <input type="hidden" name="estudiante_id" value="{{ $e->id_estudiante }}">
                                        <select name="ambiente_id" aria-label="Nueva aula de {{ $e->apellidos }}">
                                            @foreach ($resumen as $r)
                                                <option value="{{ $r['ambiente_id'] }}" @selected($amb === $r['ambiente_id'])>{{ $r['nombre'] }}</option>
                                            @endforeach
                                        </select>
                                        <button class="link-btn ok" type="submit">Pasar</button>
                                    </form>
                                @else
                                    <span class="muted">Divide primero el examen</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty">Todavía no hay estudiantes para repartir. Habilítalos primero.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
<script>
(function () {
    const filtrar = (inputId, selector) => {
        const input = document.getElementById(inputId);
        const aplicar = () => {
            const q = (input?.value || '').trim().toLowerCase();
            document.querySelectorAll(selector).forEach(tr => { tr.hidden = q !== '' && !tr.dataset.texto.includes(q); });
        };
        input?.addEventListener('input', aplicar);
        document.addEventListener('live:actualizado', aplicar);
        aplicar();
    };
    filtrar('buscar-aula', 'tr[data-aula]');
    filtrar('buscar-est', 'tr[data-est]');

    const total = {{ $estudiantes->count() }};
    const resumen = document.getElementById('resumen-cap');
    const actualizar = () => {
        const marcadas = [...document.querySelectorAll('input[name="ambientes[]"]:checked')];
        const lugares = marcadas.reduce((s, c) => s + parseInt(c.dataset.cap || '0', 10), 0);
        resumen.textContent = 'Aulas marcadas: ' + marcadas.length + ' · Lugares: ' + lugares + ' · Estudiantes: ' + total + (lugares < total ? ' — faltan ' + (total - lugares) + ' lugares' : '');
        resumen.style.color = lugares < total ? 'var(--danger)' : '';
    };
    document.querySelectorAll('input[name="ambientes[]"]').forEach(c => c.addEventListener('change', actualizar));
    actualizar();

    SciemLive.iniciar({ scope: 'examen', id: {{ $examen->id }} });
})();
</script>
@endpush
