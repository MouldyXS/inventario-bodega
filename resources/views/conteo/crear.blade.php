@extends('layouts.app')

@section('titulo', 'Crear producto')

@section('contenido')
    <x-cabecera-pagina titulo="Crear producto">
        Solo lo necesario para contarlo. · <a href="{{ route('conteo.index') }}">Volver a la lista</a>
    </x-cabecera-pagina>

    @if ($categorias->isEmpty())
        <div class="alert alert-warning">
            Antes de crear productos hay que crear al menos una categoría.
            <a href="{{ route('categorias.create') }}" class="alert-link">Crear categoría</a>
        </div>
    @else
        @if (session('duplicados'))
            <div class="alert alert-warning" role="alert" style="max-width: 48rem">
                <p class="mb-2"><strong>Ya existe un producto con el mismo nombre y marca:</strong></p>
                <ul class="list-unstyled d-grid gap-2 mb-0">
                    @foreach (session('duplicados') as $duplicado)
                        <li>
                            @if ($duplicado['activo'])
                                <a href="{{ route('conteo.show', $duplicado['id']) }}" class="btn btn-primary">Contar {{ $duplicado['nombre'] }}{{ $duplicado['marca'] ? ' · '.$duplicado['marca'] : '' }}</a>
                            @else
                                {{ $duplicado['nombre'] }} está inactivo. <a href="{{ route('productos.edit', $duplicado['id']) }}" class="alert-link">Editarlo</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('conteo.guardar') }}" style="max-width: 48rem" data-un-envio>
            @csrf
            <div class="card card-body mb-3">
                <div class="mb-3">
                    <label for="nombre" class="form-label">Nombre</label>
                    <input type="text" id="nombre" name="nombre" value="{{ old('nombre', $nombre) }}" maxlength="150" autocomplete="off" required
                           class="form-control form-control-lg @error('nombre') is-invalid @enderror">
                    <div class="form-text">Incluye el contenido: «Aceite de girasol 1 L».</div>
                    @error('nombre')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="marca" class="form-label">Marca <span class="text-body-secondary">(opcional)</span></label>
                        <input type="text" id="marca" name="marca" value="{{ old('marca') }}" maxlength="100" autocomplete="off"
                               class="form-control @error('marca') is-invalid @enderror">
                        @error('marca')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="categoria_id" class="form-label">Categoría</label>
                        <select id="categoria_id" name="categoria_id" class="form-select @error('categoria_id') is-invalid @enderror" required>
                            <option value="">Elige…</option>
                            @foreach ($categorias as $categoria)
                                <option value="{{ $categoria->id }}" @selected((int) old('categoria_id') === $categoria->id)>{{ $categoria->nombre }}</option>
                            @endforeach
                        </select>
                        @error('categoria_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="mb-3">
                    <label for="nombre_presentacion_base" class="form-label">¿Cómo se llama la unidad suelta?</label>
                    <input type="text" id="nombre_presentacion_base" name="nombre_presentacion_base" value="{{ old('nombre_presentacion_base') }}" maxlength="50"
                           placeholder="Botella, funda, lata…" autocomplete="off" required
                           class="form-control @error('nombre_presentacion_base') is-invalid @enderror">
                    @error('nombre_presentacion_base')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">¿También viene en caja o paquete? <span class="text-body-secondary">(opcional)</span></legend>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="nombre_caja" class="form-label small">Se llama</label>
                            <input type="text" id="nombre_caja" name="nombre_caja" value="{{ old('nombre_caja', 'Caja') }}" maxlength="40" autocomplete="off"
                                   class="form-control @error('nombre_caja') is-invalid @enderror">
                            @error('nombre_caja')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-6">
                            <label for="unidades_caja" class="form-label small">Unidades que trae</label>
                            <input type="number" id="unidades_caja" name="unidades_caja" value="{{ old('unidades_caja') }}" min="2" max="1000000" step="1" inputmode="numeric"
                                   placeholder="Por ejemplo, 12" class="form-control @error('unidades_caja') is-invalid @enderror">
                            @error('unidades_caja')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </fieldset>
                <div class="form-check">
                    <input type="checkbox" id="controla_caducidad" name="controla_caducidad" value="1" class="form-check-input"
                           @checked(session()->hasOldInput() ? old('controla_caducidad') : true)>
                    <label for="controla_caducidad" class="form-check-label">Tiene fecha de caducidad</label>
                </div>
            </div>

            @if (session('duplicados'))
                <div class="form-check mb-3">
                    <input type="checkbox" id="confirmar_duplicado" name="confirmar_duplicado" value="1" class="form-check-input">
                    <label for="confirmar_duplicado" class="form-check-label">Es un producto distinto: crearlo de todas formas</label>
                </div>
            @endif

            <div class="d-flex flex-wrap gap-2 barra-acciones">
                <button type="submit" class="btn btn-primary btn-lg">Guardar y contar</button>
                <a href="{{ route('conteo.index') }}" class="btn btn-outline-secondary btn-lg">Cancelar</a>
            </div>
        </form>
    @endif
@endsection
