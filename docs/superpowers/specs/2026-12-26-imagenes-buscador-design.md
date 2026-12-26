# Apartado Imágenes con búsqueda en la web

Aprobado por el cliente el 26-12-2026 sobre una maqueta interactiva.

**Para qué:** hoy hay que entrar producto por producto y subir un archivo ya guardado. Se quiere buscar el nombre del producto en la web y ponerle la foto en pocos pasos.

**Objetivos:** una cola con los productos activos sin foto; buscar el nombre (editable) en Google Imágenes; pegar, arrastrar o elegir la foto; verla antes de guardar; pasar sola al siguiente; saltar y deshacer.
**Fuera de alcance:** resultados dentro del sistema, descargar imágenes desde el servidor, varias fotos por producto, cambiar fotos que ya existen (se hace en la ficha).

## Opciones

1. **Abrir Google Imágenes en otra pestaña y pegar (elegida):** gratis y sin cuentas. Los resultados se ven en otra pestaña.
2. Buscador integrado: Google ya no admite clientes nuevos en su servicio y lo cierra el 1-1-2027; las condiciones de Brave prohíben guardar los resultados y pide tarjeta.
3. Open Food Facts: gratuito, pero solo alimentos y sin datos de su cobertura en Ecuador.

## Decisiones

- Solo el administrador (`administrar`), como la carga de imágenes de siempre. Se reutiliza `CatalogoService::cambiarImagen`; no hay tablas nuevas.
- A Google va solo el texto de la búsqueda: el formulario no envía referencia y la página responde con `Referrer-Policy: same-origin`, para no revelar la dirección `ts.net`.
- El servidor no descarga nada de internet: la foto llega del portapapeles o de un archivo.
- Lo copiado del navegador llega como PNG y puede pesar mucho. El navegador lo reduce (lado máximo 1600 px) antes de subirlo; el servidor lo vuelve a validar y lo guarda como siempre.
- Avisa si se pegó texto o un enlace, y si la foto mide menos de 300 px (se puede guardar igual).
- Desde aquí no se reemplaza una foto existente. «Deshacer» la quita solo si sigue siendo la que se acaba de guardar.
- Sin JavaScript queda el campo de archivo y la búsqueda en otra pestaña.
