# Instalación en otra computadora

Cómo instalar el inventario **nuevo y vacío** en otra PC con Windows 10 u 11 de 64 bits: mismo programa, base de datos vacía, usuarios propios. Para recuperar *este* servidor con sus datos, usa `RESTAURACION.md`.

Hay tres partes:

1. Armar el paquete en el PC de desarrollo.
2. Instalar a mano cinco programas en la PC nueva.
3. Ejecutar el instalador.

Calcula una hora.

## 1. Armar el paquete (en el PC de desarrollo)

En PowerShell, sin necesidad de administrador:

```
powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\empaquetar.ps1
```

El paquete se arma con el último commit, así que primero hay que confirmar los cambios en Git; si no, el script se detiene. Deja en Documentos dos archivos con el mismo contenido:

- `inventario-instalador-AAAAMMDD-HHMM.exe`: el instalador, que se abre con doble clic. Es lo normal.
- `inventario-paquete-AAAAMMDD-HHMM.zip`: el mismo programa para instalar desde PowerShell, de unos 10 MB.

Llevan el programa con sus dependencias y los estilos ya compilados. La PC nueva no necesita Composer, Node ni Git. El .exe se arma con IExpress, que viene con Windows (`-SinExe` arma solo el .zip).

El paquete **no** lleva datos ni secretos: ni `.env`, ni base de datos, ni imágenes, ni usuarios. Guarda una copia del .exe o del .zip: la instalación nueva no tiene repositorio de Git, así que sus copias de seguridad no incluyen el código.

## 2. Antes de empezar (en la PC nueva)

### Con el kit USB (lo más fácil)

En el PC de desarrollo, con los instaladores ya en Descargas:

```
powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\preparar-kit.ps1
```

Crea `kit-inventario-AAAAMMDD-HHMM` en Documentos con los instaladores, el instalador del programa y sumas de comprobación; si falta un instalador, dice cuál y de dónde bajarlo. Copia la carpeta a una memoria USB. En la PC nueva:

1. Doble clic en `instalar-requisitos.cmd` y acepta el permiso de administrador. Instala Visual C++, PHP, Apache, MySQL, 7-Zip y Tailscale, sin usar internet, y salta lo que ya esté. Te pide elegir la contraseña de root de MySQL: anótala. Si no puede configurar MySQL solo, abre MySQL Configurator (puerto 3306, servicio `MySQL84`, arranque automático).
2. Abre Tailscale, inicia sesión y en la consola web activa *Disable key expiry*.
3. Sigue con la sección 3, usando el `.exe` del kit.

El kit fija las versiones probadas; los parches de seguridad de PHP, Apache o MySQL se aplican descargando el instalador nuevo y armando otro kit.

### A mano, sin kit

Instala estos programas, en este orden. Usa las versiones de 64 bits.

| Programa | Dónde | Cómo |
|---|---|---|
| Visual C++ Redistributable v14 (x64), la versión más reciente | [aka.ms/vc14/vc_redist.x64.exe](https://aka.ms/vc14/vc_redist.x64.exe) | Instalar con las opciones por defecto. PHP, Apache y MySQL no arrancan sin él. |
| PHP **8.5**, **x64 Thread Safe** (.zip) | [windows.php.net/download](https://windows.php.net/download/) | Elige la 8.5 (si la página solo muestra una más nueva, búscala en *Windows Archives*); no uses otra versión, no está probada. Descomprimir en `C:\php`. Debe quedar `C:\php\php.exe` y `C:\php\php8apache2_4.dll`; la versión *Non Thread Safe* no trae este último. |
| Apache 2.4, Win64 VS18 (.zip) | [apachelounge.com/download](https://www.apachelounge.com/download/) | Del .zip, copiar la carpeta `Apache24` a `C:\`; debe quedar `C:\Apache24\bin\httpd.exe`. **No** instales el servicio: lo hace el instalador. Usa la compilación VS18, que es la que usa el servidor original. |
| MySQL 8.4 LTS Community (instalador MSI) | [dev.mysql.com/downloads/mysql](https://dev.mysql.com/downloads/mysql/) (elige 8.4 LTS) | Instalar el MSI y, al terminar, abrir **MySQL Configurator**: puerto 3306, servicio de Windows llamado **`MySQL84`** con arranque automático. Elige una **contraseña de root** y guárdala: el instalador la pedirá. |
| 7-Zip (64 bits) | [7-zip.org](https://www.7-zip.org/) | Instalar en la carpeta por defecto (`C:\Program Files\7-Zip`). Lo usan las copias de seguridad. |
| Tailscale | [tailscale.com/download](https://tailscale.com/download) | Instalar e **iniciar sesión**: con la misma cuenta de las tablets que vayan a usarlo, o con una cuenta nueva para esta bodega. En el icono, activa *Run unattended*. En la consola web (*Machines* > esta PC > *...*), activa **Disable key expiry**. |

Si el PC tiene un segundo disco (D:), las copias irán allí. Si no lo tiene, irán a `C:\Respaldos\Inventario` y no protegerán ante un fallo del disco. Lo mismo ocurre en el servidor original (ver `RESTAURACION.md`).

## 3. Instalar

### Con el .exe (lo normal)

1. Copia el .exe a la PC nueva (memoria USB, por ejemplo) y ábrelo con doble clic.
2. Windows puede mostrar «Windows protegió su PC», porque el .exe no tiene firma digital. Pulsa **Más información** > **Ejecutar de todas formas**. Si el antivirus lo bloquea, permite el archivo o usa el .zip.
3. Acepta el permiso de administrador. Se abre una ventana negra que descomprime el programa y comprueba los requisitos. Si falta algo, lo lista y se detiene: vuelve a la sección 2 y ábrelo de nuevo.
4. Responde a las preguntas (ver la lista de abajo). Al final pulsa una tecla para cerrar la ventana.

### Con el .zip, desde PowerShell

1. Copia el .zip a la PC nueva, con clic derecho > **Extraer todo**, en cualquier carpeta (por ejemplo `Descargas`). No hace falta que esté en `C:\inventario`: el instalador lo copia allí.
2. Abre **PowerShell como administrador** (clic derecho en Inicio > *Windows PowerShell (administrador)*).
3. Comprueba que no falte nada. Cambia la ruta por la de tu carpeta:
   ```
   powershell -ExecutionPolicy Bypass -File "C:\Users\TU_USUARIO\Downloads\inventario-paquete-AAAAMMDD-HHMM\inventario\scripts\instalar.ps1" -SoloComprobar
   ```
   Si lista algo que falta, vuelve a la sección 2.
4. Instala con el mismo comando, sin `-SoloComprobar`.

### Qué te preguntará

Con el .exe o con el .zip, te preguntará:
   - el **nombre** que mostrará la aplicación (por ejemplo, el de la bodega);
   - la **contraseña de root** de MySQL (no se guarda);
   - los datos del primer **administrador**: nombre, correo, rol (`admin`) y contraseña;
   - la **contraseña de cifrado** de las copias, dos veces. **Guárdala fuera de la PC** (gestor de contraseñas o impresa): sin ella las copias no se pueden abrir.

   Las contraseñas de las cuentas internas de MySQL se generan solas y se guardan en `.env` y en la carpeta protegida de las copias. No hace falta anotarlas.

Qué hace, en orden, por si algo falla a mitad:

| Paso | Resultado |
|---|---|
| 1. Programa | Copia el paquete a `C:\inventario`. Conserva `.env` y `storage`. |
| 2. PHP | Crea `C:\php\php.ini` con las extensiones, la zona horaria de Ecuador y la subida de 10 MB, y comprueba que cargan. |
| 3. Apache | Escribe `httpd.conf` (solo `127.0.0.1:8080`) e instala el servicio `Apache2.4`, que arranca con Windows. Guarda el `httpd.conf` anterior como `httpd.conf.antes-inventario`. |
| 4. MySQL | Deja MySQL escuchando solo en `127.0.0.1` y sin el protocolo X. |
| 5. `.env` | Crea la configuración con la clave de la aplicación y contraseñas aleatorias. |
| 6. Base de datos | Crea la base `inventario` y las cuentas `inventario_app`, `inventario_migra` e `inventario_backup`. Crea las tablas y aplica los permisos de `database/sql/02_permisos_app.sql`, y luego los comprueba. |
| 7. Tailscale | Publica el programa con `tailscale serve` y pone su dirección `https://…ts.net` en `APP_URL`. |
| 8. Arranque | Arranca Apache y comprueba que responde. |
| 9. Usuarios | Si no hay ninguno, crea el administrador. |
| 10. Copias | Instala la tarea `InventarioRespaldo` (13:00 y 23:30) y hace la primera copia. |

Se puede volver a ejecutar sin riesgo: lo que ya está hecho se salta y los datos no se tocan. Si Tailscale no tenía la sesión iniciada, inicia sesión y ejecútalo de nuevo para publicar el programa.

## 4. Después de instalar

1. **Reinicio de prueba.** Reinicia la PC y, sin iniciar sesión en Windows, entra desde la tablet: Apache, MySQL y Tailscale deben arrancar solos.
2. **Tablet.** Instala Tailscale en la tablet con la misma cuenta y abre la dirección que mostró el instalador (`https://…ts.net`). Entra siempre por esa dirección, también desde la propia PC.
3. **Probar una copia.** Una copia que no se ha probado no cuenta: sigue «Probar una copia» en `RESTAURACION.md`.
4. **Catálogo y existencias.** Desde la aplicación, como administrador: usuarios, categorías y productos, y después el inventario inicial (`OPERACION.md`, «Conteo de la bodega desde la tablet» o «Carga inicial de existencias con un archivo»). El uso diario está en `GUIA_DE_USO.md`.
5. **Opcional.** Para pausar Windows Update: `scripts\pausar-windows-update.ps1` (`OPERACION.md`). Para encender y apagar el programa desde un icono junto al reloj: `scripts\instalar-control.ps1`, sin administrador (`OPERACION.md`, «Mantenimiento»).

## Actualizar una instalación hecha así

1. En la PC instalada, haz una copia: `Start-ScheduledTask -TaskName InventarioRespaldo` (administrador).
2. En el PC de desarrollo, arma un paquete nuevo (sección 1).
3. En la PC instalada, abre el .exe nuevo, o descomprime el .zip y ejecuta su `instalar.ps1` como en la sección 3.

El instalador copia los archivos nuevos, borra los que ya no existen y aplica las migraciones y los permisos. No toca `.env`, la base de datos, las imágenes, los usuarios ni las copias. Mientras copia, el programa se detiene unos segundos. Pedirá otra vez la contraseña de root.

## Problemas frecuentes

| Síntoma | Causa y solución |
|---|---|
| «Windows protegió su PC» o el antivirus borra el .exe | El .exe no tiene firma digital. Pulsa *Más información* > *Ejecutar de todas formas*, o instala con el .zip. |
| «PHP no carga: …» | Falta Visual C++ Redistributable x64, o la carpeta `C:\php\ext` no trae esa extensión. Usa el .zip completo de PHP. |
| `httpd -t` falla | `C:\Apache24` no es la carpeta completa de Apache Lounge, o `C:\inventario\public` no existe. |
| Apache no arranca | Otro programa usa el puerto 8080. Mira `C:\Apache24\logs\error-*.log`. |
| «Crear la base y las cuentas falló: Access denied» | La contraseña de root no es correcta. |
| La tablet no abre la dirección | La tablet no está en la misma red de Tailscale, o en la PC Tailscale no tiene la sesión iniciada (vuelve a ejecutar el instalador después de iniciarla). |
| La aplicación muestra un error | Revisa `C:\inventario\storage\logs\laravel-*.log`. |

## Qué es distinto del servidor original

- No incluye las pruebas automatizadas ni las herramientas de desarrollo (Composer, Node, Git). Los cambios se hacen en el PC de desarrollo y llegan con un paquete nuevo.
- Sus copias de seguridad guardan la base, la configuración y las imágenes, pero no el código. Para reconstruirla: instala con el mismo paquete y restaura la base y las imágenes como indica `RESTAURACION.md`.
