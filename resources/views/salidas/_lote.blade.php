{{-- Un lote para elegir. Sin JavaScript las casillas no hacen falta: se usan las cantidades de cada lote. --}}
@php($vencido = $existencias->estaVencido($lote))
<label class="lote-opcion" for="lote-{{ $lote->id }}">
    <input type="checkbox" class="form-check-input" id="lote-{{ $lote->id }}" name="lotes[]" value="{{ $lote->id }}" autocomplete="off"
           data-lote @if ($vencido) data-vencido @endif @checked(in_array($lote->id, $elegidos, true))>
    <span class="lote-opcion__texto">
        <strong class="d-block">{{ \App\Models\Presentacion::contenido($porLote->get($lote->id, collect()), $presentaciones) }}</strong>
        <span class="text-body-secondary">
            Lote {{ $lote->etiqueta() }},
            @if ($lote->fecha_caducidad === null)
                sin caducidad
            @elseif ($vencido)
                venció el {{ $lote->fecha_caducidad->format('d/m/Y') }}
            @else
                vence el {{ $lote->fecha_caducidad->format('d/m/Y') }}{{ $existencias->estado($lote, $diasAlerta) === \App\Enums\EstadoCaducidad::Proximo ? ' ('.Str::lcfirst(\App\Enums\EstadoCaducidad::textoDias($existencias->diasRestantes($lote))).')' : '' }}
            @endif
        </span>
    </span>
    @if ($vencido)
        @include('compartido.estado', ['tipo' => 'vencido'])
    @elseif ($lote->id === $recomendadoId && $vigentes->count() > 1)
        @include('compartido.estado', ['tipo' => 'recomendado', 'texto' => 'Sacar primero'])
    @endif
</label>
