# Ventana para encender y apagar el inventario

Aprobado por el cliente el 26-12-2026 sobre una maqueta interactiva.

**Para qué:** usar la PC con normalidad unas horas y volver a encender el programa sin abrir PowerShell, y saber de un vistazo si la tablet puede entrar.

**Objetivos:** ventana que vive en los iconos ocultos junto al reloj; estado de datos (MySQL84), programa (Apache2.4) y tablet (Tailscale); encender todo, apagar todo y abrir el inventario.
**Fuera de alcance:** horarios automáticos, manejar cada parte por separado, evitar el permiso de Windows.

## Opciones

1. Minimizada en la barra: siempre visible. Fue la primera versión.
2. **Junto al reloj, en los iconos ocultos (elegida):** el cliente la prefirió el mismo día, tras ver la primera.

## Decisiones

- La ventana corre sin privilegios y lanza `pausar-programa.ps1` como administrador. Evitar el permiso dejaría que cualquier programa de la PC apagara el inventario.
- El servicio de Tailscale puede estar encendido y la red desconectada: el estado se lee de `tailscale status` y se conecta con `tailscale up` sin opciones, que conserva la configuración.
- La X la esconde; «Salir» cierra la ventana y no apaga nada. Al entrar a Windows arranca escondida, solo con el icono.
- No se apaga con una copia en curso (código de salida 2). Se comprueba después del permiso, porque sin privilegios no se ve la tarea de copias.
- PowerShell 5.1 con WPF: no hay nada que instalar ni compilar.
- `-Simulacion` permite probar la ventana sin tocar servicios.
