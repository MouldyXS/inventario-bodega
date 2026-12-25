<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cantidad anotada durante un conteo. No se modifica: si está mal, se quita y
 * se anota de nuevo. Solo la escribe ConteoService.
 */
#[Table('conteo_anotaciones')]
#[Fillable(['conteo_id', 'producto_id', 'presentacion_id', 'fecha_caducidad', 'cantidad', 'usuario_id', 'token'])]
class ConteoAnotacion extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_caducidad' => 'date',
            'cantidad' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Conteo, $this>
     */
    public function conteo(): BelongsTo
    {
        return $this->belongsTo(Conteo::class);
    }

    /**
     * @return BelongsTo<Presentacion, $this>
     */
    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
