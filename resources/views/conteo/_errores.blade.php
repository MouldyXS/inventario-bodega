{{-- Rechazos que no son de un campo: conteo cambiado o terminado, formulario ya usado. --}}
@foreach (['conteo', 'token'] as $clave)
    @error($clave)
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror
@endforeach
