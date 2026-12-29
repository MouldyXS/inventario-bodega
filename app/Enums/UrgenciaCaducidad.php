<?php

namespace App\Enums;

/**
 * Cuánta prisa corre un lote con caducidad (§9.7): los grupos de la pantalla de Caducidad. Los cortes de 7 y 14 días
 * son fijos; el periodo de aviso lo cambia el administrador.
 */
enum UrgenciaCaducidad: string
{
    case Vencido = 'vencido';
    case EstaSemana = 'esta_semana';
    case OtraSemana = 'otra_semana';
    case EnPeriodo = 'en_periodo';
    case MasAdelante = 'mas_adelante';

    public static function de(int $dias, int $diasAlerta): self
    {
        return match (true) {
            $dias < 0 => self::Vencido,
            $dias <= 7 => self::EstaSemana,
            $dias <= 14 => self::OtraSemana,
            $dias <= $diasAlerta => self::EnPeriodo,
            default => self::MasAdelante,
        };
    }

    public function titulo(int $diasAlerta): string
    {
        return match ($this) {
            self::Vencido => 'Ya venció',
            self::EstaSemana => 'Vence en 7 días o menos',
            self::OtraSemana => 'Vence en 8 a 14 días',
            self::EnPeriodo => $diasAlerta > 15 ? "Vence en 15 a {$diasAlerta} días" : 'Vence en 15 días',
            self::MasAdelante => 'Más adelante',
        };
    }

    /** Tipo de compartido/estado: rojo solo lo vencido y ámbar solo lo de esta semana. El resto va sin color. */
    public function tipoEstado(): ?string
    {
        return match ($this) {
            self::Vencido => 'vencido',
            self::EstaSemana => 'proximo',
            default => null,
        };
    }
}
