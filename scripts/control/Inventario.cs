// Inventario.exe: abre la ventana «Inventario» (control.ps1) en un proceso propio, sin consola de PowerShell.
// Queda en la carpeta principal. Lo compila scripts\instalar-control.ps1 con el csc.exe de .NET Framework (C# 5). El .exe no se guarda en Git.
using System;
using System.IO;
using System.Management.Automation;
using System.Management.Automation.Runspaces;
using System.Reflection;
using System.Threading;
using System.Windows.Forms;

[assembly: AssemblyTitle("Inventario")]
[assembly: AssemblyProduct("Inventario")]
[assembly: AssemblyDescription("Encender y apagar el inventario")]
[assembly: AssemblyVersion("1.0.0.0")]

static class Programa
{
    [STAThread]
    static int Main(string[] argumentos)
    {
        try
        {
            // El guion se lee del disco: una actualización del programa no obliga a volver a compilar.
            // Si copiaron el .exe a otro sitio (el escritorio, por ejemplo), se usa la instalación de siempre.
            const string relativa = @"scripts\control\control.ps1";
            string guion = Path.Combine(AppDomain.CurrentDomain.BaseDirectory, relativa);
            if (!File.Exists(guion)) guion = Path.Combine(@"C:\inventario", relativa);
            if (!File.Exists(guion)) throw new FileNotFoundException("El inventario no está instalado en esta PC (no existe " + guion + "). Instálalo primero: este archivo solo lo enciende y lo apaga.");

            InitialSessionState estado = InitialSessionState.CreateDefault();
            estado.ExecutionPolicy = Microsoft.PowerShell.ExecutionPolicy.Bypass;   // solo para este proceso

            using (Runspace espacio = RunspaceFactory.CreateRunspace(estado))
            {
                espacio.ApartmentState = ApartmentState.STA;
                espacio.ThreadOptions = PSThreadOptions.UseCurrentThread;   // WPF necesita este mismo hilo
                espacio.Open();

                using (PowerShell ps = PowerShell.Create())
                {
                    ps.Runspace = espacio;
                    ps.AddCommand(guion);
                    for (int i = 0; i < argumentos.Length; i++)
                    {
                        if (Es(argumentos[i], "-Minimizado")) ps.AddParameter("Minimizado");
                        else if (Es(argumentos[i], "-Simulacion") && i + 1 < argumentos.Length) ps.AddParameter("Simulacion", argumentos[++i]);
                    }
                    ps.Invoke();
                }
            }
            return 0;
        }
        catch (Exception error)
        {
            MessageBox.Show(error.Message, "Inventario", MessageBoxButtons.OK, MessageBoxIcon.Error);
            return 1;
        }
    }

    static bool Es(string a, string b) { return string.Equals(a, b, StringComparison.OrdinalIgnoreCase); }
}
