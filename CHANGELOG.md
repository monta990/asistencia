## 1.2.66 — Integración visual de permisos PDF

- Se organiza Administración del sistema en dos columnas para permisos PDF, con controles a la izquierda y resumen de la política guardada a la derecha.
- Se corrige contraste en tema oscuro, legibilidad de etiquetas y descripciones, campos de contraseña y adaptación a tableta/móvil. Se conserva el orden general de secciones.
- No se altera la lógica de permisos ni el esquema SQLite 10 respecto a 1.2.65.

## 1.2.65 — Administración de permisos PDF

- Se agrega configuración administrativa para impresión, alta resolución, copia, edición, anotaciones, formularios, accesibilidad y ensamblado de páginas.
- Copiar texto e imágenes y extracción accesible quedan habilitados por defecto. Se agrega contraseña opcional de apertura, guardada cifrada con `app.key`.
- La política se aplica a reportes PDF nuevos y regeneraciones. Se incorpora migración 010 y esquema SQLite 10.

## 1.2.64 — Paginación y nombres PDF

- Cada documento muestra «Página N de X». Se corrigen métricas tipográficas, alineación y codificación de nombres con acentos y ñ.

## 1.2.63 — Metadatos y seguridad PDF

- Autor PDF = usuario que generó el reporte; metadatos de creador/productor ZKTimeNet y permisos de documento.

---

## 1.2.59 — Generación explícita de la leyenda Tarde / Temprano en cada Excel

- **Causa raíz:** la versión 1.2.58 solo conservaba una fila de leyenda si ya venía en el XLSX fuente. El `TimeCardReport(1).xlsx` usado como entrada no contiene esa fila; por tanto, aunque `calculate_late_early` estuviera activado, no había nada que conservar y los Excel departamentales salían sin la explicación de colores.
- `DepartmentSplitter::buildDepartmentParts()` ahora retira de su posición original cualquier fila de instrucciones de puntualidad que venga en el XLSX fuente y la genera de forma explícita al final del libro, solo cuando `settings.reports.calculate_late_early === true`.
- La leyenda se coloca inmediatamente antes de `Realizado por:` con tres celdas: `Instrucciones:`, `Tiempo tarde en rojo` (fuente roja) y `Tiempo antes en verde` (fuente verde). Usa la tipografía y alineación del pie; la fila mide 19 puntos.
- Cuando el cálculo está desactivado, no se crea la fila de leyenda y `Realizado por:` conserva el espacio de separación habitual. Cuando está activado, el pie se desplaza una fila para insertar la leyenda sin superponer ni borrar contenido.
- La regla controla únicamente la leyenda y el cálculo personalizado existente: no limpia ni altera valores/estilos originales de la columna Tarde / Temprano cuando está desactivada. Se mantiene la eliminación acotada de la imagen `Picture 1`, el texto de semana/fechas, el logotipo, el nombre de pestaña y los flujos de correo/auditoría de 1.2.57/1.2.58.
- Aplicación `1.2.59`; SQLite permanece en esquema 9, sin migraciones ni dependencias nuevas. Recursos estáticos versionados `v=1.2.59`.
- Prueba de regresión `tests/report-punctuality-presentation-smoke.js`: exige que el generador cree la fila explícitamente, valide sus tres textos y colores, la coloque antes de `Realizado por` y elimine la fila fuente para evitar duplicados.

### Validación 1.2.59 y límites

- Node.js 22: **56/56 pruebas JavaScript aprobadas**; también pasan `node --check assets/app.js` y `node --check assets/theme.js`.
- PHP CLI 8.4.24: **84 archivos PHP y `bin/zknet` pasan `php -l`**.
- Pruebas PHP: **16 aprobadas, 6 omitidas y 0 fallidas**. Las omisiones requieren PDO_SQLite, ZipArchive/DOM o PHP 8.5.
- El entorno no dispone de `DOM`, `ZipArchive` ni `PDO_SQLite`; la generación XLSX real con PHP debe aceptarse en staging IIS/PHP 8.5, probando la opción activada y desactivada. No se afirma una prueba integrada que no se haya podido ejecutar.

---

## 1.2.58 — Presentación condicional de puntualidad, pestaña por archivo y trazabilidad del responsable

- En `DepartmentSplitter::buildDepartmentParts()`, la fila identificada específicamente por `Instrucciones` y por la leyenda `Tiempo tarde en rojo` / `Tiempo antes en verde` se conserva solo cuando `settings.reports.calculate_late_early` llega normalizada como `true`. Al desactivar la regla se retira esa fila explicativa del Excel departamental; no se borran ni recalculan valores o estilos de la columna Tarde / Temprano.
- El libro OOXML generado ahora cambia el atributo `name` de la pestaña que corresponde a la hoja procesada, resolviendo su `r:id` mediante `xl/_rels/workbook.xml.rels`. Reutiliza la base del nombre del archivo, sanea caracteres prohibidos y respeta el límite de 31 caracteres y nombres duplicados. No altera el nombre ni el contenido del archivo.
- El envío masivo y el envío general desde Historial siguen llamando una sola vez a `MailerService::sendDepartment()`. Desde el mismo resultado SMTP, `ReportRepository::updateDelivery()` registra un segundo evento de auditoría para `delivery_channel='responsible'`, limitado a la dirección vigente del responsable. No se envía un segundo mensaje.
- El evento `department` conserva todos los destinatarios y sigue siendo la única fuente para contadores y comprobante del lote. `bulkMailEvents()` filtra explícitamente ese canal para no duplicar recuentos por la nueva evidencia del responsable. El evento responsable no modifica contadores generales ni `report_department_files.delivery_status`.
- `DeliveryStatusResolver` reconoce también eventos históricos del canal `department`: cuando la dirección exacta del responsable actual aparece en `sent` o `failed`, deriva su estado individual de ese resultado SMTP, siempre que sea más reciente que un evento exclusivo anterior. No atribuye una entrega a una dirección anterior si cambió el responsable.
- No se cambia SQLite: esquema 9, sin migraciones. No se cambian destinatarios ni el mecanismo SMTP, el adjunto, plantillas, Reply-To o los botones de reenvío. Se actualizan referencias de versión a `1.2.58`.
- Pruebas nuevas: `tests/report-punctuality-presentation-smoke.js` y `tests/bulk-responsible-channel-smoke.js`; se amplían `tests/delivery-status-resolver-smoke.php` y `tests/smoke.php` con casos de compatibilidad histórica, cambio de correo, evidencia individual del responsable y exclusión de dobles conteos en el comprobante masivo.

### Validación 1.2.58 y límites

- Node.js 22: **56/56 pruebas JavaScript aprobadas**, incluidas la presentación condicional, el nombre de pestaña, el canal derivado del responsable, el historial heredado y las regresiones de envío masivo. `node --check` aprobado para `assets/app.js` y `assets/theme.js`.
- PHP CLI disponible: 8.4.24. **84 archivos PHP más `bin/zknet`** pasan `php -l`.
- Pruebas PHP: **15 aprobadas, 7 omitidas y 0 fallidas**. Las omitidas requieren PDO_SQLite, ZipArchive, DOM o PHP 8.5. `delivery-status-resolver-smoke.php` pasó con 31 comprobaciones.
- El entorno no dispone de `ZipArchive`, `DOM` ni `PDO_SQLite`, y usa PHP CLI 8.4.24, inferior al runtime objetivo PHP 8.5. Por ello la reescritura OOXML real, la transacción PDO de auditoría y el envío SMTP real deben aceptarse en staging IIS/PHP 8.5. No se afirma que se haya ejecutado el envío real ni la generación XLSX end-to-end en este contenedor.

---

## 1.2.57 — Quitar la imagen de encabezado con ambos tipos de anclaje OOXML

- Incidencia comprobada sobre el archivo `Semana45_MAZATLAN.xlsx` entregado por el usuario: `xl/drawings/drawing0.xml` conserva `Picture 1` como `xdr:twoCellAnchor`, desde columna 0/fila 2 hasta columna 14/fila 3 (A3:O4). La imagen PNG es de 786 × 4 px.
- La rutina de 1.2.56 solo buscaba `xdr:oneCellAnchor` con `xdr:ext`; por eso no coincidía con el formato `twoCellAnchor` que realmente contenía el Excel generado y dejaba la franja sin cambios.
- `DepartmentSplitter::removeReportDividerImageFromDrawing()` ahora contempla dos variantes exactas: `oneCellAnchor` con extensión `7486650 × 38100` EMU y `twoCellAnchor` con límites A3:O4. En ambas exige `Picture 1`, inicio A3 y un solo elemento `xdr:pic` dentro del ancla. No elimina indiscriminadamente las demás imágenes.
- El subtítulo Semana/fechas se sigue generando como contenido de celdas A3:N3 y queda fuera de la rutina de limpieza. El logotipo agregado por ZKTimeNet y otras imágenes/formas permanecen intactos. No se alteran datos, fórmulas, cálculo de puntualidad, estilos, bordes, filas, columnas ni totales.
- No cambia regeneración, almacenamiento, entrega de correos, historial ni SQLite. Aplicación `1.2.57`; esquema 9, sin migración. Recursos de panel/login/instalador versionados `v=1.2.57`.
- Pruebas actualizadas `tests/report-divider-image-smoke.js` y `.php`: incluyen las dos variantes de anclaje, el texto de semana/fechas, el logotipo y otra imagen para evitar eliminaciones colaterales.

### Validación 1.2.57 y límites

- La prueba JavaScript de regresión comprueba ambas variantes y el punto exacto en que el escritor filtra todas las piezas `drawingN.xml`. Ejecutar la suite completa `tests/*.js`.
- Revisar sintaxis con `php -l` en todo el código y `bin/zknet`.
- La prueba PHP de DOM y el flujo XLSX completo con ZipArchive deben ejecutarse en IIS/PHP 8.5: el contenedor de construcción carece de esas extensiones. No se declara validación de generación PHP end-to-end hasta ejecutar staging.

---

## 1.2.56 — Retirar la imagen horizontal del encabezado Excel

- Se inspeccionó el archivo `TimeCardReport(1).xlsx` original y se confirmó la causa: `xl/drawings/drawing0.xml` contiene `Picture 1`, una imagen PNG de 786 × 4 px anclada en la columna A, fila 3 (`col=0`, `row=2`, `cx=7486650`, `cy=38100`). Esa imagen es la franja negra visible en la parte superior del Excel departamental.
- `DepartmentSplitter::writeDepartmentWorkbook()` ahora procesa exclusivamente las piezas `xl/drawings/drawingN.xml` y elimina el anclaje que coincide exactamente con esa imagen del encabezado. No elimina todos los dibujos ni todas las imágenes.
- El subtítulo `Semana NN · dd/mm/aaaa al dd/mm/aaaa` se genera en la hoja como celdas A3:N3 y permanece intacto. También se conservan el logotipo que añade ZKTimeNet, cualquier otra imagen/cuadro de texto, datos, fórmulas, cálculos, alturas, anchos, estilos, bordes y totales.
- Se retira el cambio incorrecto de 1.2.55 que intentaba eliminar paneles inmovilizados: el libro `TimeCardReport(1).xlsx` no tiene paneles congelados; la franja era una imagen del dibujo. La versión 1.2.56 no cambia `sheetView` ni `pane`.
- Pruebas nuevas: `tests/report-divider-image-smoke.js` y `tests/report-divider-image-smoke.php`. Verifican que desaparezca solo `Picture 1`, que se conserve el texto de semana/fechas y que no se toquen el logotipo ni otras imágenes.
- Aplicación `1.2.56`; SQLite sigue en esquema 9. Sin migraciones ni cambios de almacenamiento. Recursos de layout/login/instalador versionados a `v=1.2.56`.

### Validación 1.2.56

- Node.js 22: se ejecutará la suite completa `tests/*.js`, incluida la regresión estructural de la imagen DrawingML.
- PHP CLI: revisar sintaxis de todos los archivos PHP y `bin/zknet`. La prueba PHP específica requiere DOM.
- El entorno no dispone de DOM ni ZipArchive, por lo que no puede ejecutarse el flujo OOXML/PHP completo ni abrir y volver a guardar el XLSX con el runtime de IIS. La inspección del XLSX fuente sí confirmó las dimensiones, el nombre y el anclaje exactos de la imagen que debe retirarse. La verificación final de aceptación debe hacerse en staging IIS/PHP 8.5 con `TimeCardReport(1).xlsx`.

---

## 1.2.55 — Intento previo, sustituido por la corrección 1.2.56

- La versión 1.2.55 intentó eliminar la franja quitando la inmovilización horizontal (`sheetView/pane`). Esa no era la causa real y el cambio no eliminaba la imagen que se veía en Excel.
- La versión 1.2.56 elimina el código de ese intento y corrige la causa verdadera en DrawingML, sin alterar las preferencias de paneles congelados del archivo de origen.

---

## 1.2.54 — Compactación controlada de SQLite

- Se agrega en **Sistema → Administración del sistema** el panel **Optimizar y compactar SQLite**, con tamaño actual (archivo + WAL), páginas libres, espacio recuperable estimado y espacio libre del volumen.
- La operación solo está disponible para Administradores y exige CSRF. Antes de compactar comprueba que el esquema esté actualizado y sin drift; espera el bloqueo exclusivo de mantenimiento web y toma el mismo `schema.lock` que utiliza `MigrationManager`, por lo que no se ejecuta simultáneamente con una migración CLI.
- Antes de modificar la base genera un respaldo ZIP completo con `ConfigurationBackup::createArchive(..., 'pre-optimization')`. El archivo permanece en `storage_backups` después de terminar; no se elimina automáticamente.
- Se exige espacio temporal conservador (al menos 32 MiB y aproximadamente dos veces el tamaño del archivo SQLite principal más 16 MiB). Se comprueba integridad antes y después, se hace checkpoint WAL `TRUNCATE`, se ejecuta `VACUUM` y `PRAGMA optimize`, y se comparan los conteos de registros de todas las tablas y la versión de esquema.
- Si hay solicitudes activas que no liberan el mantenimiento, una migración en curso, SQLite ocupado, integridad previa incorrecta, espacio insuficiente o falla al crear/verificar el respaldo, la compactación se cancela sin ejecutar `VACUUM`. Si ocurre un error después del respaldo, el ZIP se conserva para recuperación.
- No elimina ejecuciones, empleados, usuarios, departamentos, eventos de correo ni otros registros lógicos. Solo reconstruye físicamente SQLite y recupera páginas libres. No hay migración: el esquema sigue en 9.
- Se agregan `src/Services/DatabaseOptimizer.php`, `tests/database-optimizer-smoke.php` y `tests/database-optimizer-ui-smoke.js`. Los recursos estáticos pasan a `v=1.2.54`.

### Validación 1.2.54

- Node.js 22: **53/53 pruebas JavaScript aprobadas**.
- PHP CLI disponible: 8.4.24; sintaxis validada en todos los PHP del paquete y `bin/zknet`.
- Las pruebas PHP independientes disponibles aprobaron; las que requieren PDO_SQLite/ZIP/DOM o PHP 8.5 se omiten explícitamente. La prueba `database-optimizer-smoke.php` está preparada para crear una base SQLite temporal, comprobar páginas libres, ejecutar VACUUM y verificar filas/esquema/integridad, pero este entorno no tiene PDO_SQLite.
- Se realizó una prueba auxiliar con SQLite de Python: WAL, borrado de filas, checkpoint, VACUUM, checkpoint final, `integrity_check=ok`, conservación de 750 filas y liberación de páginas.
- La aceptación integral de PDO_SQLite/ZipArchive bajo IIS/PHP 8.5 sigue pendiente en staging. No se declara prueba de compactación PHP end-to-end en el servidor destino.

---

## 1.2.53 — Corrección del cálculo Tarde / Temprano y consolidación del sistema

- Se corrige la pérdida de `calculate_late_early` al construir la presentación de cada departamento. `DepartmentSplitter::split()` ya transmite el booleano normalizado a `buildDepartmentParts()`; anteriormente el arreglo intermedio omitía la propiedad y el generador aplicaba siempre el fallback `false`, aunque la configuración estuviera activada.
- Se agrega `tests/report-punctuality-forwarding-smoke.js` y se amplían las pruebas de configuración y procesamiento para verificar el paso de la opción desde los dos flujos (reporte nuevo y regeneración), a través de `split()`, hasta el constructor de cada XLSX departamental.
- Con la opción activada, el cálculo procesa la primera entrada de cada empleado/fecha y escribe el resultado en la columna L con sus estilos de tardanza/anticipación. Con la opción desactivada, conserva sin cambios el valor y estilo originales de la columna.
- Se mantiene la navegación consolidada de 1.2.52: **Sistema → Administración del sistema** integra preferencias de zona horaria, mantenimiento, diagnóstico y respaldos. El icono de Configuración de reportes es independiente (`report`). La zona horaria se presenta en tarjetas de datos legibles.
- No hay cambio de esquema ni migración: SQLite permanece en 9. Se actualizan los recursos estáticos a `v=1.2.53`.

### Validación 1.2.53

- Node.js 22: **52/52 pruebas JavaScript aprobadas**, incluida `report-punctuality-forwarding-smoke.js` y las pruebas de navegación/consolidación.
- PHP CLI disponible: 8.4.24. **80 archivos PHP** y `bin/zknet` pasan `php -l`.
- Pruebas PHP: **15 aprobadas y 5 omitidas** explícitamente por falta de PDO_SQLite, ZipArchive/DOM o por requerir PHP 8.5. La prueba pura `attendance-punctuality-smoke.php` pasó.
- El entorno de construcción no reproduce IIS/PHP 8.5 y no dispone de `ZipArchive`, `DOM` ni `PDO_SQLite`; la escritura XLSX integrada debe confirmarse en staging con el XLSX real, tanto con la opción activada como desactivada y mediante regeneración.

---

## 1.2.52 — Consolidación de administración del sistema y navegación

- Se integra **Configuración general → Zona horaria** dentro de la página **Sistema → Administración del sistema**, junto con el estado de base de datos, actualizaciones de esquema, diagnóstico, ubicación de archivos, respaldos y recuperación.
- Se retira la entrada independiente **Configuración general** del menú lateral y se renombra la antigua entrada **Actualizaciones** a **Administración del sistema**, un nombre que admite nuevas funciones administrativas sin depender de una sola tarea.
- La ruta histórica `index.php?page=system_settings` se conserva como alias: GET redirige a `page=updates` y los POST antiguos se procesan en la ruta consolidada. Guardar la zona horaria vuelve a Administración del sistema.
- La página consolidada exige rol Administrador también en el servidor; no depende únicamente de ocultar el enlace de navegación.
- La información de zona horaria se presenta como tarjetas semánticas de estado, con colores del tema actual, valores legibles y ajuste responsive. Se evita el aspecto de campos editables blancos del diseño anterior.
- **Configuración de reportes** recibe un icono propio de gráfico/reporte, distinto del icono de controles de Administración del sistema.
- Se actualiza la ayuda contextual y el enlace del dashboard. Se conservan los enlaces internos al esquema y las acciones de aplicar actualizaciones.
- No hay cambio de esquema, migraciones ni almacenamiento. SQLite continúa en esquema 9. Recursos estáticos usan `v=1.2.52`.
- Nueva prueba `tests/system-administration-navigation-smoke.js`; se actualizan las suites de zona horaria y layout para verificar la fusión, el alias histórico, el control de permisos y la presentación de estado.

### Validación 1.2.52
- Node.js 22: pendiente de registrar tras ejecutar la suite completa.
- PHP CLI disponible: 8.4.24; la aplicación requiere PHP 8.5. Se ejecutará validación sintáctica y pruebas PHP independientes, omitiendo explícitamente las dependientes de extensiones no instaladas.
- Aceptación visual pendiente en IIS: tema claro/oscuro, escritorio y móvil; confirmar que el enlace único sea **Administración del sistema**, que la zona horaria aparezca dentro de esa pantalla y que los marcadores antiguos de `system_settings` redirijan correctamente.

---

## 1.2.51 — Zona horaria global configurable desde la lista de PHP

- Se elimina la zona fija `America/Mexico_City` de `config/app.php`, `bootstrap.php` e `install.php`. Al no existir una preferencia de aplicación, ZKTimeNet respeta la zona horaria efectiva de PHP, configurada para IIS/FastCGI mediante `date.timezone` en `php.ini`.
- Se agrega **Configuración → Configuración general → Zona horaria**. Solo Administradores pueden consultarla y modificarla.
- La opción **Usar la zona horaria de PHP (php.ini)** permite regresar al comportamiento nativo de PHP. También se puede elegir una zona específica; esa preferencia se almacena en `settings.system.timezone` y se aplica al inicio de cada solicitud.
- Las opciones se generan en tiempo de ejecución mediante `DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)`. No se mantiene una lista estática. Se muestran la zona activa en PHP, la zona aplicada, la versión de la base de zonas y el número de identificadores disponibles.
- `TimezoneSettings` centraliza enumeración, normalización, validación y aplicación. Los valores históricos ausentes o inválidos usan PHP por defecto. No se agregan migraciones; SQLite permanece en esquema 9.
- La zona seleccionada afecta marcas de tiempo de logs, historial, procesamiento, correos y respaldos. No modifica las horas contenidas en los XLSX originales ni cambia `php.ini`.
- El asistente de instalación también respeta PHP y no establece una zona fija. `INSTALL.md` y `HANDOFF.md` documentan la precedencia PHP → preferencia opcional de la aplicación.
- Se agregan `tests/timezone-settings-smoke.php`, `tests/timezone-settings-ui-smoke.js` y `tests/timezone-settings-bootstrap-smoke.js`. Recursos de panel, acceso e instalador usan `v=1.2.51`.

### Validación 1.2.51
- Node.js 22: **50/50 pruebas JavaScript aprobadas**, incluidas las tres suites nuevas de zona horaria.
- PHP CLI 8.4.24: **15 pruebas PHP aprobadas y 5 omitidas** porque el entorno no dispone de PDO_SQLite/ZIP/DOM o porque una suite exige PHP 8.5. La prueba `timezone-settings-smoke.php` pasó y enumeró los identificadores de zona entregados por PHP.
- `php -l`: **81 archivos PHP** y `bin/zknet` sin errores de sintaxis.
- Pendiente de aceptación en IIS/PHP 8.5: probar modo PHP, seleccionar una zona manual, revisar marcas de tiempo de logs y volver al modo PHP. El entorno local no sustituye esa prueba integrada.

---

## 1.2.50 — Retirar el indicador de puntualidad de la pantalla de carga

- Se elimina de **Operación → Cargar reporte** la etiqueta `Tarde / Temprano: Activado/Desactivado`, porque el usuario no necesita ver este estado al iniciar una carga.
- El ajuste permanece disponible en **Configuración → Configuración de reportes**. La persistencia y la condición estricta de cálculo de 1.2.49 no cambian: solo el booleano guardado `true` activa el cálculo personalizado.
- Se conserva el botón **Ver historial** y su distribución responsive en el encabezado.
- Se actualizan los recursos estáticos a `v=1.2.50`. No se modifica el XLSX, el comportamiento de puntualidad, el favicon, los permisos ni el esquema SQLite 9; no hay migración.
- `tests/upload-ui-smoke.js` verifica que el indicador no vuelva a aparecer y que el acceso al Historial permanezca.

### Validación 1.2.50
- Node.js 22: **48/48 pruebas JavaScript smoke aprobadas**, incluida la regresión que prohíbe mostrar el indicador en la pantalla de carga.
- PHP CLI 8.4.24: **78 archivos PHP** y `bin/zknet` pasan `php -l`.
- Pruebas PHP: **14 aprobadas; 5 omitidas** explícitamente por falta de PDO_SQLite, ZipArchive/DOM o por requerir PHP 8.5. No hubo fallos en las pruebas ejecutables.
- La entrega es un cambio de presentación; no modifica el procesamiento XLSX. El runtime integrado sigue pendiente de aceptación en IIS/PHP 8.5.

---

## 1.2.49 — Comportamiento estricto de la opción Tarde / Temprano

- Se endurece la lectura de `settings.reports.calculate_late_early`: únicamente el booleano JSON `true` activa el cálculo. Un valor ausente, `false` o una cadena heredada/corrupta como `"false"` no lo activa.
- `DepartmentSplitter` deja de asumir que el cálculo debe estar activo cuando una llamada omite el parámetro; ahora falla de forma segura y solo calcula cuando recibe `calculate_late_early => true` explícito.
- Tanto el procesamiento nuevo como la regeneración desde Historial transmiten el mismo booleano persistido por Administrador.
- Con la opción desactivada no se ejecuta `AttendancePunctualityCalculator` y no se reescribe la columna L: se conservan exactamente los valores y estilos que venían en el XLSX original de ZKTimeNet. Esto es distinto de borrar los valores de origen.
- La pantalla de configuración aclara que desactivar la función conserva los datos originales, no los deja necesariamente en blanco. La pantalla de carga muestra el estado efectivo que se aplicará a la nueva ejecución.
- Se añade `tests/report-punctuality-toggle-smoke.js` para comprobar el guardado, la lectura estricta, el envío del estado en ambos flujos y el comportamiento seguro del servicio.
- Se mantiene el favicon configurable de 1.2.48. No hay cambios de esquema ni migraciones; SQLite permanece en 9. Recursos actualizados a `v=1.2.49`.

### Validación 1.2.49
- Node.js 22: **48/48 pruebas JavaScript smoke aprobadas**, incluida la regresión de estado estricto y el indicador de estado en la pantalla de carga.
- PHP CLI 8.4.24: **77 archivos PHP** y `bin/zknet` pasan `php -l`.
- Pruebas PHP: **14 aprobadas; 5 omitidas** por falta de PDO_SQLite, ZipArchive/DOM o por requerir PHP 8.5. No hubo fallos en las pruebas ejecutables.
- La integración XLSX/PDO/ZIP completa debe verificarse en IIS/PHP 8.5; este entorno no tiene `pdo_sqlite`, `zip` ni `dom`.

---

## 1.2.48 — Favicon configurable desde Identidad visual

- Se incorpora **Favicon / icono de la pestaña** en **Configuración → Identidad visual**. Los Administradores pueden cargar, reemplazar o quitar el icono sin modificar el logotipo de empresa ni los demás textos de marca.
- Formatos admitidos: PNG e ICO raster. Se rechazan SVG y otros formatos activos. El límite es 512 KB; PNG debe ser cuadrado, de 16 × 16 a 512 × 512 px. ICO valida cabecera, tabla de directorio, offsets, dimensiones y payload de imagen.
- `BrandFavicon` guarda los archivos con nombre aleatorio fuera del DocumentRoot, en el directorio privado existente, con permisos restrictivos. El metadata `favicon_image` se guarda dentro de `settings.branding`; no se agrega tabla ni migración.
- La operación `save_branding` mantiene CSRF y autorización de Administrador. Logo y favicon se guardan como una operación transaccional: si falla la carga o el guardado en SQLite, se eliminan los archivos recién creados; los archivos anteriores se retiran solo después del commit.
- El favicon se sirve mediante `index.php?action=brand_favicon`, antes de exigir inicio de sesión, con MIME fijo derivado del contenido, `nosniff`, longitud y caché limitada. Se publica tanto en el panel como en el acceso.
- Cuando no hay favicon, el documento declara `rel=icon` con `data:,` para evitar la solicitud implícita a `/favicon.ico` y el 404 esperado. No se crea ni depende de un archivo público en la raíz de IIS.
- Identidad visual incorpora vista previa inmediata, estado configurado y opción para quitar el favicon. Los respaldos existentes ya incluyen el directorio privado y SQLite, por lo que conservan el archivo y su metadata.
- Se agregan `BrandFavicon`, `brand-favicon-smoke.php` y `brand-favicon-ui-smoke.js`; se amplía `branding-smoke.js`. Recursos de login, panel e instalador usan `v=1.2.48`.
- No cambia el esquema SQLite 9, autenticación, permisos existentes, rutas de datos ni dependencias externas.

### Validación 1.2.48
- Validación prevista: PNG/ICO, MIME, dimensiones, directorio privado, traversal, corrupción de ICO, borrado y controles de UI.
- La prueba real de almacenamiento HTTP requiere una carga de navegador a IIS/PHP 8.5; el test puro de resolución trabaja con archivos de fixture en directorio privado temporal.

---

## 1.2.47 — Corrección de prevalidación XLSX sobre temporales PHP/IIS

- **Causa raíz confirmada:** el controlador comprueba que el nombre original recibido en `$_FILES['report']['name']` termine en `.xlsx`, pero después entrega `$_FILES['report']['tmp_name']` a `DepartmentSplitter::validateEmployeeDepartments()`. PHP/IIS guarda normalmente la carga en una ruta temporal como `C:\Windows\Temp\phpA81F.tmp`. El servicio volvía a exigir que la ruta temporal terminara en `.xlsx` y rechazaba el archivo antes de abrirlo.
- Se elimina la comprobación de extensión basada en la ruta local dentro de `validateEmployeeDepartments()` y `split()`. Las extensiones de ruta no identifican el tipo real de una carga temporal.
- La validación de la extensión `.xlsx` permanece en el controlador, sobre el nombre original del archivo recibido. El servicio confirma el contenido abriendo el ZIP y validando límites del archivo, `workbook.xml`, sus relaciones y la hoja OOXML real.
- Se corrigen tanto el preflight AJAX como la segunda validación server-side del POST `process_report`; ambos reciben el temporal PHP. Después de validar, el controlador conserva el flujo existente de mover y copiar el archivo a nombres privados `.xlsx`.
- Se agrega `tests/department-splitter-temp-upload-smoke.js` para impedir que el servicio vuelva a revisar la extensión de un temporal `.tmp`, y `tests/department-splitter-temp-upload-smoke.php` para probar un paquete XLSX real almacenado con nombre temporal `.tmp` cuando `ZipArchive` y `DOM` están disponibles.
- No cambian CSRF, autenticación, permisos, ID/Nombre, prevención de semanas duplicadas, cálculo de puntualidad, historial ni almacenamiento. No requiere migración; SQLite permanece en esquema 9. Recursos estáticos actualizados a `v=1.2.47`.

### Validación 1.2.47
- Node.js 22: **46/46 pruebas JavaScript smoke aprobadas**, incluida la nueva regresión de temporales `.tmp`.
- PHP CLI 8.4.24: sintaxis aprobada en **76 archivos PHP** y `bin/zknet`.
- Pruebas PHP: **13 aprobadas**; **5 omitidas** por la falta de `PDO_SQLite`, `ZipArchive`/`DOM` o por requerir PHP 8.5. La nueva prueba PHP verificó que el nombre `.tmp` supera la comprobación de extensión, pero omitió la inspección OOXML porque el entorno no tiene `zip` ni `dom`; debe ejecutarse en IIS/PHP 8.5.
- El archivo `TimeCardReport(1).xlsx` compartido se verificó de nuevo con Python: contenedor ZIP íntegro, 11 componentes, sin errores de CRC. Esto confirma el archivo de prueba, pero no sustituye la ejecución PHP `ZipArchive` en el servidor destino.

---

## 1.2.46 — Corrección definitiva de URL AJAX por colisión DOM en el formulario XLSX

- Se identifica la causa raíz del 404: el formulario de carga contiene un campo oculto `<input name="action">`, y el JavaScript leía `form.action`. En el navegador afectado, la propiedad nombrada devolvía el elemento `HTMLInputElement`, no la URL del formulario. `fetch()` convertía ese objeto en `[object HTMLInputElement]`, produciendo solicitudes a `/asistencia/[object%20HTMLInputElement]`.
- La prevalidación ahora obtiene el destino mediante `form.getAttribute('action')`, que lee el atributo HTML real y evita la colisión con el control nombrado `action`. El fallback existente se mantiene para documentos antiguos sin atributo.
- Se conserva el atributo `action` explícito al front controller basado en `$_SERVER['SCRIPT_NAME']` incorporado en 1.2.45. No se cambian el nombre del campo POST `action`, los valores `validate_report`/`process_report`, CSRF, autenticación ni el procesamiento del XLSX.
- Se agrega `tests/upload-validation-action-clobber-smoke.js`, que reproduce la colisión de propiedad y verifica que el endpoint usado sea una cadena con la URL del front controller.
- Cache-busting actualizado a `1.2.46` para que IIS/navegador soliciten los recursos nuevos. SQLite permanece en esquema 9; no hay migraciones.

### Validación 1.2.46
- Node.js: 45/45 pruebas JavaScript smoke aprobadas.
- PHP CLI 8.4.24: sintaxis aprobada en 76 archivos PHP y `bin/zknet`.
- Pruebas PHP: 13 aprobadas y 4 omitidas explícitamente por falta de PDO_SQLite/ZIP o por requerir PHP 8.5.
- La prueba HTTP real todavía debe confirmarse en IIS del sitio afectado; el entorno de construcción no incluye `pdo_sqlite`, `zip` ni `dom` y no sustituye la integración con PHP 8.5.

---

## 1.2.45 — Corrección de destino POST del preflight XLSX en IIS

- El formulario de carga declara explícitamente `action` apuntando al front controller PHP indicado por `$_SERVER['SCRIPT_NAME']`, preservando el subdirectorio de instalación de IIS.
- La validación AJAX ya no envía el POST a la URL implícita del documento/directorio (por ejemplo, `/zktime/`) cuando IIS sirve `index.php` como documento predeterminado.
- Se conserva `page=upload` y el endpoint POST `action=validate_report`; no cambian CSRF, autenticación, validación de ID, detección de semanas duplicadas ni procesamiento XLSX.
- Se agrega una prueba de regresión que exige el destino explícito del front controller.
- No requiere migración; SQLite permanece en esquema 9. Se actualiza la caché de recursos a `1.2.45`.

### Validación 1.2.45
- Pendiente de ejecutar la prueba real de HTTP sobre IIS del sitio afectado; el cambio corrige la resolución de destino y debe confirmarse con la ruta real de publicación.

---

## 1.2.44 — Corrección del identificador de empleado y diagnóstico de prevalidación XLSX

- Se corrige la terminología de validación: **ID** es el número de empleado en el formato TimeCardReport (`Nombre` en A/D, encabezado `ID / Turno` y número en A de las filas fechadas). No se exige una columna o etiqueta `IS`.
- `EmployeeDepartmentValidator` reconoce tanto pares explícitos `Nombre`/`ID` como el número que aparece en las filas de asistencia después del encabezado `ID / Turno`. Se conserva la lectura del rótulo `IS` únicamente como compatibilidad con archivos heredados.
- El modal de empleados sin departamento y los mensajes del servidor muestran **ID · Número de empleado**.
- Cuando el servidor no devuelve JSON durante la validación, el navegador muestra el estado HTTP, el `Content-Type` y si hubo redirección. Esto permite distinguir una respuesta HTML de IIS/PHP, una redirección de sesión o una salida inesperada sin mostrar el cuerpo potencialmente sensible.
- Se actualiza el cache-busting a `1.2.44`. No se agrega migración; SQLite permanece en esquema 9.
- Pruebas nuevas para el formato actual `ID / Turno`, el número de empleado repetido por fecha, empleados sin departamento y pares explícitos `Nombre`/`ID`; la compatibilidad heredada `IS` permanece cubierta.

### Validación 1.2.44
- El analizador puro comprobó la estructura del XLSX compartido: **158 empleados identificados y 0 sin departamento**. La lectura OOXML fue simulada desde el contenido ZIP para aislar filas/valores y probar el validador PHP; no sustituye ejecutar `DepartmentSplitter::validateEmployeeDepartments()` con `ZipArchive` y `DOM` en IIS.
- La validación integral de la petición AJAX debe confirmarse en IIS/PHP 8.5; el entorno de construcción no dispone de `zip`, `dom` ni `pdo_sqlite`.

---

## 1.2.43 — Cálculo configurable de puntualidad en los reportes

- Se agrega **Configuración → Configuración de reportes → Calcular automáticamente Tarde / Temprano**, disponible solo para Administradores y activado por defecto incluso en instalaciones existentes.
- El cálculo utiliza la primera hora de Entrada de cada empleado por fecha y la hora de inicio entre paréntesis de la columna Turno. Los minutos de retraso se muestran en rojo y los minutos de anticipación en verde; una llegada puntual se muestra como `00:00`.
- Las checadas posteriores del mismo día y las fechas sin entrada válida quedan vacías en esa columna. Cuando la opción está desactivada, el valor original del XLSX se conserva.
- La opción se aplica tanto al procesar un reporte nuevo como al regenerar una ejecución desde Historial. Los archivos ya generados no cambian hasta que se regeneran.
- Se guarda en `settings.reports`; no requiere migración y SQLite permanece en esquema 9.

- **Base de código:** el ZIP recibido para este trabajo era 1.2.42. El HANDOFF aparte describe una transferencia CSV de departamentos bajo el mismo número 1.2.43, pero sus cambios de código no estaban presentes y no se incluyen aquí. Este ZIP no es sustituto de una instalación que ya tenga esa transferencia CSV.

### Validación 1.2.43
- `tests/attendance-punctuality-smoke.php` valida tardanzas, anticipaciones, puntualidad exacta, selección de la primera checada, turnos Default y formatos regulares, horas numéricas de Excel y filas incompletas.
- `tests/report-punctuality-ui-smoke.js` valida configuración, permisos, flujo de procesamiento/regeneración, estilos y cache-busting. Node.js 22: 44/44 pruebas JavaScript smoke aprobadas.
- PHP CLI 8.4.24: 76 archivos PHP y `bin/zknet` pasan `php -l`; 13 pruebas PHP pasan y 4 se omiten por extensión/runtime ausente.
- La integración XLSX con ZipArchive/DOM y la prueba final bajo IIS/PHP 8.5 requieren validarse en el servidor destino; este entorno no dispone de las extensiones `zip`, `dom` ni `pdo_sqlite`.

---

## 1.2.42 — Etiqueta del total de reportes en Historial

- El contador numérico del encabezado **Todos los reportes** ahora muestra la leyenda **Total de reportes**, para que el número no aparezca aislado ni ambiguo.
- El valor se obtiene del total global `stats.runs` en SQLite, no del máximo de 200 filas recientes que se renderizan en la tabla; por ello la leyenda refleja todas las ejecuciones registradas.
- Se agrega etiqueta accesible `aria-label` y alineación adaptable para pantallas pequeñas.
- No cambia la base de datos: SQLite permanece en esquema 9. Se actualiza el cache-busting de CSS, JS, instalador e inicio de sesión a `1.2.42`.

### Validación 1.2.42
- `tests/history-total-count-smoke.js` comprueba etiqueta visible, valor dinámico, accesibilidad y versionado de recursos.
- Node.js 22: 43/43 pruebas JavaScript smoke aprobadas, incluida `tests/history-total-count-smoke.js`.
- PHP CLI: 72 archivos PHP y `bin/zknet` pasan `php -l`; las pruebas ejecutables de semana ISO, validador de empleados, estados de envío y resolvedor de origen también aprobaron.
- No se ejecutó una prueba visual en navegador en este entorno; confirmar la alineación en IIS tras actualizar.

---

## 1.2.41 — Coherencia del encabezado de Resumen

- Se alinea el encabezado de la página del menú **Resumen**: el eyebrow cambia a **VISTA GENERAL**, el título a **Resumen general** y la descripción explica los indicadores, la configuración y la actividad reciente.
- No cambia la ruta `dashboard`, el nombre del menú, las métricas, consultas, permisos ni la base de datos.
- SQLite permanece en esquema 9; no requiere migración. Los recursos estáticos usan la clave de caché `1.2.41`.
- `tests/dashboard-layout-smoke.js` comprueba que la cabecera sea congruente con el menú y el contenido del resumen.

### Validación 1.2.41
- Pruebas JavaScript completas y lint PHP ejecutados antes de empaquetar. No se declara prueba visual automatizada en navegador; verificar la presentación en IIS tras actualizar.

## 1.2.40 — Identificador compacto de semana YYWW

- Se incorpora el código de presentación `YYWW` (por ejemplo, `2644` = semana ISO 44 de 2026) en el historial, detalle del reporte, panel y modal de detección de semanas duplicadas.
- Los reportes que cubren varias semanas muestran todos sus códigos, derivados del intervalo de fechas para respetar cambios de año ISO.
- La identidad de semana en SQLite continúa usando el año ISO completo de cuatro dígitos y la semana de dos dígitos. `YYWW` no se usa como clave única: evita ambigüedades al cruzar siglos (por ejemplo, 2026 y 2126 producirían el mismo código corto).
- No se agrega migración ni se modifica el esquema SQLite 9. La migración 009 y las anteriores permanecen inmutables.
- Los recursos JS/CSS usan la clave de caché `1.2.40`.

### Validación 1.2.40

- Pruebas específicas para `YYWW`, semanas con cero inicial y cambio de año ISO.
- 42/42 pruebas JavaScript aprobadas; sintaxis correcta en 71 archivos PHP y `bin/zknet`.
- La prueba PHP específica `tests/week-code-smoke.php` valida YYWW, semana 01, semana 53 válida, rechazo de semana 53 inexistente y cambio de año ISO. La integración con PDO_SQLite / ZipArchive requiere ejecutarse en IIS.

## 1.2.39 — Eliminación completa de semanas y bloqueo de cargas duplicadas

- El Historial agrega el botón **Eliminar** solo para Administradores, protegido por CSRF y un modal de confirmación destructiva.
- La eliminación cubre `report_runs`, `report_run_weeks`, archivos departamentales, auditoría `mail_events`, lotes de correo, ZIP, XLSX original, carpetas de regeneración y cargas históricas en rutas privadas heredadas. El borrado SQLite es transaccional; los artefactos se ponen en cuarentena antes del commit y se restauran si la transacción falla.
- Se comparte un bloqueo externo por ejecución entre regeneración, eliminación y reenvíos individuales para permitir renombrar directorios de forma segura en IIS/Windows. No se permite eliminar mientras exista un lote masivo de las últimas dos horas sin completar ni mientras se esté enviando el comprobante final; los lotes abandonados más antiguos no bloquean indefinidamente.
- El prechequeo XLSX consulta las semanas ISO (año + semana) después de validar empleados sin departamento. Si una semana ya existe, se presenta un modal con el reporte previo y se bloquea el procesamiento antes de mover el archivo o crear salidas.
- El POST final repite la comprobación; `createRun()` utiliza `BEGIN IMMEDIATE` para serializar cargas simultáneas y evitar duplicados por carrera.
- Migración nueva 009: `report_run_weeks`, con índice por año/semana y backfill de los periodos de las ejecuciones previas. Esquema SQLite 9. Las migraciones 001–008 permanecen inmutables.
- Recursos CSS/JS versionados a `v=1.2.39`, incluidos acceso e instalador. La lista de historial muestra hasta 200 ejecuciones para que la acción administrativa esté disponible en registros más antiguos.

### Validación 1.2.39

- 41/41 pruebas JavaScript aprobadas. Los smoke tests PHP independientes pasaron; cuatro pruebas que dependen de PHP 8.5 o extensiones no disponibles se omitieron. 70 archivos PHP pasaron `php -l`. La lectura XLSX integral y migración con SQLite requieren validación final en IIS con PHP 8.5 y `pdo_sqlite`, `zip` y `dom`.

---

## 1.2.38 — Validación previa de empleados sin departamento

- Antes de procesar un XLSX, el servidor inspecciona la primera hoja y empareja los valores de las etiquetas **Nombre** y **ID** (y conserva compatibilidad con reportes heredados que usaban **IS**) (columna A etiqueta, columna D valor), usando cada etiqueta **Departamento** para identificar el bloque al que pertenece el empleado.
- Si encuentra empleados fuera de una sección de departamento válida o bajo un rótulo vacío / «Sin departamento», la operación se bloquea y muestra un modal con número de empleado (ID), nombre y fila del XLSX. Se explica que la asignación debe corregirse en ZKTimeNet y exportar nuevamente.
- La comprobación previa se ejecuta mediante POST JSON autenticado y protegido con CSRF, sobre el temporal que PHP ya recibió. No mueve, conserva ni persiste el archivo, no crea departamentos y no cambia SQLite.
- El POST `process_report` repite la validación antes de crear el ID de ejecución, mover/copiar el XLSX o generar productos; se conserva una defensa de servidor incluso sin JavaScript.
- El modal construye las filas con nodos DOM y `textContent`, limita la respuesta visual a 5,000 filas y comunica si la lista es mayor. Se mantiene bloqueo en caso de error o respuesta inválida.
- Nueva prueba de dominio `employee-department-validator-smoke.php` cubre empleados asignados, no asignados, orden variable de los pares heredados IS/Nombre, rótulos sin departamento, duplicados y datos incompletos. Nueva prueba estructural `employee-department-preflight-smoke.js` cubre ruta, CSRF, bloqueo, modal, render seguro y guardia del POST final.
- SQLite se mantiene en esquema 8; no se requiere migración. Recursos versionados a `v=1.2.38`.

### Validación 1.2.38
- PHP CLI 8.4.24: sintaxis correcta en `index.php`, `DepartmentSplitter.php`, `EmployeeDepartmentValidator.php` y `upload.php`; se verificó sintaxis del resto de PHP al empaquetar.
- Prueba PHP pura del validador aprobada sin requerir extensiones ZIP/DOM.
- Node.js 22: pruebas de interfaz, bloqueo y regresión; la suite completa debe completarse tras actualizar las aserciones históricas de versión.
- Este entorno no contiene las extensiones PHP `zip`, `dom` ni `pdo_sqlite`, por lo que no puede ejecutar la inspección integral de XLSX real. Debe verificarse en staging con PHP 8.5 y extensiones requeridas, usando al menos un XLSX normal y otro fixture con empleado sin departamento.

---



- La página **Mi cuenta** distribuye las tarjetas **Datos de la cuenta** y **Cambiar contraseña** en dos columnas iguales en escritorio; deja de favorecer una tarjeta sobre la otra.
- Los formularios de correo y cambio de contraseña ocupan el 100 % del ancho interno de su tarjeta. Se elimina el límite de 620 px que dejaba un espacio vacío en el panel de seguridad.
- En pantallas de hasta 850 px las tarjetas se mantienen apiladas en una sola columna.
- No cambia la lógica de cuenta, validaciones, permisos, sesiones ni la base de datos. SQLite permanece en esquema 8; no requiere migración. Recursos versionados a `v=1.2.37`.

### Validación 1.2.37
- Prueba de regresión `account-full-width-smoke.js`: columnas iguales, formularios al 100 %, ausencia del límite anterior y cache-busting actualizado.
- Pruebas JavaScript y lint PHP ejecutados al empaquetar; integración visual debe confirmarse en el IIS destino.

## 1.2.36 — Estados de entrega explícitos por canal

- El estado del canal general ahora se identifica de forma explícita como **Todos los destinatarios**; el canal individual se identifica como **Responsable**. La columna cambia a **Estado por canal**.
- Los botones individuales especifican el alcance: **Enviar a todos / Reenviar a todos** y **Enviar a responsable / Reenviar a responsable**.
- Se muestran fechas de último intento separadas, destinatarios actuales pendientes, direcciones con error y errores del canal correspondiente. Se evita presentar errores históricos como errores del estado actual cuando el último intento del canal fue exitoso.
- Se preserva la evidencia SMTP y la auditoría de cada dirección. El estado se recalcula en cada consulta del histórico desde la configuración actual y los eventos de la revisión vigente.
- No requiere migración adicional: conserva SQLite esquema 8 y migraciones 001–008. Recursos CSS/JS/tema actualizados a `v=1.2.36` para invalidar caché.

### Validación 1.2.36
- Node.js 22.16.0: **38/38 pruebas JavaScript aprobadas**.
- PHP CLI 8.4.24: sintaxis validada en **66 archivos PHP** y `bin/zknet`; **10 pruebas PHP** independientes aprobadas. Cuatro pruebas que requieren PDO_SQLite, ZIP o PHP 8.5 no pudieron ejecutarse en este entorno.
- SMTP real e integración IIS PHP 8.5 deben validarse en staging con el servidor SMTP configurado.

## 1.2.35 — Estado dinámico confiable, canales SMTP y revisión de XLSX

- El detalle del histórico vuelve a consultar la configuración actual de destinatarios al abrirse; disponibilidad y resultado SMTP quedan diferenciados, evitando el estado `Sin correo` obsoleto tras editar el catálogo.
- Se separan por canal el estado, contador y auditoría de envío general y envío al responsable. Los skips se registran como omisiones, no como intentos SMTP.
- Cada generación de Excel tiene una revisión identificable. Se conservan filas y eventos históricos al regenerar; la migración SQLite 008 agrega `is_current` e índice para identificar los archivos vigentes.
- SQLite objetivo sube a esquema 8 con migraciones nuevas 007 y 008; migraciones previas permanecen inmutables.
- Cache-busting de recursos a `v=1.2.35`.

### Validación 1.2.35
- 38/38 pruebas JavaScript smoke aprobadas; PHP lint aprobado en todos los PHP y `bin/zknet`.
- PHP tests sin extensiones: resolver de estado, destinatarios, logger, origen, proxy/sesión, firma y SMTP/MIME aprobados. Cuatro tests dependientes de PDO_SQLite/ZIP/PHP 8.5 fueron omitidos.
- SMTP real e IIS PHP 8.5 requieren validación de staging.

## 1.2.34 — Estado vivo del historial y auditoría por canal

- Al abrir cada detalle del historial se consultan nuevamente, sin caché, el responsable y los destinatarios habilitados actuales desde SQLite. El estado se calcula con esa configuración vigente y los eventos SMTP reales de la revisión actual del Excel: se corrige el caso de `Sin correo` obsoleto cuando se agregaron destinatarios después de procesar el XLSX.
- Se distinguen la preparación actual para envío y el último resultado SMTP confirmado. Agregar o quitar correos no convierte un envío previo en uno nuevo ni borra el resultado que realmente ocurrió.
- **Enviar a responsable** registra su canal independiente (`responsible`): ya no modifica el estado, la fecha ni los contadores del envío general (`department`). El historial muestra por separado los dos estados y la auditoría incluye el canal de cada evento.
- Las omisiones por departamento deshabilitado o sin destinatarios se registran como `skipped`; no reemplazan ni cuentan como un envío SMTP real.
- Cada regeneración incrementa la revisión lógica del Excel. La auditoría previa se conserva y queda identificada como perteneciente a una generación anterior; los envíos anteriores no marcan como enviado el Excel recién generado.
- Nueva migración 007 agrega `delivery_channel` y `output_revision`; los datos existentes se conservan. Los eventos legados se clasifican como envío general porque las versiones anteriores no almacenaban el canal y no es posible inferirlo con certeza.
- Se actualizan los identificadores de caché de CSS/JS a `v=1.2.34` y se añaden pruebas para la resolución de estados, separación de canales, skips y revisiones.

### Validación 1.2.34
- Node.js 22: pruebas de regresión JavaScript ampliadas.
- PHP CLI: sintaxis validada en archivos PHP de la aplicación; prueba unitaria pura del resolvedor de estados.
- Las pruebas integradas que requieren PHP 8.5, PDO_SQLite y ZIP deben ejecutarse en IIS; el entorno local de construcción no cuenta con esos componentes. El envío SMTP real sigue requiriendo validación con el servidor configurado.

## 1.2.33 — Jerarquía visual del resumen de departamentos

- Se aumenta la legibilidad del resumen del catálogo: las etiquetas pasan a 13 px y las cifras a 16 px, en una jerarquía equivalente al título del panel.
- Se elimina el círculo con el total que repetía innecesariamente el valor «Total de departamentos»; ahora el total aparece una sola vez dentro del resumen.
- Se mantiene el diseño adaptable a escritorio, tableta y móvil. No cambia la lógica de conteo, el envío al responsable, los permisos ni el esquema SQLite 6.
- Se actualiza el versionado de recursos estáticos para forzar la limpieza de caché del navegador y se refuerza `tests/department-summary-smoke.js` contra estas regresiones.

### Validación 1.2.33
- Node.js 22: **37/37 pruebas JavaScript aprobadas**.
- PHP CLI: sintaxis aprobada en 63 archivos PHP y `bin/zknet`.
- No cambia la lógica PHP, el envío SMTP ni el esquema SQLite 6. No se agregan idiomas ni migraciones.

## 1.2.32 — Envío directo al responsable y resumen del catálogo

- El historial incorpora **Enviar a responsable** antes de **Excel**. Solo se muestra a administradores, requiere que el departamento esté habilitado, revisado y tenga un correo de responsable.
- El nuevo envío adjunta únicamente el Excel del departamento y lo dirige solo al correo de responsable; no incluye la lista de destinatarios generales. Mantiene confirmación previa, CSRF, respuesta de operación, registro de auditoría y actualización de contadores.
- La autorización del nuevo POST se comprueba en el guardado de acciones administrativas y nuevamente en la ruta de envío. No basta con ocultar el botón en la interfaz.
- El catálogo de departamentos aprovecha el espacio del encabezado para mostrar: sin responsables, con responsables, habilitados, deshabilitados y total de departamentos. El resumen es calculado desde el catálogo actual y se adapta a pantallas estrechas.
- Se añaden `tests/history-responsible-smoke.js` y `tests/department-summary-smoke.js`.
- No se modifica el flujo de envío general, el almacenamiento ni el esquema SQLite 6. No requiere migración.

### Validación 1.2.32
- Node.js 22.16.0: **37/37 pruebas JavaScript aprobadas**, incluidas las nuevas pruebas de envío exclusivo al responsable y resumen del catálogo; se conserva y verifica el contador visual a la derecha.
- PHP CLI 8.4.24: sintaxis aprobada en **62 archivos PHP** y `bin/zknet`.
- Pruebas PHP: **9 aprobadas y 4 omitidas** (`account-lockout-smoke.php`, `configuration-backup-smoke.php`, `installation-state-smoke.php`, `smoke.php`) por falta de PDO_SQLite/ZIP o porque el entorno utiliza PHP 8.4 y la aplicación requiere PHP 8.5.
- No se pudo ejecutar la integración completa con SQLite/ZIP ni validar el envío contra el SMTP real en IIS. No se afirma validación integrada en el servidor destino.
- Recursos de login e instalación actualizados a `v=1.2.32`; sin cambios de esquema (SQLite 6) ni archivos de idioma nuevos.

## 1.2.31 — Dashboard compacto y consistencia de tarjetas

- El panel de control reduce el espacio vertical de las tarjetas métricas y de los paneles de orientación/configuración, manteniendo los textos, métricas y acciones. Se ajustan padding, gaps, iconos y tabla de actividad reciente.
- Se establece alineación `stretch` para las cuadrículas principales de tarjetas y paneles en las distintas pantallas (carga, resumen, cuenta, identidad visual, correo, mantenimiento y bloques de diagnóstico), anulando excepciones anteriores que dejaban paneles desiguales.
- El menú lateral cambia el orden de Operación a **Cargar reporte → Historial → Resumen**.
- Se agrega `tests/card-grid-consistency-smoke.js` para proteger el orden del menú, la alineación global y la densidad compacta del dashboard.
- No se modifica lógica funcional, almacenamiento, configuración, autenticación ni el esquema SQLite 6. No requiere migraciones.

### Validación 1.2.31
- Node.js 22.16.0: 35/35 pruebas JavaScript aprobadas.
- PHP CLI 8.4.24: sintaxis aprobada en 63 archivos PHP y `bin/zknet`.
- Pruebas PHP: 9 aprobadas; 4 omitidas por falta de PDO_SQLite/ZIP o por requerir PHP 8.5. No se afirma validación funcional integrada en IIS/PHP 8.5/8.6.
- No se realizaron operaciones remotas en GitHub.

## 1.2.30 — Catálogo de departamentos en modal

- **Configuración → Departamentos** ahora muestra el catálogo a todo el ancho disponible. El formulario lateral se retira para dar espacio a la lista y sus acciones.
- **Agregar departamento** y **Editar** abren un único modal reutilizable, siguiendo el mismo patrón accesible de Gestión de usuarios. Incluye cierre con botón, Escape y clic en el fondo, restauración del foco y contención del foco con Tab.
- El modal conserva los campos y el endpoint `save_department`: etiqueta de origen ZKTimeNet, nombre visible, responsable, lista de destinatarios, orden y habilitación de correo. Mantiene las validaciones, transacción del repositorio, CSRF y capa visual de procesamiento.
- En edición se precargan todos los destinatarios almacenados, incluidos los que pudieran estar deshabilitados, además del estado habilitado y posición. Los departamentos descubiertos automáticamente conservan su advertencia de configuración pendiente hasta guardar.
- Se mantiene la acción de eliminación con su confirmación existente. No se cambia la lógica de distribución, el comportamiento de responsables, las salidas históricas ni el esquema SQLite 6; no requiere migración.

### Validación 1.2.30
- Node.js 22.16.0: 34/34 pruebas JavaScript aprobadas; `tests/department-modal-smoke.js` verifica campos, precarga segura de destinatarios, endpoint original, accesibilidad, apertura de edición heredada y diseño responsive.
- PHP CLI 8.4.24: sintaxis aprobada en 63 archivos PHP y `bin/zknet`. Se añade únicamente un método de lectura por lotes en `DepartmentRepository` para cargar los destinatarios de todas las filas sin consultas individuales.
- Pruebas PHP: 9 aprobadas y 4 omitidas (`account-lockout-smoke.php`, `configuration-backup-smoke.php`, `installation-state-smoke.php`, `smoke.php`) por falta de PDO_SQLite/ZIP o requerimiento de PHP 8.5. Chromium headless no terminó de iniciar; queda pendiente la aceptación visual en IIS. No se declara validación integrada en PHP 8.5/8.6.
- Se actualizan los identificadores de caché de los recursos y el manifiesto SHA-256. No se realizan operaciones remotas en GitHub.

## 1.2.29 — Gestión de usuarios en modal y política de sesión equilibrada

- La lista de usuarios ocupa ahora todo el ancho de la pantalla. **Agregar usuario** y **Editar** abren un único modal reutilizable, por lo que el formulario deja de reducir el espacio de la tabla.
- El modal permite crear y editar cuentas con los mismos campos y conserva el endpoint `save_user`, sus validaciones, permisos administrativos y protección CSRF. Al editar precarga persona, usuario, correo y perfil; la contraseña sigue siendo opcional y vacía conserva la actual.
- El modal incluye cierre mediante botón, Escape y clic sobre el fondo, devuelve el foco al control que lo abrió y mantiene el foco dentro del diálogo al navegar con Tab. Al guardar muestra la capa de procesamiento existente.
- La política de acceso y duración de sesión ahora distribuye sus tres campos en columnas de igual proporción. El botón **Guardar política** ocupa una fila propia alineada a la derecha; en tableta usa dos columnas y en móvil una.
- No se modifican las reglas de negocio, la autenticación ni los valores de la política. SQLite permanece en esquema 6; no se agrega migración ni se alteran datos.

### Validación 1.2.29
- Node.js 22.16.0: 33/33 pruebas JavaScript aprobadas, incluida `user-modal-smoke.js`.
- PHP CLI 8.4.24: sintaxis aprobada en los 63 archivos PHP y `bin/zknet`.
- La prueba real `session-timeout-smoke.php` y las demás pruebas PHP que no requieren extensiones ausentes pasan. Se omiten las pruebas que requieren `pdo_sqlite`, `zip`, `dom` o PHP 8.5; no se declara una validación integrada IIS/PHP 8.5/8.6.
- La inspección gráfica automática con Chromium no pudo completarse en el entorno; la regresión cubre la estructura modal, teclado, anchos y breakpoints mediante pruebas de contrato.
- El manifiesto SHA-256 se recalcula para todos los archivos del paquete. No se realizaron operaciones remotas en GitHub.

## 1.2.28 — Duración de sesión configurable

- **Administración → Usuarios → Protección de cuentas** incorpora la duración global por inactividad, expresada en minutos y aplicada a todos los usuarios. El valor inicial conserva el comportamiento anterior de 30 minutos; se admiten valores de 0 a 10,080 minutos (7 días).
- El valor `0` desactiva el cierre por inactividad mientras el navegador permanezca abierto. La cookie sigue siendo de sesión (`lifetime = 0`) y termina al cerrar el navegador; continúan funcionando la revocación por cambio de contraseña, rol, estado, bloqueo y restauración.
- La política se guarda dentro del ajuste `security` ya existente en SQLite. No requiere migración ni modifica el esquema 6. Los ajustes de instalaciones existentes sin el nuevo parámetro conservan 30 minutos automáticamente.
- `bootstrap.php` carga la política persistida antes de iniciar PHP Session. `Session::start()` aplica el umbral en cada petición y ajusta `session.gc_maxlifetime`; el valor 0 usa retención muy amplia para impedir que el recolector normal elimine la sesión por inactividad.
- El panel valida 0–10,080 minutos, mantiene la acción protegida para Administradores y aclara que la política es global. Con `0`, los archivos de sesión abandonados se retienen durante un periodo muy amplio; conviene reservar esta opción para equipos controlados.
- Se agregan pruebas estáticas y una prueba PHP con sesiones reales para verificar expiración al superar el umbral y conservación cuando el valor es 0.

## 1.2.27 — Contraste completo de controles en tema claro

- Se amplía la revisión visual a todas las pantallas: botones secundarios, acciones de peligro, selector de tema, salida, menú móvil, acciones de edición/cierre, botones de variables, tarjetas de selección y controles de carga.
- Los botones `btn-outline`, `btn-quiet`, `btn-danger-quiet` y `btn-white` ahora tienen rellenos y bordes con mayor contraste, además de estados hover definidos. Los botones primarios, destructivos y de envío masivo conservan sus colores de acción.
- Se hacen más visibles los controles de icono (`filename-edit-button`, `help-modal-close`, `alert-close` y `mobile-menu`), el acceso a **Mi cuenta** y las acciones de navegación lateral y se mejora la visibilidad del selector de archivos y de la zona de carga.
- Se incorpora un indicador `:focus-visible` consistente para operar con teclado y se distingue visualmente el estado deshabilitado. El tema oscuro no recibe cambios.
- Se agrega una prueba de regresión que comprueba la cobertura de clases de acción utilizadas por las vistas y los estilos específicos del tema claro.
- No se modifica el esquema SQLite (permanece en 6), las rutas de almacenamiento ni la lógica de negocio.

## 1.2.26 — Mensaje estable de actualización pendiente

- La advertencia de **Sistema → Actualizaciones** deja de describir cambios de una migración concreta. Cuando existen migraciones pendientes, siempre muestra el mismo texto: **Hay actualizaciones pendientes. Se creará un respaldo SQLite antes de ejecutar los cambios.** La actualización es obligatoria para poder seguir usando la plataforma.
- Se conservan los indicadores separados de esquema actual/objetivo y cantidad de migraciones pendientes; el aviso no anuncia novedades ni puede quedar desfasado respecto al número de migración.
- No se modifica el esquema SQLite ni se agrega una migración. El esquema objetivo permanece en 6.
- Se agrega una aserción de regresión para impedir que el aviso vuelva a incluir descripciones de migraciones.

## 1.2.25 — Comprobantes de envío masivo y ajustes visuales

- El tema claro da mayor contraste al selector de tema y al botón Salir del encabezado, mediante un relleno más oscuro, borde definido y estado hover/foco visible.
- En el historial, la acción ZIP ahora se muestra como **Descargar ZIP**.
- Se habilita el correo de notificación de cada usuario en Administración → Usuarios y en Mi cuenta. El campo `users.email` ya existía desde la migración inicial; no se duplica ni se altera.
- Se añade la migración SQLite `006_bulk_mail_batches.php` (esquema 6) para asociar cada evento de correo a un lote masivo concreto y registrar el estado del comprobante.
- Al finalizar la distribución masiva, se genera un comprobante HTML y texto al correo del usuario que inició la operación. Incluye departamento, destinatarios aceptados por SMTP, destinatarios fallidos con motivo, omisiones y totales. No adjunta el ZIP ni los Excel.
- Si el usuario no configuró correo, los resultados igualmente quedan auditados y el modal indica cómo agregarlo en Mi cuenta. Si falla el correo del comprobante, el modal informa que el envío departamental quedó registrado pero el comprobante no pudo enviarse.
- El recibo aclara que aceptación SMTP no garantiza entrega final ni lectura. Las direcciones y motivos se escapan para HTML; el resumen se genera exclusivamente con eventos asociados al lote.
- Se agregan pruebas de regresión del comprobante, del flujo de lote, del campo de correo y del esquema 6.

## 1.2.24 — Confirmaciones y estado visual de operaciones

- Sustituye las confirmaciones nativas del navegador por un modal común, con título, texto, botones de cancelar/aceptar, cierre con Escape y estilo de acción destructiva.
- Las confirmaciones se procesan antes de enviar el formulario; cancelar no ejecuta ninguna petición. Al aceptar, se usa `requestSubmit()` para conservar validación HTML y el botón de origen.
- Se incorpora una capa global de operación con fondo oscurecido y desenfoque, spinner y barra animada indeterminada para que el usuario identifique tareas prolongadas.
- La capa aparece durante el procesamiento del XLSX, regeneración de reportes, envío individual, prueba SMTP, restauración y migraciones. El modal de envío masivo conserva su progreso por departamento y su desenfoque propio.
- El overlay se restablece al cargar/volver a la página y no se aplica a descargas de archivos, para evitar dejar la interfaz bloqueada cuando el navegador comienza una descarga.
- Se agrega `tests/operation-feedback-smoke.js`. No cambia la lógica de operaciones ni el esquema SQLite 5.

## 1.2.23 — Corrección al incrustar el logotipo durante regeneración

- Corrige el error `Undefined constant ZipArchive::RDWR` al regenerar reportes con identidad visual configurada.
- `DepartmentSplitter::embedBrandLogo()` abre el XLSX existente con `ZipArchive::open($xlsxPath)` sin flags; ese es el modo de lectura/escritura predeterminado.
- Se añade una aserción de regresión a `tests/report-regeneration-smoke.js` para impedir que vuelva a introducirse la constante inexistente.
- No cambia el esquema SQLite, el mecanismo de relación `uploads/{runId}.xlsx` / `exports/{runId}`, la auditoría de correo ni el proceso de regeneración.

## 1.2.22 — Plantillas Excel de asistencia y regeneración de reportes

- Los Excel individuales ahora muestran el título **Reporte de asistencia** y debajo la semana ISO junto con el rango de fechas calculado desde el propio XLSX.
- Cada hoja agrega al pie **Realizado por** y **Generado**, usando la persona y la fecha registradas en la ejecución. Se conserva una fila de separación y no se alteran los datos de asistencia. La línea de semana queda en la fila 3, debajo del título y sin invadir el espacio reservado al logo.
- Cuando hay un logotipo configurado en Identidad visual, se incrusta en tamaño pequeño dentro del espacio superior izquierdo, con límite de 160 × 44 px de cada Excel departamental, sin tapar título ni subtítulo. Si no hay logo, el reporte conserva su presentación anterior. Se validan contenido, MIME, tamaño y dimensiones; WebP se convierte con GD cuando está disponible; si no, los Excel se generan sin imagen y se muestra un aviso. Para incrustarlo siempre, usa PNG/JPG/GIF.
- Las nuevas ejecuciones conservan una copia privada `source.xlsx` y un `presentation.json` con autor/fecha originales para permitir regeneraciones posteriores y mantener el pie estable.
- **Compatibilidad con ejecuciones anteriores:** el sistema también busca el original histórico en `uploads/{runId}.xlsx`, usando el mismo identificador que la carpeta `exports/{runId}`. Si lo encuentra, habilita la regeneración aunque no exista `source.xlsx`; al regenerar lo copia de forma verificada a la carpeta privada de la ejecución para convertirlo en la fuente permanente.
- `php bin/zknet cleanup` ya no elimina archivos `uploads/{runId}.xlsx` cuando su identificador sigue registrado en `report_runs`; las cargas temporales realmente huérfanas conservan la política de retención configurada. Los respaldos completos también recuperan los XLSX históricos asociados y los guardan en el payload `exports/{runId}/source.xlsx`.
- **Historial → Regenerar reporte** vuelve a leer el XLSX original, prepara un conjunto temporal y, solo al terminar correctamente, cambia las rutas del ZIP y de los Excel. Se limpia la salida anterior tras confirmar el cambio.
- La regeneración conserva los IDs de registros departamentales cuando el área sigue presente y mantiene la auditoría de envíos anteriores. Los nuevos archivos quedan pendientes de envío; los correos no se reenvían automáticamente.
- No cambia el esquema SQLite 5 ni requiere nuevas extensiones o estructura de carpetas. Se amplían las pruebas de splitter, logotipo, respaldo y reemplazo de salidas.

## 1.2.20 — Logotipo configurable en identidad visual

- **Sistema → Identidad visual** permite cargar, reemplazar y quitar el logotipo de la empresa, con vista previa inmediata antes de guardar.
- Se aceptan PNG, JPG/JPEG, GIF y WebP de hasta 2 MiB, 2400 × 1200 píxeles y 2.5 megapíxeles. SVG y otros formatos se rechazan.
- Los archivos se validan por contenido real y se guardan con nombre aleatorio en el directorio privado externo. El acceso de lectura sirve únicamente la imagen de marca configurada, con MIME validado y `nosniff`.
- El logotipo aparece en la navegación lateral y la pantalla de acceso. Las siglas configuradas continúan como alternativa cuando no hay imagen.
- El recurso se conserva en los respaldos completos porque estos copian el directorio privado. No requiere extensión PHP, permiso IIS adicional ni migración SQLite; el esquema permanece en 5.
- Se agrega `tests/brand-logo-smoke.php` y se amplía `tests/branding-smoke.js`.

## 1.2.19 — Ancho completo en todas las pantallas

- El contenedor principal autenticado ahora ocupa todo el ancho disponible del área de contenido, igual que la pantalla **Sistema → Actualizaciones**. Se elimina el límite global de 1,600 px que dejaba márgenes grandes en monitores amplios.
- Se aplica de forma general a Cargar reporte, Resumen, Historial, Departamentos, Correo y plantillas, Identidad visual, Usuarios, Mi cuenta y Actualizaciones. No depende de la página seleccionada.
- Se conservan los gutters internos responsivos: 34 px en escritorio, 22 px en tabletas y 13 px en móviles; las cuadrículas existentes mantienen sus puntos de quiebre y los formularios individuales siguen limitando el ancho de campos cuando conviene para legibilidad.
- Se elimina la clase condicional `page-content-wide`; la estructura usa un único contenedor compartido.
- No cambian datos, permisos, autenticación, respaldo/restauración, endpoints ni el esquema SQLite (permanece en 5).

### Validación
- `php -l`: aprobado en los 55 archivos PHP (PHP CLI 8.4.24; validación sintáctica).
- 27 suites JavaScript `tests/*smoke.js` aprobadas con Node.js 22.16.0, incluida `all-pages-full-width-smoke.js` para las nueve plantillas autenticadas y los márgenes responsivos.
- Pruebas PHP independientes de registro privado, proxy HTTPS, firma, SMTP/MIME y política de destinatarios aprobadas.
- Las pruebas de bloqueo, instalación y backup/restore que requieren PDO_SQLite/ZIP hacen SKIP en este entorno y deben ejecutarse en staging IIS/PHP 8.5.

## 1.2.18 — Organización de la pantalla de actualizaciones y respaldos

- Se reorganiza **Sistema → Actualizaciones** en dos áreas principales: estado de la base de datos y ubicación/respaldo de archivos.
- La información del entorno (plataforma, SAPI, versión PHP y extensiones) se integra dentro del panel de estado; se elimina la tarjeta técnica inferior y se evita repetir la versión de la aplicación.
- Las rutas se agrupan en **Datos persistentes** y **Archivos de configuración del sitio**, con una disposición compacta de dos columnas en escritorio y una columna en móvil.
- Se separan visualmente la descarga de respaldo, el aviso de confidencialidad y la restauración destructiva; se conserva la validación, CSRF, confirmación de contraseña y reversión automática existentes.
- Se ajustan proporciones, espaciado y puntos de quiebre para mantener jerarquía visual en pantallas amplias, tabletas y móviles.
- No cambian el flujo de respaldo/restauración, autenticación, datos, migraciones ni el esquema SQLite (permanece en 5).

### Validación
- `php -l`: sintaxis correcta en los 55 archivos PHP.
- Las 26 suites JavaScript pasan, incluida `tests/updates-page-layout-smoke.js` y la prueba de contrato de respaldo/restauración.
- Pasan las pruebas PHP independientes de errores, sesiones/proxy, firma, Reply-To y política de destinatarios.
- Se omitieron las pruebas funcionales de bloqueo, instalación y backup/restore porque este entorno no dispone de `pdo_sqlite` ni `zip`; deben ejecutarse en staging IIS con PHP 8.5.
- El cambio de este release es de presentación; conserva las acciones, validaciones y endpoints existentes.

## 1.2.17 — Bloqueo de cuentas, seguridad de sesión y respaldo completo

- Se agrega la migración 005 para registrar intentos de acceso fallidos, bloqueos temporales y versión de sesión por cuenta. Las migraciones históricas 001–004 permanecen intactas.
- La política inicial es 5 intentos fallidos y 10 minutos de bloqueo; se puede configurar en **Administración → Usuarios**. El panel conserva el número de intentos alcanzado mientras la cuenta sigue bloqueada.
- Se incorpora la acción administrativa para desbloquear cualquier otra cuenta bloqueada, incluidos otros administradores. El desbloqueo reinicia el contador e invalida las sesiones anteriores de esa cuenta.
- La sesión valida en cada petición el estado y la versión de la cuenta. Los cambios de contraseña, rol, estado, bloqueo y desbloqueo revocan sesiones anteriores.
- Las cookies de sesión usan modo estricto, solo cookies, HttpOnly y SameSite=Lax. `X-Forwarded-Proto` solo se toma en cuenta si `REMOTE_ADDR` coincide con una IP declarada en `ZKTIME_TRUSTED_PROXIES`.
- La pantalla **Sistema → Actualizaciones** ahora utiliza todo el ancho disponible, muestra las rutas físicas de la aplicación, datos y archivos de configuración, y permite descargar un ZIP con fecha/hora mediante POST protegido con CSRF.
- El respaldo incluye SQLite, `app.key`, configuración privada, firmas, reportes permanentes y `config/app.php`/`config/local.php` como referencias; excluye sesiones, temporales, logs y respaldos anteriores.
- Se agrega restauración con validación previa de manifiesto, SHA-256, límites de extracción, rutas ZIP, llave e integridad SQLite. La generación del ZIP también verifica que `app.key` tenga 32 bytes y que la instantánea SQLite pase `integrity_check` antes de descargarla. Antes de reemplazar datos crea un respaldo completo de reversión; al terminar incrementa la versión de sesión de todas las cuentas para revocar sesiones anteriores y cierra la sesión actual.
- Se coordinan backup/restauración con un lock de mantenimiento y se libera el lock de sesión PHP antes de esperar el lock exclusivo, evitando bloqueos con otras pestañas. La descarga libera mantenimiento una vez creada la instantánea.
- Se advierte que el ZIP contiene datos sensibles y no está cifrado con contraseña propia; debe conservarse en un almacenamiento cifrado.
- Se agregan pruebas de humo estáticas y pruebas funcionales PHP para bloqueo y backup/restore.
- No se modifican `001_initial.php`–`004_department_discovery.php`; el esquema objetivo pasa a 5.

## 1.2.16 — Asistente seguro de primera instalación y credenciales iniciales

- Se agrega `install.php`: detecta sistema operativo, servidor web, interfaz PHP, versión y extensiones requeridas antes de inicializar el sistema.
- La primera instalación permite seleccionar/confirmar una ruta absoluta de datos fuera del DocumentRoot, comprueba permisos reales de escritura y prepara directorios privados.
- La ruta elegida se guarda en `config/local.php`, que solo contiene `data_root`; `ZKTIME_DATA_DIR` del servidor tiene prioridad cuando está definida.
- La cuenta inicial `administrador` se crea con contraseña capturada en el asistente. El hash se genera mediante `password_hash()` y se entrega a la migración histórica 003 únicamente en memoria durante esa petición.
- Se elimina de `config/app.php` el hash administrativo predeterminado. No se guardan contraseñas ni hashes en archivos de configuración.
- Las instalaciones de esquema 3/4 conservan credenciales, base de datos, llaves, reportes y demás datos. Las instalaciones de esquema 1/2 reciben un asistente de transición con respaldo SQLite y nueva contraseña para el administrador.
- `bootstrap.php` ya no inicializa automáticamente SQLite en una instalación vacía: redirige al asistente y mantiene intacto el flujo normal de instalaciones existentes.
- Se permite reanudar una instalación parcial cuando SQLite solo contiene metadatos de migración en versión 0; se agrega un bloqueo exclusivo para evitar dos instalaciones simultáneas.
- Se agrega `InstallationState` para inspeccionar el esquema sin crear ni modificar SQLite, `assets/install.css` y `tests/installer-smoke.js`.
- No se modifican las migraciones históricas ni el esquema SQLite 4. No se implementan enlaces anónimos de descarga.
- Validación disponible en este entorno: sintaxis PHP de todos los archivos y suites JavaScript. No se pudo ejecutar el smoke integral PHP 8.5/IIS porque el entorno de validación dispone de PHP 8.4.24 y carece de las extensiones SQLite/ZIP/DOM requeridas.

## 1.2.15 — Panel principal con instrucciones claras

- Se retira la tarjeta decorativa que repetía el acceso **Cargar reporte**; la acción principal permanece en el encabezado como **Procesar reporte**.
- La tarjeta ahora explica el formato requerido: archivo Excel `.xlsx` exportado desde ZKTimeNet; aclara que PDF, CSV y el formato antiguo `.xls` no se pueden procesar.
- Se explica el calendario ISO con lenguaje sencillo: la semana empieza el lunes y termina el domingo, y el número/año se calcula a partir de las fechas del reporte. Se incluye el ejemplo 26 de octubre–1 de noviembre de 2026 = semana 44 de 2026.
- Se reemplaza el arte decorativo y las notas ambiguas por dos bloques informativos con iconos, espaciado adaptable y soporte para temas claro/oscuro.
- No cambia el procesamiento, permisos ni el esquema SQLite (permanece en 4).

## 1.2.14 — Ocultar errores técnicos y proteger bootstrap.php

- Los errores de inicialización y conexión ya no exponen mensajes de excepción, rutas físicas ni detalles internos en páginas HTTP. Se muestra un aviso sencillo y una referencia de incidente cuando el registro privado está disponible.
- Se agrega `src/Core/ErrorLogger.php`: registra tipo, mensaje, archivo, línea y traza fuera de la raíz web, en `storage_private/logs/application.log`, con rotación de 5 MiB, bloqueo de escritura y redacción básica de secretos.
- Los errores nativos de PHP se configuran para no mostrarse en pantalla y se envían al registro privado `php-error.log`. Los mensajes operativos de validación se conservan para que el personal pueda corregir sus datos.
- Los fallos SMTP registrados en el historial muestran un mensaje seguro y una referencia, no la respuesta técnica del servidor de correo.
- `bootstrap.php` rechaza peticiones HTTP directas (404) salvo cuando se incluye desde `index.php`, `login.php` o `logout.php`; IIS (`web.config`) y Apache (`.htaccess`) también bloquean el acceso directo. La ejecución CLI continúa permitida.
- No cambia SQLite (esquema 4), los datos, los reportes, las credenciales ni la lógica de negocio.

## 1.2.13 — Iconografía coherente en botones y acciones

- Se incorporó un conjunto de iconos SVG ligeros, locales y accesibles, sin dependencias externas.
- Se asignaron iconos relacionados con cada acción: procesar, cargar, guardar, editar, descargar, enviar, reenviar, configurar, eliminar, cambiar contraseña, iniciar sesión, salir, ayuda, cerrar y actualizar.
- Se agregaron iconos también a enlaces que funcionan visualmente como botones, incluidos los accesos del historial, tablas y paneles.
- Se conservaron los textos de las acciones, los colores semánticos y el comportamiento de cada control.
- Se actualizaron las referencias de caché de CSS/JavaScript a 1.2.13.
- No cambia SQLite ni requiere migraciones, Composer o extensiones PHP adicionales.

## 1.2.12 — Colores y alineación de controles de envío masivo

- El botón **Enviar correo a todos (N)** cambia a verde para identificar la acción de distribución.
- El botón cuadrado de cierre del modal (X) cambia a rojo, con fondo y contraste visibles en temas claro y oscuro.
- La X se centra mediante cuadrícula y un contenedor interno para corregir la alineación óptica dentro del cuadrado.
- Se mantienen **Iniciar envío** y el modal como única confirmación; no cambian destinatarios ni transporte SMTP.
- Sin cambios en SQLite, datos, permisos o requisitos de IIS.

## 1.2.12 — Claridad de envío masivo y alineación del modal

- El botón del historial cambia a **Enviar correo a todos (N)** y utiliza el color rojo para identificar claramente la acción de envío.
- El encabezado del modal se reorganiza: la X comparte una fila con el título y queda centrada verticalmente.
- Se conserva el modal como única confirmación; el envío inicia únicamente al pulsar **Iniciar envío**.
- Se actualizan versión y referencias de caché CSS/JS. Sin cambios en SQLite, permisos, destinatarios, SMTP ni reportes.

## 1.2.10 — Confirmación única para envío masivo

- Se elimina el `window.confirm()` del botón **Enviar a todos**. Al pulsarlo se abre directamente el modal de distribución; ese modal es la única confirmación antes de enviar.
- El resumen del modal indica cuántos Excel individuales se enviarán, que el ZIP general no se adjunta y permite revisar la lista de departamentos antes de pulsar **Iniciar envío**.
- Se conserva el flujo de progreso por departamento, auditoría, control de errores y recuperación de botones al terminar.
- Se actualizan la versión de aplicación y las referencias de caché estática.
- Sin cambios en SQLite, SMTP, permisos, usuarios, archivos históricos ni requisitos de IIS.

## 1.2.9 — Vista de detalle de ejecución simplificada

- Se oculta la sección **Todos los reportes** cuando se abre una ejecución específica (`?page=history&run=...`).
- La lista general de ejecuciones permanece visible al entrar al Historial sin seleccionar un reporte.
- El detalle conserva departamentos, destinatarios, estados, acciones, auditoría y acceso **Volver al historial**.
- No cambia el esquema SQLite, archivos históricos, correo ni permisos.

## 1.2.8 — Ajuste de la tarjeta principal y lenguaje sencillo

- Se elimina el posicionamiento absoluto de las notas inferiores de la tarjeta **Procesa un reporte semanal**. La tarjeta utiliza un flujo vertical flexible: el botón, el formato admitido y la indicación de semana ocupan sus propias líneas y no se solapan en pantallas estrechas o con zoom.
- Se permite que las notas inferiores se ajusten a varias líneas cuando no hay ancho suficiente.
- El indicador de envíos cambia **Entregas confirmadas por SMTP** por **Entregas confirmadas por servidor de correo**, evitando siglas técnicas en el panel.
- No cambia el procesamiento XLSX, envío de correos, permisos ni el esquema SQLite (permanece en 4).

## 1.2.7 — Etiqueta visible del selector de tema

- Se agrega la etiqueta **Tema** inmediatamente a la izquierda del selector en el encabezado de la aplicación y en la pantalla de inicio de sesión.
- La etiqueta permanece visible en pantallas estrechas; el selector conserva el ciclo Sistema → Claro → Oscuro y la cookie de preferencia existente.
- Se actualizan versión y referencias de caché estática. No cambia SQLite, usuarios, permisos ni configuración.

## 1.2.6 — Resumen adaptado al perfil Nominista

- El panel de control oculta los apartados **Conexión SMTP** y **Base de datos local** a usuarios Noministas.
- Administradores conservan ambos apartados y sus accesos de configuración.
- El catálogo y los destinatarios por departamento continúan visibles para ambos perfiles.
- El indicador de preparación del sistema para Noministas ya no depende del estado SMTP, que es una configuración administrativa.
- No cambia el esquema SQLite (permanece en 4), los permisos del servidor ni el procesamiento.

## 1.2.5 — Instrucción de descarga y distribución en la pantalla principal

- Se aclara que, al terminar el procesamiento, el usuario puede abrir el historial para descargar los Excel individuales por departamento, descargar un ZIP general o enviar los reportes a los responsables, de manera individual o masiva.
- Se renuevan la versión de aplicación y los parámetros de caché estática para publicar el cambio sin conservar texto anterior en el navegador.
- No cambia el comportamiento funcional, permisos, SMTP, reportes ni esquema SQLite (permanece en 4).

## 1.2.4 — Acciones de usuarios y alineación de tablas

- Se mantienen las acciones de estado para las cuentas ajenas a la sesión actual y se hacen explícitas como **Habilitar** / **Deshabilitar**; la cuenta conectada no presenta ese control.
- La protección contra habilitar/deshabilitar la propia cuenta se aplica tanto en el controlador como en `UserRepository::setActive()`. La regla de conservar al menos un Administrador activo continúa vigente.
- Se corrige la causa del descuadre de renglones: `.actions-cell` ya no utiliza `display:flex`, porque eso reemplazaba el comportamiento nativo `table-cell` del `<td>`. Los controles se distribuyen con flexbox dentro de `.table-actions`.
- Se aplica la misma estructura a tablas de usuarios, departamentos y todas las tablas del historial (detalle, ejecuciones recientes y auditoría). Los bordes inferiores de cada fila vuelven a recorrer todas las columnas de forma continua.
- Se agrega una prueba de regresión para impedir que una celda de tabla vuelva a convertirse en contenedor flex y verificar que todas las vistas usen el wrapper compartido.
- No cambia el esquema SQLite (permanece en 4), no requiere Composer ni nuevas extensiones.

## 1.2.3 — Firma gráfica de correo y ayuda contextual

- Se agrega carga de imagen de firma desde **Correo y plantillas**. Acepta PNG/JPG/GIF/WebP, máximo 2 MB y 2400 × 1200 px; valida contenido y dimensiones con `getimagesize()`.
- La firma se conserva en el directorio privado de datos y se almacena como metadato en la configuración SMTP existente. No se crea una tabla nueva ni se requiere migración SQLite.
- `MailerService` incorpora la imagen al final del HTML mediante `cid:zktime-signature@local`; `SmtpTransport` arma `multipart/related` anidado dentro de `multipart/mixed`. La imagen se marca `Content-Disposition: inline` y el XLSX sigue siendo `attachment`.
- La prueba SMTP también incluye la firma configurada. Se permite reemplazarla o quitarla desde configuración; la vista previa requiere sesión Administrador.
- Se agrega **Ayuda** al final del menú, con modal contextual para Administrador y Nominista, cierre por botón, backdrop y Escape.
- Se renuevan los parámetros de caché de CSS/JS. No cambia el esquema 4, los permisos, los reportes ni el comportamiento de destinatarios.
- Validación: 40+ PHP con `php -l`, suites JavaScript, MIME completo parseado externamente (firma inline + XLSX attachment), tests SMTP y prueba específica de ayuda/roles. La ejecución integral de la aplicación sigue requiriendo PHP 8.5 + extensiones en IIS.

## 1.2.2 — Descubrimiento de departamentos y cuenta personal

- Los departamentos desconocidos en un XLSX se registran automáticamente en el catálogo con su etiqueta original, nombre visible inicial, `enabled = 0` y `needs_configuration = 1`. Su Excel sí se genera y entra al ZIP; no se habilita el envío hasta que un administrador complete la configuración y lo active.
- Los departamentos ya deshabilitados tampoco detienen el procesamiento: su información se separa y conserva en el ZIP, pero los envíos individuales y masivos los omiten con estado explícito.
- El historial distingue departamentos pendientes de configuración y departamentos deshabilitados; ofrece el acceso a editar la configuración cuando corresponde.
- La página principal presenta un aviso con los departamentos nuevos detectados, los departamentos activos sin correo de responsable, los que no tienen destinatarios efectivos y los que están deshabilitados para distribución.
- El perfil del usuario en el encabezado enlaza a **Mi cuenta**. Administradores y noministas pueden cambiar su propia contraseña verificando la actual, confirmando la nueva y usando un mínimo de 8 caracteres.
- La migración `004_department_discovery.php` agrega `needs_configuration` sin alterar áreas existentes, destinatarios ni reportes.
- Esquema SQLite objetivo: 4. No requiere extensiones ni dependencias nuevas.

# Changelog

## 1.2.1 — Inicio de sesión sin usuario sugerido

- Se elimina el placeholder `administrador` del campo Nombre de usuario. El campo aparece vacío, sin sugerir ni precargar una cuenta.
- Se conserva la autenticación individual y la transición de migración para instalaciones que aún tengan pendiente el esquema 003.
- Se agrega una prueba de regresión para impedir que reaparezca el usuario sugerido.
- No requiere migración SQLite ni cambios de permisos en IIS.


## 1.2.0 — Usuarios, permisos y autoría de ejecuciones

- Se reemplaza el acceso por contraseña compartida por autenticación individual con nombre de usuario y contraseña.
- La migración `003_user_accounts_and_roles.php` agrega nombre de persona, perfil y estado a `users`; crea la cuenta `administrador` reutilizando el hash de la contraseña existente y atribuye las ejecuciones históricas sin autor a esa cuenta.
- Nuevo módulo **Administración → Usuarios**, exclusivo del Administrador: crear, editar, activar y desactivar cuentas. La contraseña se guarda con `password_hash()`; al editar, dejarla vacía mantiene la contraseña actual.
- Perfiles: Administrador (acceso completo) y Nominista (Operación y Configuración → Departamentos). Las restricciones se validan en navegación y backend.
- Las sesiones actualizan el nombre y el perfil desde SQLite; las cuentas desactivadas pierden acceso. No se puede desactivar al último administrador activo.
- El historial muestra **Realizado por** con el nombre de persona de la cuenta que procesó la ejecución. Las ejecuciones creadas con el acceso compartido anterior se atribuyen a Administrador.
- El título del bloque de origen pasa a **Generado del archivo** y permite modificar el nombre base con un botón de lápiz, conservando `.xlsx`. Solo cambia el nombre de referencia en historial; no se modifican los archivos ya generados.
- Esquema SQLite objetivo: 3. Se conserva el contenido de usuarios/áreas/destinatarios/SMTP/plantillas/branding/reportes y se crea respaldo antes de migrar.

## 1.1.4 — Aviso de configuración y columna Turno adaptable

- Se restauró en la pantalla principal el aviso de departamentos sin correo de entrega. La alerta da prioridad a departamentos sin correo del responsable y distingue los que no tienen ningún destinatario efectivo.
- El procesador OOXML adapta el ancho de la columna D (Turno) al texto más largo del departamento, evitando que horarios como `8:00 A 5:00(08:00-17:00)` queden cortados en los XLSX enviados. El ajuste se aplica únicamente al libro generado y conserva los demás anchos.
- No requiere migración SQLite.

## 1.1.3 — Responsable siempre recibe el Excel y datos técnicos centralizados

- El responsable del departamento recibe siempre una copia individual del Excel, aunque no figure en la lista de Correos destinatarios.
- Se deduplican las direcciones cuando el responsable también está en la lista del departamento.
- La dirección del responsable se excluye únicamente de Reply-To, incluso si fue agregada a los Reply-To generales.
- El envío individual, el reenvío del historial y el envío manual masivo comparten la misma regla.
- El historial muestra al responsable dentro de la lista efectiva de personas que reciben el archivo.
- Se retiran PHP, versión y texto de acceso restringido de pie, barra lateral y login; la información técnica queda únicamente en Actualizaciones.
- No requiere migración SQLite.

## 1.1.2 — Interfaz simplificada y cierre correcto del envío masivo

- Corregida la regla CSS del atributo `[hidden]`: los botones ocultos ya no se muestran por reglas `display:flex`. El botón «Enviando…» desaparece al terminar y queda visible «Actualizar historial».
- El ciclo de envío masivo libera el estado y habilita el cierre del modal desde `finally`, incluso ante errores inesperados.
- Retirada de la página principal la sección de distribución y el checkbox de envío automático. Los correos se gestionan manualmente desde el historial.
- El botón principal ahora se denomina «Procesar reporte».
- Simplificadas las instrucciones para usuarios con poca experiencia tecnológica.
- No requiere migración SQLite ni cambios en el almacenamiento persistente.

