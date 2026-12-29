@extends('layouts.app')

@section('titulo', 'Inicio')

{{-- RF-10, §9.1: qué hacer hoy. Arriba lo que más se usa; después, lo urgente con su botón. --}}
@section('contenido')
    <h1 class="visually-hidden">Inicio</h1>

    <form method="GET" action="{{ route('inventario.index') }}" role="search" class="inicio-buscar mb-3">
        <label for="q" class="visually-hidden">Buscar un producto</label>
        <div class="campo-busqueda flex-grow-1">
            <svg class="icono" aria-hidden="true"><use href="#i-buscar"/></svg>
            <input type="search" id="q" name="q" class="form-control form-control-lg" placeholder="Nombre, marca o código"
                   autocomplete="off" inputmode="search" enterkeyhint="search">
        </div>
        <button type="submit" class="btn btn-outline-primary btn-lg">Buscar</button>
    </form>

    <div class="inicio-accesos mb-4">
        @if ($modoConteo)
            <a href="{{ route('conteo.index') }}" class="btn btn-outline-primary acceso-grande"><svg class="icono" aria-hidden="true"><use href="#i-conteo"/></svg>Conteo</a>
        @endif
        <a href="{{ route('recepciones.create') }}" class="btn btn-primary acceso-grande"><svg class="icono" aria-hidden="true"><use href="#i-recibir"/></svg>Recibir</a>
        <a href="{{ route('salidas.create') }}" class="btn btn-success acceso-grande"><svg class="icono" aria-hidden="true"><use href="#i-retirar"/></svg>Retirar</a>
    </div>

    @if ($avisoRespaldo)
        <a href="{{ route('configuracion.edit') }}" class="card mb-4 text-decoration-none text-body">
            <span class="fila-atencion">
                <span class="fila-atencion__icono fila-atencion--peligro"><svg class="icono" aria-hidden="true"><use href="#i-alerta"/></svg></span>
                <span class="fila-atencion__texto">
                    <strong>Copias de seguridad</strong>
                    <span>
                        @if (! $avisoRespaldo['instalado'])
                            Todavía no están activadas. Si el computador falla, se pierde el inventario.
                        @elseif ($avisoRespaldo['ultimo_ok'] === null)
                            Todavía no se ha guardado ninguna.
                        @else
                            La última es del {{ $avisoRespaldo['ultimo_ok']->format('d/m/Y') }}. Lo registrado después no está guardado en ninguna copia.
                        @endif
                    </span>
                </span>
                <svg class="icono text-body-secondary" aria-hidden="true"><use href="#i-siguiente"/></svg>
            </span>
        </a>
    @endif

    @if ($lotes->isEmpty() && $seAcaban->isEmpty())
        <div class="card mb-4">
            <div class="fila-atencion">
                <span class="fila-atencion__icono fila-atencion--exito"><svg class="icono" aria-hidden="true"><use href="#i-exito"/></svg></span>
                <div class="fila-atencion__texto">
                    <strong>Todo en orden</strong>
                    <span class="text-body-secondary">Nada vence en los próximos {{ $diasAlerta }} días y ningún producto está por debajo de su mínimo.</span>
                </div>
            </div>
        </div>
    @endif

    <div class="inicio-tareas">
        @if ($lotes->isNotEmpty())
            <section aria-labelledby="t-sacar">
                <h2 class="h5" id="t-sacar">Saca esto primero</h2>
                <ul class="lista-tareas">
                    @foreach ($lotes as $lote)
                        @php($urgencia = \App\Enums\UrgenciaCaducidad::de($lote->dias_restantes, $diasAlerta))
                        <li>
                            @include('compartido.miniatura', ['producto' => $lote->producto, 'lado' => 44])
                            <div class="lista-tareas__texto">
                                <a href="{{ route('inventario.show', $lote->producto_id) }}">{{ $lote->producto->nombre }}</a>
                                <div class="small text-body-secondary">{{ \App\Models\Presentacion::contenido($porLote->get($lote->id, collect()), $presentaciones) }}, lote {{ $lote->etiqueta() }}</div>
                                @include('caducidad._cuando', ['conFecha' => true])
                            </div>
                            @include('caducidad._retirar')
                        </li>
                    @endforeach
                </ul>
                @if ($totalLotes > $lotes->count())
                    <a href="{{ route('caducidad.index') }}" class="enlace-lista">Ver los {{ $totalLotes }} lotes</a>
                @endif
            </section>
        @endif

        @if ($seAcaban->isNotEmpty())
            <section aria-labelledby="t-acaban">
                <h2 class="h5" id="t-acaban">Se está acabando</h2>
                <ul class="lista-tareas">
                    @foreach ($seAcaban as $producto)
                        <li>
                            @include('compartido.miniatura', ['producto' => $producto, 'lado' => 44])
                            <div class="lista-tareas__texto">
                                <a href="{{ route('inventario.show', $producto) }}">{{ $producto->nombre }}</a>
                                @if ($producto->existencia_disponible <= 0)
                                    <div>@include('compartido.estado', ['tipo' => 'agotado', 'texto' => 'Agotado'])</div>
                                @else
                                    <div class="small">{{ abs($producto->existencia_disponible) === 1 ? 'Queda' : 'Quedan' }} {{ $producto->presentacionBase?->cantidad($producto->existencia_disponible) }}</div>
                                @endif
                                <div class="small text-body-secondary">Mínimo: {{ $producto->presentacionBase?->cantidad($producto->stock_minimo) }}</div>
                            </div>
                            <a href="{{ route('recepciones.create', ['producto' => $producto->id]) }}" class="btn btn-outline-primary">Recibir<span class="visually-hidden"> {{ $producto->nombre }}</span></a>
                        </li>
                    @endforeach
                </ul>
                @if ($totalSeAcaban > $seAcaban->count())
                    <a href="{{ route('inventario.index', ['ver' => 'acaban']) }}" class="enlace-lista">Ver los {{ $totalSeAcaban }} productos</a>
                @endif
            </section>
        @endif
    </div>

    <section class="ultimo-movimiento" aria-labelledby="t-ultimo">
        <h2 class="h6 mb-1" id="t-ultimo">Último movimiento</h2>
        @if ($ultimo === null)
            <p class="text-body-secondary mb-0">Todavía no hay movimientos.</p>
        @else
            <a href="{{ route('movimientos.show', $ultimo->movimiento_id) }}" class="enlace-lista">{{ $ultimo->frase() }}</a>
            <div class="small text-body-secondary">
                {{ $ultimo->movimiento->created_at->format('d/m/Y H:i') }}@if ($ultimo->movimiento->created_at->format('Y-m-d H:i') !== $ultimo->movimiento->fecha->format('Y-m-d H:i')), ocurrió el {{ $ultimo->movimiento->fecha->format('d/m/Y H:i') }}@endif
            </div>
            <a href="{{ route('historial.index') }}" class="enlace-lista">Ver el historial</a>
        @endif
    </section>
@endsection
