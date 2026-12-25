<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conteo de un producto. Solo lo escribe ConteoService. `producto_abierto` es
 * una columna generada que nunca se asigna.
 */
#[Table('conteos')]
#[Fillable(['producto_id', 'adicional', 'abierto_por', 'terminado_por', 'terminado_at', 'movimiento_id', 'token_cierre'])]
class Conteo extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'adicional' => 'boolean',
            'terminado_at' => 'datetime',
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
     * @return BelongsTo<Movimiento, $this>
     */
    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(Movimiento::class);
    }

    /**
     * @return HasMany<ConteoAnotacion, $this>
     */
    public function anotaciones(): HasMany
    {
        return $this->hasMany(ConteoAnotacion::class)->orderBy('id');
    }
}
