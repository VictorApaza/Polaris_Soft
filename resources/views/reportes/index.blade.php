@extends('layouts.app')
@section('title', 'Reportes')

@section('content')
    <nav class="crumb" aria-label="Ruta"><a href="{{ url('/dashboard') }}">Inicio</a> › <b>Reportes</b></nav>

    <div class="head">
        <div>
            <h1>Reportes de exámenes</h1>
            <p>Cuántos estudiantes entraron, cuántos no, cuántos fueron inhabilitados y si hubo incidencias.</p>
        </div>
        <div class="head-actions no-print">
            <a class="btn ghost" href="{{ route('reportes.index', ['formato' => 'pdf']) }}"><svg class="i sm"><use href="#i-download"/></svg> PDF</a>
            <a class="btn ghost" href="{{ route('reportes.index', ['formato' => 'xlsx']) }}"><svg class="i sm"><use href="#i-download"/></svg> Excel</a>
            <a class="btn" href="{{ route('reportes.cantidades') }}"><svg class="i sm"><use href="#i-dashboard"/></svg> Cantidades por fechas</a>
        </div>
    </div>

    @include('partials.flash')

    <section class="card" style="margin-top:20px">
        <div class="scroll">
            <table>
                <thead>
                    <tr>
                        <th>Examen</th><th>Fecha y hora</th><th>Aula</th>
                        <th class="t-right">Habilitados</th>
                        <th class="t-right">Ingresaron</th>
                        <th class="t-right">Por QR</th>
                        <th class="t-right">Por sistema</th>
                        <th class="t-right">No ingresaron</th>
                        <th class="t-right">Inhabilitados</th>
                        <th class="t-right">Incidencias</th>
                        <th class="t-right">Reporte</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($filas as $f)
                    @php $x = $f['examen']; @endphp
                    <tr>
                        <td class="strong">{{ $x->nombre }}<span class="sub">{{ $x->carrera }}</span></td>
                        <td class="num">{{ $x->fecha->format('d/m/Y') }} {{ $x->hora }}</td>
                        <td>{{ $x->ambiente }}</td>
                        <td class="num" style="text-align:right">{{ $f['habilitados'] }}</td>
                        <td class="num" style="text-align:right;color:var(--ok);font-weight:700">{{ $f['ingresaron'] }}</td>
                        <td class="num" style="text-align:right">{{ $f['qr'] }}</td>
                        <td class="num" style="text-align:right">{{ $f['sistema'] }}</td>
                        <td class="num" style="text-align:right">{{ $f['no_ingresaron'] }}</td>
                        <td class="num" style="text-align:right">{{ $f['inhabilitados'] }}</td>
                        <td class="num" style="text-align:right">
                            @if ($f['incidencias'] > 0)
                                <span class="badge inhabilitado">{{ $f['incidencias'] }} abierta(s)</span>
                            @else
                                0
                            @endif
                        </td>
                        <td class="t-right">
                            <div class="fila-acciones">
                                <a class="btn-mini" href="{{ route('en-vivo.examen', $x) }}">En vivo</a>
                                <a class="link-btn ok" href="{{ route('reportes.show', $x) }}">Ver reporte</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="empty">Todavía no hay exámenes registrados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="foot"><span>{{ $examenes->total() }} examen(es)</span><span>{{ $examenes->links() }}</span></div>
    </section>
@endsection
