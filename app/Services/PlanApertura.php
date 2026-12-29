<?php

namespace App\Services;

/**
 * Qué cajas hay que abrir en un lote para poder sacar unidades sueltas (diseño «Uso diario con menos toques»).
 *
 * Solo se abre para completar unidades base: primero la presentación más pequeña que tenga existencias y, si no
 * alcanza, la siguiente. resources/js/apertura.js hace el mismo cálculo para avisar en pantalla; decide este.
 */
final class PlanApertura
{
    /**
     * @param  array<int, int>  $saldos  Existencia del lote por presentacion_id.
     * @param  array<int, int>  $factores  Factor por presentacion_id, con la base.
     * @param  array<int, int>  $retiros  Lo que se saca del lote por presentacion_id.
     * @return array<int, int>|null Cuántas se abren por presentacion_id; vacío si no hace falta y null si no alcanza.
     */
    public static function calcular(array $saldos, array $factores, int $baseId, array $retiros): ?array
    {
        $faltan = ($retiros[$baseId] ?? 0) - ($saldos[$baseId] ?? 0);
        $abrir = [];
        unset($factores[$baseId]);
        uksort($factores, fn (int $a, int $b) => [$factores[$a], $a] <=> [$factores[$b], $b]);

        foreach ($factores as $id => $factor) {
            // Lo que se saca cerrado no se puede abrir.
            $disponibles = ($saldos[$id] ?? 0) - ($retiros[$id] ?? 0);

            if ($faltan <= 0 || $disponibles <= 0) {
                continue;
            }

            $abrir[$id] = min($disponibles, intdiv($faltan + $factor - 1, $factor));
            $faltan -= $abrir[$id] * $factor;
        }

        return $faltan > 0 ? null : $abrir;
    }
}
