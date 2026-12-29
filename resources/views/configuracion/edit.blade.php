@extends('layouts.app')

@section('titulo', 'Configuración')

@section('contenido')
    <x-cabecera-pagina titulo="Configuración">Conteo de la bodega, copias de seguridad, imágenes y alertas de caducidad.</x-cabecera-pagina>

    <div class="card card-body mb-4" style="max-width: 32rem">
        <h2 class="h5">Conteo de la bodega</h2>
        @error('modo_conteo')
            <div class="alert alert-danger" role="alert">{{ $message }}</div>
        @enderror
        @if ($conteoActivo)
            <p class="mb-2"><strong>En marcha.</strong> {{ $conteoResumen['contado'] }} contados · {{ $conteoResumen['a_medias'] }} a medias · {{ $conteoResumen['sin_contar'] }} sin contar.</p>
            @if ($conteoPendientes->isNotEmpty())
                <p class="mb-1">Para cerrarlo, termina antes los que están a medias:</p>
                <ul class="mb-3">
                    @foreach ($conteoPendientes as $pendiente)
                        <li><a href="{{ route('conteo.show', $pendiente) }}">{{ $pendiente->nombre }}</a></li>
                    @endforeach
                </ul>
            @endif
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('conteo.index') }}" class="btn btn-primary">Ir al conteo</a>
                @if ($conteoPendientes->isEmpty())
                    <form method="POST" action="{{ route('configuracion.conteo.cerrar') }}" data-un-envio>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-secondary">Cerrar conteo</button>
                    </form>
                @endif
            </div>
        @else
            <p>Añade «Conteo» al menú para contar la bodega desde la tablet. Mientras esté en marcha, Recibir se detiene con los productos que falten por contar.</p>
            <form method="POST" action="{{ route('configuracion.conteo.empezar') }}" data-un-envio>
                @csrf
                <button type="submit" class="btn btn-primary">Empezar conteo</button>
            </form>
        @endif
    </div>

    <div class="card card-body mb-4" style="max-width: 32rem">
        <h2 class="h5">Copias de seguridad</h2>
        @include('panel._estado-respaldo', ['respaldo' => $respaldo])
        @if ($respaldo['instalado'])
            <div class="form-text">Se hacen solas dos veces al día (13:00 y 23:30) en el disco D:, protegidas con tu contraseña de las copias.</div>
        @endif
    </div>

    {{-- Solo lectura: estado del servidor para las imágenes de productos (docs/OPERACION.md). --}}
    <div class="card card-body mb-4" style="max-width: 32rem">
        <h2 class="h5">Imágenes de productos</h2>
        @if ($imagenes['webp'] && $imagenes['subida_suficiente'])
            <p class="mb-2">@include('compartido.estado', ['tipo' => 'activo', 'texto' => 'Listo para guardar fotos'])</p>
        @else
            <div class="alert alert-warning small mb-2">Todavía no se pueden guardar fotos. Enseña los datos técnicos a quien instaló el programa.</div>
        @endif
        <details @if (! $imagenes['webp'] || ! $imagenes['subida_suficiente']) open @endif>
            <summary class="small">Datos técnicos</summary>
            <dl class="row mt-2 mb-0 small">
                <dt class="col-7">Procesar imágenes (GD)</dt>
                <dd class="col-5">{{ $imagenes['gd'] ? 'Sí' : 'No' }}</dd>
                <dt class="col-7">Formato WebP</dt>
                <dd class="col-5">{{ $imagenes['webp'] ? 'Sí' : 'No' }}</dd>
                <dt class="col-7">Orientación de fotos (EXIF)</dt>
                <dd class="col-5">{{ $imagenes['exif'] ? 'Sí' : 'No (las fotos pueden verse giradas)' }}</dd>
                <dt class="col-7">Subida máxima / formulario</dt>
                <dd class="col-5">{{ $imagenes['subida_mb'] }} MB / {{ $imagenes['post_mb'] }} MB</dd>
                <dt class="col-7">Memoria por petición</dt>
                <dd class="col-5">{{ $imagenes['memoria'] }}</dd>
            </dl>
        </details>
    </div>

    <form method="POST" action="{{ route('configuracion.update') }}" class="card card-body" style="max-width: 32rem">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="dias_alerta_caducidad" class="form-label">Periodo de alerta de caducidad</label>
            <div class="input-group">
                <input type="number" id="dias_alerta_caducidad" name="dias_alerta_caducidad" min="{{ $minimo }}" max="{{ $maximo }}" step="1"
                       inputmode="numeric" value="{{ old('dias_alerta_caducidad', $diasAlerta) }}" required
                       class="form-control @error('dias_alerta_caducidad') is-invalid @enderror">
                <span class="input-group-text">días</span>
                @error('dias_alerta_caducidad')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="form-text">
                Un lote pasa a «próximo a caducar» cuando faltan este número de días o menos para su caducidad.
            </div>
        </div>

        <div>
            <button type="submit" class="btn btn-primary">Guardar</button>
        </div>
    </form>
@endsection
