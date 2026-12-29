@extends('layouts.app')

@section('titulo', 'Inventario')

@section('contenido')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Inventario</h1>
        <a href="{{ route('recepciones.create') }}" class="btn btn-primary">Nueva recepción</a>
    </div>

    @php
        $filtrosActivos = $categoriaId || $estado !== 'activos';
        $hayFiltros = $busqueda !== '' || $filtrosActivos || $ver !== '';
    @endphp
    <form method="GET" action="{{ route('inventario.index') }}" class="row g-2 mb-3" data-filtro-dinamico="#resultados">
        <div class="col-12 col-md-5">
            <label for="q" class="visually-hidden">Buscar</label>
            <input type="search" id="q" name="q" value="{{ $busqueda }}" class="form-control"
                   placeholder="Nombre, marca o código de barras">
        </div>
        <div class="col-12 d-md-none">
            <button type="button" class="btn btn-outline-secondary w-100" data-bs-toggle="collapse" data-bs-target="#filtros-extra"
                    aria-expanded="{{ $filtrosActivos ? 'true' : 'false' }}" aria-controls="filtros-extra">Filtros</button>
        </div>
        <div class="filtros-extra row g-2 collapse @if ($filtrosActivos) show @endif" id="filtros-extra">
        <div class="col-6 col-md-3">
            <label for="categoria" class="visually-hidden">Categoría</label>
            <select id="categoria" name="categoria" class="form-select">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $categoria)
                    <option value="{{ $categoria->id }}" @selected($categoriaId === $categoria->id)>{{ $categoria->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="estado" class="visually-hidden">Estado</label>
            <select id="estado" name="estado" class="form-select">
                <option value="activos" @selected($estado === 'activos')>Activos</option>
                <option value="inactivos" @selected($estado === 'inactivos')>Inactivos</option>
                <option value="todos" @selected($estado === 'todos')>Todos</option>
            </select>
        </div>
        </div>
        <div class="col-12 col-md-2 d-grid" data-buscar>
            <button type="submit" class="btn btn-outline-primary">Buscar</button>
        </div>
        <fieldset class="col-12">
            <legend class="visually-hidden">Ver</legend>
            <div class="segmentado segmentado--filtros">
                @foreach (['' => 'Todos', 'acaban' => 'Se acaban', 'por_vencer' => 'Por vencer', 'agotados' => 'Agotados'] as $valor => $rotulo)
                    <input type="radio" class="btn-check" name="ver" id="ver-{{ $valor ?: 'todos' }}" value="{{ $valor }}" autocomplete="off" @checked($ver === $valor)>
                    <label class="btn btn-outline-primary" for="ver-{{ $valor ?: 'todos' }}">{{ $rotulo }}</label>
                @endforeach
            </div>
        </fieldset>
    </form>
    <p class="visually-hidden" role="status" aria-live="polite" data-anuncio></p>

    <div id="resultados" tabindex="-1" data-resultados aria-busy="false">
    @fragment('resultados')
    @include('compartido.contador', ['total' => $productos->total(), 'singular' => 'producto', 'plural' => 'productos'])
    @if ($productos->isEmpty())
        @include('compartido.vacio', ['mensaje' => 'No hay productos que coincidan.', 'quitar' => $hayFiltros ? route('inventario.index') : null])
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle bg-body tabla-compacta tabla-apilable" role="table">
                <caption class="visually-hidden">Inventario de productos</caption>
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Producto</th>
                        <th scope="col" role="columnheader">Categoría</th>
                        <th scope="col" role="columnheader" class="text-end">Disponible</th>
                        <th scope="col" role="columnheader" class="text-end">Física</th>
                        <th scope="col" role="columnheader">Unidad</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($productos as $producto)
                        @php
                            $faltaContar = isset($producto->conteo_estado) && ! $producto->ya_contado;
                            $susLotes = $lotes->get($producto->id, collect());
                            $hayVencido = $susLotes->contains(fn ($lote) => $existencias->estaVencido($lote));
                            $porVencer = $susLotes->first(fn ($lote) => $existencias->estado($lote, $diasAlerta) === \App\Enums\EstadoCaducidad::Proximo);
                        @endphp
                        <tr role="row">
                            <td role="cell" data-etiqueta="">
                                <div class="d-flex align-items-center gap-3">
                                    @include('compartido.miniatura', ['producto' => $producto, 'lado' => 44])
                                    <div class="fila-texto">
                                        <a href="{{ route('inventario.show', $producto) }}" class="fila-enlace" data-despliega="lotes-{{ $producto->id }}">{{ $producto->nombre }}</a>
                                        <div class="fila-notas">
                                            @if ($faltaContar)
                                                @include('compartido.estado', ['tipo' => $producto->conteo_estado->value])
                                            @else
                                                @if ($hayVencido)
                                                    @include('compartido.estado', ['tipo' => 'vencido', 'texto' => 'Tiene vencidos'])
                                                @endif
                                                @if ($porVencer)
                                                    @include('compartido.estado', ['tipo' => 'proximo', 'texto' => \App\Enums\EstadoCaducidad::textoVence($existencias->diasRestantes($porVencer))])
                                                @endif
                                                @if ($producto->activo && $producto->stock_minimo !== null && $producto->existencia_disponible < $producto->stock_minimo)
                                                    @include('compartido.estado', ['tipo' => 'bajo', 'texto' => 'Mínimo '.number_format($producto->stock_minimo, 0, ',', '.')])
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td role="cell" data-etiqueta="Categoría" class="solo-ancha">{{ $producto->categoria->nombre }}</td>
                            <td role="cell" data-etiqueta="Disponible" class="text-end fila-cantidad"><span class="fw-semibold">{{ $faltaContar ? '—' : number_format($producto->existencia_disponible, 0, ',', '.') }}</span> <span class="solo-estrecha">{{ $faltaContar ? '' : $producto->presentacionBase?->unidades($producto->existencia_disponible) }}</span></td>
                            <td role="cell" data-etiqueta="Física" class="text-end text-body-secondary solo-ancha">{{ $faltaContar ? '—' : number_format($producto->existencia_fisica, 0, ',', '.') }}</td>
                            <td role="cell" data-etiqueta="Unidad" class="solo-ancha">{{ $producto->presentacionBase?->nombre }}</td>
                        </tr>
                        @include('inventario._detalle')
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="small text-body-secondary"><span class="solo-ancha">Disponible no cuenta los lotes vencidos; física los incluye.</span><span class="solo-estrecha">Las cantidades no cuentan los lotes vencidos.</span></p>

        {{ $productos->links() }}
    @endif
    @endfragment
    </div>
@endsection
