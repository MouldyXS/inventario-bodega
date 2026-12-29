<?php

namespace App\Services;

use App\Enums\EstadoConteo;
use App\Enums\MotivoMovimiento;
use App\Models\Configuracion;
use App\Models\Conteo;
use App\Models\ConteoAnotacion;
use App\Models\DetalleMovimiento;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Conteo de la bodega desde la tablet. Un producto entra al sistema cuando se
 * termina de contar: lo anotado no es existencia hasta entonces, y terminar
 * registra una sola entrada con motivo «Carga inicial» mediante InventarioService.
 *
 * Anotar, quitar, «Encontré más» y terminar empiezan bloqueando el producto con
 * FOR UPDATE. Así se ordenan entre sí y con las entradas, que lo leen con FOR
 * SHARE. El índice conteos_abierto_unique lo garantiza además en la base.
 */
class ConteoService
{
    public const CANTIDAD_MAXIMA = 1_000_000;

    public const OBSERVACION = 'Conteo en tablet';

    private const INTENTOS_TRANSACCION = 3;

    /** El producto ya tiene existencias registradas de verdad: un conteo terminado o algún movimiento. */
    private const SQL_YA_CONTADO = '(EXISTS (SELECT 1 FROM conteos ct WHERE ct.producto_id = productos.id AND ct.terminado_at IS NOT NULL)
        OR EXISTS (SELECT 1 FROM detalles_movimiento dm WHERE dm.producto_id = productos.id))';

    private const SQL_A_MEDIAS = 'EXISTS (SELECT 1 FROM conteos ca JOIN conteo_anotaciones an ON an.conteo_id = ca.id
        WHERE ca.producto_id = productos.id AND ca.terminado_at IS NULL)';

    public function __construct(
        private InventarioService $inventario = new InventarioService,
        private CatalogoService $catalogo = new CatalogoService,
        private ConfiguracionService $configuracion = new ConfiguracionService,
    ) {}

    // ---------------------------------------------------------------------
    // Modo conteo
    // ---------------------------------------------------------------------

    public function activo(): bool
    {
        return $this->configuracion->modoConteo();
    }

    public function empezar(User $actor): void
    {
        Gate::forUser($actor)->authorize('administrar');

        Configuracion::updateOrCreate(['clave' => ConfiguracionService::MODO_CONTEO], ['valor' => '1']);
    }

    /**
     * No se cierra con productos a medias: lo anotado quedaría sin registrar.
     */
    public function cerrar(User $actor): void
    {
        Gate::forUser($actor)->authorize('administrar');

        DB::transaction(function () {
            // Quien anota lee esta fila con FOR SHARE: nadie anota mientras se cierra.
            Configuracion::whereKey(ConfiguracionService::MODO_CONTEO)->lockForUpdate()->first();

            if ($this->pendientes()->isNotEmpty()) {
                throw ValidationException::withMessages(['modo_conteo' => 'No se puede cerrar: hay productos a medias. Termínalos primero.']);
            }

            Configuracion::updateOrCreate(['clave' => ConfiguracionService::MODO_CONTEO], ['valor' => '0']);
        });
    }

    /**
     * Productos a medias, activos o no.
     *
     * @return EloquentCollection<int, Producto>
     */
    public function pendientes(): EloquentCollection
    {
        return Producto::query()->whereRaw(self::SQL_A_MEDIAS)->orderBy('nombre')->get();
    }

    // ---------------------------------------------------------------------
    // Estados
    // ---------------------------------------------------------------------

    /**
     * Añade a una consulta de productos las columnas conteo_estado (EstadoConteo) y ya_contado.
     *
     * @param  Builder<Producto>  $consulta
     * @return Builder<Producto>
     */
    public function conEstado(Builder $consulta): Builder
    {
        if ($consulta->getQuery()->columns === null) {
            $consulta->select('productos.*');
        }

        return $consulta
            ->selectRaw($this->sqlEstado().' AS conteo_estado')
            ->selectRaw(self::SQL_YA_CONTADO.' AS ya_contado')
            ->withCasts(['conteo_estado' => EstadoConteo::class, 'ya_contado' => 'boolean']);
    }

    /**
     * @param  Builder<Producto>  $consulta
     * @return Builder<Producto>
     */
    public function filtrarEstado(Builder $consulta, EstadoConteo $estado): Builder
    {
        return $consulta->whereRaw($this->sqlEstado().' = ?', [$estado->value]);
    }

    /**
     * @param  Builder<Producto>  $consulta
     * @return Builder<Producto>
     */
    public function soloContados(Builder $consulta): Builder
    {
        return $consulta->whereRaw(self::SQL_YA_CONTADO);
    }

    /**
     * Productos activos en cada estado.
     *
     * @return array<string, int> Por EstadoConteo->value.
     */
    public function resumen(): array
    {
        $totales = Producto::query()
            ->where('activo', true)
            ->selectRaw($this->sqlEstado().' AS conteo_estado, COUNT(*) AS total')
            ->groupBy('conteo_estado')
            ->toBase()
            ->pluck('total', 'conteo_estado');

        return collect(EstadoConteo::cases())
            ->mapWithKeys(fn (EstadoConteo $estado) => [$estado->value => (int) ($totales[$estado->value] ?? 0)])
            ->all();
    }

    public function estado(Producto $producto): EstadoConteo
    {
        return $this->conEstado(Producto::query())->whereKey($producto->id)->sole()->conteo_estado;
    }

    public function yaContado(Producto $producto): bool
    {
        return Conteo::where('producto_id', $producto->id)->whereNotNull('terminado_at')->exists()
            || DetalleMovimiento::where('producto_id', $producto->id)->exists();
    }

    public function conteoAbierto(Producto $producto): ?Conteo
    {
        return Conteo::where('producto_id', $producto->id)->whereNull('terminado_at')
            ->with(['anotaciones.presentacion', 'anotaciones.usuario'])
            ->first();
    }

    /**
     * Con el modo activo, no se recibe mercadería de un producto que aún no está
     * contado: al contarlo se sumaría dos veces. Un producto contado no vuelve
     * atrás, así que basta con comprobarlo antes de registrar.
     */
    public function detieneRecepcion(Producto $producto): bool
    {
        if (! $this->activo()) {
            return false;
        }

        $abierto = $this->conteoAbierto($producto);

        return ! $this->yaContado($producto)
            || ($abierto !== null && ! $abierto->adicional && $abierto->anotaciones->isNotEmpty());
    }

    // ---------------------------------------------------------------------
    // Contar
    // ---------------------------------------------------------------------

    /**
     * Anota una cantidad. Si el producto no se había contado y no hay conteo
     * abierto, lo abre. $conteoId es el conteo que se veía en pantalla (null si
     * no había): si ya se terminó, se rechaza en vez de sumarse a otro.
     */
    public function anotar(User $usuario, string $token, Producto $producto, ?int $conteoId, int $presentacionId, mixed $cantidad, ?string $caducidad): ConteoAnotacion
    {
        $this->validarToken($token);
        $caducidad = blank($caducidad) ? null : $caducidad;
        $cantidad = $this->validarCantidad($cantidad);
        $this->validarFecha($caducidad);

        return DB::transaction(function () use ($usuario, $token, $producto, $conteoId, $presentacionId, $cantidad, $caducidad) {
            $producto = $this->bloquear($producto);

            if ($previa = ConteoAnotacion::where('token', $token)->first()) {
                return $this->reenvio($previa, $usuario, $producto, $presentacionId, $cantidad, $caducidad);
            }

            $this->exigirActivo();
            $this->exigirProductoActivo($producto);
            $this->validarDatos($producto, $presentacionId, $caducidad);

            $abierto = $this->conteoAbierto($producto);

            // Un conteo nuevo abierto por otra persona mientras tanto es el mismo primer conteo: se comparte.
            if ($abierto?->id !== $conteoId && ($conteoId !== null || $abierto?->adicional)) {
                $this->rechazarCambiado();
            }

            if ($abierto === null) {
                if ($this->yaContado($producto)) {
                    throw ValidationException::withMessages(['conteo' => 'Este producto ya está contado. Si apareció más, usa «Encontré más».']);
                }

                $abierto = $this->abrir($usuario, $producto, adicional: false);
            }

            return $abierto->anotaciones()->create([
                'producto_id' => $producto->id,
                'presentacion_id' => $presentacionId,
                'fecha_caducidad' => $caducidad,
                'cantidad' => $cantidad,
                'usuario_id' => $usuario->id,
                'token' => $token,
            ]);
        }, self::INTENTOS_TRANSACCION);
    }

    /**
     * Quita una anotación mientras el conteo está abierto. Repetirlo no falla.
     */
    public function quitar(Producto $producto, int $anotacionId): void
    {
        DB::transaction(function () use ($producto, $anotacionId) {
            $producto = $this->bloquear($producto);
            $this->exigirActivo();

            $anotacion = ConteoAnotacion::whereKey($anotacionId)->where('producto_id', $producto->id)->with('conteo')->first();

            if ($anotacion === null) {
                return;
            }

            if ($anotacion->conteo->terminado_at !== null) {
                throw ValidationException::withMessages(['conteo' => 'El conteo ya se terminó: sus anotaciones no se cambian. Usa «Ajuste por conteo» para corregir.']);
            }

            $anotacion->delete();
        }, self::INTENTOS_TRANSACCION);
    }

    /**
     * «Encontré más»: abre otro conteo de un producto ya contado. Si ya hay uno abierto, lo devuelve.
     */
    public function encontrarMas(User $usuario, Producto $producto): Conteo
    {
        return DB::transaction(function () use ($usuario, $producto) {
            $producto = $this->bloquear($producto);
            $this->exigirActivo();
            $this->exigirProductoActivo($producto);

            if ($abierto = $this->conteoAbierto($producto)) {
                return $abierto;
            }

            if (! $this->yaContado($producto)) {
                throw ValidationException::withMessages(['conteo' => 'Este producto todavía no está contado: anota lo que encuentres.']);
            }

            return $this->abrir($usuario, $producto, adicional: true);
        }, self::INTENTOS_TRANSACCION);
    }

    /**
     * Termina el conteo y registra lo anotado como una sola entrada. Sin
     * anotaciones se cierra en cero, sin movimiento.
     *
     * @param  string  $huella  huella() de lo que se confirmó en pantalla.
     * @param  bool  $esAdicional  Confirma que lo anotado no está ya en los movimientos registrados por otra vía.
     */
    public function terminar(User $usuario, string $token, Producto $producto, ?int $conteoId, string $huella, bool $esAdicional = false): Conteo
    {
        $this->validarToken($token);

        return DB::transaction(function () use ($usuario, $token, $producto, $conteoId, $huella, $esAdicional) {
            $producto = $this->bloquear($producto);

            if ($previo = Conteo::where('token_cierre', $token)->first()) {
                if ($previo->terminado_por !== $usuario->id || $previo->producto_id !== $producto->id) {
                    throw ValidationException::withMessages(['token' => 'Este formulario ya se usó en otra operación. Inténtalo de nuevo.']);
                }

                return $previo;
            }

            $this->exigirActivo();
            $abierto = $this->conteoAbierto($producto);

            if ($abierto?->id !== $conteoId || $this->huella($abierto) !== $huella) {
                $this->rechazarCambiado();
            }

            $yaContado = $this->yaContado($producto);

            if ($abierto === null) {
                if ($yaContado) {
                    $this->rechazarCambiado();
                }

                $abierto = $this->abrir($usuario, $producto, adicional: false)->load('anotaciones');
            }

            if ($yaContado && ! $abierto->adicional && $abierto->anotaciones->isNotEmpty() && ! $esAdicional) {
                throw ValidationException::withMessages([
                    'es_adicional' => 'Mientras contabas se registraron movimientos de este producto. Confirma que lo anotado no está incluido en ellos.',
                ]);
            }

            $abierto->update([
                'terminado_por' => $usuario->id,
                'terminado_at' => now(),
                'token_cierre' => $token,
                'movimiento_id' => $this->registrar($usuario, $producto, $abierto),
            ]);

            return $abierto;
        }, self::INTENTOS_TRANSACCION);
    }

    /**
     * El producto con su unidad suelta y, si viene en caja o paquete, esa
     * presentación («Caja x12»), todo a la vez.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crearProducto(User $actor, array $datos, string $nombreBase, ?string $nombreCaja, ?int $unidadesCaja): Producto
    {
        Gate::forUser($actor)->authorize('gestionar-catalogo');

        return DB::transaction(function () use ($datos, $nombreBase, $nombreCaja, $unidadesCaja) {
            $producto = $this->catalogo->crearProducto($datos, $nombreBase);

            if ($unidadesCaja !== null) {
                $producto->presentaciones()->create(['nombre' => "{$nombreCaja} x{$unidadesCaja}", 'factor' => $unidadesCaja]);
            }

            return $producto;
        });
    }

    // ---------------------------------------------------------------------
    // Lectura de lo anotado
    // ---------------------------------------------------------------------

    /**
     * Identifica exactamente qué anotaciones tenía el conteo cuando se mostró.
     */
    public function huella(?Conteo $conteo): string
    {
        return md5(implode(',', $conteo?->anotaciones->modelKeys() ?? []));
    }

    /**
     * Lo anotado, sumado por presentación y caducidad: así se registra.
     *
     * @return Collection<int, object{presentacion: Presentacion, fecha_caducidad: Carbon|null, cantidad: int}>
     */
    public function agrupado(Conteo $conteo): Collection
    {
        return $conteo->anotaciones
            ->groupBy(fn (ConteoAnotacion $a) => $a->presentacion_id.'|'.$a->fecha_caducidad?->toDateString())
            ->map(fn (Collection $grupo) => (object) [
                'presentacion' => $grupo->first()->presentacion,
                'fecha_caducidad' => $grupo->first()->fecha_caducidad,
                'cantidad' => $grupo->sum('cantidad'),
            ])
            ->values();
    }

    /**
     * «5 cajas x12 y 5 botellas (65 botellas en total)».
     */
    public function total(Conteo $conteo, ?Presentacion $presentacionBase): string
    {
        $porPresentacion = $conteo->anotaciones->groupBy('presentacion_id');
        $partes = $porPresentacion->map(fn (Collection $g) => $g->first()->presentacion->cantidad($g->sum('cantidad')))->values();
        $base = $conteo->anotaciones->sum(fn (ConteoAnotacion $a) => $a->cantidad * $a->presentacion->factor);
        $soloBase = $porPresentacion->count() === 1 && $conteo->anotaciones->first()->presentacion->es_base;

        return $partes->join(', ', ' y ').($soloBase ? '' : ' ('.$presentacionBase?->cantidad($base).' en total)');
    }

    // ---------------------------------------------------------------------
    // Internos
    // ---------------------------------------------------------------------

    private function sqlEstado(): string
    {
        return 'CASE WHEN '.self::SQL_A_MEDIAS." THEN 'a_medias' WHEN ".self::SQL_YA_CONTADO." THEN 'contado' ELSE 'sin_contar' END";
    }

    private function bloquear(Producto $producto): Producto
    {
        return Producto::whereKey($producto->id)->lockForUpdate()->firstOrFail();
    }

    private function abrir(User $usuario, Producto $producto, bool $adicional): Conteo
    {
        return Conteo::create(['producto_id' => $producto->id, 'adicional' => $adicional, 'abierto_por' => $usuario->id]);
    }

    private function registrar(User $usuario, Producto $producto, Conteo $conteo): ?int
    {
        if ($conteo->anotaciones->isEmpty()) {
            return null;
        }

        try {
            return $this->inventario->registrarEntrada(
                $usuario,
                Uuid::uuid5(Uuid::NAMESPACE_OID, "conteo-{$conteo->id}")->toString(),
                $producto,
                now(),
                MotivoMovimiento::CargaInicial,
                $this->agrupado($conteo)->map(fn (object $linea) => [
                    'presentacion_id' => $linea->presentacion->id,
                    'cantidad' => $linea->cantidad,
                    'fecha_caducidad' => $linea->fecha_caducidad?->toDateString(),
                ])->all(),
                self::OBSERVACION,
            )->movimiento->id;
        } catch (ValidationException $e) {
            // Las claves «lineas.N…» no existen en esta pantalla.
            throw ValidationException::withMessages(['conteo' => collect($e->errors())->flatten()->unique()->implode(' ')]);
        }
    }

    /**
     * Doble toque: misma persona y mismos datos, no se anota de nuevo. Con otros
     * datos (volver atrás y cambiar la cantidad) se avisa en vez de perderlos.
     */
    private function reenvio(ConteoAnotacion $previa, User $usuario, Producto $producto, int $presentacionId, int $cantidad, ?string $caducidad): ConteoAnotacion
    {
        $igual = $previa->usuario_id === $usuario->id
            && $previa->producto_id === $producto->id
            && $previa->presentacion_id === $presentacionId
            && $previa->cantidad === $cantidad
            && $previa->fecha_caducidad?->toDateString() === $caducidad;

        if (! $igual) {
            throw ValidationException::withMessages(['token' => 'Ese formulario ya se había usado y esta cantidad no se anotó. Escríbela de nuevo.']);
        }

        return $previa;
    }

    /**
     * FOR SHARE: el modo no se cierra durante la operación.
     */
    private function exigirActivo(): void
    {
        if (Configuracion::whereKey(ConfiguracionService::MODO_CONTEO)->sharedLock()->value('valor') !== '1') {
            throw ValidationException::withMessages(['conteo' => 'El conteo no está en marcha.']);
        }
    }

    private function exigirProductoActivo(Producto $producto): void
    {
        if (! $producto->activo) {
            throw ValidationException::withMessages(['conteo' => 'El producto está inactivo.']);
        }
    }

    private function rechazarCambiado(): never
    {
        throw ValidationException::withMessages(['conteo' => 'El conteo cambió mientras tanto. Revisa lo anotado y vuelve a intentarlo.']);
    }

    private function validarToken(string $token): void
    {
        if (! Str::isUuid($token)) {
            throw ValidationException::withMessages(['token' => 'El formulario no es válido. Inténtalo de nuevo.']);
        }
    }

    private function validarCantidad(mixed $cantidad): int
    {
        $entero = filter_var($cantidad, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::CANTIDAD_MAXIMA]]);

        if ($entero === false) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser un número entero mayor que cero.']);
        }

        return $entero;
    }

    private function validarFecha(?string $fecha): void
    {
        if ($fecha !== null && (DateTimeImmutable::createFromFormat('!Y-m-d', $fecha) ?: null)?->format('Y-m-d') !== $fecha) {
            throw ValidationException::withMessages(['fecha_caducidad' => 'La fecha de caducidad no es válida.']);
        }
    }

    private function validarDatos(Producto $producto, int $presentacionId, ?string $caducidad): void
    {
        $presentacion = Presentacion::whereKey($presentacionId)->where('producto_id', $producto->id)->sharedLock()->first();

        if ($presentacion === null || ! $presentacion->activo) {
            throw ValidationException::withMessages(['presentacion_id' => 'Elige cómo viene el producto.']);
        }

        if ($producto->controla_caducidad && $caducidad === null) {
            throw ValidationException::withMessages(['fecha_caducidad' => 'Indica la fecha de caducidad. Si no se lee, aparta el producto y avisa al administrador.']);
        }

        if (! $producto->controla_caducidad && $caducidad !== null) {
            throw ValidationException::withMessages(['fecha_caducidad' => 'Este producto no lleva fecha de caducidad.']);
        }
    }
}
