# Plan: conteo de la bodega desde la tablet

Diseño aprobado el 2026-12-24: `docs/superpowers/specs/2026-12-24-conteo-tablet-design.md`.
Se construye en la rama `conteo`, en `C:\inventario-conteo`, solo contra `inventario_test`.

## Piezas

| Pieza | Archivo | Responsabilidad |
|---|---|---|
| Tablas | `database/migrations/2026_12_24_*` | `conteos`, `conteo_anotaciones`, un conteo abierto por producto |
| Permisos | `database/sql/02_permisos_app.sql` | Privilegios de `inventario_app` |
| Servicio | `app/Services/ConteoService.php` | Modo, estados, anotar, quitar, terminar, «Encontré más», crear producto |
| Pantallas | `ConteoController`, `resources/views/conteo/` | Lista, contar, confirmar, crear |
| Integración | Recibir, Retirar, Inventario, Configuración, menú | Solo cambian con el modo activo |

## Decisiones de construcción

- **Bloqueo:** anotar, quitar, abrir y terminar empiezan con `FOR UPDATE` sobre el producto. Así se ordenan entre sí y con las entradas, que lo leen con `FOR SHARE`. El índice único es la garantía de la base.
- **«A medias»** es un conteo abierto con al menos una anotación. Si se quitan todas, el producto vuelve a su estado anterior: un toque por error no obliga a cerrarlo en cero ni impide cerrar el conteo.
- **Formulario viejo:** anotar y terminar llevan el conteo que se estaba viendo. Si ya se terminó, se rechaza en vez de sumarse a «Encontré más».
- **Confirmar:** si alguien anotó algo entre ver el total y pulsar «Sí, terminado», se vuelve a mostrar el total.
- **«Encontré más»** no detiene Recibir: el producto ya está contado.
- **Token repetido con otros datos** (botón Atrás): se rechaza con aviso, no se pierde en silencio.

## Orden

1. Migraciones, modelos, permisos y modo conteo.
2. `ConteoService` con sus pruebas.
3. Pantallas de Conteo con sus pruebas.
4. Recibir, Retirar, Inventario, Configuración y menú, comprobando que apagado nada cambia.
5. Concurrencia con procesos reales; suite completa y `pint`.
6. Revisión visual (390, 820, 1180 y 1280 px; claro y oscuro).
7. Guía, operación, requisitos, `CLAUDE.md`.

## Despliegue (aparte, con confirmación del usuario)

Copia de seguridad, integrar la rama, `migrate --database=migraciones`, `02_permisos_app.sql` como `root`,
`inventario:verificar-permisos`, `npm run build`, y comprobar las pantallas con el modo apagado.
