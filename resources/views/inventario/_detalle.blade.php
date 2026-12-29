{{-- Lo que se despliega al tocar un producto en tablet y móvil. En la PC no se muestra: el nombre lleva a sus existencias. --}}
<tr role="row" class="fila-detalle" id="lotes-{{ $producto->id }}" hidden>
    <td role="cell" colspan="5" data-etiqueta="">
        @if ($faltaContar)
            <p class="mb-2">Todavía no hay existencias registradas: falta terminar de contarlo.</p>
        @elseif ($susLotes->isEmpty())
            <p class="mb-2 text-body-secondary">No hay lotes con existencias.</p>
        @else
            <ul class="list-unstyled mb-2">
                @foreach ($susLotes->take(4) as $lote)
                    <li class="mb-1">
                        <strong>{{ \App\Models\Presentacion::contenido($porLote->get($lote->id, collect()), $presentaciones) }}</strong>
                        <span class="text-body-secondary">{{ $lote->fecha_caducidad ? ($existencias->estaVencido($lote) ? 'venció el ' : 'vence el ').$lote->fecha_caducidad->format('d/m/Y') : 'sin caducidad' }}, lote {{ $lote->etiqueta() }}</span>
                    </li>
                @endforeach
                @if ($susLotes->count() > 4)
                    <li><a href="{{ route('inventario.show', $producto) }}">Ver los {{ $susLotes->count() }} lotes</a></li>
                @endif
            </ul>
        @endif
        <p class="small text-body-secondary mb-2">{{ $producto->categoria->nombre }}@if (! $faltaContar && $producto->existencia_fisica !== $producto->existencia_disponible). Con los vencidos hay {{ $producto->presentacionBase?->cantidad($producto->existencia_fisica) }}@endif</p>
        <div class="d-flex flex-wrap gap-2">
            @if ($faltaContar)
                <a href="{{ route('conteo.show', $producto) }}" class="btn btn-primary">Contar</a>
            @else
                @if ($susLotes->isNotEmpty())
                    <a href="{{ route('salidas.create', ['producto' => $producto->id, 'motivo' => $producto->existencia_disponible > 0 ? null : 'vencido']) }}" class="btn btn-primary">Retirar</a>
                @endif
                @if ($producto->activo)
                    <a href="{{ route('recepciones.create', ['producto' => $producto->id]) }}" class="btn btn-outline-primary">Recibir</a>
                @endif
            @endif
            <a href="{{ route('inventario.show', $producto) }}" class="btn btn-link">Ver todo</a>
        </div>
    </td>
</tr>
