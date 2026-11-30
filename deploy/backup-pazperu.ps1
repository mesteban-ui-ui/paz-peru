#Requires -Version 5.1
<#
.SYNOPSIS
    Respalda la base de datos y los archivos de Pazperu.

.DESCRIPTION
    Genera un volcado .sql de la base de datos y un .zip con storage\ y
    storage\app\excel_consulta\. Borra respaldos mas antiguos que -RetentionDays.

.EXAMPLE
    .\deploy\backup-pazperu.ps1

.EXAMPLE
    .\deploy\backup-pazperu.ps1 -DbPassword "miClave" -BackupDir "D:\respaldos\pazperu"
#>
[CmdletBinding()]
param(
    [string]$AppRoot,
    [string]$BackupDir = "C:\backups\pazperu",
    [string]$DbName = "pazperu",
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$MysqldumpExe,
    [int]$RetentionDays = 30
)

$ErrorActionPreference = "Stop"

if (-not $AppRoot) {
    $AppRoot = Split-Path -Parent $PSScriptRoot
}

function Write-Step {
    param([string]$Message)
    Write-Host ""
    Write-Host "==> $Message" -ForegroundColor Cyan
}

function Write-Ok {
    param([string]$Message)
    Write-Host "    OK: $Message" -ForegroundColor Green
}

function Write-Warn {
    param([string]$Message)
    Write-Host "    AVISO: $Message" -ForegroundColor Yellow
}

function Find-Mysqldump {
    $candidates = @(
        "C:\xampp\mysql\bin\mysqldump.exe",
        "C:\laragon\bin\mysql\*\bin\mysqldump.exe",
        "C:\Program Files\MySQL\MySQL Server*\bin\mysqldump.exe",
        "C:\Program Files (x86)\MySQL\MySQL Server*\bin\mysqldump.exe"
    )
    foreach ($candidate in $candidates) {
        $item = Get-Item -Path $candidate -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($item) { return $item.FullName }
    }
    $cmd = Get-Command mysqldump -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return $null
}

$AppRoot = (Resolve-Path -LiteralPath $AppRoot).Path
if (-not (Test-Path -LiteralPath $AppRoot)) {
    throw "No existe la carpeta de la aplicacion: $AppRoot"
}

$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null

Write-Step "Base de datos"
$dumpExe = if ($MysqldumpExe) { $MysqldumpExe } else { Find-Mysqldump }
if (-not $dumpExe -or -not (Test-Path -LiteralPath $dumpExe)) {
    throw "No se encontro mysqldump.exe. Indica la ruta con -MysqldumpExe."
}
Write-Ok "mysqldump: $dumpExe"

$sqlPath = Join-Path $BackupDir "pazperu-db-$stamp.sql"
$dumpArgs = @(
    "--user=$DbUser",
    "--default-character-set=utf8mb4",
    "--single-transaction",
    "--no-tablespaces",
    "--routines",
    "--triggers",
    "--databases", $DbName,
    "--result-file=$sqlPath"
)
if ($DbPassword) { $dumpArgs = @("--password=$DbPassword") + $dumpArgs }

& $dumpExe @dumpArgs
if ($LASTEXITCODE -ne 0) {
    throw "mysqldump fallo con codigo $LASTEXITCODE. Verifica que MySQL este iniciado y las credenciales."
}
if (-not (Test-Path -LiteralPath $sqlPath)) {
    throw "No se genero el archivo de respaldo de la base de datos."
}
Write-Ok "BD: $sqlPath"

Write-Step "Archivos (storage y excel_consulta)"
$storageDir = Join-Path $AppRoot "storage"
$excelDir = Join-Path $AppRoot "storage\app\excel_consulta"

if (Test-Path -LiteralPath $storageDir) {
    $storageZip = Join-Path $BackupDir "pazperu-storage-$stamp.zip"
    Compress-Archive -Path $storageDir -DestinationPath $storageZip -CompressionLevel Optimal -Force
    Write-Ok "Storage: $storageZip"
} else {
    Write-Warn "No se encontro storage\. Se omite su respaldo."
}

if (Test-Path -LiteralPath $excelDir) {
    $excelZip = Join-Path $BackupDir "pazperu-excel-$stamp.zip"
    Compress-Archive -Path $excelDir -DestinationPath $excelZip -CompressionLevel Optimal -Force
    Write-Ok "Excel: $excelZip"
} else {
    Write-Warn "No se encontro storage\app\excel_consulta\. Se omite su respaldo."
}

Write-Step "Limpieza de respaldos antiguos"
if ($RetentionDays -gt 0) {
    $limit = (Get-Date).AddDays(-$RetentionDays)
    $old = Get-ChildItem -LiteralPath $BackupDir -File |
        Where-Object {
            $_.LastWriteTime -lt $limit -and
            ($_.Name -like "pazperu-db-*.sql" -or
             $_.Name -like "pazperu-storage-*.zip" -or
             $_.Name -like "pazperu-excel-*.zip")
        }
    if ($old) {
        $old | Remove-Item -Force
        Write-Ok "Eliminados $($old.Count) respaldos con mas de $RetentionDays dias."
    } else {
        Write-Ok "No hay respaldos antiguos que borrar."
    }
} else {
    Write-Warn "Retencion desactivada (-RetentionDays 0)."
}

Write-Host ""
Write-Host "Respaldo completado en: $BackupDir" -ForegroundColor Green
