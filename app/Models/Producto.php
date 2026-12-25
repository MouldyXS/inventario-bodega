<?php

namespace App\Models;

use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Un artículo concreto: "Aceite de girasol 1 L" y "Aceite de girasol 500 ml"
 * son productos distintos (RF-01). Se crea siempre con su presentación base
 * mediante CatalogoService.
 */
#[Table('productos')]
#[Fillable(['categoria_id', 'nombre', 'marca', 'controla_caducidad', 'stock_minimo', 'activo', 'observaciones'])]
class Producto extends Model
{
    /** @use HasFactory<ProductoFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'controla_caducidad' => 'boolean',
            'stock_minimo' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Categoria, $this>
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /**
     * Base primero y después por factor.
     *
     * @return HasMany<Presentacion, $this>
     */
    public function presentaciones(): HasMany
    {
        return $this->hasMany(Presentacion::class)->orderByDesc('es_base')->orderBy('factor')->orderBy('nombre');
    }

    /**
     * @return HasOne<Presentacion, $this>
     */
    public function presentacionBase(): HasOne
    {
        return $this->hasOne(Presentacion::class)->where('es_base', true);
    }

    /**
     * Conteo de la bodega sin terminar (como máximo uno).
     *
     * @return HasOne<Conteo, $this>
     */
    public function conteoAbierto(): HasOne
    {
        return $this->hasOne(Conteo::class)->whereNull('terminado_at');
    }

    /** Palabras de una búsqueda que se tienen en cuenta (acota la consulta). */
    public const MAXIMO_PALABRAS_BUSQUEDA = 10;

    /**
     * Todas las palabras escritas deben aparecer, en cualquier orden y posición, en el nombre o la
     * marca (sin distinguir mayúsculas ni tildes, por la colación); código de barras exacto (§7).
     *
     * @param  Builder<self>  $query
     */
    public function scopeBuscar(Builder $query, string $texto): void
    {
        $palabras = array_slice(preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAXIMO_PALABRAS_BUSQUEDA);

        if ($palabras === []) {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where(function (Builder $porNombre) use ($palabras) {
                foreach ($palabras as $palabra) {
                    $patron = '%'.addcslashes($palabra, '%_\\').'%';

                    $porNombre->where(fn (Builder $campo) => $campo
                        ->where($this->qualifyColumn('nombre'), 'like', $patron)
                        ->orWhere($this->qualifyColumn('marca'), 'like', $patron));
                }
            })
            ->orWhereHas('presentaciones.codigos', fn (Builder $c) => $c->where('codigo', $texto)));
    }
}
