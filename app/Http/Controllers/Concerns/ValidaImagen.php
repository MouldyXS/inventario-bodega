<?php

namespace App\Http\Controllers\Concerns;

use App\Services\CatalogoService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

/**
 * Validación del archivo de imagen de un producto, igual en la ficha y en el apartado Imágenes.
 */
trait ValidaImagen
{
    private function imagenValidada(Request $request): UploadedFile
    {
        $request->validate([
            'imagen' => ['required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(CatalogoService::IMAGEN_MAX_KB)],
        ], [
            'imagen.required' => 'Elige una imagen.',
            'imagen.uploaded' => 'La foto no se pudo subir: puede ser demasiado grande. Prueba con otra más pequeña.',
            'imagen.max' => 'La imagen no puede superar 8 MB.',
            'imagen.image' => 'El archivo debe ser una imagen JPEG, PNG o WebP.',
            'imagen.mimes' => 'El archivo debe ser una imagen JPEG, PNG o WebP.',
        ]);

        return $request->file('imagen');
    }
}
