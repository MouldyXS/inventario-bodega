@extends('layouts.app')

@section('titulo', 'Caducidad')

@section('contenido')
    <h1 class="h3 mb-3">Caducidad</h1>

    @php($hayFiltros = $busqueda !== '' || $filtro !== 'alertas' || $categoriaId)
    <form method="GET" action="{{ route('caducidad.index') }}" class="row g-2 mb-3" data-filtro-dinamico="#resultados">
        <div class="col-12 col-sm-7 col-md-5">
            <label for="q" class="visually-hidden">Producto</label>
            <input type="search" id="q" name="q" value="{{ $busqueda }}" class="form-control" placeholder="Nombre, marca o código">
        </div>
        <div class="col-12 col-sm-5 col-md-4">
            <label for="categoria" class="visually-hidden">Categoría</label>
            <select id="categoria" name="categoria" class="form-select">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $categoria)
                    <option value="{{ $categoria->id }}" @selected($categoriaId === $categoria->id)>{{ $categoria->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2 d-grid" data-buscar>
            <button type="submit" class="btn btn-outline-primary">Buscar</button>
        </div>
        <fieldset class="col-12">
            <legend class="visually-hidden">Ver</legend>
            <div class="segmentado segmentado--filtros">
                @foreach (['alertas' => 'Por atender', 'vencido' => 'Vencidos', 'proximo' => 'Por vencer', 'vigente' => 'Más adelante', 'todos' => 'Todos'] as $valor => $rotulo)
                    <input type="radio" class="btn-check" name="estado" id="estado-{{ $valor }}" value="{{ $valor }}" autocomplete="off" @checked($filtro === $valor)>
                    <label class="btn btn-outline-primary" for="estado-{{ $valor }}">{{ $rotulo }}</label>
                @endforeach
            </div>
        </fieldset>
    </form>
    <p class="visually-hidden" role="status" aria-live="polite" data-anuncio></p>

    <div id="resultados" tabindex="-1" data-resultados aria-busy="false">
    @fragment('resultados')
    @include('compartido.contador', ['total' => $lotes->total(), 'singular' => 'lote', 'plural' => 'lotes'])
    @if ($lotes->isEmpty())
        @include('compartido.vacio', ['mensaje' => $hayFiltros ? 'No hay lotes que coincidan.' : "Nada ha vencido ni vence en los próximos {$diasAlerta} días.", 'quitar' => $hayFiltros ? route('caducidad.index') : null])
    @else
        <div class="table-responsive">
            <table class="table align-middle bg-body tabla-compacta tabla-apilable" role="table">
                <caption class="visually-hidden">Lotes con existencias, del que vence antes al que vence después</caption>
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Producto</th>
                        <th scope="col" role="columnheader">Lote</th>
                        <th scope="col" role="columnheader">Caducidad</th>
                        <th scope="col" role="columnheader">Existencias</th>
                        <th scope="col" role="columnheader"><span class="visually-hidden">Acciones</span></th>
                    </tr>
                </thead>
                @foreach ($lotes->groupBy(fn ($lote) => \App\Enums\UrgenciaCaducidad::de($lote->dias_restantes, $diasAlerta)->value) as $valor => $grupo)
                    @php($urgencia = \App\Enums\UrgenciaCaducidad::from($valor))
                    <tbody role="rowgroup">
                        <tr role="row" class="fila-grupo fila-grupo--{{ $valor }}">
                            <th scope="rowgroup" role="rowheader" colspan="5">
                                {{ $urgencia->titulo($diasAlerta) }}
                                {{-- Con varias páginas, lo de esta página no es el total del grupo. --}}
                                @unless ($lotes->hasPages())
                                    <span class="fw-normal">({{ $grupo->count() }})</span>
                                @endunless
                            </th>
                        </tr>
                        @foreach ($grupo as $lote)
                            @php($contenido = \App\Models\Presentacion::contenido($porLote->get($lote->id, collect()), $presentaciones))
                            <tr role="row">
                                <td role="cell" data-etiqueta="">
                                    <div class="d-flex align-items-center gap-3">
                                        @include('compartido.miniatura', ['producto' => $lote->producto, 'lado' => 44])
                                        <div class="lista-tareas__texto">
                                            <a href="{{ route('inventario.show', $lote->producto_id) }}" class="fila-enlace">{{ $lote->producto->nombre }}</a>
                                            <div class="solo-estrecha small text-body-secondary">{{ $contenido }}, lote {{ $lote->etiqueta() }}</div>
                                            <div class="solo-estrecha">@include('caducidad._cuando', ['conFecha' => true])</div>
                                        </div>
                                    </div>
                                </td>
                                <td role="cell" data-etiqueta="Lote" class="solo-ancha">{{ $lote->etiqueta() }}</td>
                                <td role="cell" data-etiqueta="Caducidad" class="solo-ancha">
                                    {{ $lote->fecha_caducidad->format('d/m/Y') }}
                                    @include('caducidad._cuando')
                                </td>
                                <td role="cell" data-etiqueta="Existencias" class="solo-ancha">{{ $contenido }}</td>
                                <td role="cell" data-etiqueta="" class="text-end fila-accion">@include('caducidad._retirar')</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <p class="small text-body-secondary">
            Se avisa cuando faltan {{ $diasAlerta }} días o menos.
            @can('administrar')
                <a href="{{ route('configuracion.edit') }}">Cambiar el periodo</a>
            @endcan
        </p>

        {{ $lotes->links() }}
    @endif
    @endfragment
    </div>
@endsection
