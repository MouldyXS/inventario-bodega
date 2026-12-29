@extends('layouts.app')

@section('titulo', 'Salida registrada')

@php
    $sacado = $movimiento->detalles->groupBy('presentacion_id')
        ->sortByDesc(fn ($grupo) => $grupo->first()->presentacion->factor)
        ->map(fn ($grupo) => $grupo->first()->presentacion->cantidad(-$grupo->sum('cantidad')))->join(', ', ' y ');
    $abierto = $aperturas->map(fn ($apertura) => $apertura->detalles->firstWhere('cantidad', '<', 0))
        ->map(fn ($detalle) => $detalle->presentacion->cantidad(-$detalle->cantidad))->join(', ', ' y ');
@endphp

@section('contenido')
    <div class="card card-body salida-hecha">
        <svg class="icono salida-hecha__icono" aria-hidden="true"><use href="#i-exito"/></svg>
        <h1 class="h3 mb-1">Retiraste {{ $sacado }}</h1>
        <p class="fs-5 mb-2">Quedan {{ $producto->presentacionBase->cantidad($producto->existencia_disponible) }} de {{ $producto->nombre }}.</p>
        @if ($abierto !== '')
            <p class="mb-2">También quedó registrado que abriste {{ $abierto }}.</p>
        @endif
        <p class="text-body-secondary">{{ $movimiento->motivo->etiqueta() }}, {{ $movimiento->fecha->format('d/m/Y H:i') }}. <a href="{{ route('movimientos.show', $movimiento) }}">Ver el detalle</a></p>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('salidas.create') }}" class="btn btn-primary btn-lg">Retirar otro producto</a>
            @if ($movimiento->reversion)
                <p class="mb-0 align-self-center">Esta salida ya se deshizo.</p>
            @else
                @can('revertir')
                    <form method="POST" action="{{ route('reversiones.store', $movimiento) }}" data-un-envio
                          data-confirmar="¿Deshacer esta salida? Vuelven al inventario {{ $sacado }}.{{ $abierto !== '' ? ' Lo que se abrió sigue abierto.' : '' }}"
                          onsubmit="return confirm(this.dataset.confirmar)">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <input type="hidden" name="observacion" value="Deshecha desde la pantalla de Retirar.">
                        <button type="submit" class="btn btn-outline-primary btn-lg">Deshacer</button>
                    </form>
                @endcan
            @endif
        </div>
    </div>
@endsection
