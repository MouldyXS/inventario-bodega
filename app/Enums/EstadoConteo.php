<?php

namespace App\Enums;

/**
 * Situación de un producto durante el conteo de la bodega (modo conteo).
 */
enum EstadoConteo: string
{
    case SinContar = 'sin_contar';
    case AMedias = 'a_medias';
    case Contado = 'contado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SinContar => 'Sin contar',
            self::AMedias => 'A medias',
            self::Contado => 'Contado',
        };
    }
}
