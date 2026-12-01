# HANDOFF — ZKTimeNet Personal Framework 1.2.59

## Corrección de la leyenda Tarde / Temprano en Excel departamental

- Aplicación: `1.2.59`; esquema SQLite objetivo `9`; sin migraciones.
- **Causa raíz confirmada:** 1.2.58 identificaba la fila `Instrucciones: Tiempo tarde en rojo / Tiempo antes en verde` dentro del XLSX de origen y solo la conservaba con la regla activada. El `TimeCardReport(1).xlsx` recibido como fuente no incluye dicha fila; por eso el código no podía mostrarla aunque la opción estuviera activa.
- `DepartmentSplitter::buildDepartmentParts()` ahora retira cualquier fila fuente identificada como leyenda (para no duplicarla) y genera una nueva fila al final cuando `calculate_late_early === true`.
- La leyenda se crea inmediatamente antes de `Realizado por:` en las columnas A, D e I: `Instrucciones:`, `Tiempo tarde en rojo` (rojo `FFC62828`) y `Tiempo antes en verde` (verde `FF16834A`). Hereda tipografía/alineación del pie y altura de fila de 19 puntos.
- Con la preferencia apagada no se crea la leyenda y no se ejecuta el cálculo personalizado; se conservan los valores y estilos originales de la columna. El pie mantiene su separación previa. Con la preferencia encendida, el pie se desplaza una fila para dejar la leyenda justo encima.
- Se preservan las correcciones 1.2.57/1.2.58: eliminación selectiva de `Picture 1` en oneCellAnchor y twoCellAnchor, subtítulo de semana/fechas, logotipo y otras imágenes, nombre de pestaña basado en el archivo, seguimiento de canal responsable, destinatarios, envío SMTP y contadores del lote.
- Archivos principales: `src/Services/DepartmentSplitter.php`, `src/Core/Version.php`, `views/layout.php`, `login.php`, `install.php` y `tests/report-punctuality-presentation-smoke.js`.
- No se agregan dependencias, tablas, columnas, migraciones, endpoints o envíos SMTP. SQLite esquema 9.

### Validación ejecutada y límites

- Node.js 22: **56/56 pruebas JavaScript aprobadas**, incluida la prueba de inserción explícita de la leyenda y el resto de regresiones de puntualidad, XLSX, historial y correo. `node --check assets/app.js` y `node --check assets/theme.js` aprobados.
- PHP CLI 8.4.24: **84 archivos PHP y `bin/zknet` pasan `php -l`**.
- Pruebas PHP: **16 aprobadas, 6 omitidas, 0 fallidas**. Las omisiones requieren PDO_SQLite, ZipArchive/DOM o PHP 8.5.
- El entorno no dispone de `DOM`, `ZipArchive` ni `PDO_SQLite` y usa PHP CLI 8.4.24; la generación XLSX real debe aceptarse en IIS/PHP 8.5. Probar un reporte con Tarde/Temprano activo (leyenda inmediatamente antes de Realizado por y textos coloreados) y otro desactivado (leyenda ausente). Comprobar además nombre de pestaña, logotipo, subtítulo, datos, cálculos, pie y distribución de correo.
- No se afirma que la generación PHP/OOXML end-to-end se haya ejecutado en este contenedor.

---

