@extends('layouts.app')
@section('title', 'Mis estudiantes')

@section('content')
    <nav class="crumb" aria-label="Ruta"><a href="{{ url('/dashboard') }}">Inicio</a> › <b>Mis estudiantes</b></nav>

    <div class="head">
        <div>
            <h1>Mis estudiantes</h1>
            <p>Los estudiantes de tus grupos. Busca por nombre, apellido, código o cédula, y ordénalos por apellido.</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <a class="btn ghost" href="{{ route('buscador.index') }}">Buscador con detalle</a>
            <a class="btn" href="{{ route('estudiantes.importar.form') }}"><svg class="i"><use href="#i-plus"/></svg> Importar estudiantes</a>
        </div>
    </div>

    @include('partials.flash')

    @if (! $docente)
        <div class="banner" style="margin-top:20px">
            <span class="ic"><svg class="i"><use href="#i-info"/></svg></span>
            <div><b>Tu cuenta todavía no está vinculada a una ficha de docente</b>
                <small>Pídele al administrador que registre tu ficha de docente con tu mismo nombre y apellido.</small></div>
        </div>
    @else
        @include('partials.importados', ['importados' => $importados, 'examenesDeLaMateria' => $examenesDeLaMateria])

        <form method="GET" action="{{ route('docente.estudiantes') }}" class="toolbar" style="margin-top:20px;padding:14px 16px;align-items:center;background:#fff;border:1px solid var(--line);border-radius:var(--radius);grid-template-columns:1fr auto auto auto">
            <label class="search">
                <svg class="i"><use href="#i-search"/></svg>
                <input type="search" name="buscar" value="{{ request('buscar') }}" placeholder="Nombre, apellido, código o cédula…" aria-label="Buscar estudiante" autocomplete="off">
            </label>
            <select name="materia_id" onchange="this.form.submit()" aria-label="Materia">
                <option value="">Todas las materias</option>
                @foreach ($materias as $m)
                    <option value="{{ $m->id }}" @selected((string) request('materia_id') === (string) $m->id)>{{ $m->sigla ? $m->sigla.' — ' : '' }}{{ $m->nombre }}</option>
                @endforeach
            </select>
            <select name="grupo_id" onchange="this.form.submit()" aria-label="Grupo">
                <option value="">Todos los grupos</option>
                @foreach ($grupos as $g)
                    <option value="{{ $g->id }}" @selected((string) request('grupo_id') === (string) $g->id)>{{ $g->nombre }}{{ $g->materia ? ' · '.($g->materia->sigla ?: $g->materia->nombre) : '' }}</option>
                @endforeach
            </select>
            <select name="orden" onchange="this.form.submit()" aria-label="Orden por apellido">
                <option value="asc" @selected($orden === 'asc')>Apellido A → Z</option>
                <option value="desc" @selected($orden === 'desc')>Apellido Z → A</option>
            </select>
            @if (request('letra'))<input type="hidden" name="letra" value="{{ request('letra') }}">@endif
        </form>

        @if ($letras->isNotEmpty() || request('letra'))
            <div class="chips" aria-label="Filtrar por la letra del apellido">
                <a class="chip {{ request('letra') ? '' : 'activo' }}" href="{{ route('docente.estudiantes', request()->except(['letra', 'page'])) }}">Todas</a>
                @foreach ($letras as $l)
                    <a class="chip {{ strtoupper((string) request('letra')) === $l ? 'activo' : '' }}" href="{{ route('docente.estudiantes', array_merge(request()->except('page'), ['letra' => $l])) }}">{{ $l }}</a>
                @endforeach
            </div>
        @endif

        <div data-live-region="lista">
            <section class="card" style="margin-top:16px">
                <div class="scroll">
                    <table>
                        <thead>
                            <tr><th>Foto</th><th>Código</th><th>Apellidos y nombres</th><th>Cédula</th><th>Materia</th><th>Grupo</th><th>Estado</th><th class="t-right">Detalle</th></tr>
                        </thead>
                        <tbody>
                        @forelse ($filas as $f)
                            <tr>
                                <td>@if ($f->foto_path)<img class="foto sm" src="{{ route('estudiantes.foto', $f->id_estudiante) }}" alt="" loading="lazy">@else<div class="foto-vacia sm">—</div>@endif</td>
                                <td class="num">{{ $f->codigo_universitario }}</td>
                                <td class="strong">{{ $f->apellidos }}, {{ $f->nombres }}<span class="sub">{{ $f->carrera }}</span></td>
                                <td class="num">{{ $f->documento_identidad }}{{ $f->ci_complemento ? '-'.$f->ci_complemento : '' }}</td>
                                <td>{{ $f->sigla ?: $f->materia }}<span class="sub">{{ $f->sigla ? $f->materia : '' }}</span></td>
                                <td>{{ $f->grupo ?: '—' }}</td>
                                <td><span class="badge {{ strtolower($f->estado) }}">{{ ucfirst(strtolower($f->estado)) }}</span></td>
                                <td class="t-right"><a class="link-btn ok" href="{{ route('buscador.show', $f->id_estudiante) }}">Ver detalle</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="empty">No hay estudiantes con esos filtros. Si todavía no tienes, usa «Importar estudiantes».</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="foot"><span>{{ $filas->total() }} estudiante(s)</span><span>{{ $filas->links() }}</span></div>
            </section>
        </div>
    @endif
@endsection

@push('scripts')
<script>SciemLive.iniciar({ scope: 'estudiantes' });</script>
@endpush
