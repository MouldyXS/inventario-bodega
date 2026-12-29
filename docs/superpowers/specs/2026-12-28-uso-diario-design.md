# Uso diario con menos toques: diseño

Estado: aprobado y hecho por partes (28-12-2026). Hecha la parte 1 (textos y listas compactas). La parte 2 (Retirar) está hecha: el cliente la probó en una copia y pidió instalarla el 28-12-2026. La parte 3 (Inicio y Caducidad) está hecha. Maquetas: artefacto «Inventario: mejoras de uso».

## Por qué

Revisión hecha usando el programa como encargado y como administrador, con los datos de simulacro, en tablet (800 × 1280) y PC:

- Retirar 15 unidades cuando hay que abrir una caja son 13 toques, y al volver de abrirla se pierden el lote y la cantidad escritos. El aviso es «Solo hay 0 Botella», aunque el lote tenga 4 cajas.
- Inventario muestra 4 productos por pantalla en la tablet; Historial, 3 movimientos.
- Inicio da cifras sin decir de qué producto son y repite la misma información más abajo.
- Hay textos que no son de bodega: «3 Caja x20, 7 Funda», «Procesar imágenes (GD)».

Éxito: retirar abriendo caja en 6 toques o menos, 10 o más productos por pantalla, y que cada aviso de Inicio nombre el producto y lleve a resolverlo.

## Caminos considerados

1. **Arreglos rápidos.** Mismas pantallas, sin perder lo escrito, textos y listas. Poco riesgo, pero retirar sigue siendo largo.
2. **Rehacer lo de cada día.** Elegido por el cliente el 28-12-2026.
3. **También pedidos completos** (recibir varios productos en una lista). Descartado por ahora: solo compensa con pedidos de muchos productos.

## Qué cambia

### 1. Retirar en una sola pantalla

- Los lotes son tarjetas que se tocan. El primero vigente en orden FEFO lleva «Sacar primero». Solo viene marcado si es el único que se puede elegir; con varios hay que tocar uno (acordado con el cliente el 28-12-2026: así no se registra un lote distinto del que se sacó). Los vencidos salen aparte y solo se pueden elegir con motivo vencido o dañado.
- La cantidad se pide por presentación, una fila por cada una con lo que hay en el lote.
- «Sacar también de otro lote» añade un segundo lote a la misma salida. Se conserva lo que hoy permite «Añadir línea».
- Motivo y fecha van plegados («Venta o entrega, ahora mismo»). Se despliegan al pulsar «Cambiar», si se llega con otro motivo o si hay un error en ellos. «Otro motivo» sigue exigiendo observación.
- El botón dice lo que hará: «Abrir 2 cajas y retirar 15 botellas».
- Al guardar se ve el resultado y lo que queda, con «Retirar otro producto». «Deshacer» sale solo con el permiso de revertir, pide confirmación y usa la reversión de siempre.

**Abrir y retirar a la vez.** Cambia la decisión de la Etapa 4 («en dos pasos con atajo»).

- Solo se abre para completar **unidades base**. Se empieza por la presentación más pequeña que tenga existencias y contenga unidades exactas; si no alcanza, se sigue con la siguiente. Para otros casos (sacar paquetes de una caja, reempaquetar) sigue «Abrir / convertir».
- La pantalla avisa de cuántas se abren y cuántas quedan sueltas. Al enviar viaja lo que se mostró: si el servidor calcula otra cosa porque alguien movió el lote, no registra nada y enseña el cálculo nuevo.
- Conversión y salida se registran en la misma transacción: o las dos o ninguna. En el historial quedan como movimientos separados.
- Un doble toque o un reenvío no duplica ninguna de las dos.
- «Deshacer» devuelve las unidades sueltas; la caja sigue abierta, como en la realidad. El mensaje lo dice.

### 2. Listas compactas en tablet y móvil

- Inventario, Productos e Historial: una fila por elemento en lugar de una tarjeta con etiquetas. En la PC siguen siendo tablas.
- Inventario: nombre, cantidad disponible y una nota solo si hay algo que atender (bajo el mínimo, por vencer, vencido, sin contar). Al tocar se despliegan los lotes, la categoría, la existencia con vencidos si es distinta, «Retirar» y «Recibir».
- Filtros de un toque: Todos, Se acaban, Por vencer, Agotados. Categoría y activos o inactivos quedan en «Filtros».
- Historial: «Luis retiró 2 fundas de Lenteja 500 g», con su fecha y su motivo. El detalle completo sigue en cada movimiento.

### 3. Inicio como lista de tareas

- Buscador, Recibir y Retirar arriba. Con el conteo en marcha, también Conteo.
- «Saca esto primero»: hasta 3 lotes vencidos o por vencer, con «Retirar» y el lote ya marcado, porque se eligió al tocarlo.
- «Se está acabando»: hasta 3 productos, primero los agotados, con «Recibir».
- Cada bloque enlaza a la lista completa. Si no hay nada: «Todo en orden».
- Se quitan los contadores (productos registrados, con existencia, lotes activos). Esto cambia el «Panel principal» de la Etapa 6 y RF-10. Queda el último movimiento, con enlace al Historial.
- El aviso de copias atrasadas sigue saliendo solo al administrador, en lenguaje claro.

### 4. Caducidad por urgencia

- Grupos: Ya venció, Vence en 7 días o menos, Vence en 8 a 14 días, dentro del periodo de aviso y, con otros filtros, Más adelante. Se dicen los días y no «esta semana», que se entendería hasta el domingo.
- Rojo solo en lo vencido y ámbar solo en esta semana, siempre con texto además del color.
- «Retirar» lleva el lote marcado y, si está vencido, el motivo «Producto vencido».

### 5. Textos

- Las cantidades concuerdan: «3 cajas x20 y 7 fundas». Se pluraliza la primera palabra del nombre de la presentación con las reglas del español. El nombre guardado no cambia.
- Configuración: «Listo para guardar fotos», con los datos técnicos plegados.
- Los avisos no mencionan archivos ni programas internos; dicen qué hacer.

## Qué no cambia

Tablas de la base de datos, historial inmutable, existencias nunca negativas, permisos, conteo, carga inicial, ajustes, Recibir (un producto por entrada), colores, temas, menú y selector de productos. No se instala nada nuevo.

## Debe seguir funcionando

- Sin JavaScript: el formulario se envía, y el servidor pide confirmar la apertura de cajas.
- Lector de códigos (Enter no envía), teclado, TalkBack y contraste AA en los dos temas.
- Botones de al menos 44 px en pantalla táctil y sin desplazamiento horizontal desde 360 px.

## Orden

1. Textos y listas compactas.
2. Retirar.
3. Inicio y Caducidad.
4. Requerimientos (RF-07, RF-10, §9.1, §9.3, §9.5, §9.7, §13), CLAUDE.md, guía con capturas nuevas y PDF.

Cada parte se prueba en una copia aparte y se guarda por separado, así que se puede parar entre una y otra. El programa en uso se actualiza al terminar cada parte, con la suite completa en verde. Retirar, además, no se instala hasta que el cliente la pruebe en una copia aparte.

## Pruebas

- Abrir y retirar: una caja, varias, dos presentaciones, sin existencias suficientes, lote vencido, reenvío, dos personas a la vez sobre el mismo lote y fallo a mitad sin dejar rastro.
- Reversión de una salida que abrió cajas.
- Cálculo de la pantalla igual al del servidor.
- Plurales de todas las presentaciones del simulacro.
- Recorrido completo en tablet, móvil y PC, contando los toques.

## Vuelta atrás

Copia completa del 28-12-2026 (versión `ca55162`) en Documentos, `copia-programa-20261228-2057`. No hay cambios en la base de datos: volver al código anterior no afecta a los datos.

## Decidido al escribir (corregible)

Abrir solo para unidades base; 3 elementos por bloque en Inicio; cortes de 7 y 14 días en Caducidad; plegar motivo y fecha; mantener las tablas en la PC.
