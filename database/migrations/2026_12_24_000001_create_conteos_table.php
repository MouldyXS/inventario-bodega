<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Conteo de un producto desde la tablet. Lo anotado no es existencia hasta
        // que se termina: entonces se registra una entrada (movimiento_id).
        Schema::create('conteos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            // «Encontré más»: el producto ya estaba contado al abrirlo.
            $table->boolean('adicional')->default(false);
            $table->foreignId('abierto_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('terminado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('terminado_at')->nullable();
            // Nulo si se terminó sin anotar nada (no queda nada en la bodega).
            $table->foreignId('movimiento_id')->nullable()->unique('conteos_movimiento_unique')
                ->constrained('movimientos')->restrictOnDelete();
            $table->char('token_cierre', 36)->nullable()->unique('conteos_token_unique');
            // Un solo conteo abierto por producto: MySQL admite varios NULL en un índice único.
            $table->unsignedBigInteger('producto_abierto')->nullable()
                ->storedAs('IF(terminado_at IS NULL, producto_id, NULL)')->unique('conteos_abierto_unique');
            $table->timestamps();

            // Destino de la clave foránea compuesta de conteo_anotaciones.
            $table->unique(['id', 'producto_id']);
        });

        DB::statement('ALTER TABLE conteos ADD CONSTRAINT chk_conteos_cierre CHECK (
            (terminado_at IS NULL AND terminado_por IS NULL AND token_cierre IS NULL AND movimiento_id IS NULL)
            OR (terminado_at IS NOT NULL AND terminado_por IS NOT NULL AND token_cierre IS NOT NULL)
        )');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conteos');
    }
};
