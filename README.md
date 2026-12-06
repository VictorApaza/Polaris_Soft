# SCIEM · Polaris Soft

Sistema de Control de Ingreso a Exámenes Masivos (Convocatoria CPTIS-452026-2026, Taller de Ingeniería de Software).
Laravel 10 · PHP 8.1+ · MySQL.

## Qué hace
- Registra estudiantes, docentes, materias, grupos y ambientes; el docente programa sus exámenes.
- Habilita o inhabilita estudiantes por examen y les envía su código QR por correo (`<código>@est.umss.edu`).
- El personal de control verifica el ingreso por código universitario, CI o QR desde el celular (con modo sin conexión).
- Registra ingresos, intentos rechazados, expulsiones y situaciones excepcionales; genera reportes en PDF y Excel.
- Avisa (en pantalla y por correo) cuando un estudiante tiene dos exámenes a la misma hora.
- Historial de operaciones y respaldos automáticos.

## Requisitos
PHP 8.1+ (extensiones `pdo_mysql`, `mbstring`, `openssl`, `xml`, `zip`, `fileinfo`, `gd`, `curl`), MySQL, Composer, Git y Apache (o Nginx).
El lector de QR con la cámara y el modo sin conexión requieren **HTTPS** (o `localhost`).

## Instalación local
```bash
git clone https://github.com/<usuario>/Polaris_Soft.git && cd Polaris_Soft
composer install
cp .env.example .env        # completa DB_* (y MAIL_* si quieres enviar correos reales)
php artisan key:generate
php artisan migrate --seed  # --seed crea datos de EJEMPLO (solo para desarrollo)
php artisan serve
```
Cuentas de ejemplo (solo desarrollo): `admin@test.com` / `12345678`. **No existen en producción.**

Descarga la librería del lector QR (no tiene internet el servidor): ver `public/js/vendor/LEEME.txt`.

## Despliegue en el servidor (producción)
```bash
cp .env.example .env     # APP_ENV=production, APP_DEBUG=false, APP_URL=https://..., DB_*, MAIL_*, ADMIN_EMAIL
./deploy.sh produccion   # migra, crea catálogo + administrador inicial, cachea configuración
```
Agrega al `crontab` del servidor (respaldo diario, cierre de exámenes vencidos, inhabilitación sin foto):
```
* * * * * cd /ruta/Polaris_Soft && php artisan schedule:run >> /dev/null 2>&1
```

## Comandos útiles
| Comando | Para qué |
|---|---|
| `php artisan test` | Ejecuta las pruebas automáticas |
| `php artisan sciem:respaldar --tipo=manual` | Respaldo de base de datos y fotos |
| `php artisan sciem:restaurar` | Restaura un respaldo |
| `php artisan sciem:actualizar-estados-examen` | Marca como finalizados los exámenes ya terminados |
| `php artisan sciem:prueba-carga` | Prueba de carga del control de ingreso |

## Parámetros (`.env`, opcionales)
`SCIEM_INGRESO_ABRE_MINUTOS` (60), `SCIEM_EXAMEN_MAX_DIAS` (365), `SCIEM_PORTAL_ABRE_HORAS` (72), `SCIEM_FOTO_LIMITE_HORAS` (48), `SCIEM_RESPALDO_HORA` (02:00).

## Equipo
Polaris Soft S.R.L. · TIS 2026.
