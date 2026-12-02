# ZKTimeNet Personal Framework 1.2.66 — IIS / sin Composer

La versión 1.2.66 mantiene XLSX como único formato de entrada y genera un PDF independiente por departamento, además de un ZIP general. El XLSX original se conserva en almacenamiento privado para regeneraciones históricas. Los PDF incluyen paginación «Página N de X», nombres con caracteres españoles, metadatos del usuario que generó el reporte y protección AES-256.

En **Administración del sistema → Permisos y restricciones de PDF**, los administradores configuran impresión normal y de alta calidad, copia, modificación, anotaciones, formularios, accesibilidad, ensamblado de páginas y contraseña opcional de apertura. La copia y extracción accesible quedan permitidas por defecto. La contraseña se cifra con la llave privada `app.key`.

SQLite utiliza el esquema 10 e incluye la migración `010_pdf_security_settings.php`. Requiere PHP 8.5+, PDO_SQLite, ZIP, DOM y OpenSSL. No requiere Composer, Office ni LibreOffice. Consulta `HANDOFF.md`, `INSTALL.md`, `CHANGELOG.md` y `SECURITY-REVIEW.md`.

---

# ZKTimeNet Personal Framework 1.2.59 — IIS / sin Composer

La versión 1.2.59 corrige la generación de la leyenda de puntualidad al final de cada Excel departamental. Cuando `settings.reports.calculate_late_early` está activado, agrega `Instrucciones:`, `Tiempo tarde en rojo` (rojo) y `Tiempo antes en verde` (verde), inmediatamente antes de `Realizado por:`. La inserta de forma explícita, por lo que ya no depende de que la plantilla TimeCardReport incluya esa fila. Si la opción está desactivada, no la agrega y mantiene intactos los valores/estilos originales de la columna.

Se conserva todo lo anterior de 1.2.58: nombre de pestaña basado en el archivo, evidencia responsable derivada del mismo SMTP sin un segundo correo, contadores no duplicados, junto con la corrección 1.2.57 para eliminar solo la imagen decorativa negra en los dos tipos de anclaje DrawingML.

Aplicación `1.2.59`, SQLite esquema 9, sin migraciones ni dependencias nuevas. La generación XLSX integrada requiere aceptación en IIS/PHP 8.5 con `DOM` y `ZipArchive`; véase `HANDOFF.md` e `INSTALL.md`.

---

# ZKTimeNet Personal Framework 1.2.58 — IIS / sin Composer

La versión 1.2.58 ajusta tres detalles sin alterar los flujos que ya funcionaban: la fila de instrucciones de colores Tarde/Temprano solo aparece cuando el cálculo está activado; cada Excel departamental nombra su pestaña con la base del archivo (respetando el máximo de 31 caracteres de Excel); y el historial distingue correctamente el resultado SMTP del responsable en envíos masivos y generales.

El correo al responsable no se duplica: se conserva un solo envío por destinatario y el nuevo registro de canal `responsible` se deriva del mismo resultado SMTP. Los históricos anteriores se leen usando la dirección exacta registrada en el evento general, sin atribuir una entrega a una dirección de responsable que haya cambiado. Los contadores y el comprobante masivo siguen leyendo el canal `department` una sola vez.

Aplicación `1.2.58`, SQLite esquema 9, sin migraciones. No se agregan dependencias remotas ni extensiones nuevas. Consulta `HANDOFF.md`, `CHANGELOG.md`, `INSTALL.md` y `SECURITY-REVIEW.md` para alcance, instalación, pruebas y limitaciones de integración en IIS/PHP 8.5.

---


# ZKTimeNet Personal Framework 1.2.54 — Referencia histórica

La versión 1.2.54 agrega mantenimiento manual y controlado de SQLite desde **Sistema → Administración del sistema**. Antes de ejecutar VACUUM crea y conserva un respaldo ZIP completo, espera el bloqueo exclusivo de mantenimiento, verifica espacio libre e integridad, compacta la base y comprueba que no cambien los conteos de registros ni el esquema. No borra datos lógicos y no requiere migración (SQLite esquema 9).

---

# ZKTimeNet Personal Framework 1.2.53 — IIS / sin Composer

La versión 1.2.53 corrige la propagación de la preferencia de puntualidad desde `DepartmentSplitter::split()` hasta el constructor de cada Excel por departamento. Antes, el arreglo intermedio omitía `calculate_late_early` y el generador aplicaba siempre el valor predeterminado `false`, aunque la opción estuviera activada. Ahora los reportes nuevos y las regeneraciones reciben explícitamente el booleano guardado.

Se conserva la consolidación de la versión 1.2.52: **Sistema → Administración del sistema** agrupa preferencias generales, zona horaria, mantenimiento, actualizaciones, diagnóstico y respaldos. La lista de zonas procede de `DateTimeZone::listIdentifiers()` y la preferencia puede regresar al valor de `date.timezone` de PHP. **Configuración de reportes** dispone de un icono propio.

También se conservan el favicon configurable, la corrección de cargas XLSX con temporales `.tmp`, la identificación del empleado mediante **ID**, la prevención de semanas duplicadas, el historial y la eliminación segura de ejecuciones. No se requiere Composer ni dependencias remotas.

No hay migración nueva: SQLite permanece en esquema 9. Consulta `HANDOFF.md`, `CHANGELOG.md`, `INSTALL.md` y `SECURITY-REVIEW.md` para el alcance, las pruebas y las limitaciones de validación.
