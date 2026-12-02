# Revisión de seguridad — 1.2.66

- La política de permisos PDF se guarda en SQLite y solo puede modificarse con rol administrador, POST y token CSRF.
- La contraseña opcional de apertura se cifra con AES-256-GCM mediante `app.key`; el panel nunca devuelve ni muestra el secreto. No debe perderse la llave privada.
- El motor PDF utiliza AES-256 (Standard Security Handler R5). La contraseña de propietario se genera aleatoriamente por documento y no se guarda.
- El autor se toma de la identidad autenticada que ejecutó el reporte; la regeneración conserva esa atribución original.
- Las restricciones PDF son permisos aplicados por lectores compatibles, no DRM. Un software especializado puede ignorarlas. No equivalen a una firma digital ni a un control de acceso al archivo.
- La carga XLSX y las rutas temporales siguen siendo privadas. Los PDF y ZIP se guardan fuera del DocumentRoot y se sirven tras autenticación y comprobación de ruta.
- Validar en staging IIS/PHP 8.5 con extensiones `pdo_sqlite`, `zip`, `dom` y `openssl`, especialmente creación, regeneración, descarga y SMTP.

---

# Revisión de seguridad 1.2.59 — Generación explícita de leyenda XLSX

- El nuevo contenido de la leyenda es texto estático definido por el servidor: no incorpora datos del usuario ni contenido del libro fuente.
- El booleano `settings.reports.calculate_late_early` controla si se agrega la fila. La fila fuente equivalente se retira antes de la composición para evitar duplicados; no se cambia el contenido de asistencia ni los datos de la columna cuando la regla está apagada.
- Solo se agregan tres celdas inline en la hoja departamental y dos estilos de fuente con colores. No se agregan relaciones, imágenes, partes OOXML externas, endpoints ni operaciones de filesystem adicionales.
- No se agregan dependencias, permisos, consultas, tablas, columnas o migraciones. SQLite permanece en esquema 9.
- La validación integrada de OOXML en IIS/PHP 8.5 con DOM/ZipArchive sigue siendo necesaria; la validación estática no equivale a un procesamiento XLSX end-to-end.

---

# Revisión de seguridad 1.2.58 — Presentación XLSX y evidencia SMTP por responsable

- La fila de instrucciones se detecta por contenido concreto del XLSX (`Instrucciones` más las leyendas de color) y solo se omite de la salida cuando la preferencia booleana de puntualidad está desactivada. No recibe datos del usuario ni cambia valores de celdas.
- El nombre de pestaña se deriva del nombre de archivo producido por el servidor. Se eliminan caracteres no permitidos por Excel, se limita a 31 caracteres y se resuelven nombres repetidos; no se acepta un nombre de hoja desde POST.
- La evidencia de entrega al responsable se extrae del resultado devuelto por la llamada SMTP ya existente. El evento `responsible` se escribe dentro de la misma transacción SQLite que el evento `department`, pero no ejecuta un nuevo envío, no adjunta archivos ni cambia destinatarios.
- El evento completo `department` permanece como única fuente para contadores generales y comprobante de lote. `bulkMailEvents()` filtra ese canal para evitar dobles conteos por el evento específico del responsable.
- El fallback histórico solo asocia evidencia cuando la dirección exacta del responsable actual aparece en `recipients.sent` o `recipients.failed`. No atribuye a un nuevo responsable un correo que se envió a una dirección anterior. Un intento exclusivo más reciente del responsable conserva precedencia.
- No se agregan endpoints, permisos, extensiones, servicios externos, columnas o migraciones. Se conserva CSRF/RBAC, almacenamiento privado, deduplicación y transporte SMTP individual existentes.
- Validación: prueba pura del resolvedor ampliada y pruebas estructurales. La ejecución de transacciones PDO y el envío SMTP real deben completarse en staging IIS/PHP 8.5; el entorno de construcción carece de `pdo_sqlite`, `zip` y `dom`.

---

# Revisión de seguridad 1.2.57 — Eliminación acotada de la imagen DrawingML del encabezado

- La corrección solo inspecciona las piezas OOXML `xl/drawings/drawingN.xml` ya incluidas en cada libro de departamento.
- La coincidencia exige nombre `Picture 1`, ancla inicial en columna 0/fila 2 y uno de dos límites de tamaño conocidos: `oneCellAnchor` de 7486650 × 38100 EMU, o `twoCellAnchor` que termina en columna 14/fila 3. Se elimina solo el nodo de ancla que contiene esa imagen.
- No se eliminan relaciones o imágenes de otros objetos, logotipos, otras imágenes ni formas/textos de DrawingML. La rutina no recibe ni modifica el XML de hoja, celdas, `sheetData`, estilos, bordes, fórmulas o vistas.
- No agrega endpoints, permisos, operaciones SQL, entradas de usuario ni dependencias. No hay cambio de esquema SQLite ni de almacenamiento.
- Se amplía la prueba de regresión para ambos tipos de anclaje y la conservación de logotipo/texto/otra imagen. La prueba integrada de DOM/ZipArchive debe ejecutarse en staging IIS/PHP 8.5.

---

# Nota histórica de 1.2.56 — Primera cobertura incompleta del anclaje de imagen

- La versión 1.2.56 buscaba únicamente `xdr:oneCellAnchor`. Esa variante coincidía con el `TimeCardReport(1).xlsx` de referencia, pero no con el archivo `Semana45_MAZATLAN.xlsx` devuelto por el usuario, que contiene la misma franja `Picture 1` como `xdr:twoCellAnchor`.
- Por ello la limpieza de 1.2.56 no retiraba la franja en ese libro. La corrección 1.2.57 añade la coincidencia específica de ambos tipos de anclaje; véase la primera sección de esta revisión.

---

# Revisión de seguridad 1.2.54 — Compactación controlada de SQLite

- El POST `optimize_database` exige sesión Administrador y token CSRF; la comprobación se repite después de adquirir el bloqueo exclusivo y reabrir la sesión.
- `MaintenanceGate::switchToExclusive(60)` detiene temporalmente nuevas solicitudes web y espera a que finalicen las existentes. La acción comparte `storage_private/schema.lock` con las migraciones CLI y cancela si otra operación de esquema está activa.
- Antes de VACUUM se exige que el esquema sea exactamente el objetivo, sin migraciones pendientes, future schema ni checksum drift. La ruta de la conexión `PRAGMA database_list` se compara con la ruta canónica configurada.
- Se consulta el espacio libre del volumen de SQLite y se requiere espacio temporal conservador. Si `disk_free_space()` no permite verificarlo, la operación se deshabilita/aborta.
- Se crea un respaldo ZIP completo mediante el servicio existente `ConfigurationBackup::createArchive` antes de alterar la base. El respaldo no se elimina al finalizar y contiene material sensible; debe protegerse mediante ACL del directorio y cifrado del volumen/backup.
- El servicio no admite transacciones abiertas. Ejecuta `integrity_check` previo, checkpoint WAL TRUNCATE, VACUUM, `PRAGMA optimize`, `integrity_check` posterior, verifica schema_version, compara los conteos de todas las tablas y finaliza con otro checkpoint. No realiza DELETE, DROP ni UPDATE sobre datos de aplicación.
- Las conexiones externas o procesos CLI no coordinados pueden impedir el checkpoint; ante WAL ocupado o falta de espacio SQLite devuelve error y el flujo conserva el respaldo. El bloqueo `schema.lock` evita migraciones CLI concurrentes; el CLI cleanup existente es solo lectura SQLite.
- No hay endpoints públicos nuevos, nuevos privilegios, cambios de migración ni cambios a `app.key`.
- Validación estática: 53/53 JS; PHP lint completo. La prueba PDO SQLite se incluye pero se omite en el entorno sin `pdo_sqlite`; debe ejecutarse en staging IIS/PHP 8.5 junto con la prueba real del respaldo ZIP.

---

# Revisión de seguridad 1.2.53 — Propagación de preferencia de puntualidad

- El cambio transmite un booleano de configuración ya autorizado por la ruta administrativa hacia el constructor de cada XLSX. No agrega endpoints, permisos, archivos cargados, operaciones de filesystem ni consultas SQL.
- Se conserva la validación estricta del valor: solo el booleano JSON `true` activa el cálculo; ausencia o valor falso no lo activa.
- La reescritura OOXML de la columna Tarde / Temprano continúa ejecutándose sobre el libro de salida del departamento; el origen se conserva para regeneraciones. Con el ajuste apagado no se alteran valores ni estilos de la celda original.
- No hay nuevas dependencias ni migraciones. SQLite permanece en esquema 9.

---

# Revisión de seguridad 1.2.52 — Administración del sistema consolidada

- La página consolidada `page=updates` exige `Auth::isAdmin()` en el servidor. La autorización no depende de que el enlace esté oculto en el menú.
- La ruta histórica `page=system_settings` conserva la misma comprobación de Administrador antes de redirigir o procesar un POST heredado.
- El POST `save_system_settings` sigue en la allowlist administrativa y protegido con CSRF; la lista de zonas procede del runtime PHP y el valor se valida antes de persistir.
- La presentación del estado de zona horaria solo escapa valores y usa elementos semánticos `dt`/`dd`; no expone rutas o datos adicionales frente a la página previa.
- No se agregan endpoints públicos, archivos ejecutables, migraciones o cambios de almacenamiento.

---

# Revisión de seguridad 1.2.51 — Preferencia de zona horaria

- La lista de opciones proviene de `DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)` en el runtime PHP; no se acepta texto arbitrario ni abreviaturas como `CST`.
- El POST `save_system_settings` exige CSRF y rol Administrador mediante la allowlist del controlador. El valor se valida contra los identificadores entregados por PHP antes de persistirlo.
- La preferencia se guarda como JSON en la clave existente `settings.system`; no se crea una tabla, archivo ejecutable ni parámetro de ruta.
- Un valor ausente, inválido o la selección `php` deja intacta la zona horaria proporcionada por PHP. La preferencia manual solo se aplica después de abrir SQLite y leer settings.
- No se escribe ni modifica `php.ini`, no se cambia la zona horaria del sistema operativo y no se acepta una zona enviada por el cliente fuera del catálogo PHP.
- No se agrega migración ni dependencia externa.

---

# Revisión de seguridad 1.2.50 — Retirada de indicador visual

- Cambio exclusivamente de presentación: se elimina de `views/pages/upload.php` el indicador de estado de `calculate_late_early`.
- La vista de carga deja de leer/exponer el valor de configuración. La opción y su control de autorización permanecen en Configuración de reportes; los controladores continúan transmitiendo el booleano persistido a procesamiento y regeneración.
- No se agregan endpoints, parámetros, permisos, entradas de usuario, almacenamiento ni migraciones. SQLite continúa en esquema 9.

---

## Control de cálculo de puntualidad 1.2.49

- La opción se persiste dentro de `settings.reports` como booleano JSON. Solo `true` exacto activa el cálculo; `false`, ausencia, `null` o cadenas como `"false"` no lo activan. En la capa HTTP, un checkbox no enviado se guarda como `false`.
- El controlador transmite el mismo booleano explícito tanto a la ejecución nueva como a la regeneración. `DepartmentSplitter` tiene fallback `false` si otro caller omite el parámetro, para evitar activar la función accidentalmente.
- Con la opción desactivada, el cálculo no se ejecuta y el servicio no reescribe la columna L. Esta conducta preserva el valor/estilo del XLSX fuente; no borra valores previos que el sistema de asistencia ya haya calculado.
- El estado efectivo también se muestra en la pantalla de carga para reducir confusiones entre un ajuste guardado y un cambio de checkbox sin guardar. No hay migración ni cambio de permisos.

---

# Revisión de seguridad 1.2.49 — Puntualidad estricta y favicon

- La subida está integrada exclusivamente en `save_branding`, operación protegida por CSRF y restringida a Administradores mediante la allowlist administrativa y la comprobación del handler.
- `BrandFavicon` acepta solo extensión original `.png` o `.ico` y contrasta el contenido. PNG exige MIME real `image/png`, dimensiones cuadradas de 16 a 512 píxeles; ICO valida firma/cabecera, tipo, conteo limitado de directorios, tamaño, offsets, dimensiones y payload PNG o DIB. Límite global 512 KB. Se rechazan SVG y MIME no coincidentes.
- El archivo se mueve a un directorio privado existente con nombre aleatorio de 24 hex y extensión controlada, permisos 0600. No se utiliza una ruta indicada por el cliente ni se expone el almacenamiento físico.
- La ruta `index.php?action=brand_favicon` solo resuelve metadata de `settings.branding.favicon_image` y `realpath` exige que el archivo sea hijo directo de la raíz privada. El MIME servido proviene del tipo validado y se acompaña de `X-Content-Type-Options: nosniff`.
- La sustitución/eliminación guarda metadata en SQLite con transacción. En rollback se purgan archivos recién creados; después del commit se eliminan los anteriores. El logo y el favicon son independientes.
- El HTML utiliza `data:,` cuando no hay icono, evitando depender de un `/favicon.ico` público o provocar un 404 automático. El icono configurado se publica en login y panel mediante URL PHP de mismo origen con hash de contenido para invalidación de caché.
- No se agregan dependencias, endpoints de filesystem ni migraciones. El directorio privado y SQLite ya forman parte del respaldo existente.
- Pendiente de ejecutar en staging IIS/PHP 8.5: upload HTTP real PNG/ICO, reemplazo, quitar, acceso público a la imagen, login sin sesión, respaldo/restauración y ACL de almacenamiento.

---

# Revisión de seguridad 1.2.47 — Validación de contenido XLSX frente a temporales PHP

- El controlador conserva la validación de extensión sobre el nombre original proporcionado por `$_FILES['report']['name']`; también comprueba el estado de la carga, tamaño, temporal legible e `is_uploaded_file()` antes de procesar.
- `DepartmentSplitter` ya no infiere el tipo de archivo a partir del sufijo de la ruta local: una carga HTTP temporal de PHP/IIS puede llamarse `.tmp` aunque su nombre original termine en `.xlsx`.
- El servicio valida el contenido real mediante `ZipArchive`, limita número de entradas y tamaño expandido, rechaza rutas internas inseguras y requiere la estructura OOXML de libro, relaciones y hoja. La eliminación del chequeo de sufijo no convierte archivos arbitrarios en XLSX aceptados.
- Se mantienen CSRF, autenticación, control de acceso, prevalidación de empleados, semanas duplicadas y validación independiente en el POST final. No se escribe ni persiste el temporal durante el preflight.
- No hay cambios en esquema SQLite, rutas de almacenamiento, permisos ni dependencias. La prueba PHP de temporal `.tmp` requiere `ZipArchive` y `DOM` y debe ejecutarse en IIS/PHP 8.5; el entorno local carece de ambas extensiones.

---

# Revisión 1.2.46 — Corrección de colisión DOM en endpoint AJAX XLSX

- El preflight utiliza `form.getAttribute('action')` en vez de `form.action`, porque el formulario contiene un control de entrada llamado `action`. Esto evita que un named property clobbering reemplace la URL con un objeto DOM y origine un POST a una ruta controlada por la conversión implícita del objeto.
- La URL continúa siendo generada por el servidor a partir de `$_SERVER['SCRIPT_NAME']`, escapada para HTML, y apunta al front controller con `page=upload`. No se acepta una URL de endpoint suministrada por un campo POST ni se introduce un destino externo.
- Se conserva `credentials: 'same-origin'`, el token CSRF existente, el control de sesión y las comprobaciones server-side para `validate_report` y `process_report`. No se muestran cuerpos HTML de error al usuario; se conservan los metadatos HTTP de diagnóstico.
- Prueba de regresión: `tests/upload-validation-action-clobber-smoke.js` modela el `form.action` que devuelve `[object HTMLInputElement]` y comprueba que el endpoint se obtiene del atributo string.
- No cambia autorización, almacenamiento, datos, esquema SQLite ni migraciones. La respuesta HTTP final debe comprobarse en IIS/PHP 8.5.

---

## Revisión 1.2.45 — Destino explícito del preflight XLSX

- El formulario de carga publica al front controller PHP definido por `$_SERVER['SCRIPT_NAME']`; evita que el navegador use como destino implícito la URL del directorio IIS cuando se usa un documento predeterminado.
- Se conserva la protección CSRF y autenticación del endpoint `validate_report`; no se amplían permisos ni se expone el cuerpo de respuestas HTML al usuario.
- Prueba estructural añadida para fijar el atributo `action` del formulario. La respuesta HTTP debe verificarse en staging bajo la ruta real de publicación IIS.

# Revisión de seguridad 1.2.44 — Identificador ID y diagnóstico de respuesta XLSX

- El validador reconoce el formato actual `Nombre` + encabezado `ID / Turno` + número de empleado en A de las filas fechadas. Los pares `Nombre`/`ID` explícitos también se aceptan. `IS` se mantiene únicamente para compatibilidad heredada; no se requiere ni se presenta al usuario.
- La respuesta AJAX continúa exigiendo sesión, CSRF, carga XLSX válida y el análisis de estructura ZIP/OOXML de solo lectura. La validación no crea departamentos, no persiste el archivo temporal y no altera SQLite.
- Si la respuesta HTTP no es JSON, el navegador solo presenta metadatos de diagnóstico (código HTTP, Content-Type y redirección); no incrusta ni muestra el cuerpo HTML potencialmente sensible.
- No se cambia la autorización, las rutas, el esquema SQLite ni el mecanismo de prevención de semanas duplicadas. SQLite permanece en esquema 9.
- El procesamiento final conserva la validación de servidor, independiente del preflight del navegador.
- Limitación: confirmar lectura integral XLSX y respuesta HTTP bajo IIS/PHP 8.5 con `ZipArchive`, `DOM` y `PDO_SQLite`; el entorno de desarrollo no dispone de esas extensiones.

---

# Revisión de seguridad 1.2.40 — Eliminación permanente y semanas duplicadas

- La acción `delete_run` está incluida en la allowlist administrativa y vuelve a comprobar `Auth::isAdmin()` en el handler. Requiere POST y CSRF; el ID de ejecución se limita a 32 caracteres hexadecimales.
- El almacenamiento se valida por raíz, nombre esperado y `realpath`; se rechazan enlaces simbólicos y elementos que no sean hijos directos del root. Los artefactos se renombran a cuarentena antes del commit y se restauran si falla la operación SQLite. La purga no sigue enlaces simbólicos.
- SQLite elimina por cascada la ejecución, referencias de semana, archivos de departamento, auditoría de correo y lotes masivos. La operación se hace dentro de `BEGIN IMMEDIATE` y no se permite si existe un lote masivo reciente (últimas dos horas) sin completar o con el comprobante final en estado `processing`. Los lotes abandonados antiguos dejan de bloquear para siempre.
- Regeneración, eliminación y reenvíos individuales comparten un archivo de bloqueo privado fuera del directorio del run, para evitar carreras y permitir renombrados en Windows/IIS.
- El prechequeo de semanas exige sesión, CSRF, XLSX HTTP upload válido y pasa por la misma validación de estructura OOXML; el año ISO y número de semana se derivan de las fechas dentro de cada bloque `Departamento`. El JSON incluye sólo periodos existentes necesarios para mostrar el bloqueo.
- El servidor vuelve a consultar antes de mover el upload, y `createRun()` comprueba dentro de `BEGIN IMMEDIATE` junto con el insert de claims, impidiendo persistencia duplicada aun si dos peticiones superan el AJAX casi al mismo tiempo.
- La migración 009 crea `report_run_weeks` con FK `ON DELETE CASCADE`, clave única por run/año/semana e índice de consulta. Permite que coexistan duplicados históricos ya existentes, pero el repositorio impide nuevos y el prechequeo informa de cada registro conflictivo.
- Riesgo operativo residual: si el proceso cae después del commit pero antes de purgar los nombres de cuarentena, la ejecución ya no aparece en SQLite pero pueden quedar artefactos privados con nombre `.zktimenet-deleting-*`; requieren limpieza administrativa fuera de la aplicación. Si la purga devuelve fallo, se registra en el log privado y la interfaz advierte al administrador.
- No se pudo ejecutar integración SQLite ni el procesamiento real de un XLSX en este entorno si faltan `pdo_sqlite`, `zip` o `dom`; deben probarse en staging IIS con PHP 8.5.

---

# Revisión de seguridad 1.2.38 — Validación previa de empleados

La validación previa es una operación de solo lectura: exige sesión activa, token CSRF, extensión XLSX y archivo recibido como upload HTTP válido; respeta el límite configurado. El lector reutiliza los validadores de estructura ZIP/OOXML (ZipArchive y DOM con `LIBXML_NONET`) del separador, lee únicamente la primera hoja y no descubre/crea departamentos ni persiste el temporal. Los valores ID/Nombre (y el formato heredado IS) se devuelven como JSON y se insertan en el modal mediante `textContent`, nunca como HTML.

El procesamiento final repite la validación en el servidor antes de crear el identificador de ejecución, copiar el original o persistir filas; no se confía en el resultado AJAX ni en el navegador. El modal bloquea el flujo y obliga a elegir un nuevo archivo corregido. No se incorporan migraciones ni cambios de permisos. SQLite permanece en esquema 8. Riesgo residual: las etiquetas IS/Nombre y los valores asociados en la columna D siguen el formato del reporte ZKTimeNet actual; los cambios del formato XLSX deben acompañarse de pruebas de fixture en staging.

---

# Revisión de seguridad 1.2.36 — Estados explícitos por canal

- La vista del historial es de solo lectura al consultar estados: resuelve los destinatarios desde SQLite y usa `Cache-Control: no-store`. No acepta del cliente direcciones, estado SMTP, canal de entrega, revisión ni ruta de archivo.
- Los dos canales solo se deciden en el servidor. `department` se usa para envíos individuales y masivos normales; `responsible` solo por el handler administrativo previamente protegido por sesión, allowlist de acciones y CSRF. El canal no se toma de un campo POST.
- `ReportRepository::updateDelivery()` valida el valor del canal y solo modifica el estado general cuando el canal es `department`. Un envío al responsable no afecta contadores generales ni métricas del histórico.
- Los skips por ausencia de direcciones, departamento deshabilitado o pendiente de configuración se escriben como eventos `skipped`; no reemplazan un envío SMTP anterior ni se consideran intentos de entrega realizados.
- Cada evento queda vinculado al ID de archivo y `output_revision`. Al regenerar se incrementa la revisión y los eventos anteriores siguen disponibles para auditoría pero no se usan para afirmar que el archivo actual fue enviado. Esto evita confundir copias anteriores y nuevas.
- Migración 007 agrega tres campos/indexado sin eliminar contenido. Los registros anteriores se clasifican con los valores por omisión `department` / revisión 1. La clasificación de canales viejos es una limitación explícita: las versiones anteriores no guardaban información que permitiera distinguir de forma fiable el botón de responsable.
- La dirección actual se valida con `FILTER_VALIDATE_EMAIL`; el envío vuelve a consultar SQLite y revalida estado, permisos, departamento y ruta segura del adjunto antes de enviar.
- Riesgo residual: un estado `Enviado` representa aceptación SMTP por el servidor de correo, no confirmación de lectura ni entrega final en bandeja del destinatario.

---


La versión 1.2.32 agrega una acción POST para enviar un Excel histórico solamente al correo de responsable configurado. La acción requiere sesión administradora y CSRF; el servidor comprueba el rol tanto en la allowlist de acciones como en el handler y en la función de entrega. El navegador solo envía el ID del archivo: el departamento, la dirección del responsable, los destinatarios y la ruta del adjunto se vuelven a resolver en SQLite. La ruta se valida con `realpath()` para exigir que permanezca bajo el directorio privado de exportaciones. No se aceptan correos ni rutas de archivo desde el cliente.

El modo de entrega dedicado construye la lista únicamente con `responsible_email`; no copia los destinatarios generales al campo `To`. Se conserva la exclusión del responsable de `Reply-To`, la entrega individual SMTP, el adjunto histórico y la auditoría mediante `updateDelivery()`. El botón solo se presenta a administradores y para departamentos habilitados, revisados y con responsable configurado; estas condiciones se vuelven a validar en el servidor. El resumen del catálogo es de solo lectura y se calcula con las filas actuales, sin nuevas consultas de escritura ni migraciones. SQLite permanece en esquema 6.

La versión 1.2.33 solo aumenta el tamaño tipográfico del resumen y elimina el contador repetido; no cambia el backend, permisos, datos ni superficie de ataque. La versión 1.2.31 solo modificó estilos de presentación y el orden de enlaces existentes en el menú lateral; no añadió endpoints ni cambió permisos o almacenamiento.

La versión 1.2.30 solo reorganiza la presentación del catálogo de departamentos. El alta/edición continúa usando `save_department`, el control de acceso de la página, CSRF, validación de `DepartmentRepository::save()` y la transacción existente. No crea endpoints nuevos, no acepta identificadores de destinatario ni rutas desde el cliente y no cambia las operaciones de borrado o distribución. Los valores colocados en atributos `data-department-*` se escapan con `Html::escape`; la lista de destinatarios se serializa con `json_encode` usando `JSON_HEX_TAG`, `JSON_HEX_APOS`, `JSON_HEX_QUOT` y `JSON_HEX_AMP` antes del escape HTML. No se exponen contraseñas, claves SMTP ni otros secretos. No hay cambio de esquema SQLite ni ampliación de privilegios.

La versión 1.2.29 fue una reorganización de presentación. La lista de usuarios conserva el acceso exclusivo a Administradores. El modal de alta/edición reutiliza `save_user`, la autorización existente, las validaciones del repositorio y CSRF; no introduce endpoints ni nuevas operaciones de escritura. Los atributos `data-user-*` se escapan con `Html::escape` y no incluyen hashes ni contraseñas. El campo contraseña permanece vacío al editar y solo se procesa cuando el administrador escribe una nueva. La política de sesión solo cambia de distribución visual; conserva almacenamiento, límites y permisos. No hay cambio de superficie de seguridad ni migración SQLite.

- La duración por inactividad se configura solo mediante la acción `save_login_policy`, incluida en la lista de acciones exclusivas de Administrador y protegida por CSRF. El valor se valida en servidor entre 0 y 10,080 minutos.
- El ajuste se guarda en la configuración `security` de SQLite. El valor ausente en instalaciones anteriores conserva el fallback de 30 minutos.
- Con valor mayor que cero, la sesión se invalida en la primera petición posterior al umbral de inactividad. Con valor 0 se desactiva únicamente ese vencimiento; la cookie es de sesión y se elimina al cerrar el navegador. Los controles `session_version`, estado, bloqueo y revocación no se desactivan.
- Para `0`, el GC nativo recibe `session.gc_maxlifetime = 2,147,483,647`; esto evita la limpieza ordinaria temprana de PHP, pero los administradores deben conservar protegida la carpeta externa `sessions`.
- Riesgo residual: un valor `0` en un equipo compartido o no bloqueado puede dejar la cuenta autenticada mientras el navegador siga abierto. También hace que PHP conserve archivos de sesión abandonados durante un periodo muy amplio, por lo que el directorio privado `sessions` podría crecer con el tiempo. Se recomienda usar un tiempo limitado en equipos compartidos y cerrar sesión al terminar.
- No hay migración SQLite, cambio de rutas ni acceso al parámetro para usuarios Nominista.

---

La versión 1.2.26 no cambia la superficie de seguridad respecto a 1.2.25; únicamente estabiliza el texto informativo de la pantalla de actualizaciones. La versión 1.2.25 incorpora el seguimiento de lotes masivos y un comprobante SMTP dirigido al correo de la cuenta que inició la operación. El endpoint exige sesión autenticada y CSRF, limita el lote al usuario y a la ejecución correspondientes, y solo usa destinatarios resueltos desde la base de datos. El comprobante se genera con eventos identificados por `batch_id`; HTML, nombres, direcciones y motivos se escapan antes de renderizar. El correo de usuario es opcional, se valida en servidor y se puede mantener desde Mi cuenta o Administración → Usuarios. La columna `users.email` es preexistente; la migración 006 crea `bulk_mail_batches` y enlaza eventos de correo sin reescribir las migraciones anteriores. La aceptación SMTP no se presenta como confirmación de entrega final.



## Regeneración de reportes y recursos OOXML

- La fuente XLSX se conserva como `source.xlsx` bajo el directorio privado de la ejecución, con permisos restrictivos. `presentation.json` almacena únicamente el nombre visible de la persona y la fecha de elaboración (no credenciales ni tokens), también con permisos restrictivos; ambos archivos se incluyen en backup privado. La acción solo la resuelve dentro de `storage_exports/{runId}` tras validar el ID hexadecimal y verificar `realpath`; no acepta rutas locales enviadas por el navegador.
- La regeneración exige Administrador y CSRF, y utiliza un bloqueo exclusivo por ejecución para impedir regeneraciones simultáneas. Genera primero en una carpeta candidata y persiste los nuevos metadatos en una transacción; solo tras el commit elimina archivos antiguos validados como descendientes de la carpeta de ejecución. Ante error previo al commit limpia solo la candidata.
- Los IDs de `report_department_files` se conservan para departamentos existentes, por lo que la auditoría `mail_events` no se pierde. Las filas obsoletas pueden retirarse con `ON DELETE SET NULL` en su referencia de archivo; el evento de envío no se elimina.
- El logotipo se resuelve desde metadatos de SQLite con `BrandLogo::resolve`, nunca desde una ruta provista por el usuario. Se valida MIME real, tamaño y dimensiones antes de copiarlo a DrawingML. Solo se admiten imágenes raster; SVG no puede introducir scripts ni contenido activo en el libro.
- La manipulación OOXML actualiza las relaciones de hoja/dibujo y `[Content_Types].xml`; el archivo original de ZKTimeNet no se modifica.
- No se añade una migración ni una nueva superficie de escritura pública. `regenerate_run_reports` está en la allowlist de acciones administrativas y usa token CSRF.

# Security review — ZKTimeNet 1.2.18 (baseline)

La versión 1.2.20 agregó carga de logotipo raster con validación de contenido, MIME y dimensiones, nombre de archivo aleatorio y almacenamiento privado fuera del DocumentRoot. La ruta `index.php?action=brand_logo` publica únicamente el recurso de marca activo para mostrarlo en el login sin autenticación; resuelve el archivo exclusivamente desde metadatos de SQLite y `BrandLogo::resolve`, nunca acepta rutas desde el cliente, devuelve MIME validado y `X-Content-Type-Options: nosniff`. La operación de carga/eliminación se mantiene protegida por sesión Administrador y CSRF. No cambia el esquema SQLite.


## Envío masivo y comprobante de soporte (1.2.25)

- `bulk_send_start`, `bulk_send_one` y `bulk_send_summary` exigen sesión autenticada y token CSRF. Cada lote tiene un ID aleatorio de 128 bits y se vincula en SQLite al usuario y a la ejecución; las consultas de lectura comprueban ambos vínculos.
- El navegador solo envía el ID del archivo para seleccionar el registro. La ruta, el nombre del adjunto, la configuración SMTP y las direcciones de envío se vuelven a resolver en el servidor.
- `mail_events.batch_id` separa los resultados de esa operación de intentos individuales o de otras ejecuciones. El comprobante consulta exclusivamente los eventos del lote y no adjunta los Excel ni el ZIP.
- El correo del usuario se valida y normaliza en `UserRepository`; se permite dejarlo vacío. Cada usuario solo puede editar su propio correo; la edición de otras cuentas sigue restringida a Administradores.
- El comprobante escapa los valores dinámicos para HTML y limita motivos externos a 500 caracteres al registrar incidencias comunicadas por el navegador. El mensaje de soporte no afirma que el correo haya llegado o sido leído, solo que el servidor SMTP aceptó o rechazó cada destinatario.
- La migración 006 usa transacciones y claves foráneas. La migración manager crea un respaldo automático de SQLite antes de aplicarla.

## S-02 — Bloqueo persistente de cuentas

- La política de bloqueo se almacena en `settings` y se administra exclusivamente mediante acciones de administrador con CSRF. Valores iniciales: 5 fallos y 10 minutos; los límites configurables son 3–20 intentos y 1–1,440 minutos.
- Los contadores y `locked_until` se guardan en SQLite por usuario. El incremento de fallos y la activación del bloqueo ocurren en una sola sentencia SQL condicional para evitar perder incrementos concurrentes.
- Un bloqueo activo rechaza incluso una contraseña correcta. Al expirar, el siguiente intento reinicia el contador. La actualización de login exitoso comprueba bloqueo y versión en el mismo `UPDATE`, de forma que un login concurrente no pueda borrar el bloqueo recién aplicado. La UI permite que un administrador desbloquee otra cuenta, sin filtrar por rol; también incluye a otros administradores.
- Bloqueo/desbloqueo incrementa `session_version`, por lo que las sesiones previas de esa cuenta dejan de ser válidas.

## S-03 — Endurecimiento de sesión y confianza de proxy

- Se habilita `session.use_strict_mode`, `session.use_only_cookies`, `session.use_trans_sid=0`, cookies HttpOnly y SameSite=Lax; el ID se regenera al autenticar y al elevar una sesión heredada.
- `Auth::refresh()` consulta en cada petición el usuario activo, el bloqueo y `session_version`. Los cambios de contraseña, rol, estado, bloqueo o desbloqueo revocan las sesiones anteriores.
- No se confía en `X-Forwarded-Proto` de clientes directos. Solo se considera HTTPS reenviado cuando `REMOTE_ADDR` coincide exactamente con una IP válida de `ZKTIME_TRUSTED_PROXIES`; el operador debe declarar las IP reales de los proxies TLS.
- **Nota de trazabilidad:** el archivo `SECURITY-REVIEW.md` incluido en la base 1.2.16 no contenía la descripción original del hallazgo identificado como S-03. Esta entrega corrige los riesgos de sesión y proxy identificados en el código; confirmar el texto original del hallazgo sigue siendo necesario para certificar equivalencia exacta con el reporte externo.

## S-05 — Credencial administrativa predefinida

- Se conserva la corrección de 1.2.16: `config/app.php` no contiene `admin_password_hash` ni usuario/contraseña predeterminados para instalaciones nuevas. El instalador solicita la contraseña y genera el hash con `password_hash()`; solo lo entrega en memoria a la migración histórica 003.
- Las instalaciones existentes con esquema 3/4 conservan sus credenciales y datos; las bases en esquema 5 aplican la migración 006 de lotes de correo. 1.2.25 reutiliza `users.email`, ya existente desde la migración 001, y no reescribe las migraciones históricas.

## Respaldo y restauración

- Los archivos ZIP se validan antes de extraer: cantidad de entradas, límite comprimido/expandido, rutas relativas seguras, rechazo de enlaces simbólicos, manifiesto único, tamaño real de cada stream y SHA-256.
- La base incluida debe pasar `PRAGMA integrity_check`, coincidir con el esquema del manifiesto y contener al menos un administrador activo. `app.key` debe ser exactamente 32 bytes.
- La restauración exige administrador, CSRF y confirmación de su contraseña actual; libera el lock de sesión PHP antes de adquirir el bloqueo exclusivo de mantenimiento y crea un backup previo automático para rollback. Al terminar incrementa `session_version` en todas las cuentas restauradas para invalidar sesiones del estado anterior y del propio backup.
- La descarga del ZIP exige POST con CSRF. El ZIP contiene `app.key` y la base con hashes de contraseñas; no se cifra con contraseña propia. El sistema muestra esta advertencia para que el archivo se guarde en un volumen/destino cifrado y solo con acceso autorizado.
- `config/app.php` y `config/local.php` se adjuntan como referencias y no se ejecutan ni sobrescriben al restaurar. Se limita la restauración a la misma versión de aplicación y ruta raíz de datos.

## Alcance de validación 1.2.18

- `php -l` en los 55 archivos PHP.
- 25 suites JavaScript smoke aprobadas.
- Prueba PHP de confianza de proxy HTTPS aprobada; también smoke de errores privados, firma y SMTP.
- Se agregan `tests/account-lockout-smoke.php` y `tests/configuration-backup-smoke.php` para ejecutar funcionalmente con PDO_SQLite y ZIP en el servidor objetivo.
- En este contenedor PHP es 8.4.24 (la aplicación requiere 8.5+) y faltan `pdo_sqlite`, `zip` y `dom`; por esa razón no se pudieron ejecutar aquí los tests funcionales SQLite/ZIP ni validar IIS/FastCGI real. Una comprobación independiente con SQLite de Python validó la lógica SQL del bloqueo y la revocación de sesiones, pero no reemplaza la prueba PHP.

---

# Security review — ZKTimeNet 1.2.14 (histórico)

## Correcciones S-06 y S-07

### S-06 — Mensajes de error técnicos
- Los fallos de inicialización, conexión a SQLite, login, envío SMTP, endpoints JSON y acciones POST se registran con una referencia y no exponen rutas físicas ni trazas al navegador.
- Los mensajes de validación deliberados y CSRF continúan siendo visibles para que el usuario pueda corregir su operación.
- Se agrega `ErrorLogger`, con almacenamiento bajo `storage_private/logs`, rotación de 5 MiB y redacción de patrones comunes de secretos. Si la ruta privada no está disponible o apunta al DocumentRoot, no crea el log en una ubicación pública y recurre al error log del servidor sin volcar el mensaje original.
- `display_errors` se desactiva para peticiones HTTP y `log_errors` se activa; PHP dirige los errores nativos a `php-error.log` privado cuando el directorio de datos está disponible.

### S-07 — Acceso HTTP directo a bootstrap.php
- `bootstrap.php` comprueba un marcador de inclusión establecido únicamente por los puntos de entrada autorizados `index.php`, `login.php` y `logout.php`; las peticiones HTTP directas reciben 404 sin contenido. CLI permanece disponible.
- IIS bloquea el segmento `bootstrap.php` mediante Request Filtering; Apache lo bloquea con una regla explícita. Las inclusiones PHP internas no son afectadas por esos filtros HTTP.

## Alcance de validación
- Validación estática PHP/JavaScript, pruebas unitarias de ErrorLogger, comprobaciones de guardia, autoload y reglas IIS/Apache.
- No se sustituye la prueba de despliegue IIS/PHP 8.5 ni una prueba de penetración dinámica.

---

## Release 1.2.13 — Iconografía local

- Iconos SVG generados por helper con lista blanca estática; no se interpolan valores del usuario en SVG.
- No se cargan fuentes, scripts ni iconos desde CDN.
- SVG inline declarativo, sin scripts ni controladores de eventos.
- La salida de iconos es constante para los nombres permitidos y usa `currentColor`.

## Release 1.2.13

- Se elimina el confirm dialog redundante del botón de envío masivo. El modal existente conserva la confirmación explícita mediante **Iniciar envío**; no se debilitan CSRF, sesión ni autorización del endpoint `bulk_send_one`.
- No hay cambios en endpoints, permisos, destinatarios ni manejo de archivos.

## Release 1.2.9

- El listado completo de ejecuciones se omite en la vista de detalle para reducir confusión; no cambia autorización ni disponibilidad de descargas.
- No se modifican rutas públicas, tokens ni almacenamiento.

## Revisión 1.2.8 — Etiqueta de tema

- Cambio exclusivamente de presentación: agrega una etiqueta visible junto al selector de tema en el encabezado y login.
- No modifica autenticación, permisos, cookies, almacenamiento, endpoints ni procesamiento de reportes.
- La preferencia continúa almacenándose en la cookie `zk_personal_theme` con el mismo alcance y atributos existentes.

## Revisión 1.2.6 — Visibilidad de configuración por rol

- El panel renderiza enlaces SMTP y esquema SQLite solamente cuando `Auth::isAdmin()` es verdadero.
- La autorización del backend permanece en vigor; ocultar los enlaces no sustituye los controles de acceso.
- El acceso de Nominista al catálogo de departamentos y destinatarios se conserva.

## Revisión 1.2.5 — Texto de instrucciones

- Cambio exclusivamente de texto estático en la vista autenticada de carga.
- No se incorporan enlaces, parámetros, HTML externo ni nuevas rutas.
- No se modifican controles de acceso, procesamiento de archivos, almacenamiento ni SMTP.

## Revisión 1.1.4

- La alerta principal solo presenta conteos de configuración; no expone direcciones de correo ni datos personales.
- El ajuste de columnas solo modifica metadatos OOXML de presentación de la copia de cada departamento; no cambia valores de celdas, fórmulas ni relaciones.
- Sin nuevos endpoints ni cambios de permisos, autenticación o almacenamiento.

# Revisión de seguridad — ZKTimeNet 1.2.5

- Los datos de branding se validan por campos, no vacíos y límites de longitud; se eliminan caracteres de control antes de persistir.
- Todos los valores de branding que se muestran en HTML pasan por `Html::escape()`.
- Las modificaciones requieren sesión autenticada y token CSRF.
- La identidad visual se guarda como JSON en la tabla `settings`; no se usa para construir rutas, consultas SQL dinámicas ni atributos sin escapar.
- El archivo de datos SQLite, llave SMTP y reportes permanecen fuera de la raíz web.
- Se conservan los controles de versión de esquema, checksum de migración, ACL y protección de sesión de 1.0.5.
- Esta recomendación correspondía al mecanismo anterior de contraseña compartida. En 1.2.16 el asistente crea una cuenta individual con contraseña elegida por el administrador; se mantienen HTTPS y la restricción LAN/VPN.


## Revisión 1.0.7 — Envío desde historial

- La acción de envío se procesa exclusivamente por POST autenticado y protegido por CSRF.
- El identificador de archivo es validado como entero y el registro se recupera desde SQLite; no se acepta una ruta ni una lista de correos desde el cliente.
- Los destinatarios se obtienen desde el repositorio del servidor y se revalidan al momento del envío.
- La ruta relativa del XLSX se resuelve con `realpath()` y se exige que quede bajo la raíz privada de exportaciones.
- Solo se adjunta el archivo del departamento. No se permite elegir adjuntos desde la petición.
- Los errores de destinatario y los resultados parciales se escriben en `mail_events`; no se sobrescriben eventos anteriores.
- El envío depende de los límites SMTP y sigue requiriendo pruebas operativas con el servidor de correo real.


## Reply-To múltiple (1.0.8)

- Lista limitada a 50 direcciones, cada una validada con `FILTER_VALIDATE_EMAIL` y longitud máxima de 254 bytes.
- Los valores se separan por coma, punto y coma y espacios/saltos de línea; se deduplican en minúsculas.
- El transporte SMTP vuelve a validar los valores antes de generar encabezados y rechaza CR/LF en entradas individuales.
- El encabezado se pliega entre direcciones; los correos nunca se concatenan sin validación.
- Los destinatarios de departamento se agregan solo a Reply-To, nunca a To/Cc/Bcc. Cada correo sigue enviándose de manera individual.
- La casilla viene activada por defecto incluso en configuraciones antiguas donde todavía no existe la clave.

## Corrección SMTP/MIME (1.0.9)

Se corrige la normalización CRLF del transporte SMTP. Los encabezados RFC 5322 y las partes MIME ahora conservan sus separadores, por lo que los clientes de correo pueden interpretar el asunto, el cuerpo y el adjunto XLSX. La prueba `tests/smtp-reply-to-smoke.php` valida el MIME completo y el payload Base64. No requiere migración SQLite ni cambios de configuración.

La corrección elimina la alteración de line endings. Mantener pruebas de envío real en staging al cambiar servidor SMTP, TLS o filtros del proveedor.

## 1.1.2 — Retención y lote manual
- El endpoint AJAX `bulk_send_one` exige sesión autenticada y token CSRF. El ID del archivo se vuelve a resolver en SQLite; no acepta ruta, dirección ni destinatarios enviados por el navegador.
- El servicio obtiene destinatarios activos del catálogo, valida ruta del XLSX contra la raíz privada de exportaciones y envía un adjunto por departamento.
- El lote opera secuencialmente; no expone destinatarios a otros departamentos y no entrega el ZIP general por correo.
- La retención automática de exports fue desactivada; `cleanup` se limita a archivos temporales de carga.


## 1.1.2 — Interfaz de distribución manual

- El formulario principal ya no acepta una bandera de envío automático; el envío se inicia únicamente desde acciones autenticadas del historial.
- El envío masivo sigue validando CSRF y sesión por cada departamento.
- El atributo HTML `hidden` se hace efectivo con una regla de mayor prioridad para prevenir controles de envío con estados visuales contradictorios.


## Revisión 1.1.3

- Destinatarios de entrega deduplicados por dirección normalizada antes de generar mensajes individuales.
- Responsable incluido explícitamente como destinatario del adjunto; excluido de Reply-To para evitar auto-respuesta.
- No se agregan destinatarios mediante encabezados compartidos: cada destinatario recibe transacción individual.
- Información técnica de runtime removida de chrome público/autenticado ordinario y disponible únicamente en el área administrativa de Actualizaciones.


## Revisión 1.2.0 — Identidad y control de acceso

- Contraseñas de usuarios protegidas con `password_hash()`/`password_verify()`; nunca se devuelven ni muestran desde el repositorio.
- Usuario normalizado y validado mediante allowlist; rol limitado a `admin` o `nominista`.
- `Auth::refresh()` vuelve a leer rol, nombre y estado activo desde SQLite en cada petición; las cuentas desactivadas no conservan acceso.
- `Auth::canAccessPage()` limita noministas a Operación y Departamentos. Las operaciones administrativas se verifican de nuevo en el backend POST; la navegación oculta no es el único control.
- Acciones de gestión de usuarios y migraciones exigen sesión de administrador y CSRF. No se permite desactivar al último administrador activo ni la propia cuenta desde el formulario de activación.
- Las cuentas se desactivan en lugar de borrarse para mantener integridad de `report_runs.created_by` y trazabilidad histórica.
- En versiones anteriores a 1.2.16 la transición desde v2 aceptaba un hash predefinido temporal. En 1.2.16 las bases esquema 1/2 pasan por el asistente, que respalda SQLite y solicita una nueva contraseña antes de aplicar la migración 003.
- El cambio de nombre de archivo valida caracteres reservados y extensión `.xlsx`; solo actualiza metadato del reporte.
- Pruebas de seguridad pendiente: prueba de integración en PHP 8.5 + PDO_SQLite en IIS, incluyendo intentos de acceso directo nominista a cada acción administrativa.


## Revisión 1.2.2 — Descubrimiento seguro y contraseña propia

- Las etiquetas descubiertas proceden del XLSX y se validan (no vacías, máximo 160 bytes), se insertan mediante parámetros PDO y se almacenan deshabilitadas y pendientes. No se habilita distribución de una etiqueta recibida desde el archivo sin aprobación del administrador.
- Los departamentos deshabilitados y pendientes generan Excel para preservar la información, pero el envío individual y masivo revalidan `enabled` y `needs_configuration` en el servidor antes de leer o adjuntar el archivo.
- Las acciones de envío no confían en banderas de habilitación proporcionadas por el navegador; vuelven a resolver el estado del departamento desde SQLite.
- El cambio de contraseña propio es POST con CSRF, requiere usuario activo, verifica la contraseña actual mediante `password_verify()`, valida longitud/confirmación, rechaza reutilizar la contraseña actual y persiste un hash.
- El perfil Nominista recibe acceso a `account` para cambiar su propia contraseña; la allowlist de páginas y la lista de acciones administrativas siguen restringiendo SMTP, identidad, usuarios y migraciones al Administrador.
- La migración 004 agrega `needs_configuration` con `DEFAULT 0`; conserva las áreas ya existentes.
- Pruebas end-to-end de IIS/PHP 8.5 y SMTP real siguen pendientes de ejecución en el servidor destino.

## Revisión 1.2.3 — Firma de correo y ayuda

- La imagen de firma solo acepta PNG/JPEG/GIF/WebP detectados por `getimagesize`, con límite de 2 MB y dimensiones máximas; SVG y HTML se rechazan para evitar contenido activo.
- El nombre de archivo de almacenamiento es aleatorio y se resuelve mediante allowlist estricta dentro de `storage_private`; la ruta no se acepta desde la petición ni se publica directamente.
- La vista previa exige autenticación Administrador, valida el archivo mediante `SignatureImage::resolve`, emite `X-Content-Type-Options: nosniff` y transmite el MIME reconocido.
- La imagen va codificada en Base64 como parte MIME `inline` con CID fijo y está anidada en `multipart/related`; el Excel sigue siendo un adjunto separado dentro de `multipart/mixed`.
- La ayuda es contenido estático de la vista, dividido por rol de sesión. No concede permisos ni abre endpoints nuevos.
- No se añadieron extensiones PHP, librerías ni servicios externos.

Pruebas de la versión 1.2.3: `tests/signature-image-smoke.php` valida la resolución privada y rechaza traversal/formatos no permitidos; `tests/smtp-reply-to-smoke.php` valida la estructura MIME de imagen CID inline y XLSX adjunto. El mensaje también fue parseado con un parser MIME independiente.



## Revisión 1.2.4 — Acciones de usuarios y tablas

- Se conserva el control Habilitar/Deshabilitar únicamente para cuentas distintas de la sesión autenticada. El controlador y el repositorio validan que el usuario actual no pueda cambiar su propio estado.
- Se conserva el control para no deshabilitar al último Administrador activo.
- Los `<td>` con acciones mantienen `display:table-cell`; los controles se distribuyen dentro de un contenedor interno. Esto evita romper el algoritmo de tabla y no cambia autorización ni datos.
- No se incorporan dependencias, rutas nuevas, cambios de esquema ni permisos de almacenamiento.
## 1.2.36

Los cambios de esta versión son de presentación y claridad de trazabilidad. Se mantienen permisos de administrador para el envío exclusivo al responsable, CSRF, consultas preparadas y restricciones de almacenamiento privado. No se agregan rutas ni permisos nuevos. Validar el flujo SMTP en staging.
