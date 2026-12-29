<?php

namespace Tests\Feature\Inventario;

use App\Services\ExistenciasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Indicadores del panel principal (Requerimientos RF-10). Hoy es el
 * 30-10-2026; periodo de alerta de 30 días.
 */
class IndicadoresTest extends TestCase
{
    use PreparaInventario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararInventario();
    }

    public function test_bajo_minimo_usa_la_existencia_disponible_e_ignora_productos_sin_minimo(): void
    {
        $this->aceite->update(['stock_minimo' => 5]);
        $this->recibir($this->botella, 5, 'L1', '2027-06-30');
        $this->assertSame(0, (new ExistenciasService)->consultaBajoMinimo()->count());

        // Con 10 vencidas más, la existencia física sube pero la disponible sigue en 5.
        $this->recibir($this->botella, 10, 'VIEJO', '2026-10-01');
        $this->aceite->update(['stock_minimo' => 6]);
        $this->assertSame([$this->aceite->id], (new ExistenciasService)->consultaBajoMinimo()->pluck('id')->all());

        $this->aceite->update(['stock_minimo' => null]);
        $this->assertSame(0, (new ExistenciasService)->consultaBajoMinimo()->count());
    }
}
