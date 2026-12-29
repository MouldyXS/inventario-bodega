<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * `es_base` no es asignable en masa (solo lo fija CatalogoService al crear el
 * producto) y `producto_base` es una columna generada que nunca se asigna.
 */
#[Table('presentaciones')]
#[Fillable(['nombre', 'factor', 'activo'])]
class Presentacion extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'factor' => 'integer',
            'es_base' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Producto, $this>
     */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /**
     * @return HasMany<CodigoBarras, $this>
     */
    public function codigos(): HasMany
    {
        return $this->hasMany(CodigoBarras::class)->orderBy('codigo');
    }

    /**
     * Cantidad como se dice en la bodega: «1 caja x12», «3 cajas x12», «1.250 fundas».
     */
    public function cantidad(int $cantidad): string
    {
        return number_format($cantidad, 0, ',', '.').' '.$this->unidades($cantidad);
    }

    /**
     * El nombre en minúscula y en el número que pide la cantidad. Solo para mostrar: el nombre guardado no cambia.
     */
    public function unidades(int $cantidad = 2): string
    {
        $palabras = explode(' ', $this->nombre);
        // «media docena» → «medias docenas»: concuerdan las dos primeras palabras.
        $concuerdan = in_array(Str::lower($palabras[0]), ['media', 'medio'], true) ? 2 : 1;

        foreach (array_slice($palabras, 0, $concuerdan, true) as $i => $palabra) {
            $palabras[$i] = self::enNumero($palabra, abs($cantidad) !== 1);
        }

        return implode(' ', $palabras);
    }

    /**
     * «sueltas» o «sueltos», según el nombre: botellas sueltas, frascos sueltos.
     */
    public function sueltas(int $cantidad = 2): string
    {
        $femenino = preg_match('/(a|dad|ción|ez|che)$/u', Str::lower(explode(' ', $this->nombre)[0])) === 1;

        return ($femenino ? 'suelta' : 'suelto').(abs($cantidad) === 1 ? '' : 's');
    }

    /**
     * Contenido de un lote de mayor a menor: «4 cajas x12 y 5 botellas».
     *
     * @param  Collection<int, object{presentacion_id: int, cantidad: int}>  $filas
     * @param  Collection<int, self>  $presentaciones  Por id.
     */
    public static function contenido(Collection $filas, Collection $presentaciones): string
    {
        return $filas
            ->sortByDesc(fn (object $fila) => $presentaciones[$fila->presentacion_id]->factor)
            ->map(fn (object $fila) => $presentaciones[$fila->presentacion_id]->cantidad($fila->cantidad))
            ->join(', ', ' y ');
    }

    private static function enNumero(string $palabra, bool $plural): string
    {
        // Las siglas y abreviaturas («PET», «kg», «L») y lo que no es una palabra se dejan como están.
        if (mb_strlen($palabra) < 3 || ! preg_match('/^\p{L}+$/u', $palabra) || (mb_strlen($palabra) === 3 && $palabra === Str::upper($palabra))) {
            return $palabra;
        }

        $palabra = Str::lower($palabra);

        if (! $plural || preg_match('/[sx]$/u', $palabra)) {
            return $palabra;
        }

        if (Str::endsWith($palabra, 'z')) {
            return mb_substr($palabra, 0, -1).'ces';
        }

        if (preg_match('/[lrndj]$/u', $palabra)) {
            // «cartón» → «cartones»: al sumar una sílaba la última pierde la tilde.
            return preg_replace_callback('/[áéíóú](?=[nlrd]$)/u', fn (array $letra) => strtr($letra[0], ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']), $palabra).'es';
        }

        return $palabra.'s';
    }
}
