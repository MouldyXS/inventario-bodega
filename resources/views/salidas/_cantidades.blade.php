{{-- Cuánto se saca de un lote: una casilla por presentación, de mayor a menor. --}}
@php
    $enLote = $porLote->get($lote->id, collect())->pluck('cantidad', 'presentacion_id');
    $filas = $presentaciones
        ->filter(fn ($p) => $p->es_base || ($p->activo && ($enLote[$p->id] ?? 0) > 0) || $escrito->has("{$lote->id}|{$p->id}"))
        ->sortByDesc('factor');
@endphp
<fieldset class="card card-body mb-3 cantidades-lote" data-cantidades="{{ $lote->id }}" data-lote-nombre="{{ $lote->etiqueta() }}">
    <legend class="fs-6 text-body-secondary" data-nombre-lote>Del lote {{ $lote->etiqueta() }}</legend>
    @foreach ($filas as $presentacion)
        @php
            $hay = (int) ($enLote[$presentacion->id] ?? 0);
            $linea = $escrito->get("{$lote->id}|{$presentacion->id}");
            $i = "{$lote->id}-{$presentacion->id}";
            $rotulo = Str::ucfirst($presentacion->unidades()).($presentacion->es_base && $filas->count() > 1 ? ' '.$presentacion->sueltas() : '');
            // Al llegar escaneando el código de una caja, lo normal es sacar esa caja.
            $inicial = $escrito->isEmpty() && $hay > 0 && $presentacionInicial === $presentacion->id ? 1 : 0;
        @endphp
        <div class="fila-cantidad-lote">
            <label for="cantidad-{{ $i }}">
                <strong class="d-block">{{ $rotulo }}</strong>
                <span class="text-body-secondary">
                    {{ $hay > 0 ? 'Hay '.number_format($hay, 0, ',', '.') : 'No hay '.($filas->count() > 1 ? $presentacion->sueltas() : $presentacion->unidades()).' en este lote' }}
                </span>
            </label>
            <div class="fila-cantidad-lote__campo">
                <input type="hidden" name="lineas[{{ $i }}][lote_id]" value="{{ $lote->id }}">
                <input type="hidden" name="lineas[{{ $i }}][presentacion_id]" value="{{ $presentacion->id }}">
                @include('compartido.cantidad', [
                    'id' => "cantidad-{$i}", 'name' => "lineas[{$i}][cantidad]", 'min' => 0, 'valor' => $linea->cantidad ?? $inicial, 'grande' => true,
                    'max' => $presentacion->es_base ? null : $hay,
                    'error' => $linea->error ?? '',
                    'datos' => [
                        'presentacion' => $presentacion->id, 'factor' => $presentacion->factor, 'saldo' => $hay, 'base' => $presentacion->es_base ? 1 : 0,
                        'singular' => $presentacion->unidades(1), 'plural' => $presentacion->unidades(),
                        'suelta' => $presentacion->sueltas(1), 'sueltas' => $presentacion->sueltas(),
                    ],
                ])
            </div>
        </div>
    @endforeach
    @if ($presentaciones->count() > 1)
        <a href="{{ route('conversiones.create', ['lote' => $lote, 'volver' => 'salida']) }}" class="small enlace-toque">Abrir / convertir sin retirar</a>
    @endif
</fieldset>
