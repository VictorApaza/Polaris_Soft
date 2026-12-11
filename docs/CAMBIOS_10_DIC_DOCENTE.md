# Cambios del 10/12 (rol docente) · SCIEM

Solo se **agregó**; ninguna tabla ni función existente fue eliminada. Hay una migración nueva:
`2026_12_10_000001_mejoras_docente_aulas_intentos_cambios.php` → ejecutar `php artisan migrate`.

| # | Cambio | Dónde |
|---|--------|-------|
| 1 | Docentes: columnas Facultad y Carrera en la que da clases; filtros por facultad, carrera y buscador por nombre/grado/CI | Admin › Usuarios › Docentes |
| 2 | Al importar estudiantes se muestra al instante la lista importada (nuevos / ya existían / ya cursaban) | Docente › Mis estudiantes (y Admin › Estudiantes) |
| 3 | Dividir un examen en grupos de distintas aulas (por capacidad o en partes iguales), mover a un estudiante, deshacer | Docente › Exámenes › icono «Dividir en aulas» |
| 4 | Buscador de ambiente (nombre, ubicación, capacidad) al crear/editar el examen | Docente › Exámenes |
| 5 | Orden por apellido (A→Z / Z→A) y filtro por letra del apellido | Mis estudiantes y Habilitar estudiantes |
| 6 | Buscador de estudiantes (nombre, apellido, código, cédula) y filtro por estado en Habilitar estudiantes | Docente › Habilitar estudiantes |
| 7 | Reporte «Intentos de ingreso»: QR / sistema, rechazos, suplantación, aunque no esté habilitado ni tenga foto; se puede agregar foto después | Reporte del examen |
| 8 | «La foto no coincide» (control) aparece en el reporte de intentos | Reporte del examen |
| 9 | Habilitar con el examen ya empezado exige un motivo; queda registrado (quién, cuándo, por qué) | Habilitar estudiantes + Reporte |
| 10 | Buscador de estudiantes en «Mis estudiantes» | Docente › Mis estudiantes |
| 11 | Cambiar el aula del examen (también durante el examen) con motivo; avisa por correo y en el portal del estudiante | Docente › Exámenes › icono de edificio |
| 12 | Exportar reportes a PDF y Excel (administrador y docente; el estudiante no entra a reportes) | Reportes y Reporte del examen |
| 13 | Edición en concurrencia: las listas se actualizan solas (cada 3 s) cuando otra persona cambia algo | Habilitados, Mis estudiantes, Reporte, Aulas |

Además: el control de ingreso verifica el **aula que le tocó a cada estudiante** y los intentos a un aula equivocada quedan registrados.
