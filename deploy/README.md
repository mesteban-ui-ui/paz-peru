# Despliegue de Pazperu en Windows

Esta guía deja la aplicación funcionando como un sistema **cliente-servidor**:
una sola PC (servidor) ejecuta Laravel + MySQL, y las demás PCs entran por red
al mismo sistema. Así **todos ven y editan los mismos datos**.

> No instales una copia independiente en cada PC con su propia base de datos:
> los datos quedarían separados y no se compartirían.

Archivos de esta carpeta:

| Archivo | Uso |
| --- | --- |
| `setup.ps1` | Prepara la app para producción (dependencias, `.env`, BD, cachés). |
| `start-lan.ps1` | Inicia la app en la red local con el servidor de PHP. |
| `crear-acceso-cliente.ps1` | Crea un acceso directo "tipo app" en el escritorio del cliente. |
| `apache-pazperu.conf` | VirtualHost listo para Apache/XAMPP. |
| `nginx-pazperu.conf` | Bloque de servidor listo para Nginx. |

## Requisitos del servidor

- PHP 8.2 o superior en el `PATH` con `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`, `gd`.
- Composer.
- Node.js y npm (solo para compilar el frontend).
- MySQL o MariaDB. XAMPP ya incluye PHP, Apache y MySQL.
- El proyecto ubicado en una ruta fija (en esta máquina: `C:\Users\usuario\Downloads\Pazperu-main`).

## Opción A: rápido para red local (servidor integrado de PHP)

En la PC servidor, abre PowerShell **como administrador** y ubícate en el proyecto:

```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\deploy\setup.ps1 -AppUrl "http://10.251.228.191:8000" -DbPassword "" -Force
.\deploy\start-lan.ps1 -Port 8000
```

La primera vez, `setup.ps1`:

1. Verifica PHP, extensiones, Composer y Node.
2. Crea `.env` de producción y genera `APP_KEY`.
3. Ejecuta `composer install --no-dev` y `npm run build`.
4. Elimina `public/hot` (crítico: si queda, Laravel apunta al Vite de desarrollo).
5. Crea la base de datos `pazperu` y aplica migraciones.
6. Crea `public/storage`, `public/excel_consulta` y cachés de Laravel.

`start-lan.ps1` abre el puerto en el Firewall (si tienes permisos) y muestra la URL.
Déjalo abierto mientras quieras que la app esté disponible.

En cada PC cliente:

```powershell
.\deploy\crear-acceso-cliente.ps1 -ServerUrl "http://10.251.228.191:8000" -Browser Edge
```

Eso crea un acceso directo en el escritorio que abre la app en su propia ventana
(modo `--app` de Edge/Chrome), sin barra de direcciones.

## Opción B: Apache/XAMPP (recomendado para uso permanente)

1. Ejecuta `setup.ps1` sin indicar puerto:
   ```powershell
   .\deploy\setup.ps1 -AppUrl "http://10.251.228.191" -DbPassword "" -Force
   ```
2. Abre `C:\xampp\apache\conf\extra\httpd-vhosts.conf` y reemplaza su contenido
   por el de `deploy\apache-pazperu.conf`. Ajusta la ruta si moviste el proyecto.
3. Inicia Apache y MySQL desde el Panel de Control de XAMPP.
4. Abre `http://10.251.228.191` desde cualquier PC de la red.

Para que Apache arranque con Windows, instala los servicios desde el panel de XAMPP
o usa `C:\xampp\apache\bin\httpd.exe -k install`.

## Opción C: Nginx + PHP-FPM

1. Instala Nginx para Windows y PHP-FPM.
2. Copia `deploy\nginx-pazperu.conf` a la carpeta `conf` de Nginx e inclúyelo
   desde `nginx.conf`:
   ```nginx
   include C:/Users/usuario/Downloads/Pazperu-main/deploy/nginx-pazperu.conf;
   ```
3. Ajusta `root` y el `fastcgi_pass` según tu PHP-FPM.
4. Reinicia Nginx y PHP-FPM.

## Base de datos: migraciones o respaldo

Por defecto `setup.ps1` ejecuta `php artisan migrate --force`.

Si quieres cargar el respaldo incluido en el proyecto
(`datospazperu.sql`), usa `-ImportSql`. **Esto puede reemplazar datos existentes:**

```powershell
.\deploy\setup.ps1 -AppUrl "http://10.251.228.191" -ImportSql -Force
```

También puedes hacerlo manualmente:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS pazperu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
C:\xampp\mysql\bin\mysql.exe -u root -D pazperu --default-character-set=utf8mb4 -e "source C:/Users/usuario/Downloads/Pazperu-main/datospazperu.sql"
```

## Actualizar la aplicación

Cuando cambie el código, en el servidor:

```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\deploy\setup.ps1 -AppUrl "http://10.251.228.191" -SkipComposer -Force
```

Si hay dependencias nuevas, no uses `-SkipComposer`. Si no cambió el frontend,
puedes agregar `-SkipFrontend`. Luego reinicia Apache o `start-lan.ps1`.

## Copias de seguridad

Respalda siempre estos tres elementos:

```powershell
C:\xampp\mysql\bin\mysqldump.exe -u root --databases pazperu > C:\backups\pazperu-$(Get-Date -Format yyyyMMdd).sql
```

- Base de datos (comando anterior).
- Carpeta `storage\` (archivos generados y adjuntos).
- Carpeta `public\excel_consulta\` (Excel temporales/generados).

Se recomienda programar una tarea en el Programador de tareas de Windows.

## Problemas comunes

- **La página se ve sin estilos o sin Vue:**
  existe `public/hot`. Bórralo (`Remove-Item public\hot`) y ejecuta `npm run build`.
- **Error 500 al entrar:**
  revisa `storage\logs\laravel.log`; normalmente son permisos sobre `storage\`,
  `bootstrap\cache\` o `public\excel_consulta\`.
- **No conecta a MySQL:**
  verifica que MySQL esté iniciado y que `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
  `DB_USERNAME` y `DB_PASSWORD` de `.env` sean correctos.
- **Otras PCs no entran:**
  usa la IP del servidor (`ipconfig`), no `localhost`; abre el puerto 80/8000 en
  el Firewall de Windows y confirma que ambas PCs estén en la misma red.
- **No se genera el PDF de salidas:**
  `InventarioSalidas.vue` carga `html2pdf` desde un CDN; el navegador necesita
  internet. Si no hay internet, aloja esa librería en `public/` y cambia la URL.
- **Cambiaste `.env` y no se refleja:**
  ejecuta `php artisan config:clear` y luego `php artisan config:cache`.
- **Hora incorrecta:**
  la zona horaria está fija en `config/app.php` (`UTC`). Si necesitas hora de Perú,
  cámbiala a `America/Lima` y ejecuta `php artisan config:cache`.

## Seguridad mínima

- Cambia la contraseña de `root` de MySQL y usa un usuario dedicado para la app.
- No publiques el servidor en internet sin HTTPS (por ejemplo, con un proxy inverso).
- No copies ni compartas el archivo `.env`: contiene `APP_KEY` y credenciales.
- Si regeneras `APP_KEY`, las sesiones activas se invalidan.
