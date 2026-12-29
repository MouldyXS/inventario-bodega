{{-- Cuándo vence $lote. Rojo solo lo vencido, ámbar solo lo de 7 días o menos, y siempre con texto ($urgencia). 'conFecha' añade la fecha. --}}
<div class="d-flex flex-wrap align-items-center column-gap-2">
    @if ($urgencia->tipoEstado())
        @include('compartido.estado', ['tipo' => $urgencia->tipoEstado(), 'texto' => \App\Enums\EstadoCaducidad::textoVence($lote->dias_restantes)])
    @else
        <span class="small">{{ \App\Enums\EstadoCaducidad::textoVence($lote->dias_restantes) }}</span>
    @endif
    @if ($conFecha ?? false)
        <span class="small text-body-secondary">{{ $lote->fecha_caducidad->format('d/m/Y') }}</span>
    @endif
</div>
