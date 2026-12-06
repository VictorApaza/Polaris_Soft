@extends('layouts.app')
@section('title', 'Cantidades por examen')

@section('content')
    <nav class="crumb" aria-label="Ruta"><a href="{{ url('/dashboard') }}">Inicio</a> › <a href="{{ route('reportes.index') }}">Reportes</a> › <b>Cantidades</b></nav>

    <div class="head">
        <div>
            <h1>Cantidades por examen</h1>
            <p>Habilitados, ingresaron y no ingresaron de cada examen, y cuántos entraron por QR y cuántos por el sistema (código universitario o cédula).</p>
        </div>
        @php $consulta = request()->except(['formato']); @endphp
        <div class="head-actions no-print">
            <a class="btn" href="{{ route('reportes.cantidades', $consulta + ['formato' => 'pdf']) }}"><svg class="i sm"><use href="#i-download"/></svg> Descargar PDF</a>
            <a class="btn ghost" href="{{ route('reportes.cantidades', $consulta + ['formato' => 'xlsx']) }}"><svg class="i sm"><use href="#i-download"/></svg> Descargar Excel</a>
        </div>
    </div>

    @include('partials.flash')
    @if ($errors->any()) <div class="flash err" role="alert">{{ $errors->first() }}</div> @endif

    <form class="toolbar no-print" method="GET" action="{{ route('reportes.cantidades') }}" style="margin-top:16px">
        <label>Desde <input type="date" name="desde" value="{{ request('desde') }}" max="{{ now()->toDateString() }}"></label>
        <label>Hasta <input type="date" name="hasta" value="{{ request('hasta') }}" max="{{ now()->toDateString() }}"></label>
        <button class="btn" type="submit">Filtrar</button>
        <a class="btn ghost" href="{{ route('reportes.cantidades') }}">Quitar filtro</a>
    </form>

    <section class="stats cinco" style="margin-top:16px">
        <div class="stat"><div><small>Habilitados</small><strong>{{ $total['habilitados'] }}</strong></div></div>
        <div class="stat ok"><div><small>Ingresaron</small><strong>{{ $total['ingresaron'] }}</strong></div></div>
        <div class="stat"><div><small>No ingresaron</small><strong>{{ $total['no_ingresaron'] }}</strong></div></div>
        <div class="stat"><div><small>Por QR</small><strong>{{ $total['qr'] }}</strong></div></div>
        <div class="stat"><div><small>Por sistema</small><strong>{{ $total['sistema'] }}</strong></div></div>
    </section>

    <section class="card" style="margin-top:18px">
        <div class="scroll">
            <table class="tabla-tarjetas">
                <thead>
                    <tr>
                        <th>Examen</th><th>Fecha y hora</th><th>Aula</th>
                        <th class="t-right">Habilitados</th><th class="t-right">Ingresaron</th><th class="t-right">No ingresaron</th>
                        <th class="t-right">Por QR</th><th class="t-right">Por sistema</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($filas as $f)
                    @php $x = $f['examen']; @endphp
                    <tr>
                        <td class="strong">{{ $x->nombre }}<span class="sub">{{ $x->carrera }}</span></td>
                        <td class="num">{{ $x->fecha->format('d/m/Y') }} {{ $x->hora }}</td>
                        <td>{{ $x->ambiente }}</td>
                        <td class="num t-right">{{ $f['habilitados'] }}</td>
                        <td class="num t-right">{{ $f['ingresaron'] }}</td>
                        <td class="num t-right">{{ $f['no_ingresaron'] }}</td>
                        <td class="num t-right">{{ $f['qr'] }}</td>
                        <td class="num t-right">{{ $f['sistema'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">No hay exámenes en ese rango de fechas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="foot"><span>{{ $filas->count() }} examen(es)</span></div>
    </section>
@endsection
