@extends('layouts.app')

@section('titulo', 'Conteo')

@section('contenido')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">Conteo</h1>
        @can('gestionar-catalogo')
            <a href="{{ route('conteo.crear') }}" class="btn btn-primary">Crear producto</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('conteo.index') }}" class="row g-2 mb-3" role="search" data-filtro-dinamico="#resultados">
        <div class="col">
            <label for="q" class="form-label">Buscar producto</label>
            <input type="search" id="q" name="q" value="{{ $busqueda }}" class="form-control form-control-lg"
                   placeholder="Nombre, marca o código de barras" autocomplete="off" enterkeyhint="search">
        </div>
        <div class="col-auto d-grid align-items-end" data-buscar>
            <button type="submit" class="btn btn-outline-primary btn-lg">Buscar</button>
        </div>
        <fieldset class="col-12">
            <legend class="visually-hidden">Mostrar</legend>
            <div class="d-flex flex-wrap gap-2">
                @foreach (['' => 'Todos', 'a_medias' => 'A medias', 'sin_contar' => 'Sin contar', 'contado' => 'Contados'] as $valor => $etiqueta)
                    <input type="radio" class="btn-check" name="estado" id="estado-{{ $valor ?: 'todos' }}" value="{{ $valor }}" @checked(($estado?->value ?? '') === $valor)>
                    <label class="btn btn-outline-primary" for="estado-{{ $valor ?: 'todos' }}">{{ $etiqueta }}</label>
                @endforeach
            </div>
        </fieldset>
    </form>
    <p class="visually-hidden" role="status" aria-live="polite" data-anuncio></p>

    <div id="resultados" tabindex="-1" data-resultados aria-busy="false">
    @fragment('resultados')
    <p class="mb-1"><strong>{{ $resumen['contado'] }}</strong> contados · <strong>{{ $resumen['a_medias'] }}</strong> a medias · <strong>{{ $resumen['sin_contar'] }}</strong> sin contar</p>
    <p class="small text-body-secondary">«Sin contar» son productos ya creados. Lo que está en la bodega y nadie ha creado no aparece aquí.</p>
    @include('compartido.contador', ['total' => $productos->total(), 'singular' => 'producto', 'plural' => 'productos'])
    @if ($productos->isEmpty())
        @include('compartido.vacio', ['mensaje' => 'No hay productos que coincidan.', 'quitar' => $busqueda !== '' || $estado ? route('conteo.index') : null])
    @else
        <ul class="list-group list-unstyled mb-3">
            @foreach ($productos as $producto)
                <li class="list-group-item p-0">
                    <a href="{{ route('conteo.show', $producto) }}" class="resultado-producto text-reset text-decoration-none">
                        @include('compartido.miniatura', ['producto' => $producto, 'lado' => 52])
                        <span class="flex-grow-1 min-w-0">
                            <span class="d-block fw-semibold nombre-producto">{{ $producto->nombre }}</span>
                            <span class="d-block small text-body-secondary">{{ $producto->marca ?: 'Sin marca' }} · {{ $producto->categoria->nombre }}</span>
                            <span class="d-flex flex-wrap align-items-center gap-2 small mt-1">
                                @include('compartido.estado', ['tipo' => $producto->conteo_estado->value])
                                @if ($producto->conteo_estado === \App\Enums\EstadoConteo::AMedias)
                                    <span>Anotado: {{ $conteo->total($producto->conteoAbierto, (string) $producto->presentacionBase?->nombre) }}</span>
                                @elseif ($producto->ya_contado)
                                    <span>{{ number_format($producto->existencia_fisica, 0, ',', '.') }} {{ $producto->presentacionBase?->nombre }}</span>
                                @endif
                            </span>
                        </span>
                        <svg class="icono text-body-secondary" aria-hidden="true"><use href="#i-siguiente"/></svg>
                    </a>
                </li>
            @endforeach
        </ul>

        {{ $productos->links() }}
    @endif
    @if ($busqueda !== '')
        <p class="mb-0">¿No está en la lista?
            @can('gestionar-catalogo')
                <a href="{{ route('conteo.crear', ['nombre' => $busqueda]) }}">Crear «{{ $busqueda }}»</a>
            @else
                Pide que lo cree a quien tenga permiso para gestionar el catálogo.
            @endcan
        </p>
    @endif
    @endfragment
    </div>
@endsection
