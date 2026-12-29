@extends('layouts.app')

@section('titulo', 'Contar '.$producto->nombre)

@section('contenido')
    <x-cabecera-producto :producto="$producto" :titulo="$producto->nombre">
        {{ $producto->marca ?: 'Sin marca' }} · {{ $producto->categoria->nombre }}
        · <a href="{{ route('conteo.index') }}">Volver a la lista</a>
        <div class="mt-1">@include('compartido.estado', ['tipo' => $estado->value])</div>
    </x-cabecera-producto>

    @include('conteo._errores')

    @if (! $anotando)
        <div class="card card-body mb-3" style="max-width: 48rem">
            <div class="small text-body-secondary">Registrado en el inventario</div>
            <div class="fs-4 fw-semibold mb-2">{{ number_format($existencia, 0, ',', '.') }} <span class="fs-6 fw-normal">{{ $base?->unidades($existencia) }}</span></div>
            <a href="{{ route('inventario.show', $producto) }}">Ver lotes y caducidades</a>
        </div>
        <p class="mb-2">¿Apareció más en otro rincón?</p>
        <form method="POST" action="{{ route('conteo.mas', $producto) }}" data-un-envio>
            @csrf
            <button type="submit" class="btn btn-primary btn-lg">Encontré más</button>
        </form>
        <p class="small text-body-secondary mt-3" style="max-width: 48rem">Si la cantidad registrada está mal, corrígela con «Ajuste por conteo» en Inventario.</p>
    @else
        @if ($abierto?->adicional)
            <div class="alert alert-warning" style="max-width: 48rem">
                Ya hay <strong>{{ $base?->cantidad($existencia) }}</strong> registradas. Anota <strong>solo</strong> lo que no se había contado.
            </div>
        @endif

        @php
            $anterior = session('anterior', []);
            $elegida = (int) old('presentacion_id', $anterior['presentacion_id'] ?? ($presentaciones->count() === 1 ? $presentaciones->first()->id : 0));
        @endphp
        <form method="POST" action="{{ route('conteo.anotar', $producto) }}" class="card card-body mb-4" style="max-width: 48rem" data-enter-avanza data-un-envio>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="conteo_id" value="{{ $abierto?->id }}">

            <fieldset class="mb-3">
                <legend class="form-label fs-6">¿Cómo viene?</legend>
                <div class="d-flex flex-wrap gap-2">
                    @foreach ($presentaciones as $presentacion)
                        <input type="radio" class="btn-check" name="presentacion_id" id="presentacion-{{ $presentacion->id }}" value="{{ $presentacion->id }}" required @checked($elegida === $presentacion->id)>
                        <label class="btn btn-outline-primary btn-lg" for="presentacion-{{ $presentacion->id }}">{{ $presentacion->nombre }}</label>
                    @endforeach
                </div>
                @error('presentacion_id')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                @can('gestionar-catalogo')
                    <a class="small d-inline-block mt-2" href="{{ route('productos.show', $producto) }}">Añadir otra presentación</a>
                @endcan
            </fieldset>

            <div class="row g-3">
                <div class="col-12 col-sm-6">
                    <label for="cantidad" class="form-label">Cantidad</label>
                    @include('compartido.cantidad', ['id' => 'cantidad', 'name' => 'cantidad', 'min' => 1, 'valor' => old('cantidad'), 'grande' => true, 'requerido' => true, 'error' => $errors->first('cantidad')])
                </div>
                @if ($producto->controla_caducidad)
                    <div class="col-12 col-sm-6">
                        <label for="fecha_caducidad" class="form-label">Vence</label>
                        <input type="date" id="fecha_caducidad" name="fecha_caducidad" value="{{ old('fecha_caducidad', $anterior['fecha_caducidad'] ?? '') }}" required
                               class="form-control form-control-lg @error('fecha_caducidad') is-invalid @enderror">
                        @error('fecha_caducidad')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                @endif
                <div class="col-12 d-grid d-sm-block">
                    <button type="submit" class="btn btn-primary btn-lg">Anotar</button>
                </div>
            </div>
        </form>

        <section style="max-width: 48rem" aria-labelledby="anotado-titulo">
            <h2 class="h5" id="anotado-titulo">Anotado</h2>
            @if ($total === null)
                <p class="text-body-secondary">Todavía nada. Cada anotación se guarda al instante.</p>
            @else
                <ul class="list-group list-unstyled mb-3">
                    @foreach ($abierto->anotaciones as $anotacion)
                        <li class="list-group-item d-flex align-items-center gap-3">
                            <span class="fs-4 fw-semibold text-end" style="min-width: 3.5rem">{{ number_format($anotacion->cantidad, 0, ',', '.') }}</span>
                            <span class="flex-grow-1 min-w-0">
                                <span class="d-block fw-semibold nombre-producto">{{ $anotacion->presentacion->unidades($anotacion->cantidad) }}</span>
                                <span class="d-block small text-body-secondary">
                                    {{ $anotacion->fecha_caducidad ? 'vence '.$anotacion->fecha_caducidad->format('d/m/Y') : 'sin caducidad' }}
                                    · {{ $anotacion->usuario->name }} {{ $anotacion->created_at->isToday() ? $anotacion->created_at->format('H:i') : $anotacion->created_at->format('d/m H:i') }}
                                </span>
                                @if ($anotacion->fecha_caducidad?->toDateString() < now()->toDateString() && $anotacion->fecha_caducidad)
                                    @include('compartido.estado', ['tipo' => 'vencido'])
                                @endif
                            </span>
                            <form method="POST" action="{{ route('conteo.quitar', [$producto, $anotacion->id]) }}" data-un-envio>
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger" aria-label="Quitar {{ $anotacion->presentacion->cantidad($anotacion->cantidad) }}">Quitar</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <p class="fs-5"><strong>Total: {{ $total }}</strong></p>
            @endif
        </section>

        <div class="d-flex flex-wrap gap-2 barra-acciones">
            <a href="{{ route('conteo.confirmar', $producto) }}" class="btn btn-success btn-lg">Terminado</a>
            <a href="{{ route('conteo.index') }}" class="btn btn-outline-secondary btn-lg">Seguir después</a>
        </div>
    @endif
@endsection
