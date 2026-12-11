<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        <meta name="sciem-user" content="{{ auth()->id() }}">
        <meta name="sciem-sw" content="{{ asset('sw.js') }}">
    @endauth
    <title>@yield('title', 'SCIEM') · SCIEM</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/sciem.css') }}">
</head>
<body>
@include('partials.icons')

@php
    $u = auth()->user();
    $es = fn (string ...$roles) => in_array($u->rol, $roles, true);
@endphp

<div class="app">
    <div class="menu-fondo" data-menu-cerrar></div>
    {{-- ================= SIDEBAR ================= --}}
    <aside class="sidebar">
        <div class="brand">
            <span class="logo">S</span>
            <div><b>SCIEM</b><small>Control de Exámenes</small></div>
        </div>

        <nav class="nav" aria-label="Módulos principales">
            <a href="{{ url('/dashboard') }}" @class(['active' => request()->is('*dashboard*')])>
                <svg class="i"><use href="#i-dashboard"/></svg> Inicio</a>

            @if ($es('administrador'))
                @php
                    $rolPedido = request()->routeIs('usuarios.*') ? request('rol') : null;
                    $enUsuarios = request()->routeIs('estudiantes.*', 'docentes.*', 'usuarios.*', 'asignaciones.*');
                @endphp
                <h3>Gestión</h3>
                {{-- Un solo botón "Usuarios" que despliega los tipos de usuario --}}
                <details class="nav-group" @if ($enUsuarios) open @endif>
                    <summary @class(['activo' => $enUsuarios])>
                        <svg class="i"><use href="#i-users"/></svg> Usuarios
                        <svg class="i sm chev"><use href="#i-arrow"/></svg>
                    </summary>
                    <div class="sub-links">
                        <a href="{{ route('estudiantes.index') }}" @class(['active' => request()->routeIs('estudiantes.*', 'asignaciones.*')])>Estudiantes</a>
                        <a href="{{ route('docentes.index') }}" @class(['active' => request()->routeIs('docentes.*')])>Docentes</a>
                        <a href="{{ route('usuarios.index', ['rol' => 'administrador']) }}" @class(['active' => $rolPedido === 'administrador'])>Administradores</a>
                        <a href="{{ route('usuarios.index', ['rol' => 'control']) }}" @class(['active' => $rolPedido === 'control'])>Personal de control</a>
                        <a href="{{ route('usuarios.index') }}" @class(['active' => request()->routeIs('usuarios.*') && ! $rolPedido])>Todas las cuentas</a>
                    </div>
                </details>
                <a href="{{ route('materias.index') }}" @class(['active' => request()->routeIs('materias.*', 'grupos.*')])>
                    <svg class="i"><use href="#i-book"/></svg> Materias</a>
                <a href="{{ route('ambientes.index') }}" @class(['active' => request()->routeIs('ambientes.*')])>
                    <svg class="i"><use href="#i-building"/></svg> Ambientes</a>

                <h3>Seguimiento</h3>
                <a href="{{ route('reportes.index') }}" @class(['active' => request()->routeIs('reportes.*', 'en-vivo.*')])>
                    <svg class="i"><use href="#i-dashboard"/></svg> Reportes</a>
                <a href="{{ route('transparencia.index') }}" @class(['active' => request()->routeIs('transparencia.*')])>
                    <svg class="i"><use href="#i-shield"/></svg> Transparencia</a>
                <a href="{{ route('historial-operaciones.index') }}" @class(['active' => request()->routeIs('historial-operaciones.*')])>
                    <svg class="i"><use href="#i-calendar"/></svg> Historial de operaciones</a>

                <h3>Sistema</h3>
                <a href="{{ route('respaldos.index') }}" @class(['active' => request()->routeIs('respaldos.*')])>
                    <svg class="i"><use href="#i-database"/></svg> Respaldos</a>
            @endif

            @if ($es('docente'))
                <h3>Mis clases</h3>
                <a href="{{ route('docente.materias') }}" @class(['active' => request()->routeIs('docente.materias', 'fotos.cargar', 'estudiantes.importar.*')])>
                    <svg class="i"><use href="#i-book"/></svg> Mis materias</a>
                <a href="{{ route('docente.estudiantes') }}" @class(['active' => request()->routeIs('docente.estudiantes', 'buscador.*')])>
                    <svg class="i"><use href="#i-students"/></svg> Mis estudiantes</a>
                <a href="{{ route('examenes.index') }}" @class(['active' => request()->routeIs('examenes.index', 'examenes.store', 'examenes.update', 'examenes.destroy', 'examenes.aulas*')])>
                    <svg class="i"><use href="#i-exams"/></svg> Exámenes</a>
                <a href="{{ route('docente.examenes') }}" @class(['active' => request()->routeIs('docente.examenes', 'habilitaciones.*', 'examenes.fotos')])>
                    <svg class="i"><use href="#i-users"/></svg> Habilitar estudiantes</a>

                <h3>Seguimiento</h3>
                <a href="{{ route('reportes.index') }}" @class(['active' => request()->routeIs('reportes.*', 'en-vivo.*')])>
                    <svg class="i"><use href="#i-dashboard"/></svg> Reportes</a>
                <a href="{{ route('transparencia.index') }}" @class(['active' => request()->routeIs('transparencia.*')])>
                    <svg class="i"><use href="#i-shield"/></svg> Transparencia</a>
            @endif

            @if ($es('control'))
                <h3>El día del examen</h3>
                <a href="{{ route('verificacion.index') }}" @class(['active' => request()->routeIs('verificacion.*')])>
                    <svg class="i"><use href="#i-check"/></svg> Verificar ingreso</a>
                <a href="{{ route('en-vivo.index') }}" @class(['active' => request()->routeIs('en-vivo.*')])>
                    <svg class="i"><use href="#i-eye"/></svg> Control en vivo</a>
                <a href="{{ route('transparencia.index') }}" @class(['active' => request()->routeIs('transparencia.*')])>
                    <svg class="i"><use href="#i-shield"/></svg> Transparencia</a>
            @endif
        </nav>

        <div class="side-foot">
            <b>Versión Sprint 5</b><br>
            Proyecto ISW · Gestión 2026
        </div>
    </aside>

    <div>
        {{-- ================= TOPBAR ================= --}}
        <header class="topbar">
            <button class="menu-btn" type="button" data-menu aria-label="Abrir menú" aria-expanded="false">☰</button>
            <h2>SCIEM <span class="muted" style="font-weight:500">– Sistema de Control de Exámenes Masivos</span></h2>
            <div class="user">
                <span class="avatar">{{ $u->iniciales }}</span>
                <div class="who">
                    <b>{{ $u->name }}</b>
                    <span class="role">{{ $u->rol_etiqueta }}</span>
                </div>
                <span class="sep"></span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="logout" type="submit"><svg class="i"><use href="#i-logout"/></svg> Cerrar sesión</button>
                </form>
            </div>
        </header>

        <main>
            @yield('content')
        </main>
    </div>
</div>

{{-- Modal de confirmación compartido: lo usa confirmarEliminar() desde public/js/sciem.js --}}
<dialog id="modal-confirmar" class="dialog-sm">
    <div class="m-head">
        <span class="ic" style="background:var(--danger-bg);color:var(--danger)"><svg class="i"><use href="#i-trash"/></svg></span>
        <div><b>Confirmar eliminación</b></div>
        <button type="button" class="icon-btn x" aria-label="Cerrar" onclick="this.closest('dialog').close()"><svg class="i"><use href="#i-x"/></svg></button>
    </div>
    <div class="m-body">
        <p data-confirmar-mensaje>¿Eliminar este registro?</p>
    </div>
    <div class="m-foot">
        <button type="button" class="btn ghost" onclick="this.closest('dialog').close()">Cancelar</button>
        <button type="button" class="btn" style="background:var(--danger)" data-confirmar-ok>Eliminar</button>
    </div>
</dialog>

<script src="{{ asset('js/sciem.js') }}"></script>
@auth
<script src="{{ asset('js/offline.js') }}"></script>
<script src="{{ asset('js/live.js') }}"></script>
@endauth
@stack('scripts')
</body>
</html>
