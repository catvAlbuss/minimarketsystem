# Hyper MiniMarket: acceso directo «Hyper Caja» con impresión silenciosa en la ticketera (Windows).
#
# Qué hace: crea en el escritorio un acceso directo que abre Hyper en Chrome con --kiosk-printing.
# Así, al cobrar, el ticket sale directo a la impresora PREDETERMINADA de Windows, sin la ventana de
# «Imprimir». Usa su propio perfil de Chrome (HyperCaja): la opción solo funciona si Chrome arranca con
# ella, y así no choca con el Chrome que ya esté abierto.
#
# Uso (PowerShell, en la PC de la caja):
#   powershell -ExecutionPolicy Bypass -File scripts\tienda\caja-windows.ps1 -Url https://minimarket.gespro.io
#   (en modo tienda, la URL que mostró instalar.sh, p. ej. https://192.168.1.50)
#
# Antes: instala el driver de la ticketera y márcala como predeterminada en
# Configuración → Bluetooth y dispositivos → Impresoras (desactiva «Permitir que Windows administre…»).
param(
    [Parameter(Mandatory = $true)][string]$Url,
    [string]$Nombre = 'Hyper Caja'
)

$ErrorActionPreference = 'Stop'

$chrome = @(
    "$env:ProgramFiles\Google\Chrome\Application\chrome.exe",
    "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe",
    "$env:LocalAppData\Google\Chrome\Application\chrome.exe"
) | Where-Object { Test-Path $_ } | Select-Object -First 1

if (-not $chrome) {
    # Edge también entiende --kiosk-printing.
    $chrome = @(
        "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
        "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe"
    ) | Where-Object { Test-Path $_ } | Select-Object -First 1
}
if (-not $chrome) {
    Write-Error 'No se encontró Chrome ni Edge. Instala Google Chrome y vuelve a ejecutar.'
}

$perfil = Join-Path $env:LocalAppData 'HyperCaja'
$destino = Join-Path ([Environment]::GetFolderPath('Desktop')) "$Nombre.lnk"
$cajaUrl = $Url.TrimEnd('/') + '/sales'

$shell = New-Object -ComObject WScript.Shell
$acceso = $shell.CreateShortcut($destino)
$acceso.TargetPath = $chrome
$acceso.Arguments = "--kiosk-printing --user-data-dir=`"$perfil`" --app=$cajaUrl"
$acceso.WorkingDirectory = Split-Path $chrome
$acceso.IconLocation = "$chrome,0"
$acceso.Description = 'Hyper MiniMarket: caja con impresión directa a la ticketera'
$acceso.Save()

$predeterminada = (Get-CimInstance Win32_Printer | Where-Object { $_.Default }).Name

Write-Host ''
Write-Host "Listo: en el escritorio está «$Nombre»." -ForegroundColor Green
Write-Host "  Abre: $cajaUrl"
Write-Host "  Imprime en: $predeterminada (la impresora predeterminada)"
Write-Host ''
Write-Host 'Primera vez: inicia sesión, cobra una venta de prueba y marca «Imprimir siempre al cobrar».'
Write-Host 'Si el ticket sale en otra impresora, cambia la predeterminada en Configuración → Impresoras.'
