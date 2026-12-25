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
        // Cada cantidad anotada durante un conteo. Se corrige quitándola, solo mientras está abierto.
        Schema::create('conteo_anotaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conteo_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('presentacion_id');
            $table->date('fecha_caducidad')->nullable();
            $table->integer('cantidad');
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->char('token', 36)->unique('conteo_anotaciones_token_unique');
            $table->timestamp('created_at')->useCurrent();

            // El conteo y la presentación son del mismo producto.
            $table->foreign(['conteo_id', 'producto_id'], 'anotaciones_conteo_producto_foreign')
                ->references(['id', 'producto_id'])->on('conteos')->restrictOnDelete();
            $table->foreign(['presentacion_id', 'producto_id'], 'anotaciones_presentacion_producto_foreign')
                ->references(['id', 'producto_id'])->on('presentaciones')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE conteo_anotaciones ADD CONSTRAINT chk_anotaciones_cantidad CHECK (cantidad > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conteo_anotaciones');
    }
};
