@extends('layouts.app')

@section('titulo', 'Nueva recepción')

{{-- Modo conteo: recibir algo sin contar lo sumaría dos veces al contarlo después. --}}
@section('contenido')
    @php($aMedias = $estado === \App\Enums\EstadoConteo::AMedias)
    <x-cabecera-producto :producto="$producto" titulo="Nueva recepción">
        <strong>{{ $producto->nombre }}</strong> · {{ $producto->marca ?: 'Sin marca' }}
        · <a href="{{ route('recepciones.create') }}">Cambiar producto</a>
    </x-cabecera-producto>

    @include('conteo._errores')

    <div class="alert alert-warning" style="max-width: 48rem">
        <p><strong>{{ $aMedias ? 'El conteo de este producto está a medias.' : 'Este producto todavía no está contado.' }}</strong></p>
        <p class="mb-0">Deja aparte lo que acaba de llegar y {{ $aMedias ? 'termina primero el conteo' : 'cuenta primero lo que ya había' }}. Después registra aquí lo que llegó: así no se suma dos veces.</p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('conteo.show', $producto) }}" class="btn btn-primary btn-lg">{{ $aMedias ? 'Terminar el conteo' : 'Contarlo primero' }}</a>
        @unless ($aMedias)
            <form method="POST" action="{{ route('conteo.terminar', $producto) }}" data-un-envio>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="conteo_id" value="{{ $conteoId }}">
                <input type="hidden" name="huella" value="{{ $huella }}">
                <input type="hidden" name="volver" value="recepcion">
                <button type="submit" class="btn btn-outline-secondary btn-lg">No hay nada más en la bodega</button>
            </form>
        @endunless
    </div>
@endsection
