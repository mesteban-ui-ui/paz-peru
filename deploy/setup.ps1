#Requires -Version 5.1
<#
.SYNOPSIS
    Prepara la aplicacion Pazperu para ejecutarse en produccion en Windows.

.DESCRIPTION
    - Verifica PHP, extensiones, Composer y Node.
    - Crea/actualiza .env con valores de produccion.
    - Instala dependencias PHP y compila el frontend.
    - Elimina public/hot (evita que Laravel use el servidor Vite de desarrollo).
    - Crea la base de datos y aplica migraciones (o importa datospazperu.sql).
    - Crea public/storage y las carpetas necesarias.
    - Optimiza configuracion, rutas y vistas.

.EXAMPLE
    .\deploy\setup.ps1 -AppUrl "http://10.251.228.191" -DbPassword "miClave" -Force

.EXAMPLE
    .\deploy\setup.ps1 -AppUrl "http://10.251.228.191:8000" -ImportSql -Force
#>
[CmdletBinding()]
param(
    [string]$AppUrl,
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbName = "pazperu",
    [string]$DbUser = "root",
    [string]$DbPassword,
    [switch]$ImportSql,
    [switch]$Force,
    [switch]$SkipComposer,
    [switch]$SkipFrontend
)

$ErrorActionPreference = "Stop"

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

function Set-EnvValue {
    param([string]$Path, [string]$Key, [string]$Value)
    $lines = New-Object System.Collections.Generic.List[string]
    foreach ($line in [System.IO.File]::ReadAllLines($Path)) { $lines.Add($line) }

    $escapedKey = [regex]::Escape($Key)
    $activePattern = "^\s*" + $escapedKey + "="
    $commentedPattern = "^\s*#\s*" + $escapedKey + "="

    $index = -1
    for ($i = 0; $i -lt $lines.Count; $i++) {
        if ($lines[$i] -match $activePattern) { $index = $i; break }
    }
    if ($index -eq -1) {
        for ($i = 0; $i -lt $lines.Count; $i++) {
            if ($lines[$i] -match $commentedPattern) { $index = $i; break }
        }
    }

    if ($index -ge 0) {
        $lines[$index] = "$Key=$Value"
    } else {
        $lines.Add("$Key=$Value")
    }

    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllLines($Path, $lines, $utf8NoBom)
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

$root = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $root
Write-Host "Proyecto: $root" -ForegroundColor Gray

Write-Step "Verificando requisitos"
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw "PHP no esta en PATH. Instala PHP 8.2+ o abre la consola donde este disponible."
}
$phpVersion = (& php -r "echo PHP_VERSION;").Trim()
Write-Ok "PHP $phpVersion"
if ([version](($phpVersion -split "-")[0]) -lt [version]"8.2.0") {
    throw "Se requiere PHP 8.2 o superior. Version detectada: $phpVersion"
}

$requiredExtensions = @("pdo_mysql", "mbstring", "openssl", "fileinfo", "curl", "zip", "gd")
$loadedExtensions = @(& php -m | ForEach-Object { $_.Trim().ToLowerInvariant() })
$missingExtensions = @($requiredExtensions | Where-Object { $loadedExtensions -notcontains $_ })
if ($missingExtensions.Count -gt 0) {
    throw ("Faltan extensiones de PHP: " + ($missingExtensions -join ", ") + ". Habilitalas en php.ini y reinicia.")
}
Write-Ok "Extensiones PHP requeridas presentes"

if (-not $SkipComposer -and -not (Get-Command composer -ErrorAction SilentlyContinue)) {
    throw "Composer no esta en PATH."
}
if (-not $SkipFrontend -and -not (Get-Command npm -ErrorAction SilentlyContinue)) {
    throw "Node/npm no estan en PATH."
}

if (-not $AppUrl) {
    $AppUrl = "http://" + (Get-LanIp)
}
$AppUrl = $AppUrl.TrimEnd("/")
Write-Ok "APP_URL: $AppUrl"

if ($DbName -notmatch "^[A-Za-z0-9_]+$") {
    throw "El nombre de la base de datos solo puede tener letras, numeros y guion bajo."
}

Write-Step "Configurando .env"
$envPath = Join-Path $root ".env"
$envExamplePath = Join-Path $root ".env.example"
$envRecreated = $false

if ((Test-Path -LiteralPath $envPath) -and -not $Force) {
    Write-Warn ".env ya existe. Se conservan APP_KEY y la contrasena actual. Usa -Force para recrearlo desde .env.example."
} else {
    if (Test-Path -LiteralPath $envPath) {
        $backupPath = "$envPath.backup." + (Get-Date -Format "yyyyMMddHHmmss")
        Copy-Item -LiteralPath $envPath -Destination $backupPath -Force
        Write-Ok "Respaldo del .env anterior: $backupPath"
    }
    if (Test-Path -LiteralPath $envExamplePath) {
        Copy-Item -LiteralPath $envExamplePath -Destination $envPath -Force
    } elseif (-not (Test-Path -LiteralPath $envPath)) {
        New-Item -ItemType File -Path $envPath -Force | Out-Null
    }
    $envRecreated = $true
    Write-Ok ".env creado desde .env.example"
}

Set-EnvValue -Path $envPath -Key "APP_NAME" -Value '"Pazperu"'
Set-EnvValue -Path $envPath -Key "APP_ENV" -Value "production"
Set-EnvValue -Path $envPath -Key "APP_DEBUG" -Value "false"
Set-EnvValue -Path $envPath -Key "APP_URL" -Value $AppUrl
Set-EnvValue -Path $envPath -Key "APP_LOCALE" -Value "es"
Set-EnvValue -Path $envPath -Key "LOG_LEVEL" -Value "error"
Set-EnvValue -Path $envPath -Key "DB_CONNECTION" -Value "mysql"
Set-EnvValue -Path $envPath -Key "DB_HOST" -Value $DbHost
Set-EnvValue -Path $envPath -Key "DB_PORT" -Value "$DbPort"
Set-EnvValue -Path $envPath -Key "DB_DATABASE" -Value $DbName
Set-EnvValue -Path $envPath -Key "DB_USERNAME" -Value $DbUser
Set-EnvValue -Path $envPath -Key "SESSION_DRIVER" -Value "database"
Set-EnvValue -Path $envPath -Key "CACHE_STORE" -Value "database"
Set-EnvValue -Path $envPath -Key "QUEUE_CONNECTION" -Value "database"
if ($PSBoundParameters.ContainsKey("DbPassword") -or $envRecreated) {
    $escapedPassword = ([string]$DbPassword).Replace("\", "\\").Replace('"', '\"')
    Set-EnvValue -Path $envPath -Key "DB_PASSWORD" -Value ('"' + $escapedPassword + '"')
}
Write-Ok "Variables de produccion aplicadas"

$envContent = [System.IO.File]::ReadAllText($envPath)
if ($envContent -match "(?m)^APP_KEY=\s*$") {
    & php artisan key:generate --force | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "No se pudo generar APP_KEY." }
    Write-Ok "APP_KEY generada"
} else {
    Write-Ok "APP_KEY existente conservada"
}

if (-not $SkipComposer) {
    Write-Step "Instalando dependencias PHP"
    & composer install --no-dev --optimize-autoloader --no-interaction
    if ($LASTEXITCODE -ne 0) { throw "composer install fallo." }
    Write-Ok "Dependencias PHP instaladas"
}

if (-not $SkipFrontend) {
    Write-Step "Compilando frontend"
    if (-not (Test-Path -LiteralPath (Join-Path $root "node_modules"))) {
        & npm ci
        if ($LASTEXITCODE -ne 0) { throw "npm ci fallo." }
    }
    & npm run build
    if ($LASTEXITCODE -ne 0) { throw "npm run build fallo." }
    Write-Ok "Frontend compilado"
} else {
    $manifest = Join-Path $root "public\build\manifest.json"
    if (Test-Path -LiteralPath $manifest) {
        Write-Ok "Se omite la compilacion; se usara public/build existente"
    } else {
        Write-Warn "No existe public/build/manifest.json y se omitio la compilacion. La app no cargara los assets."
    }
}

$hotFile = Join-Path $root "public\hot"
if (Test-Path -LiteralPath $hotFile) {
    Remove-Item -LiteralPath $hotFile -Force
    Write-Ok "Eliminado public/hot (Laravel ya no usara el servidor Vite de desarrollo)"
}

$legacyExcelDir = Join-Path $root "public\excel_consulta"
if (Test-Path -LiteralPath $legacyExcelDir) {
    Remove-Item -LiteralPath $legacyExcelDir -Recurse -Force
    Write-Ok "Eliminada carpeta publica obsoleta public/excel_consulta"
}

Write-Step "Creando carpetas necesarias"
$requiredDirs = @(
    "storage\app\public",
    "storage\framework\cache\data",
    "storage\framework\sessions",
    "storage\framework\views",
    "storage\logs",
    "bootstrap\cache",
    "storage\app\excel_consulta"
)
foreach ($dir in $requiredDirs) {
    $fullDir = Join-Path $root $dir
    if (-not (Test-Path -LiteralPath $fullDir)) {
        New-Item -ItemType Directory -Path $fullDir -Force | Out-Null
    }
}
Write-Ok "Carpetas listas"

$storageLink = Join-Path $root "public\storage"
if (-not (Test-Path -LiteralPath $storageLink)) {
    & php artisan storage:link 2>$null | Out-Null
    if (Test-Path -LiteralPath $storageLink) {
        Write-Ok "Enlace public/storage creado"
    } else {
        try {
            New-Item -ItemType Junction -Path $storageLink -Target (Join-Path $root "storage\app\public") | Out-Null
            Write-Ok "Enlace public/storage creado con junction"
        } catch {
            Write-Warn "No se pudo crear public/storage. Ejecuta este script como administrador."
        }
    }
} else {
    Write-Ok "public/storage ya existe"
}

Write-Step "Base de datos"
$mysqlExe = Find-Mysql
if ($mysqlExe) {
    Write-Ok "Cliente MySQL: $mysqlExe"

    $createSql = "CREATE DATABASE IF NOT EXISTS " + $DbName + " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    $mysqlArgs = @("-h", $DbHost, "-P", "$DbPort", "-u", $DbUser, "--default-character-set=utf8mb4")
    if ($DbPassword) { $mysqlArgs += "--password=$DbPassword" }
    & $mysqlExe @mysqlArgs -e $createSql
    if ($LASTEXITCODE -ne 0) {
        throw "No se pudo crear o verificar la base de datos $DbName. Verifica que MySQL este iniciado y que el usuario/contrasena sean correctos."
    }
    Write-Ok "Base de datos $DbName lista"

    if ($ImportSql) {
        $sqlFile = Join-Path $root "datospazperu.sql"
        if (-not (Test-Path -LiteralPath $sqlFile)) {
            throw "No se encontro datospazperu.sql en la raiz del proyecto."
        }
        Write-Warn "Se importara datospazperu.sql. Esto puede reemplazar datos existentes."
        $sqlPathForMysql = $sqlFile.Replace("\", "/")
        $importArgs = @("-h", $DbHost, "-P", "$DbPort", "-u", $DbUser, "-D", $DbName, "--default-character-set=utf8mb4")
        if ($DbPassword) { $importArgs += "--password=$DbPassword" }
        & $mysqlExe @importArgs -e ("source " + $sqlPathForMysql)
        if ($LASTEXITCODE -ne 0) { throw "Fallo la importacion de datospazperu.sql" }
        Write-Ok "datospazperu.sql importado"
    } else {
        & php artisan migrate --force
        if ($LASTEXITCODE -ne 0) { throw "Fallo la migracion de la base de datos." }
        Write-Ok "Migraciones aplicadas"
    }
} else {
    Write-Warn "No se encontro el cliente mysql."
    Write-Warn "Crea la base de datos $DbName manualmente y vuelve a ejecutar este script sin -ImportSql."
}

Write-Step "Optimizando la aplicacion"
& php artisan config:cache | Out-Null
if ($LASTEXITCODE -eq 0) { Write-Ok "Configuracion cacheada" } else { Write-Warn "No se pudo cachear la configuracion" }

& php artisan route:cache 2>$null | Out-Null
if ($LASTEXITCODE -eq 0) {
    Write-Ok "Rutas cacheadas"
} else {
    & php artisan route:clear | Out-Null
    Write-Warn "No se pudieron cachear las rutas (hay rutas con closures). Se limpio la cache de rutas."
}

& php artisan view:cache | Out-Null
if ($LASTEXITCODE -eq 0) { Write-Ok "Vistas cacheadas" } else { Write-Warn "No se pudieron cachear las vistas" }

$lanIp = Get-LanIp
Write-Host ""
Write-Host "Despliegue preparado." -ForegroundColor Green
Write-Host "Abre en el servidor:  $AppUrl" -ForegroundColor White
Write-Host "Desde otras PCs:      $AppUrl" -ForegroundColor White
Write-Host ""
Write-Host "Si usas el servidor integrado, ejecuta: deploy\start-lan.ps1" -ForegroundColor Gray
Write-Host "Abre el puerto en el Firewall (PowerShell como administrador):" -ForegroundColor Gray
Write-Host "  New-NetFirewallRule -DisplayName 'Pazperu' -Direction Inbound -Protocol TCP -LocalPort 80,8000 -Action Allow" -ForegroundColor Gray
Write-Host ""
Write-Host "IP de red detectada: $lanIp" -ForegroundColor Gray
