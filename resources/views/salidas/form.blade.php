@extends('layouts.app')

@section('titulo', 'Retirar '.$producto->nombre)

@section('contenido')
    <x-cabecera-producto :producto="$producto" :titulo="'Retirar '.$producto->nombre">
        {{ $producto->marca ?: 'Sin marca' }}@if ($lotes->isNotEmpty()). Hay {{ $base->cantidad($lotes->sum('existencia_base')) }} en total{{ $vencidos->isNotEmpty() ? ', con lo vencido' : '' }}.@endif
        <a href="{{ route('salidas.create') }}" class="text-nowrap">Cambiar producto</a>
    </x-cabecera-producto>

    @if ($lotes->isEmpty())
        @if ($faltaContar)
            <div class="alert alert-warning">
                {{ $faltaContar === \App\Enums\EstadoConteo::AMedias ? 'El conteo de este producto está a medias.' : 'Este producto todavía está sin contar.' }}
                Hasta que se termine de contar, sus salidas se manejan como hasta ahora, fuera del sistema.
                <a href="{{ route('conteo.show', $producto) }}" class="alert-link">Ir al conteo</a>
            </div>
        @else
            <div class="alert alert-warning">Este producto no tiene existencias.</div>
        @endif
    @else
        @if ($errors->has('token') || $errors->has('lineas'))
            <div class="alert alert-danger" role="alert">{{ $errors->first('token') ?: $errors->first('lineas') }}</div>
        @endif
        @error('aperturas')
            <div class="alert alert-warning" role="alert">{{ $message }}</div>
        @enderror

        <form method="POST" action="{{ route('salidas.store') }}" class="retirar" data-retirar data-enter-avanza>
            @csrf
            <input type="hidden" name="producto_id" value="{{ $producto->id }}">
            <input type="hidden" name="token" value="{{ $token }}">

            {{-- RF-07: lotes en orden FEFO; el que vence antes se señala y el usuario elige. --}}
            <fieldset class="mb-4">
                <legend class="h5">¿De qué lote?</legend>
                @foreach ($vigentes as $lote)
                    @include('salidas._lote')
                @endforeach
                @if ($vencidos->isNotEmpty())
                    <div @class(['lotes-vencidos', 'mt-3' => $vigentes->isNotEmpty()]) data-vencidos>
                        <p class="mb-2" data-aviso-vencidos>Lo vencido solo sale con el motivo «Producto vencido» o «Producto dañado».
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-sacar-vencido hidden>Retirar lo vencido</button>
                        </p>
                        @foreach ($vencidos as $lote)
                            @include('salidas._lote')
                        @endforeach
                    </div>
                @endif
                @if ($lotes->count() > 1)
                    <button type="button" class="btn btn-link px-0" data-varios-lotes hidden>Sacar también de otro lote</button>
                @endif
            </fieldset>

            <h2 class="h5">¿Cuánto?</h2>
            <p class="text-body-secondary" data-falta-lote hidden>Primero toca el lote del que sacas.</p>
            @foreach ($lotes as $lote)
                @include('salidas._cantidades')
            @endforeach

            {{-- Lo que se va a abrir: lo escribe la pantalla al cambiar una cantidad y el servidor lo comprueba. --}}
            <div data-aperturas>
                @foreach ($aperturas as $i => $apertura)
                    @foreach ($apertura as $campo => $valor)
                        <input type="hidden" name="aperturas[{{ $i }}][{{ $campo }}]" value="{{ $valor }}">
                    @endforeach
                @endforeach
            </div>
            <div data-avisos aria-live="polite"></div>

            <details class="card mb-3" @if ($motivo !== \App\Enums\MotivoMovimiento::VentaEntrega || $errors->hasAny(['motivo', 'fecha', 'observacion'])) open @endif>
                <summary class="card-body d-flex justify-content-between align-items-center gap-3">
                    <span><strong data-resumen-motivo>{{ $motivo->etiqueta() }}</strong>, <span data-resumen-fecha>{{ old('fecha') ? 'el '.\Illuminate\Support\Carbon::parse(old('fecha'))->format('d/m/Y H:i') : 'ahora mismo' }}</span></span>
                    <span class="btn btn-outline-primary btn-sm" aria-hidden="true">Cambiar</span>
                </summary>
                <div class="card-body pt-0">
                    <div class="mb-3">
                        @include('compartido.motivo', ['motivos' => $motivos, 'seleccionado' => $motivo->value])
                    </div>
                    <div class="mb-3" style="max-width: 20rem">
                        <label for="fecha" class="form-label">Fecha y hora <span class="text-body-secondary">(vacía: ahora mismo)</span></label>
                        <input type="datetime-local" id="fecha" name="fecha" max="{{ now()->addDay()->format('Y-m-d\TH:i') }}" value="{{ old('fecha') }}"
                               class="form-control @error('fecha') is-invalid @enderror">
                        @error('fecha')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div>
                        <label for="observacion" class="form-label">Observaciones <span class="text-body-secondary">(obligatorias con «Otro motivo»)</span></label>
                        <textarea id="observacion" name="observacion" rows="2" maxlength="2000"
                                  class="form-control @error('observacion') is-invalid @enderror">{{ old('observacion') }}</textarea>
                        @error('observacion')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </details>

            <div class="barra-acciones">
                <button type="submit" class="btn btn-primary btn-lg w-100" data-retirar-boton>Retirar</button>
            </div>
        </form>
    @endif
@endsection
