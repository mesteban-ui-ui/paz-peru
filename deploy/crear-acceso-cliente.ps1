#Requires -Version 5.1
<#
.SYNOPSIS
    Crea un acceso directo en el escritorio para abrir Pazperu como aplicacion.

.DESCRIPTION
    Usa Chrome o Edge en modo --app para que la app se abra en su propia ventana,
    sin barra de direcciones, apuntando al servidor central.

.EXAMPLE
    .\deploy\crear-acceso-cliente.ps1 -ServerUrl "http://10.251.228.191"

.EXAMPLE
    .\deploy\crear-acceso-cliente.ps1 -ServerUrl "http://10.251.228.191:8000" -Browser Chrome -Name "Pazperu"
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$ServerUrl,
    [string]$Name = "Pazperu",
    [ValidateSet("Edge", "Chrome")]
    [string]$Browser = "Edge"
)

$ErrorActionPreference = "Stop"

$ServerUrl = $ServerUrl.TrimEnd("/")

$browserPaths = @()
if ($Browser -eq "Edge") {
    $browserPaths = @(
        "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
        "C:\Program Files\Microsoft\Edge\Application\msedge.exe"
    )
} else {
    $browserPaths = @(
        "C:\Program Files\Google\Chrome\Application\chrome.exe",
        "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe",
        "$env:LOCALAPPDATA\Google\Chrome\Application\chrome.exe"
    )
}

$browserExe = $browserPaths | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
if (-not $browserExe) {
    throw "No se encontro $Browser en las rutas habituales."
}

$desktop = [Environment]::GetFolderPath("Desktop")
$shortcutPath = Join-Path $desktop "$Name.lnk"

$shell = New-Object -ComObject WScript.Shell
$shortcut = $shell.CreateShortcut($shortcutPath)
$shortcut.TargetPath = $browserExe
$shortcut.Arguments = "--app=$ServerUrl --window-size=1450,900"
$shortcut.IconLocation = "$browserExe,0"
$shortcut.Description = "Abrir $Name"
$shortcut.Save()

Write-Host "Acceso directo creado: $shortcutPath" -ForegroundColor Green
Write-Host "Abre: $ServerUrl" -ForegroundColor Gray
