<?php

namespace App\Enums;

/**
 * Requerimientos §5.2 y §5.5.
 */
enum TipoMovimiento: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
    case Conversion = 'conversion';
    case Ajuste = 'ajuste';
    case Reversion = 'reversion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Conversion => 'Conversión',
            self::Ajuste => 'Ajuste',
            self::Reversion => 'Reversión',
        };
    }

    /** Lo que hizo la persona, según si la línea suma o resta: «Luis retiró 2 fundas de…». */
    public function verbo(bool $suma): string
    {
        return match ($this) {
            self::Entrada => 'recibió',
            self::Salida => 'retiró',
            self::Conversion => $suma ? 'obtuvo' : 'convirtió',
            self::Ajuste => $suma ? 'sumó' : 'descontó',
            self::Reversion => $suma ? 'devolvió' : 'quitó',
        };
    }
}
