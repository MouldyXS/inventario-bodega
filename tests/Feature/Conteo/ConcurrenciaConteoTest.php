<?php

namespace Tests\Feature\Conteo;

use App\Enums\EstadoConteo;
use App\Models\Categoria;
use App\Models\Conteo;
use App\Models\ConteoAnotacion;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\User;
use App\Services\CatalogoService;
use App\Services\ConteoService;
use Illuminate\Support\Str;
use Tests\Feature\Inventario\LanzaProcesos;
use Tests\TestCase;

/**
 * Conteo con varias personas a la vez, desde procesos independientes.
 */
class ConcurrenciaConteoTest extends TestCase
{
    use LanzaProcesos;

    private const PROCESOS = 5;

    private User $usuario;

    private Producto $aceite;

    private ConteoService $conteo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conteo = new ConteoService;
        $this->conteo->empezar(User::factory()->admin()->create());
        $this->usuario = User::factory()->create();
        $this->aceite = (new CatalogoService)->crearProducto([
            'categoria_id' => Categoria::factory()->create()->id,
            'nombre' => 'Aceite de girasol 1 L',
        ], 'Botella');
    }

    /**
     * @return array<string, mixed>
     */
    private function anotacion(string $token, ?int $conteoId = null): array
    {
        return [
            'operacion' => 'anotar', 'usuario_id' => $this->usuario->id, 'token' => $token, 'producto_id' => $this->aceite->id,
            'conteo_id' => $conteoId, 'presentacion_id' => $this->aceite->presentacionBase->id, 'cantidad' => 2, 'fecha_caducidad' => '2027-01-31',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cierre(string $token): array
    {
        $abierto = $this->conteo->conteoAbierto($this->aceite);

        return [
            'operacion' => 'terminar', 'usuario_id' => $this->usuario->id, 'token' => $token, 'producto_id' => $this->aceite->id,
            'conteo_id' => $abierto->id, 'huella' => $this->conteo->huella($abierto),
        ];
    }

    private function anotarAqui(): void
    {
        $this->conteo->anotar($this->usuario, (string) Str::uuid(), $this->aceite, null, $this->aceite->presentacionBase->id, 3, '2027-01-31');
    }

    public function test_varios_empiezan_a_la_vez_y_comparten_un_conteo(): void
    {
        $repetido = (string) Str::uuid();
        $respuestas = $this->lanzar([
            ...array_map(fn () => $this->anotacion((string) Str::uuid()), range(1, self::PROCESOS)),
            $this->anotacion($repetido),
            $this->anotacion($repetido),
        ]);

        foreach ($respuestas as $respuesta) {
            $this->assertTrue($respuesta['ok'], $respuesta['error'] ?? json_encode($respuesta['errores'] ?? []));
        }

        $this->assertSame(1, Conteo::count());
        $this->assertSame(self::PROCESOS + 1, ConteoAnotacion::count());
    }

    public function test_dos_terminado_a_la_vez_registran_una_sola_entrada(): void
    {
        $this->anotarAqui();
        $token = (string) Str::uuid();

        // Doble toque (mismo token) y otra persona confirmando a la vez.
        $respuestas = $this->lanzar([$this->cierre($token), $this->cierre($token), $this->cierre((string) Str::uuid())]);

        $this->assertSinFallos($respuestas);
        $this->assertSame(1, Movimiento::count());
        $this->assertSame(3, (int) Movimiento::sole()->detalles->sum('cantidad'));
    }

    public function test_terminar_y_anotar_a_la_vez_no_pierde_nada(): void
    {
        $this->anotarAqui();
        $abierto = $this->conteo->conteoAbierto($this->aceite);

        $respuestas = $this->lanzar([
            $this->cierre((string) Str::uuid()),
            ...array_map(fn () => $this->anotacion((string) Str::uuid(), $abierto->id), range(1, self::PROCESOS)),
        ]);

        $this->assertSinFallos($respuestas);
        $aceptadas = collect($respuestas)->skip(1)->where('ok', true)->count();

        if ($respuestas[0]['ok']) {
            // Se terminó primero: las demás se rechazaron y nadie cree haber anotado.
            $this->assertSame(0, $aceptadas);
            $this->assertSame(3, (int) Movimiento::sole()->detalles->sum('cantidad'));
        } else {
            // Alguien anotó antes: hay que volver a confirmar, con todo lo anotado a salvo.
            $this->assertSame(0, Movimiento::count());
            $this->assertSame(self::PROCESOS, $aceptadas);
            $this->assertSame(EstadoConteo::AMedias, $this->conteo->estado($this->aceite));
        }

        $this->assertSame(3 + 2 * $aceptadas, (int) ConteoAnotacion::sum('cantidad'));
    }
}
