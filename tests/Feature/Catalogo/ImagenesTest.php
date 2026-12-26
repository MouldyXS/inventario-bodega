<?php

namespace Tests\Feature\Catalogo;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use App\Services\CatalogoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Apartado Imágenes (§9.12): cola de productos activos sin foto, búsqueda en otra pestaña y foto pegada.
 */
class ImagenesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Categoria $categoria;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
        $this->categoria = Categoria::factory()->create(['nombre' => 'Lácteos']);
    }

    private function producto(string $nombre, array $datos = []): Producto
    {
        $producto = (new CatalogoService)->crearProducto(
            ['categoria_id' => $this->categoria->id, 'nombre' => $nombre, 'marca' => $datos['marca'] ?? null], 'Unidad');

        $producto->forceFill(array_diff_key($datos, ['marca' => 1]))->save();

        return $producto;
    }

    private function foto(): UploadedFile
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('Requiere GD.');
        }

        return UploadedFile::fake()->image('foto.png', 400, 300);
    }

    public function test_solo_el_administrador_entra_y_ve_el_enlace(): void
    {
        $producto = $this->producto('Yogur');
        $encargado = User::factory()->create(['puede_gestionar_catalogo' => true]);

        $this->get(route('imagenes.index'))->assertRedirect(route('login'));

        $this->actingAs($encargado);
        $this->get(route('imagenes.index'))->assertForbidden();
        $this->put(route('imagenes.store', $producto))->assertForbidden();
        $this->delete(route('imagenes.destroy', $producto))->assertForbidden();
        $this->get(route('productos.index'))->assertDontSee(route('imagenes.index'));

        $this->actingAs($this->admin)->get(route('productos.index'))->assertSee(route('imagenes.index'));
    }

    public function test_la_cola_solo_tiene_productos_activos_sin_foto_en_orden(): void
    {
        $this->producto('Yogur');
        $this->producto('Arroz');
        $this->producto('Con foto', ['imagen' => 'abc']);
        $this->producto('Inactivo', ['activo' => false]);

        $this->actingAs($this->admin)->get(route('imagenes.index'))
            ->assertOk()
            ->assertSeeInOrder(['Faltan 2 de 3', 'Arroz', 'Yogur'])
            ->assertDontSee('Con foto')
            ->assertDontSee('Inactivo')
            ->assertViewHas('producto', fn (Producto $actual) => $actual->nombre === 'Arroz');
    }

    public function test_la_busqueda_abre_google_sin_revelar_la_direccion_del_sistema(): void
    {
        $this->producto('Yogur natural "1 L"', ['marca' => 'Toni']);

        $this->actingAs($this->admin)->get(route('imagenes.index'))
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertSee('action="https://www.google.com/search" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('value="Yogur natural &quot;1 L&quot; Toni"', false);
    }

    public function test_la_marca_no_se_repite_en_la_busqueda(): void
    {
        $this->producto('Yogur Toni 1 L', ['marca' => 'toni']);

        $this->actingAs($this->admin)->get(route('imagenes.index'))->assertViewHas('busqueda', 'Yogur Toni 1 L');
    }

    public function test_guardar_pone_la_foto_y_pasa_al_siguiente(): void
    {
        $foto = $this->foto();
        [$a, $b, $c] = [$this->producto('Arroz'), $this->producto('Leche'), $this->producto('Yogur')];

        $this->actingAs($this->admin)->put(route('imagenes.store', $b), ['imagen' => $foto])
            ->assertRedirect(route('imagenes.index', ['producto' => $c->id]))
            ->assertSessionHas('guardada', fn (array $guardada) => $guardada['id'] === $b->id);

        $version = $b->fresh()->imagen;
        $this->assertNotNull($version);
        Storage::disk('local')->assertExists([
            CatalogoService::rutaImagen($b->id, $version, 'm'),
            CatalogoService::rutaImagen($b->id, $version, 't'),
        ]);

        // El último vuelve al principio y, sin más pendientes, la cola queda vacía.
        $this->put(route('imagenes.store', $c), ['imagen' => $this->foto()])
            ->assertRedirect(route('imagenes.index', ['producto' => $a->id]));
        $this->put(route('imagenes.store', $a), ['imagen' => $this->foto()])
            ->assertRedirect(route('imagenes.index'));
        $this->get(route('imagenes.index'))->assertOk()
            ->assertSee('Todos los productos activos tienen foto')
            ->assertSee('Arroz: foto guardada.')
            ->assertSee('Deshacer');
    }

    public function test_saltar_lleva_al_siguiente_y_no_aparece_con_un_solo_producto(): void
    {
        $a = $this->producto('Arroz');
        $this->actingAs($this->admin);
        $this->get(route('imagenes.index'))->assertDontSee('>Saltar</a>', false);

        $b = $this->producto('Leche');
        $this->get(route('imagenes.index'))->assertViewHas('siguiente', fn (Producto $otro) => $otro->is($b))->assertSee('>Saltar</a>', false);
        $this->get(route('imagenes.index', ['producto' => $b->id]))->assertViewHas('siguiente', fn (Producto $otro) => $otro->is($a));
    }

    public function test_no_reemplaza_una_foto_existente(): void
    {
        $producto = $this->producto('Arroz', ['imagen' => 'original']);

        $this->actingAs($this->admin)
            ->put(route('imagenes.store', $producto), ['imagen' => $this->foto()])
            ->assertRedirect(route('imagenes.index'))
            ->assertSessionHas('aviso');

        $this->assertSame('original', $producto->fresh()->imagen);
    }

    public function test_deshacer_quita_solo_la_foto_recien_puesta(): void
    {
        $producto = $this->producto('Arroz');
        $this->actingAs($this->admin)->put(route('imagenes.store', $producto), ['imagen' => $this->foto()]);
        $version = $producto->fresh()->imagen;

        $this->delete(route('imagenes.destroy', $producto), ['version' => 'otra'])->assertSessionHas('aviso');
        $this->assertSame($version, $producto->fresh()->imagen);

        $this->delete(route('imagenes.destroy', $producto), ['version' => $version])
            ->assertRedirect(route('imagenes.index', ['producto' => $producto->id]));
        $this->assertNull($producto->fresh()->imagen);
        Storage::disk('local')->assertMissing(CatalogoService::rutaImagen($producto->id, $version, 'm'));

        // Repetir el envío no rompe nada.
        $this->delete(route('imagenes.destroy', $producto), ['version' => $version])->assertSessionHas('aviso');
    }

    public function test_un_archivo_que_no_es_foto_se_rechaza_y_se_sigue_en_el_mismo_producto(): void
    {
        $producto = $this->producto('Arroz');
        $origen = route('imagenes.index', ['producto' => $producto->id]);

        $this->actingAs($this->admin)->from($origen)
            ->put(route('imagenes.store', $producto), ['imagen' => UploadedFile::fake()->create('lista.pdf', 10, 'application/pdf')])
            ->assertRedirect($origen)->assertSessionHasErrors('imagen');
        $this->from($origen)->put(route('imagenes.store', $producto))->assertSessionHasErrors(['imagen' => 'Elige una imagen.']);

        $this->assertNull($producto->fresh()->imagen);
    }

    public function test_sin_productos_lo_dice(): void
    {
        $this->actingAs($this->admin)->get(route('imagenes.index'))->assertOk()->assertSee('Todavía no hay productos activos.');
    }
}
