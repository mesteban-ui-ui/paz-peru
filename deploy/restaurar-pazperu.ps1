#Requires -Version 5.1
<#
.SYNOPSIS
    Restaura un respaldo de Pazperu (base de datos y, opcionalmente, archivos).

.DESCRIPTION
    Sin -SqlFile usa el respaldo .sql mas reciente de -BackupDir.
    -DropDatabase elimina y recrea la base antes de importar (recomendado).
    -RestoreFiles restaura storage\ y public\excel_consulta\ desde los .zip
    mas recientes de -BackupDir.

.EXAMPLE
    .\deploy\restaurar-pazperu.ps1

.EXAMPLE
    .\deploy\restaurar-pazperu.ps1 -SqlFile "C:\backups\pazperu\pazperu-db-20261110-120000.sql" -Force

.EXAMPLE
    .\deploy\restaurar-pazperu.ps1 -RestoreFiles -DropDatabase -Force
#>
[CmdletBinding()]
param(
    [string]$AppRoot,
    [string]$BackupDir = "C:\backups\pazperu",
    [string]$SqlFile,
    [switch]$RestoreFiles,
    [string]$StorageZip,
    [string]$ExcelZip,
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbName = "pazperu",
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$MysqlExe,
    [switch]$DropDatabase,
    [switch]$Force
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

function Find-Mysql {
    $candidates = @(
        "C:\xampp\mysql\bin\mysql.exe",
        "C:\laragon\bin\mysql\*\bin\mysql.exe",
        "C:\Program Files\MySQL\MySQL Server*\bin\mysql.exe",
        "C:\Program Files (x86)\MySQL\MySQL Server*\bin\mysql.exe"
    )
    foreach ($candidate in $candidates) {
        $item = Get-Item -Path $candidate -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($item) { return $item.FullName }
    }
    $cmd = Get-Command mysql -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return $null
}

function Get-LatestFile {
    param([string]$Directory, [string]$Filter)
    if (-not (Test-Path -LiteralPath $Directory)) { return $null }
    return Get-ChildItem -LiteralPath $Directory -File -Filter $Filter |
        Sort-Object LastWriteTime -Descending |
        Select-Object -First 1
}

if ($DbName -notmatch "^[A-Za-z0-9_]+$") {
    throw "El nombre de la base de datos solo puede tener letras, numeros y guion bajo."
}

$AppRoot = (Resolve-Path -LiteralPath $AppRoot).Path
if (-not (Test-Path -LiteralPath $AppRoot)) {
    throw "No existe la carpeta de la aplicacion: $AppRoot"
}

if (-not $SqlFile) {
    $latest = Get-LatestFile -Directory $BackupDir -Filter "pazperu-db-*.sql"
    if (-not $latest) {
        throw "No hay respaldos .sql en $BackupDir. Indica uno con -SqlFile."
    }
    $SqlFile = $latest.FullName
}

if (-not (Test-Path -LiteralPath $SqlFile)) {
    throw "No existe el archivo SQL: $SqlFile"
}

$storageSource = $null
$excelSource = $null
if ($RestoreFiles) {
    if ($StorageZip) {
        $storageSource = $StorageZip
    } else {
        $latestStorage = Get-LatestFile -Directory $BackupDir -Filter "pazperu-storage-*.zip"
        if ($latestStorage) { $storageSource = $latestStorage.FullName }
    }

    if ($ExcelZip) {
        $excelSource = $ExcelZip
    } else {
        $latestExcel = Get-LatestFile -Directory $BackupDir -Filter "pazperu-excel-*.zip"
        if ($latestExcel) { $excelSource = $latestExcel.FullName }
    }

    if (-not $storageSource -and -not $excelSource) {
        Write-Warn "No se encontraron .zip de archivos. Solo se restaurara la base de datos."
    }
}

$mysqlExe = if ($MysqlExe) { $MysqlExe } else { Find-Mysql }
if (-not $mysqlExe -or -not (Test-Path -LiteralPath $mysqlExe)) {
    throw "No se encontro mysql.exe. Indica la ruta con -MysqlExe."
}

Write-Host ""
Write-Host "RESUMEN DE LA RESTAURACION" -ForegroundColor Yellow
Write-Host "  Aplicacion: $AppRoot"
Write-Host "  Base datos: $DbName en $DbHost`:$DbPort (usuario $DbUser)"
Write-Host "  SQL:        $SqlFile"
Write-Host "  Drop BD:    $([bool]$DropDatabase)"
if ($RestoreFiles) {
    Write-Host "  Storage:    $(if ($storageSource) { $storageSource } else { '(no encontrado)' })"
    Write-Host "  Excel:      $(if ($excelSource) { $excelSource } else { '(no encontrado)' })"
}
Write-Host ""

Write-Warn "Cierra el navegador y deten Apache antes de continuar para evitar escrituras."
if (-not $Force) {
    $answer = Read-Host "Esto puede REEMPLAZAR los datos actuales. Escribe SI para continuar"
    if ($answer -ne "SI") {
        Write-Host "Cancelado." -ForegroundColor Yellow
        return
    }
}

$mysqlBase = @(
    "-h", $DbHost,
    "-P", "$DbPort",
    "-u", $DbUser,
    "--default-character-set=utf8mb4"
)
if ($DbPassword) { $mysqlBase = @("--password=$DbPassword") + $mysqlBase }

if ($DropDatabase) {
    Write-Step "Recreando base de datos"
    $dropSql = "DROP DATABASE IF EXISTS $DbName; CREATE DATABASE $DbName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    & $mysqlExe @mysqlBase -e $dropSql
    if ($LASTEXITCODE -ne 0) {
        throw "No se pudo recrear la base de datos. Verifica que MySQL este iniciado y las credenciales."
    }
    Write-Ok "Base de datos $DbName recreada"
}

Write-Step "Importando respaldo SQL"
$sqlPathForMysql = ([string]$SqlFile).Replace("\", "/")
& $mysqlExe @mysqlBase -e ("source " + $sqlPathForMysql)
if ($LASTEXITCODE -ne 0) {
    throw "Fallo la importacion del SQL (codigo $LASTEXITCODE)."
}
Write-Ok "Base de datos restaurada"

if ($storageSource) {
    Write-Step "Restaurando storage"
    if (-not (Test-Path -LiteralPath $storageSource)) {
        Write-Warn "No existe el ZIP de storage: $storageSource"
    } else {
        Expand-Archive -LiteralPath $storageSource -DestinationPath $AppRoot -Force
        Write-Ok "storage restaurado en $AppRoot"
    }
}

if ($excelSource) {
    Write-Step "Restaurando excel_consulta"
    if (-not (Test-Path -LiteralPath $excelSource)) {
        Write-Warn "No existe el ZIP de excel: $excelSource"
    } else {
        $publicDir = Join-Path $AppRoot "public"
        if (-not (Test-Path -LiteralPath $publicDir)) {
            New-Item -ItemType Directory -Path $publicDir -Force | Out-Null
        }
        Expand-Archive -LiteralPath $excelSource -DestinationPath $publicDir -Force
        Write-Ok "excel_consulta restaurado en $publicDir"
    }
}

Write-Step "Limpieza de caches"
Push-Location -LiteralPath $AppRoot
try {
    if (Get-Command php -ErrorAction SilentlyContinue) {
        & php artisan config:clear | Out-Null
        & php artisan cache:clear | Out-Null
        Write-Ok "Caches de Laravel limpiadas"
    } else {
        Write-Warn "PHP no esta en PATH; limpia las caches manualmente con php artisan config:clear"
    }
} finally {
    Pop-Location
}

Write-Host ""
Write-Host "Restauracion completada." -ForegroundColor Green
Write-Host "Inicia Apache/MySQL y verifica la aplicacion." -ForegroundColor Gray
