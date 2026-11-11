#Requires -Version 5.1
<#
.SYNOPSIS
    Inicia la aplicacion Pazperu en la red local usando el servidor integrado de PHP.

.DESCRIPTION
    Escucha en 0.0.0.0 para que otras PCs puedan entrar por la IP del servidor.
    Requiere haber ejecutado antes deploy\setup.ps1.

.EXAMPLE
    .\deploy\start-lan.ps1 -Port 8000
#>
[CmdletBinding()]
param(
    [int]$Port = 8000,
    [switch]$NoFirewall
)

$ErrorActionPreference = "Stop"

function Get-LanIp {
    $config = Get-NetIPConfiguration -ErrorAction SilentlyContinue |
        Where-Object { $_.IPv4DefaultGateway -ne $null -and $_.IPv4Address -ne $null } |
        Select-Object -First 1
    if ($config) {
        return ($config.IPv4Address | Select-Object -First 1).IPAddress
    }

    $ip = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
        Where-Object {
            $_.IPAddress -notlike "127.*" -and
            $_.IPAddress -notlike "169.254*"
        } |
        Select-Object -First 1 -ExpandProperty IPAddress
    if (-not $ip) { $ip = "127.0.0.1" }
    return $ip
}

$root = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $root

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw "PHP no esta en PATH."
}

if (-not (Test-Path -LiteralPath (Join-Path $root "public\build\manifest.json"))) {
    Write-Host "AVISO: no existe public/build/manifest.json. Ejecuta primero deploy\setup.ps1" -ForegroundColor Yellow
}

$hotFile = Join-Path $root "public\hot"
if (Test-Path -LiteralPath $hotFile) {
    Remove-Item -LiteralPath $hotFile -Force
    Write-Host "Eliminado public/hot para usar los assets compilados." -ForegroundColor Yellow
}

$lanIp = Get-LanIp

if (-not $NoFirewall) {
    $ruleName = "Pazperu HTTP $Port"
    try {
        $existing = Get-NetFirewallRule -DisplayName $ruleName -ErrorAction SilentlyContinue
        if (-not $existing) {
            New-NetFirewallRule -DisplayName $ruleName -Direction Inbound -Protocol TCP -LocalPort $Port -Action Allow | Out-Null
            Write-Host "Regla de Firewall creada para el puerto $Port." -ForegroundColor Green
        }
    } catch {
        Write-Host "No se pudo crear la regla de Firewall (requiere administrador)." -ForegroundColor Yellow
        Write-Host "Ejecuta como administrador: New-NetFirewallRule -DisplayName 'Pazperu HTTP $Port' -Direction Inbound -Protocol TCP -LocalPort $Port -Action Allow" -ForegroundColor Gray
    }
}

Write-Host ""
Write-Host "Servidor Pazperu iniciado" -ForegroundColor Green
Write-Host "  En este equipo:  http://127.0.0.1:$Port" -ForegroundColor White
Write-Host "  En la red:       http://$lanIp`:$Port" -ForegroundColor White
Write-Host "Presiona Ctrl+C para detenerlo." -ForegroundColor Gray
Write-Host ""

& php artisan serve --host=0.0.0.0 --port=$Port
