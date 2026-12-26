@extends('layouts.app')

@section('titulo', 'Imágenes')

@php($faltan = $pendientes->count())

@section('contenido')
    <div class="mb-3">
        <h1 class="h3 mb-1">Imágenes</h1>
        <p class="text-body-secondary mb-0">Busca la foto en la web, cópiala y pégala aquí. Al guardar pasa al siguiente producto sin foto.</p>
    </div>

    @if ($guardada = session('guardada'))
        <div class="alert alert-success d-flex flex-wrap align-items-center gap-2" role="status">
            <svg class="icono" aria-hidden="true"><use href="#i-exito"/></svg>
            <div>{{ $guardada['nombre'] }}: foto guardada.</div>
            <form method="POST" action="{{ route('imagenes.destroy', $guardada['id']) }}" class="ms-auto" data-un-envio>
                @csrf
                @method('DELETE')
                <input type="hidden" name="version" value="{{ $guardada['version'] }}">
                <button type="submit" class="btn btn-outline-secondary btn-sm">Deshacer</button>
            </form>
        </div>
    @endif

    @if (session('aviso'))
        <div class="alert alert-warning" role="status">{{ session('aviso') }}</div>
    @endif

    @if (! $producto)
        @include('compartido.vacio', ['mensaje' => $total > 0 ? 'Todos los productos activos tienen foto. Los nuevos sin foto aparecerán aquí.' : 'Todavía no hay productos activos.'])
    @else
        <div class="card imagenes">
            <nav class="imagenes__cola" aria-label="Productos sin foto">
                <h2 class="h6 mb-2">Faltan {{ $faltan }} de {{ $total }}</h2>
                <div class="progress mb-2" style="height: .5rem" aria-hidden="true">
                    <div class="progress-bar" style="width: {{ round(($total - $faltan) / $total * 100) }}%"></div>
                </div>
                <ul class="list-unstyled mb-0">
                    @foreach ($pendientes as $pendiente)
                        <li>
                            <a href="{{ route('imagenes.index', ['producto' => $pendiente->id]) }}" class="imagenes__item"
                               @if ($pendiente->is($producto)) aria-current="true" @endif>
                                @include('compartido.miniatura', ['producto' => $pendiente, 'lado' => 36])
                                <span class="min-w-0">{{ $pendiente->nombre }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <section class="imagenes__panel" data-imagenes>
                <h2 class="h4 mb-0">{{ $producto->nombre }}</h2>
                <p class="text-body-secondary">{{ $producto->marca ?: 'Sin marca' }} · {{ $producto->categoria->nombre }}</p>

                {{-- Búsqueda en otra pestaña. Solo sale el texto: sin referencia, para no revelar la dirección del sistema. --}}
                <form method="GET" action="https://www.google.com/search" target="_blank" rel="noopener noreferrer" role="search" class="mb-3">
                    <label for="busqueda" class="form-label">Buscar en la web</label>
                    <div class="d-flex flex-wrap gap-2">
                        <input type="search" id="busqueda" name="q" value="{{ $busqueda }}" required maxlength="200" autocomplete="off" class="form-control imagenes__busqueda">
                        <input type="hidden" name="udm" value="2">
                        <button type="submit" class="btn btn-primary">Buscar en Google<span class="visually-hidden"> (se abre en otra pestaña)</span></button>
                    </div>
                    <div class="form-text">Abre una foto en grande, haz clic derecho y elige «Copiar imagen». Cambiar el texto no cambia el nombre del producto.</div>
                </form>

                <form method="POST" action="{{ route('imagenes.store', $producto) }}" enctype="multipart/form-data" data-un-envio data-imagenes-form>
                    @csrf
                    @method('PUT')
                    <div class="imagenes__zona" data-zona>
                        <img alt="Foto que se va a guardar" class="imagenes__vista" data-vista hidden>
                        <div data-vacia>
                            <p class="h5 mb-1" data-con-script hidden>Pega aquí la foto</p>
                            <p class="text-body-secondary" data-con-script hidden>Ctrl+V, o arrastra un archivo</p>
                            <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">
                                <button type="button" class="btn btn-outline-primary" data-pegar hidden>Pegar</button>
                                <label for="imagen" class="btn btn-outline-secondary mb-0" data-con-script hidden>Elegir archivo</label>
                                <input type="file" id="imagen" name="imagen" accept="image/jpeg,image/png,image/webp" required class="form-control" aria-label="Foto del producto">
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-warning py-2" role="alert" data-aviso hidden></div>
                    @error('imagen')
                        <div class="alert alert-danger py-2" role="alert" data-error>{{ $message }}</div>
                    @enderror
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" data-guardar>Guardar y seguir</button>
                        <button type="button" class="btn btn-outline-secondary" data-quitar hidden>Quitar y buscar otra</button>
                        @if ($siguiente)
                            <a href="{{ route('imagenes.index', ['producto' => $siguiente->id]) }}" class="btn btn-outline-secondary">Saltar</a>
                        @endif
                    </div>
                </form>
            </section>
        </div>
    @endif
@endsection
