# Correcciones Sprint 5 y reunión TIS del 23/11

Todo es código de la aplicación. **No se tocó nada de despliegue** (`deploy.sh`, `.env`, seeders, configuración del servidor).

## Después de traer estos cambios hay que correr
```
php artisan migrate
```
Crea la tabla `examen_auxiliar` y las columnas `hora_dispositivo` (expulsion, situacion_excepcional) y `datos_confirmados_at` (estudiante). Es segura: si ya existen, no hace nada.

## Bugs del Sprint 5
| Bug | Corrección |
|---|---|
| Examen en una hora que ya pasó | `ExamenController::validar()`: si la fecha es hoy, la hora de inicio debe ser posterior a la actual. Al editar solo se exige si cambian fecha u hora. |
| Grupos duplicados en una materia | `GrupoController::validar()`: mismo nombre (sin importar mayúsculas ni espacios) en la misma materia → "Ya existe un grupo con este nombre en la materia seleccionada." |

## Pedidos de TIS (23/11)
| Pedido | Qué se hizo |
|---|---|
| App viva sin conexión (autenticación, examen, expulsiones) | `public/sw.js` + `public/js/offline.js` + `public/offline.html`. Expulsiones y situaciones excepcionales sin internet se guardan en el celular y se envían solas al volver la conexión. Si la sesión vence, no se pierden: se envían al iniciar sesión con la misma cuenta. La hora oficial sigue siendo la del servidor (la del celular se guarda aparte en `hora_dispositivo`). **Los ingresos siguen necesitando conexión** (hay que validar habilitación, doble ingreso y foto en el servidor). El service worker solo funciona con HTTPS. |
| Reporte: cuántos por QR y cuántos por sistema | Asistencia con filtro (Todos / QR / Sistema / Código / Cédula) y contadores; también en el listado general y en el PDF/Excel. |
| Mismo horario en distintas materias | No se bloquea: se avisa. Docente: mensaje al guardar y alerta en su lista de exámenes. Estudiante: aviso en su portal y correo. `ConflictoHorarioService`. |
| Solo reportes generales para el administrador | Administrador: `/reportes`, `/reportes/cantidades` y el reporte general de cada examen. Los 4 reportes detallados (asistencia, ausentes, horarios, intentos) son solo del docente. Para revertirlo: en `routes/web.php`, grupo marcado con "TIS 23/11", cambiar `role:docente` por `role:administrador,docente`. |
| Estudiantes llenan sus datos | Portal del estudiante › "Mis datos": carnet y complemento, se confirman una sola vez. |
| Docente asigna auxiliar de control | Exámenes › icono de personas › "Auxiliares de control". Solo cuentas con rol control y estado activo. El auxiliar lo ve en su inicio. |

## Otras correcciones
- RQ18: `/reportes/cantidades` con filtro de fechas y descarga PDF/Excel.
- RQ25 móvil: menú ☰ en pantallas angostas, botones de 44 px, tablas como tarjetas.
- Lector QR: usa primero `public/js/vendor/html5-qrcode.min.js` (ver `LEEME.txt`); si no está, usa internet.
- Pie del menú: "Versión Sprint 5".

## Pruebas
`tests/Feature/Tis23NovTest.php` (nuevo) y `Sprint5ReportesExamenTest.php` (ajustado al nuevo acceso por rol).
```
php artisan test
```
