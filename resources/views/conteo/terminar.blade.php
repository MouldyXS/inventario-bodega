@extends('layouts.app')

@section('titulo', 'Terminar el conteo de '.$producto->nombre)

@section('contenido')
    <x-cabecera-producto :producto="$producto" :titulo="$total === null ? ($abierto?->adicional ? '¿No apareció nada más?' : '¿No queda nada de este producto?') : '¿Terminar el conteo?'">
        <strong>{{ $producto->nombre }}</strong> · {{ $producto->marca ?: 'Sin marca' }}
    </x-cabecera-producto>

    @include('conteo._errores')

    <form method="POST" action="{{ route('conteo.terminar', $producto) }}" style="max-width: 48rem" data-un-envio>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="conteo_id" value="{{ $abierto?->id }}">
        <input type="hidden" name="huella" value="{{ $huella }}">

        @if ($total === null)
            <p>No hay nada anotado. {{ $abierto?->adicional ? 'Lo ya registrado no cambia.' : 'El producto quedará como contado, sin existencias.' }}</p>
        @else
            <ul class="list-group list-unstyled mb-3">
                @foreach ($lineas as $linea)
                    <li class="list-group-item d-flex align-items-center gap-3">
                        <span class="fs-4 fw-semibold text-end" style="min-width: 3.5rem">{{ number_format($linea->cantidad, 0, ',', '.') }}</span>
                        <span class="min-w-0">
                            <span class="d-block fw-semibold nombre-producto">{{ $linea->presentacion->nombre }}</span>
                            <span class="d-block small text-body-secondary">{{ $linea->fecha_caducidad ? 'vence '.$linea->fecha_caducidad->format('d/m/Y') : 'sin caducidad' }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="fs-5"><strong>{{ $abierto->adicional ? 'Se sumará' : 'Total' }}: {{ $total }}</strong></p>
        @endif
        <p class="text-body-secondary">Desde este momento, registra todo lo que entre y salga de este producto.</p>

        @if ($pedirAdicional)
            <div class="alert alert-warning">
                <p>Mientras se contaba, se registraron movimientos de este producto por otra vía.
                    <a href="{{ route('inventario.show', $producto) }}" class="alert-link">Ver lo registrado</a></p>
                <div class="form-check mb-0">
                    <input type="checkbox" id="es_adicional" name="es_adicional" value="1" class="form-check-input @error('es_adicional') is-invalid @enderror" required>
                    <label for="es_adicional" class="form-check-label">Lo anotado no está incluido en esos movimientos: hay que sumarlo</label>
                    @error('es_adicional')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        @endif

        <div class="d-flex flex-wrap gap-2 barra-acciones">
            <button type="submit" class="btn btn-success btn-lg">{{ $total === null ? 'Sí, no hay más' : 'Sí, terminado' }}</button>
            <a href="{{ route('conteo.show', $producto) }}" class="btn btn-outline-secondary btn-lg">Seguir contando</a>
        </div>
    </form>
@endsection
