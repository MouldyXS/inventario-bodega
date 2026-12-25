# Conteo de la bodega desde la tablet: diseño

Fecha: 2026-12-24. Estado: aprobado el 2026-12-24.

## Para qué

La bodega está desordenada y el sistema aún no se usa. Falta un último inventario manual, y la forma actual de cargarlo (crear todo el catálogo, contar en papel, pasarlo a Excel y subirlo) obliga a tener todo ordenado y contado antes de empezar. Con esta pantalla, contar y cargar son lo mismo: se avanza por ratos y cada producto terminado ya se usa de verdad.

No se sabe si la bodega parará durante el conteo. Se diseña como si siguiera abierta.

## Objetivos

- Anotar lo contado de pie, con la tablet, y crear ahí mismo los productos que falten.
- Sumar lo que aparezca del mismo producto en otro rincón.
- Saber qué está contado, qué está a medias y qué falta.
- No perder lo anotado si se corta la conexión o se cierra la pantalla.

## No objetivos

- Ubicaciones o estanterías en el sistema (§13: «No implementar todavía»).
- Trabajar sin conexión, cantidades fraccionarias, conteos periódicos o cíclicos.
- Sustituir la carga por CSV, que sigue disponible.

## Lo que sería un fracaso

- Que una cantidad se cuente dos veces: por un doble toque, por dos personas o porque llegó mercadería a mitad del conteo.
- Que un número a medias parezca definitivo.
- Que contar un producto nuevo exija pasar por varias pantallas.

## Formas consideradas

| Forma | A favor | En contra |
|---|---|---|
| 1. Usar lo que ya hay (Productos + Recibir con motivo «Carga inicial») | Se empieza sin programar | Varias pantallas por producto; no se ve qué falta |
| **2. Pantalla Conteo en la tablet (elegida)** | Se cuenta y carga a la vez, admite el desorden, muestra el avance | Hay que construirla y probarla antes |
| 3. Papel y Excel, creando también los productos | Cómodo para quien usa Excel | Se escribe dos veces; el conteo envejece antes de subirse |

El usuario eligió la 2 porque permite avanzar sin ordenar ni listar todo antes.

## La regla central

**Un producto entra al sistema cuando se termina de contar. Desde ese momento se anota todo lo que entra y sale de él.** Antes, sigue manejándose como hasta ahora.

Estados, que se muestran con texto además de color:

- **Sin contar:** no tiene movimientos ni un conteo terminado.
- **A medias:** tiene un conteo abierto con algo anotado. Lo anotado no es existencia todavía y no aparece en Inventario.
- **Contado:** tiene un conteo terminado o algún movimiento.

## Qué se ve

### Lista

```
Conteo          48 contados · 3 a medias · 12 sin contar
[ Buscar producto...                    ]
[Todos] [A medias] [Sin contar] [Contados]
Aceite vegetal 900 ml              A medias
Arroz 1 kg                         Sin contar
¿No está en la lista?  [ Crear producto ]
```

Los «sin contar» son solo productos que ya están en el catálogo. La pantalla lo aclara: no puede saber qué hay en la bodega sin registrar, así que no muestra un porcentaje.

### Crear producto

Nombre, marca (opcional), categoría, nombre de la unidad suelta, «¿Tiene fecha de caducidad?» y, opcional, «También viene en caja o paquete de __ unidades». Si ya existe uno con el mismo nombre y marca, avisa y ofrece contar ese. Al guardar, abre su conteo.

### Contar un producto

```
Aceite vegetal 900 ml                    A medias
(Caja x12) (Botella)      Cantidad [-] 3 [+]
Vence [ 15/03/2027 ]                     [ Anotar ]

Anotado
  Caja x12   vence 15/03/2027    3   Ana 10:32  [Quitar]
  Botella    vence 15/03/2027    5   Ana 10:33  [Quitar]
  Caja x12   vence 15/03/2027    2   Luis 11:05 [Quitar]
Total: 5 cajas x12 y 5 botellas (65 botellas)
[ Seguir después ]                    [ Terminado ]
```

- Cada «Anotar» guarda al instante en el servidor. Lo ya anotado no se pierde.
- Lo encontrado en otro rincón es otra anotación: se suma sola. Un error se arregla quitando la anotación.
- «Seguir después» solo vuelve a la lista.
- «Terminado» muestra el total y pide confirmar. Con cero anotaciones pregunta «¿No queda nada de este producto?».
- Un producto ya vencido se puede contar; queda marcado como vencido, igual que hoy.

### Si aparece más después de terminar

En un producto contado, el botón «Encontré más» abre otro conteo y advierte: «Ya hay 65 botellas registradas. Anota solo lo que no se había contado». Al terminar, se suma. Si el error es otro, se usa Ajustar, como hoy.

## Reglas

1. **Modo conteo.** El administrador pulsa «Empezar conteo» y «Cerrar conteo» en Configuración. Apagado (valor inicial), el menú no muestra Conteo y todo funciona como hoy. No se puede cerrar con conteos a medias; se muestran cuáles son.
2. **Quién.** Cualquier usuario cuenta productos existentes, igual que hoy puede registrar entradas con motivo «Carga inicial». Crear productos exige el permiso de catálogo. El administrador debería dárselo a quien vaya a contar.
3. **Varias personas** pueden anotar en el mismo producto a la vez. Solo hay un conteo abierto por producto.
4. **Doble toque.** Cada anotación y cada cierre llevan un identificador único: repetir el envío no duplica nada.
5. **Terminar** registra una sola entrada con motivo «Carga inicial» y la observación «Conteo en tablet», agrupando por presentación y caducidad. Un conteo en cero se cierra sin crear movimiento.
6. **Después de terminar** las anotaciones quedan guardadas y no se modifican.
7. **Mercadería que llega durante el conteo.** Con el modo activo, Recibir se detiene si el producto no está contado y explica por qué:
   - Sin contar: «Contarlo primero» o «No hay nada más en la bodega», que lo cierra en cero y sigue con la recepción.
   - A medias: «Terminar el conteo».
   Lo recibido se guarda aparte y se registra después. Así no se suma dos veces.
8. **Retirar e Inventario**, con el modo activo, dicen «Sin contar» o «A medias» en vez de «Sin existencias». No se puede retirar de lo que no está contado, como hoy.
9. Si un producto a medias por primera vez recibe un movimiento por otra vía (por ejemplo, el CSV), «Terminado» se detiene y lo avisa. Solo continúa si se confirma que lo anotado es adicional.

## Restricciones

- `InventarioService` sigue siendo el único que escribe movimientos, y el historial sigue siendo inmutable. La pantalla termina llamando a `registrarEntrada`.
- Todo en Blade y Bootstrap, sin dependencias nuevas, en español y con las convenciones de accesibilidad de `CLAUDE.md`. Debe funcionar sin JavaScript, salvo el filtro al escribir.
- Las mismas reglas de caducidad: obligatoria si el producto la controla.
- `C:\inventario` es la aplicación en producción y los cambios se ven al instante. Hay que desarrollar en una copia aparte y desplegar en orden: copia de seguridad, migración, permisos de MySQL y código.

## Datos

Dos tablas nuevas, con las convenciones de §5.1:

- `conteos`: producto, quién lo abrió, cuándo y quién lo terminó, movimiento resultante (nulo si fue cero) y token de cierre. Un índice único sobre una columna generada garantiza un solo conteo abierto por producto.
- `conteo_anotaciones`: conteo, presentación, caducidad, cantidad (mayor que cero), usuario, fecha y token único.

El modo conteo es una clave de `configuracion`. Anotar, quitar y terminar bloquean la fila del conteo, para que nadie anote mientras otro termina. `inventario_app` recibe `SELECT, INSERT, UPDATE` sobre `conteos` y `SELECT, INSERT, DELETE` sobre `conteo_anotaciones`.

## Comprobaciones

- Contar un producto nuevo de principio a fin, y uno existente entre dos personas.
- Mismo envío repetido: una sola anotación y una sola entrada.
- Terminar y anotar al mismo tiempo, y dos «Terminado» simultáneos, con procesos reales como las pruebas de concurrencia actuales.
- «Encontré más» suma; el conteo en cero no crea movimiento.
- Recibir se detiene en los dos casos de la regla 7. Con el modo apagado, nada cambia.
- Permisos: un encargado sin catálogo cuenta, pero no crea productos.
- Revisión visual en tablet y móvil, en tema claro y oscuro.

## Antes de contar de verdad

Borrar de producción los datos de la simulación, con una copia de seguridad previa y confirmación del usuario. Es un paso aparte: este diseño no lo automatiza. Conviene empezar con una sola estantería, medir cuánto tarda y corregir la pantalla antes de seguir.

## Decidido por Claude, confirmado con la aprobación

- El modo se enciende y apaga en Configuración.
- Quien no tenga permiso de catálogo no crea productos.
- El código de lote no se pide al contar; se puede corregir después en el lote.
- No se piden costo, imagen ni existencias mínimas al crear.
- Un producto que lleva caducidad pero tiene la fecha ilegible no se puede anotar: se aparta y lo resuelve el administrador.

## Queda para quien lo construya

Nombres de clases y rutas, textos menores, y cómo reutilizar el selector de productos y el campo de cantidad que ya existen. También actualizar la guía de uso, `CLAUDE.md`, los requisitos y `02_permisos_app.sql`.
