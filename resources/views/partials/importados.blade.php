{{-- Lista de los estudiantes que se acaban de importar (se muestra en el momento, justo después de importar). --}}
@php
    $importados = collect($importados ?? []);
    $etiquetas = ['nuevo' => ['Nuevo', 'habilitado'], 'asignado' => ['Ya existía · asignado al grupo', 'pendiente'], 'ya_estaba' => ['Ya cursaba la materia', 'inactivo']];
@endphp
@if ($importados->isNotEmpty())
    <section class="card" style="margin-top:20px;border-color:var(--ok)">
        <div style="padding:14px 18px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
            <div>
                <b style="color:var(--ok)">Importación lista: {{ $importados->count() }} estudiante(s) en el archivo</b>
                <small class="sub">
                    {{ $importados->where('estado', 'nuevo')->count() }} nuevos ·
                    {{ $importados->where('estado', 'asignado')->count() }} ya existían y se asignaron ·
                    {{ $importados->where('estado', 'ya_estaba')->count() }} ya cursaban la materia.
                    Ya aparecen en las listas de habilitación de los exámenes de esa materia.
                </small>
            </div>
            @if (! empty($examenesDeLaMateria) && $examenesDeLaMateria->isNotEmpty())
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @foreach ($examenesDeLaMateria as $x)
                        <a class="link-btn ok" href="{{ route('habilitaciones.index', $x) }}">Habilitar para «{{ $x->nombre }}» ({{ $x->fecha->format('d/m') }})</a>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="scroll" style="max-height:340px;overflow:auto">
            <table>
                <thead><tr><th class="t-right">N°</th><th>Código</th><th>Estudiante</th><th>Cédula</th><th>Resultado</th></tr></thead>
                <tbody>
                @foreach ($importados as $i => $f)
                    @php [$txt, $cls] = $etiquetas[$f['estado']] ?? [$f['estado'], 'inactivo']; @endphp
                    <tr>
                        <td class="num t-right">{{ $i + 1 }}</td>
                        <td class="num">{{ $f['codigo'] }}</td>
                        <td class="strong">{{ $f['apellidos'] }}, {{ $f['nombres'] }}</td>
                        <td class="num">{{ $f['ci'] }}</td>
                        <td><span class="badge {{ $cls }}">{{ $txt }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
