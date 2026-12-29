<?php

namespace Tests\Unit;

use App\Models\Presentacion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Las cantidades se escriben como se dicen en la bodega; el nombre guardado no cambia.
 */
class PresentacionTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function cantidades(): array
    {
        return [
            'una' => ['Caja x12', 1, '1 caja x12'],
            'varias' => ['Caja x12', 3, '3 cajas x12'],
            'ninguna' => ['Botella', 0, '0 botellas'],
            'miles' => ['Funda', 1250, '1.250 fundas'],
            'resta' => ['Funda', -2, '-2 fundas'],
            'resta una' => ['Funda', -1, '-1 funda'],
            'consonante' => ['Unidad', 2, '2 unidades'],
            'pierde la tilde' => ['Cartón x30', 2, '2 cartones x30'],
            'conserva la tilde en singular' => ['Cartón x30', 1, '1 cartón x30'],
            'termina en z' => ['Nuez', 2, '2 nueces'],
            'extranjera' => ['Pack x6', 2, '2 packs x6'],
            'termina en x' => ['Six pack', 2, '2 six pack'],
            'media docena' => ['Media docena', 2, '2 medias docenas'],
            'abreviatura' => ['kg', 5, '5 kg'],
            'sigla' => ['PET 500', 5, '5 PET 500'],
            'mayúsculas' => ['CAJA X12', 2, '2 cajas X12'],
            'con número' => ['Cubeta de 30', 6, '6 cubetas de 30'],
        ];
    }

    #[DataProvider('cantidades')]
    public function test_la_cantidad_concuerda_con_el_nombre(string $nombre, int $cantidad, string $esperado): void
    {
        $this->assertSame($esperado, (new Presentacion(['nombre' => $nombre]))->cantidad($cantidad));
    }

    public function test_el_contenido_va_de_mayor_a_menor(): void
    {
        $presentaciones = collect([
            1 => new Presentacion(['nombre' => 'Botella', 'factor' => 1]),
            2 => new Presentacion(['nombre' => 'Caja x12', 'factor' => 12]),
        ]);
        $filas = collect([(object) ['presentacion_id' => 1, 'cantidad' => 5], (object) ['presentacion_id' => 2, 'cantidad' => 4]]);

        $this->assertSame('4 cajas x12 y 5 botellas', Presentacion::contenido($filas, $presentaciones));
        $this->assertSame('', Presentacion::contenido(collect(), $presentaciones));
    }
}
