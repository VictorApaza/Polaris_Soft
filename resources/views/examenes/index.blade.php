@extends('layouts.app')
@section('title', 'Exámenes')

@section('content')
    <div class="head" style="align-items:center">
        <nav class="crumb" aria-label="Ruta"><a href="{{ url('/dashboard') }}">Inicio</a> › <b>Exámenes</b></nav>
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
            <span class="chip"><span class="dot"></span> Periodo académico vigente</span>
            <button type="button" class="btn" id="btn-nuevo-examen"><svg class="i"><use href="#i-plus"/></svg> Nuevo examen</button>
        </div>
    </div>

    @if (session('status')) <div class="flash" role="status">{{ session('status') }}</div> @endif
    @if (session('warning')) <div class="flash warn" role="alert">{{ session('warning') }}</div> @endif
    @if (session('error')) <div class="flash err" role="alert">{{ session('error') }}</div> @endif
    @if ($carreras->isEmpty())
        <div class="flash" role="status">
            No hay carreras registradas. Registre al menos un estudiante con carrera o asigne una carrera a una
            <a href="{{ route('materias.index') }}">asignatura</a> para habilitar este formulario.
        </div>
    @endif

    <section class="hero">
        <div>
            <span class="kicker">Módulo del docente</span>
            <h1>Gestión de exámenes</h1>
            <p>Registrar y administrar los exámenes programados, normas de admisión y directrices de control de acceso al aula.</p>
        </div>
        <div class="mini-stats">
            <div><small>Fechas programadas</small><strong>{{ $stats['programados'] }}</strong> <span class="muted" style="font-size:11px">activas</span></div>
            <div><small>Ambientes en uso</small><strong class="g">{{ str_pad($stats['ambientes'], 2, '0', STR_PAD_LEFT) }}</strong> <span class="muted" style="font-size:11px">aulas</span></div>
        </div>
    </section>

    <form class="toolbar" method="GET" action="{{ route('examenes.index') }}" style="margin-top:16px">
        <label class="search">
            <svg class="i"><use href="#i-search"/></svg>
            <input type="search" name="buscar" value="{{ request('buscar') }}" placeholder="Buscar asignatura, código o carrera…" aria-label="Buscar examen">
        </label>
        <select name="estado" aria-label="Estado" onchange="this.form.submit()">
            <option value="">Todos los estados</option>
            @foreach (\App\Models\Examen::ESTADOS as $v => $t)
                <option value="{{ $v }}" @selected(request('estado') === $v)>{{ $t }}</option>
            @endforeach
        </select>
        <select name="ambiente" aria-label="Ambiente" onchange="this.form.submit()">
            <option value="">Todos los ambientes</option>
            @foreach ($ambientes as $a)
                <option value="{{ $a->nombre }}" @selected(request('ambiente') === $a->nombre)>{{ $a->nombre }}</option>
            @endforeach
        </select>
    </form>

    <section class="card" style="margin-top:16px">
        <div class="scroll">
            <table>
                <thead>
                    <tr>
                        <th>Asignatura / Carrera</th><th>Fecha</th><th>Hora inicio</th><th>Duración</th>
                        <th>Ambiente / Aula</th><th>Capacidad / Asign.</th><th>Estado</th>
                        <th class="t-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($examenes as $e)
                    @php
                        $payload = [
                            'asignatura_id' => $e->asignatura_id, 'carrera' => $e->carrera,
                            'fecha' => $e->fecha->format('Y-m-d'), 'hora_inicio' => $e->hora,
                            'duracion_min' => $e->duracion_min, 'ambiente' => $e->ambiente,
                            'capacidad' => $e->capacidad, 'estado' => $e->estado,
                            'normas_admision' => $e->normas_admision, 'normas_salida' => $e->normas_salida,
                        ];
                        $url = route('examenes.update', $e);
                        $asig = $e->asignados;
                        $pct = $e->capacidad > 0 ? min(100, round($asig * 100 / $e->capacidad)) : 0;
                    @endphp
                    <tr>
                        <td class="strong">{{ $e->asignatura->nombre ?? $e->materia->nombre ?? '—' }}
                            <span class="sub">{{ $e->asignatura?->codigo ?? $e->materia?->sigla }}{{ $e->carrera ? ' · '.$e->carrera : '' }}</span>
                            @if (isset($conflictos[$e->id]))
                                <span class="sub aviso-cruce">⚠ {{ $conflictos[$e->id] }} estudiante(s) tienen otro examen a esta misma hora</span>
                            @endif</td>
                        <td class="num">{{ $e->fecha->format('d/m/Y') }}</td>
                        <td class="num">{{ $e->hora }}</td>
                        <td class="num">{{ $e->duracion_min }} min</td>
                        <td><span class="place"><svg class="i sm"><use href="#i-building"/></svg>{{ $e->ambiente }}</span></td>
                        <td style="min-width:150px">
                            <div class="cap">{{ $asig }} <span>/ {{ $e->capacidad }}</span></div>
                            <div class="bar"><i class="{{ $e->estado === 'abierto' ? 'g' : '' }}" style="width:{{ $pct }}%"></i></div>
                        </td>
                        <td><span class="badge {{ $e->estado }}">{{ \App\Models\Examen::ESTADOS[$e->estado] ?? $e->estado }}</span></td>
                        <td>
                            <div class="actions">
                                <button type="button" class="icon-btn" title="Ver" aria-label="Ver"
                                        data-edit="{{ json_encode($payload) }}" data-url="{{ $url }}" data-id="{{ $e->id }}" data-mode="ver">
                                    <svg class="i"><use href="#i-eye"/></svg></button>
                                <a class="icon-btn" href="{{ route('habilitaciones.index', $e) }}" title="Estudiantes habilitados" aria-label="Estudiantes habilitados">
                                    <svg class="i"><use href="#i-students"/></svg></a>
                                <a class="icon-btn" href="{{ route('examenes.auxiliares', $e) }}" title="Auxiliares de control" aria-label="Auxiliares de control">
                                    <svg class="i"><use href="#i-users"/></svg></a>
                                <a class="icon-btn" href="{{ route('examenes.aulas', $e) }}" title="Dividir en aulas" aria-label="Dividir en aulas">
                                    <svg class="i"><use href="#i-exams"/></svg></a>
                                <button type="button" class="icon-btn" title="Cambiar aula (avisa a los estudiantes)" aria-label="Cambiar aula"
                                        data-cambiar-aula data-url="{{ route('examenes.cambiar-ambiente', $e) }}" data-nombre="{{ $e->nombre }}" data-actual="{{ $e->ambiente }}"
                                        @disabled($e->cerrado)>
                                    <svg class="i"><use href="#i-building"/></svg></button>
                                <button type="button" class="icon-btn" title="Editar" aria-label="Editar"
                                        data-edit="{{ json_encode($payload) }}" data-url="{{ $url }}" data-id="{{ $e->id }}" @disabled($e->estado === 'finalizado')>
                                    <svg class="i"><use href="#i-edit"/></svg></button>
                                <form method="POST" action="{{ $url }}">
                                    @csrf @method('DELETE')
                                    <button class="icon-btn danger" type="button" title="Eliminar" aria-label="Eliminar"
                                            onclick="confirmarEliminar(this.closest('form'), '¿Eliminar este examen? Esta acción no se puede deshacer.')">
                                        <svg class="i"><use href="#i-trash"/></svg></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">No hay exámenes con esos filtros.
                        <a href="{{ route('examenes.index') }}">Limpiar filtros</a></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="foot">
            <p>Mostrando {{ $examenes->firstItem() ?? 0 }}–{{ $examenes->lastItem() ?? 0 }} de {{ $examenes->total() }} exámenes registrados</p>
            @if ($examenes->hasPages())
                @php $actual = $examenes->currentPage(); $ultima = $examenes->lastPage(); @endphp
                <nav class="pager" aria-label="Paginación">
                    @if ($examenes->onFirstPage()) <span class="disabled">‹</span>
                    @else <a href="{{ $examenes->previousPageUrl() }}" aria-label="Anterior">‹</a> @endif
                    @foreach (range(max(1, $actual - 2), min($ultima, $actual + 2)) as $p)
                        @if ($p === $actual) <span class="current" aria-current="page">{{ $p }}</span>
                        @else <a href="{{ $examenes->url($p) }}">{{ $p }}</a> @endif
                    @endforeach
                    @if ($examenes->hasMorePages()) <a href="{{ $examenes->nextPageUrl() }}" aria-label="Siguiente">›</a>
                    @else <span class="disabled">›</span> @endif
                </nav>
            @endif
        </div>
    </section>

    <div class="protocol">
        <svg class="i"><use href="#i-shield"/></svg>
        <div><b>Protocolo de asignación automática</b>
            Al registrar un examen, el sistema vincula a los estudiantes inscritos en la asignatura según las asignaciones
            (materia, grupo y docente) configuradas, y valida la capacidad del ambiente.</div>
    </div>

    {{-- ================= MODAL: registrar / editar examen ================= --}}
    <dialog id="modal-examen">
        <form method="POST" action="{{ route('examenes.store') }}">
            @csrf
            <input type="hidden" name="_method" value="PUT" disabled>
            <input type="hidden" name="_form" value="examen">
            <input type="hidden" name="_editing" value="{{ old('_editing') }}">

            <div class="m-head">
                <span class="ic"><svg class="i"><use href="#i-exams"/></svg></span>
                <div><b data-title>Registrar examen</b><small>Fecha / Programación de evaluación masiva</small></div>
                <button type="button" class="icon-btn x" aria-label="Cerrar" onclick="this.closest('dialog').dataset.closeMode='cancel'; this.closest('dialog').close();"><svg class="i"><use href="#i-x"/></svg></button>
            </div>

            <div class="m-body">
                <div class="row2">
                    <div class="field">
                        <label for="x-carrera">Carrera <span class="req">*</span></label>
                        <select id="x-carrera" name="carrera" required>
                            <option value="">Seleccione carrera…</option>
                            @foreach ($carreras as $carrera)
                                <option value="{{ $carrera }}" @selected(old('carrera') === $carrera)>{{ $carrera }}</option>
                            @endforeach
                        </select>
                        @if ($carreras->isEmpty())
                            <p class="err">Aún no hay carreras disponibles: primero asigna materias a los estudiantes (Estudiantes → Asignar materia, grupo y docente).</p>
                        @endif
                        @error('carrera')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="x-asignatura">Asignatura <span class="req">*</span></label>
                        <select id="x-asignatura" name="asignatura_id" required>
                            <option value="">Seleccione primero una carrera…</option>
                        </select>
                        @error('asignatura_id')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="row2">
                    <div class="field">
                        <label for="x-fecha">Fecha <span class="req">*</span></label>
                        <input id="x-fecha" type="date" name="fecha" value="{{ old('fecha') }}" min="{{ now()->toDateString() }}" required>
                        @error('fecha')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="x-hora">Hora de inicio <span class="req">*</span></label>
                        <input id="x-hora" type="time" name="hora_inicio" value="{{ old('hora_inicio') }}" required>
                        @error('hora_inicio')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="row2">
                    <div class="field">
                        <label for="x-dur">Duración (minutos) <span class="req">*</span></label>
                        <input id="x-dur" type="number" name="duracion_min" min="15" max="480" step="5" value="{{ old('duracion_min', 90) }}" data-default="90" required>
                        @error('duracion_min')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="x-amb">Ambiente / Aula <span class="req">*</span></label>
                        <input id="x-amb-buscar" type="search" placeholder="Buscar aula por nombre, ubicación o capacidad…" autocomplete="off" aria-label="Buscar ambiente" style="margin-bottom:6px">
                        <select id="x-amb" name="ambiente" required>
                            <option value="">Seleccione un ambiente…</option>
                            @foreach ($ambientes as $ambiente)
                                <option value="{{ $ambiente->nombre }}" data-capacidad="{{ $ambiente->capacidad }}" data-buscar="{{ mb_strtolower($ambiente->nombre.' '.$ambiente->ubicacion.' '.$ambiente->capacidad) }}" @selected(old('ambiente') === $ambiente->nombre)>{{ $ambiente->nombre }} · cap. {{ $ambiente->capacidad }}{{ $ambiente->ubicacion ? ' · '.$ambiente->ubicacion : '' }}</option>
                            @endforeach
                        </select>
                        @error('ambiente')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="row2">
                    <div class="field">
                        <label for="x-cap">Capacidad del ambiente <span class="req">*</span></label>
                        <input id="x-cap" type="number" name="capacidad" min="1" max="5000" value="{{ old('capacidad') }}" placeholder="Se completa al seleccionar un ambiente…" readonly required>
                        @error('capacidad')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="x-estado">Estado <span class="req">*</span></label>
                        <select id="x-estado" name="estado" data-default="programado" required>
                            @foreach (\App\Models\Examen::ESTADOS as $v => $t)
                                <option value="{{ $v }}" @selected(old('estado', 'programado') === $v)>{{ $t }}</option>
                            @endforeach
                        </select>
                        @error('estado')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="field">
                    <label for="x-adm">Normas generales de admisión <i>Por defecto</i></label>
                    <textarea id="x-adm" name="normas_admision" rows="3" placeholder="Presentar CI físico original y Credencial Universitaria vigente 15 minutos antes de la hora señalada.">{{ old('normas_admision') }}</textarea>
                    @error('normas_admision')<p class="err">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="x-sal">Normas particulares de salida <i>Opcional</i></label>
                    <textarea id="x-sal" name="normas_salida" rows="3" placeholder="Se permite el uso de calculadora científica no programable. Prohibido el uso de celulares.">{{ old('normas_salida') }}</textarea>
                    @error('normas_salida')<p class="err">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="m-foot">
                <button type="button" class="btn ghost" onclick="this.closest('dialog').dataset.closeMode='cancel'; this.closest('dialog').close();">Cancelar</button>
                <button type="submit" class="btn" data-submit><svg class="i sm"><use href="#i-check"/></svg> Guardar examen</button>
            </div>
        </form>
    </dialog>

    {{-- ================= MODAL: cambiar el aula del examen y avisar a los estudiantes ================= --}}
    <dialog id="modal-cambiar-aula">
        <form method="POST" id="form-cambiar-aula" action="#">
            @csrf
            <div class="m-head">
                <span class="ic"><svg class="i"><use href="#i-building"/></svg></span>
                <div><b>Cambiar el aula del examen</b><small id="ca-nombre"></small></div>
                <button type="button" class="icon-btn x" aria-label="Cerrar" onclick="this.closest('dialog').close()"><svg class="i"><use href="#i-x"/></svg></button>
            </div>
            <div class="m-body">
                <p class="muted" style="margin-bottom:10px">Aula actual: <b id="ca-actual"></b>. Los estudiantes reciben un correo y el aviso aparece en su portal.</p>
                <div class="field">
                    <label for="ca-buscar">Buscar aula</label>
                    <input id="ca-buscar" type="search" placeholder="Nombre, ubicación o capacidad…" autocomplete="off">
                </div>
                <div class="field">
                    <label for="ca-ambiente">Nueva aula <span class="req">*</span></label>
                    <select id="ca-ambiente" name="ambiente" required>
                        <option value="">Seleccione el aula…</option>
                        @foreach ($ambientes as $ambiente)
                            <option value="{{ $ambiente->nombre }}" data-buscar="{{ mb_strtolower($ambiente->nombre.' '.$ambiente->ubicacion.' '.$ambiente->capacidad) }}">{{ $ambiente->nombre }} · cap. {{ $ambiente->capacidad }}{{ $ambiente->ubicacion ? ' · '.$ambiente->ubicacion : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="ca-motivo">Motivo <i>opcional, se lo mostramos al estudiante</i></label>
                    <textarea id="ca-motivo" name="motivo" rows="2" maxlength="500" placeholder="Ej.: el aula tiene un problema con la luz."></textarea>
                </div>
            </div>
            <div class="m-foot">
                <button type="button" class="btn ghost" onclick="this.closest('dialog').close()">Cancelar</button>
                <button type="submit" class="btn"><svg class="i sm"><use href="#i-check"/></svg> Cambiar y avisar</button>
            </div>
        </form>
    </dialog>
@endsection

@push('scripts')
<script>
    const MODAL = 'modal-examen';
    const selCarrera = document.getElementById('x-carrera');
    const selAsignatura = document.getElementById('x-asignatura');
    const selAmbiente = document.getElementById('x-amb');
    const inCapacidad = document.getElementById('x-cap');
    const asignaturas = @json($asignaturas);

    function actualizarCapacidad() {
        inCapacidad.value = selAmbiente.selectedOptions[0]?.dataset.capacidad || '';
    }

    selAmbiente.addEventListener('change', actualizarCapacidad);

    /** Buscador de aulas: deja en la lista solo las que coinciden (siempre conserva la elegida). */
    function buscadorDeSelect(input, select) {
        const todas = Array.from(select.options).map(o => o.cloneNode(true));
        const aplicar = () => {
            const q = input.value.trim().toLowerCase();
            const elegida = select.value;
            select.replaceChildren(...todas.filter(o => o.value === '' || o.value === elegida || q === '' || (o.dataset.buscar || '').includes(q)).map(o => o.cloneNode(true)));
            select.value = elegida;
        };
        input.addEventListener('input', aplicar);
        return { reiniciar() { input.value = ''; aplicar(); } };
    }
    const buscadorAula = buscadorDeSelect(document.getElementById('x-amb-buscar'), selAmbiente);
    document.getElementById('modal-examen').addEventListener('close', () => buscadorAula.reiniciar());

    const dlgAula = document.getElementById('modal-cambiar-aula');
    const buscadorCambio = buscadorDeSelect(document.getElementById('ca-buscar'), document.getElementById('ca-ambiente'));
    document.querySelectorAll('[data-cambiar-aula]').forEach(b => b.addEventListener('click', () => {
        document.getElementById('form-cambiar-aula').action = b.dataset.url;
        document.getElementById('ca-nombre').textContent = b.dataset.nombre;
        document.getElementById('ca-actual').textContent = b.dataset.actual;
        document.getElementById('ca-motivo').value = '';
        buscadorCambio.reiniciar();
        document.getElementById('ca-ambiente').value = '';
        dlgAula.showModal();
    }));

    function filtrarAsignaturas(asignaturaId = selAsignatura.value) {
        const carrera = selCarrera.value;
        const disponibles = asignaturas.filter(asignatura =>
            carrera !== '' && (!asignatura.carrera || asignatura.carrera === carrera)
        );
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = !carrera
            ? 'Seleccione primero una carrera…'
            : disponibles.length
                ? 'Seleccione asignatura…'
                : 'No hay asignaturas para esta carrera';

        selAsignatura.replaceChildren(placeholder);
        disponibles.forEach(asignatura => {
            const option = document.createElement('option');
            option.value = asignatura.id;
            option.textContent = `${asignatura.codigo} — ${asignatura.nombre}`;
            selAsignatura.append(option);
        });
        selAsignatura.disabled = carrera === '' || disponibles.length === 0;
        selAsignatura.value = disponibles.some(asignatura => asignatura.id === String(asignaturaId))
            ? String(asignaturaId)
            : '';
    }

    function asignaturaGuardada() {
        try {
            const estado = JSON.parse(sessionStorage.getItem('dialog-state:' + MODAL) || '{}');
            return estado.asignatura_id || '';
        } catch {
            return '';
        }
    }

    selCarrera.addEventListener('change', () => {
        filtrarAsignaturas('');
    });

    document.getElementById('btn-nuevo-examen').addEventListener('click', () => {
        const asignaturaGuardadaId = asignaturaGuardada();
        abrirForm(MODAL, { url: '{{ route('examenes.store') }}', method: 'POST', title: 'Registrar examen' });
        filtrarAsignaturas(asignaturaGuardadaId);
        actualizarCapacidad();
    });

    document.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => {
        const ver = b.dataset.mode === 'ver';
        abrirForm(MODAL, {
            url: b.dataset.url, method: 'PUT', editing: b.dataset.id, ro: ver,
            values: JSON.parse(b.dataset.edit), title: ver ? 'Detalle del examen' : 'Editar examen',
        });
        filtrarAsignaturas(JSON.parse(b.dataset.edit).asignatura_id);
        actualizarCapacidad();
    }));

    @if ($errors->any() && old('_form') === 'examen')
        abrirForm(MODAL, {
            keep: true,
            url: '{{ old('_editing') ? url('examenes/'.old('_editing')) : route('examenes.store') }}',
            method: '{{ old('_editing') ? 'PUT' : 'POST' }}',
            title: '{{ old('_editing') ? 'Editar examen' : 'Registrar examen' }}',
        });
        filtrarAsignaturas('{{ old('asignatura_id') }}');
        actualizarCapacidad();
    @endif
</script>
@endpush
