# Actualización 1.2.66 — salida PDF y permisos

1. Realiza un respaldo completo del directorio de datos y de la carpeta de aplicación. Conserva SQLite junto con `private/app.key`; ambos son necesarios para recuperar contraseñas cifradas.
2. Despliega los archivos de la versión 1.2.66 en IIS.
3. Inicia sesión como administrador y ejecuta la migración 010 desde Administración del sistema. Verifica que el esquema quede en 10/10.
4. Revisa Administración del sistema → Permisos y restricciones de PDF. Copiar texto e imágenes y extracción accesible están permitidos por defecto.
5. Genera un XLSX de prueba con varios departamentos, descarga el ZIP PDF, abre varios documentos, comprueba autor, paginación, copia e impresión y prueba un envío SMTP.
6. Para aplicar cambios de permisos a una ejecución histórica, regenera sus reportes desde Historial. Debe conservarse el XLSX original de esa ejecución.

Requisitos: PHP 8.5+, PDO_SQLite, ZIP, DOM y OpenSSL. No se necesita Composer, Office ni LibreOffice.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.59

## Actualización a 1.2.59

Esta versión corrige la leyenda de colores del Excel departamental. La 1.2.58 dependía de que `Instrucciones:`, `Tiempo tarde en rojo` y `Tiempo antes en verde` ya existieran en el XLSX de origen; el TimeCardReport usado no contiene esas celdas, por eso la leyenda no salía. Ahora ZKTimeNet la genera directamente cuando **Configuración → Configuración de reportes → Tarde / Temprano** está activado.

La leyenda aparece inmediatamente antes de **Realizado por:** con `Tiempo tarde en rojo` en rojo y `Tiempo antes en verde` en verde. Al desactivar la regla, no se inserta esa fila. No se modifican los valores/estilos originales de la columna si el cálculo está apagado.

Antes de actualizar, descarga un respaldo desde **Sistema → Administración del sistema**. Reemplaza únicamente archivos de aplicación y conserva `config/local.php` y los datos persistentes (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). No borres ni modifiques la base SQLite.

En staging IIS/PHP 8.5, genera un Excel con la regla activada y verifica la leyenda coloreada inmediatamente antes de `Realizado por:`. Después desactiva la regla, genera otro Excel y comprueba que no aparezca la leyenda y que los valores/formatos originales se mantengan. Comprueba además que sigan correctos el logotipo, el subtítulo Semana/fechas, el nombre de pestaña y el pie de página.

La aplicación continúa en esquema SQLite 9, sin migraciones ni dependencias nuevas. La aceptación XLSX integrada requiere `DOM` y `ZipArchive` activos en IIS/PHP 8.5.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.58

## Actualización a 1.2.58

Esta versión ajusta la presentación del XLSX y la trazabilidad del envío, sin cambiar el esquema SQLite (sigue en 9, no hay migración):

- La fila explicativa `Instrucciones: Tiempo tarde en rojo / Tiempo antes en verde` se conserva solo cuando **Configuración → Configuración de reportes → Tarde / Temprano** está activado. Al desactivarlo se retira esa fila, sin borrar ni recalcular los valores y estilos existentes de la columna.
- La pestaña de cada libro ahora usa la base del nombre del archivo (por ejemplo, `Semana45_CAPITAL_HUMANO`). Excel limita el nombre de pestaña a 31 caracteres; las bases más largas se recortan de forma segura.
- El estado del responsable se registra a partir del resultado SMTP de la misma operación. No se envía un correo adicional. El historial también reconoce envíos masivos históricos al responsable cuando su dirección exacta figura en la evidencia del envío general.

Antes de actualizar, descarga un respaldo desde **Sistema → Administración del sistema**. Reemplaza únicamente archivos de aplicación y conserva `config/local.php` y los datos persistentes (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). No borres ni modifiques la base SQLite.

En staging IIS/PHP 8.5, prueba un reporte con el cálculo Tarde/Temprano activado y otro desactivado; confirma que la leyenda solo aparezca en el primero, que la pestaña siga el nombre del XLSX y que se conserven valores, fórmulas, formatos, logotipo y el texto de semana/fechas. Después realiza un envío masivo de prueba: confirma un correo por destinatario (incluido el responsable), que el Historial muestre el canal responsable enviado y que el comprobante/contador general no duplique al responsable.

La validación completa de generación OOXML/PDO/SMTP requiere IIS/PHP 8.5 y las extensiones `dom`, `zip` y `pdo_sqlite`; no se afirma que esa integración se haya ejecutado en el entorno de construcción.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.56

## Actualización a 1.2.56

Esta versión elimina la imagen PNG horizontal del encabezado de los Excel departamentales. En `TimeCardReport(1).xlsx` la imagen se identifica como `Picture 1` y está anclada en A3; era la que dibujaba la franja negra. El generador retira exclusivamente ese anclaje DrawingML. No borra el subtítulo **Semana · fecha inicial al fecha final**, que permanece en las celdas de la hoja. Tampoco modifica el logotipo, otras imágenes, datos, horarios, cálculos, bordes ni formatos.

La versión 1.2.56 corrige y sustituye el intento de 1.2.55: ya no modifica `sheetView/pane` ni elimina inmovilizaciones de la hoja. SQLite continúa en esquema 9; no hay migración.

Realiza un respaldo desde **Sistema → Administración del sistema**, reemplaza los archivos de aplicación y conserva `config/local.php` y el directorio de datos persistentes (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). En staging, procesa un reporte basado en `TimeCardReport(1).xlsx` y confirma que no aparezca la franja y que sí se vea el texto de semana/fechas inmediatamente debajo del título, junto con el logotipo y el resto del reporte.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.55 (histórica)

La versión 1.2.55 intentó retirar la franja como si fuera una inmovilización horizontal. Esa hipótesis fue incorrecta. Usa la versión 1.2.56 para retirar la imagen real del encabezado.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.54

## Actualización a 1.2.54

Esta versión agrega una herramienta manual para optimizar/compactar SQLite desde **Sistema → Administración del sistema**. Solo los Administradores pueden iniciarla. La aplicación espera el fin de solicitudes web activas, comparte el bloqueo de esquema con las migraciones, exige suficiente espacio temporal y crea un respaldo ZIP completo antes de ejecutar `VACUUM`. El respaldo se conserva en la carpeta `backups` con el sufijo `pre-optimization`; contiene información sensible (SQLite, hashes de cuentas, `app.key`, configuración privada y archivos permanentes), por lo que debe mantenerse protegido.

La compactación no elimina ejecuciones, empleados, usuarios, departamentos, correos ni otros registros lógicos. Reconstruye el archivo físico para recuperar páginas libres. Antes y después verifica `PRAGMA integrity_check`, compara el número de filas de todas las tablas y comprueba que el esquema conserve su versión. Si el sistema está ocupado, la base no pasa integridad, hay migraciones pendientes, falta espacio o no se puede generar el respaldo, no ejecuta la compactación. El cálculo de espacio libre es conservador: al menos 32 MiB y aproximadamente dos veces el tamaño del archivo SQLite principal más 16 MiB, además del espacio que requiera el ZIP de respaldo.

No requiere migración: SQLite sigue en esquema 9. No cambia `config/local.php`, `private/app.key` ni las rutas de datos. Actualiza los archivos de aplicación y conserva el directorio persistente completo. Después de actualizar, abre **Sistema → Administración del sistema**, revisa las métricas y utiliza **Crear respaldo y optimizar SQLite** únicamente cuando tenga sentido recuperar espacio.

La operación puede tardar dependiendo del tamaño de la base y del disco. `set_time_limit(0)` elimina el límite de ejecución PHP, pero la configuración de FastCGI/IIS puede tener su propio timeout; en bases grandes debe ajustarse para permitir que termine. Mantén acceso administrativo y no reinicies IIS durante el proceso. Si la operación falla después de crear el respaldo, consulta el mensaje y conserva el ZIP `pre-optimization`.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.53

## Actualización a 1.2.53

Esta versión corrige la propagación de la opción Tarde / Temprano al generador de cada Excel por departamento. No requiere migración: SQLite permanece en esquema 9. Realiza un respaldo desde **Sistema → Administración del sistema**, reemplaza los archivos de aplicación conservando `config/local.php` y el directorio de datos persistentes, y verifica en **Configuración → Configuración de reportes** la opción deseada. En staging, procesa un XLSX con la opción activada y otro con la opción desactivada; comprueba también una regeneración desde Historial.

La navegación **Sistema → Administración del sistema** reúne las preferencias generales (incluida la zona horaria), mantenimiento, estado, diagnóstico y respaldos. El selector de zona horaria utiliza la lista generada por el runtime PHP y conserva el modo **Usar la zona horaria de PHP (php.ini)**.

No reemplaces `config/local.php` ni el directorio de datos. No hay nueva migración ni cambio de dependencias. Esta entrega parte de la línea de código IIS local disponible (base derivada del ZIP 1.2.42), por lo que no incorpora el módulo de transferencia CSV de departamentos mencionado en un HANDOFF independiente de 1.2.43.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.52

## Actualización a 1.2.52

Esta versión integra **Configuración general** en **Sistema → Administración del sistema**, donde se administran la zona horaria, el estado de la aplicación, mantenimiento, actualizaciones, diagnóstico, respaldos y recuperación. La navegación anterior **Configuración general** ahora redirige a la página consolidada. El valor predeterminado es **Usar la zona horaria de PHP (php.ini)**. Si no existe una preferencia guardada, ZKTimeNet deja activa la zona que PHP obtuvo de `date.timezone` en el `php.ini` del PHP FastCGI de IIS. Un Administrador puede elegir una zona específica desde la lista que genera el propio PHP con `DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)`; no hay una lista estática ni dependencia externa. Para regresar a PHP, selecciona nuevamente la primera opción.

La selección explícita se guarda en `settings.system.timezone` dentro de SQLite y se aplica al inicio de cada solicitud, una vez disponible la base de datos. No modifica el archivo `php.ini` ni la zona del sistema operativo. La zona aplicada controla los timestamps de logs, historial, procesamiento, correo y respaldos; no altera las horas que ya vienen en el XLSX fuente. No requiere migración: SQLite permanece en esquema 9.

Para este entorno, el `php.ini` puede conservar `date.timezone = America/Hermosillo`; si se elige otra zona en Configuración general, esa preferencia tendrá precedencia dentro de ZKTimeNet desde **Administración del sistema → Preferencias generales → Fecha y hora**. Recuerda que IIS/FastCGI puede utilizar otro `php.ini` distinto del PHP CLI.

Actualiza los archivos de aplicación y conserva `config/local.php` y el directorio de datos persistentes (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). No sobrescribas ni elimines la base SQLite. Después inicia sesión como Administrador, abre **Sistema → Administración del sistema** y confirma la zona activa en la sección **Preferencias generales → Fecha y hora**.

## Referencia histórica: actualización a 1.2.50

La versión incorpora la administración de **Favicon / icono de la pestaña** en **Configuración → Identidad visual**. El Administrador puede cargar, reemplazar o quitar un icono en formatos PNG o ICO (máximo 512 KB; PNG cuadrado de 16 a 512 px). No se admite SVG. El archivo se almacena fuera del DocumentRoot, dentro del directorio privado, y se entrega mediante `index.php?action=brand_favicon` con tipo MIME y `nosniff` controlados. La configuración se guarda en `settings.branding.favicon_image`; no se requiere migración y SQLite continúa en esquema 9.

También corrige el control de puntualidad: solo el booleano JSON `true` habilita el cálculo personalizado. Para desactivarlo, entra en **Configuración → Configuración de reportes**, desmarca **Calcular automáticamente Tarde / Temprano** y pulsa **Guardar configuración**. La pantalla **Cargar reporte** no muestra un indicador adicional del estado de esta opción. El ajuste se administra únicamente en **Configuración → Configuración de reportes**. Desactivado significa que no se ejecuta el cálculo nuevo ni se modifica la columna L; se conservan los valores y colores del XLSX fuente. Por tanto, cualquier valor que ya venga desde ZKTimeNet seguirá visible. Los reportes existentes del Historial no cambian automáticamente; usa **Regenerar reporte** para volver a generarlos con la configuración vigente.

Cuando no hay icono configurado, el HTML desactiva la solicitud automática a `/favicon.ico`; al configurar uno, se utiliza la ruta PHP pública también en la pantalla de login. La función de carga, reemplazo y eliminación está sujeta a CSRF y al rol Administrador. El respaldo existente incluye los archivos privados y la base SQLite.

Antes de actualizar, descarga un respaldo desde **Sistema → Administración del sistema**. Reemplaza los archivos de aplicación y conserva `config/local.php` y el directorio de datos persistentes (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). Después inicia sesión, verifica el ajuste de puntualidad en **Configuración → Configuración de reportes**. Prueba una ejecución de staging con la opción activada y otra desactivada; compara la columna L con el XLSX original. Después entra a **Configuración → Identidad visual**, carga el favicon y revisa la pestaña del navegador y la pantalla de acceso. Prueba también reemplazarlo y quitarlo.

**Compatibilidad de base de código:** este paquete deriva del ZIP 1.2.42 recibido originalmente y conserva las correcciones descritas hasta 1.2.47. No contiene el módulo CSV de transferencia masiva de departamentos mencionado en otro HANDOFF 1.2.43. No lo utilices para sustituir una instalación que ya dependa de ese módulo sin integrar primero su código.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.46

## Actualización a 1.2.46

Esta versión corrige la URL de la validación previa del XLSX. El formulario tiene un control oculto `name="action"`, por lo que acceder a `form.action` puede devolver el propio `HTMLInputElement` en lugar del atributo URL. El navegador convertía ese objeto en `[object HTMLInputElement]` y hacía un POST a una ruta inexistente. La validación ahora utiliza `form.getAttribute('action')` para obtener la URL real del front controller.

La actualización conserva el `action` explícito basado en `$_SERVER['SCRIPT_NAME']`, mantiene el POST a `index.php?page=upload` y no cambia los parámetros de procesamiento ni el esquema SQLite 9. La versión 1.2.45 ya tenía dicho atributo, pero seguía leyendo `form.action`; este acceso quedaba sombreado por el hidden input `name="action"`, por lo que el arreglo anterior era incompleto. Los recursos estáticos usan `v=1.2.46`.

**Verificación importante en el sitio IIS:** después de sustituir los archivos de la aplicación, abre nuevamente la pantalla de carga y comprueba en el código HTML/Network que `assets/app.js?v=1.2.46` sea la versión solicitada. La solicitud `validate_report` debe dirigirse a `.../index.php?page=upload`, devolver HTTP 200 y `Content-Type: application/json`. Si todavía aparece `v=1.2.44` o `v=1.2.45`, la página sigue sirviendo una versión anterior de `views/layout.php` o una salida PHP antigua; no continúes interpretando ese resultado como prueba del código 1.2.46.

Antes de sustituir archivos, descarga un respaldo desde **Sistema → Administración del sistema**. Conserva intactos `config/local.php` y el directorio privado de datos (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). No requiere migración.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.45

## Actualización a 1.2.45

**Aviso de compatibilidad:** este ZIP se construyó sobre el código 1.2.42 adjuntado en esta conversación. El HANDOFF separado describe una funcionalidad CSV de departamentos que no está en ese ZIP; este paquete no la contiene. No lo uses para sustituir una instalación que ya tenga la importación/exportación CSV de departamentos. Para conservarla se necesita integrar el cambio de puntualidad sobre el código fuente real que la incluya.

La versión 1.2.45 corrige la URL de envío del preflight XLSX: el formulario ahora publica directamente al `index.php` detectado por `$_SERVER['SCRIPT_NAME']`, incluso cuando el sitio se abre mediante la URL del directorio y IIS utiliza `index.php` como documento predeterminado. Mantiene `page=upload` y el endpoint `validate_report`. No requiere migración; SQLite continúa en esquema 9. Los recursos estáticos usan `v=1.2.45`.

La versión 1.2.44 corrige la identificación de empleado en la validación previa XLSX: **ID es el número de empleado** en las filas de asistencia; no se exige una columna IS. Se conserva compatibilidad con el rótulo IS de archivos heredados. Si IIS devuelve una respuesta no JSON, el navegador muestra estado HTTP, tipo de contenido y redirección para orientar el diagnóstico. No requiere migración; SQLite permanece en esquema 9.

La versión 1.2.43 añadió **Configuración → Configuración de reportes**, donde un Administrador puede activar o desactivar el cálculo de la columna **Tarde / Temprano**. Se activa por defecto en instalaciones existentes. Compara la primera entrada de cada fecha contra el inicio del turno entre paréntesis, muestra retrasos en rojo y anticipaciones en verde, y se ejecuta tanto al procesar como al regenerar. No requiere migración SQLite; conserva el esquema 9.

Antes de sustituir archivos, descarga un respaldo desde **Sistema → Administración del sistema**. Conserva intactos `config/local.php` y el directorio privado de datos (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`). Después inicia sesión como Administrador, revisa **Configuración → Configuración de reportes** y prueba un XLSX en staging. Los reportes existentes solo adoptan el cálculo nuevo cuando se regeneran.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.42

## Actualización a 1.2.42

Esta versión etiqueta el contador de ejecuciones del historial como **Total de reportes** y muestra el total global almacenado en SQLite, no solamente las 200 filas recientes visibles. No requiere migración: SQLite permanece en esquema 9. Los recursos estáticos usan `v=1.2.42`. Reemplaza los archivos de la aplicación conservando `config/local.php` y el directorio de datos persistentes.

## Referencia funcional introducida en 1.2.40

Esta versión agrega el identificador visual compacto `YYWW` para las semanas ISO. No requiere migración: SQLite permanece en esquema 9 y conserva el año ISO completo junto con la semana de dos dígitos como clave persistente. El código corto se calcula para presentación; nunca se utiliza como clave única porque podría repetirse cada siglo. Por ejemplo, `2644` identifica visualmente la semana ISO 44 de 2026, pero la base conserva `2026` + `44`. El historial muestra también la etiqueta completa `2026-W44`. Para un periodo multi-semana presenta una lista de códigos y etiquetas completas, incluidos los cruces de año ISO. No es necesario ejecutar una migración nueva ni modificar la base al actualizar desde 1.2.39.


La funcionalidad de eliminación permanente, bloqueo de semanas duplicadas y validación de empleados sin departamento se incorporó en 1.2.39 mediante la migración 009. Si tu instalación viene de una versión anterior a 1.2.39, revisa la sección histórica correspondiente más abajo para aplicar esa migración. La versión 1.2.40 no agrega cambios de esquema.

Al pulsar **Procesar reporte**, el navegador envía el XLSX a una validación previa del servidor. Se lee **Nombre** y el número de empleado **ID**: en TimeCardReport, el encabezado es `ID / Turno` y el número aparece en la columna A de las filas de asistencia. Los archivos heredados que usaban IS siguen siendo compatibles, pero no es un campo requerido. Se comprueba que cada empleado esté dentro de un encabezado **Departamento** con nombre válido. Si falta el departamento, aparece un modal bloqueante con ID, nombre y fila de origen; no se crea una ejecución ni se generan Excel/ZIP. Corrige la asignación en ZKTimeNet, exporta el archivo nuevamente y selecciónalo.

La validación previa requiere sesión autenticada, CSRF y archivo XLSX cargado por PHP; no guarda el temporal ni modifica SQLite. El POST final repite la validación incluso si JavaScript se omite. Después de actualizar, prueba en staging un XLSX con empleados asignados y otro con uno o más empleados sin departamento. Comprueba también el comportamiento en caso de fallo de red durante la validación.

---

# Instalación y actualización — ZKTimeNet Personal Framework 1.2.34

La versión 1.2.34 actualiza el estado del historial con la configuración actual de correo cada vez que se abre una ejecución. El resultado del último envío SMTP general se conserva separado del estado del responsable. La auditoría identifica el canal y la revisión de Excel a la que pertenece cada intento. SQLite pasa del esquema 6 al 7 mediante la migración 007.

## Actualización a 1.2.34

1. Descarga un respaldo completo desde **Sistema → Administración del sistema** antes de sustituir los archivos.
2. Reemplaza los archivos del paquete, pero conserva intacto el almacenamiento externo (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`) y `config/local.php`.
3. Inicia sesión como administrador y abre **Sistema → Administración del sistema**. Aplica la migración pendiente 007. El sistema crea un respaldo SQLite antes de ejecutar la migración; no elimines ese respaldo hasta validar el sistema.
4. Abre una ejecución histórica: **Destinatarios actuales** debe mostrar los correos vigentes. Cuando no exista un envío general real, el estado se debe ajustar a **No enviado**, **Sin correo**, **Deshabilitado** o **Pendiente de configuración**, según el catálogo actual.
5. Envía primero al responsable y confirma que el estado general no cambie. La auditoría debe mostrar **Solo responsable**. Después prueba el envío general y confirma que se registre como **Envío general**.
6. Regenera una ejecución de prueba. Los Excel nuevos deben quedar pendientes y los eventos previos deben aparecer identificados como generación anterior.

La migración conserva los eventos históricos. Como las versiones anteriores no almacenaban el canal de envío, los eventos ya existentes quedan clasificados como **Envío general**; no se intenta adivinar qué eventos antiguos pudieron corresponder al botón exclusivo de responsable. A partir de 1.2.34 ambos canales se registran correctamente.

La versión 1.2.30 reorganiza **Configuración → Departamentos**: el catálogo ocupa todo el ancho y **Agregar departamento** / **Editar** abren un modal compartido. Se conservan campos, destinatarios (incluidos los almacenados previamente), responsables, habilitación, orden, validaciones, confirmación de eliminación y envío. No cambia el esquema SQLite 6 ni requiere migraciones.

## Actualización a 1.2.30

Antes de reemplazar archivos, descarga un respaldo completo desde **Sistema → Administración del sistema**. Sustituye los archivos de la aplicación y conserva intacto el almacenamiento externo (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key` y la base SQLite). No ejecutes migraciones por esta versión. Después abre **Configuración → Departamentos**: comprueba que el catálogo use todo el ancho, prueba **Agregar departamento**, edita un departamento de prueba, confirma que responsable y destinatarios se precarguen y que la casilla de envío conserve su estado. Comprueba que Escape, clic fuera y Cancelar cierren el modal sin guardar. Verifica también que **Eliminar** siga solicitando confirmación.


La versión 1.2.29 reorganiza **Administración → Usuarios**: la lista ocupa todo el ancho y las operaciones **Agregar usuario** y **Editar** se realizan en un modal compartido. También equilibra la distribución visual de la política de acceso y duración de sesión. No cambia datos, configuración, autenticación ni el esquema SQLite 6; no requiere migraciones.

## Actualización a 1.2.29

Antes de reemplazar los archivos, realiza un respaldo completo desde **Sistema → Administración del sistema**. Sustituye los archivos de la aplicación y conserva intacto el almacenamiento externo (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key` y la base SQLite). No ejecutes migraciones por esta versión: el esquema permanece en 6. Después ingresa como administrador, abre **Administración → Usuarios**, comprueba que la lista ocupe el ancho disponible y prueba **Agregar usuario** y **Editar** con una cuenta de prueba. Verifica que al editar una cuenta la contraseña vacía mantenga la existente. Comprueba también la política de acceso en escritorio, tableta y móvil.

La versión 1.2.28 agrega un ajuste global de duración de sesión por inactividad en **Administración → Usuarios**. El valor inicial sigue siendo 30 minutos; se puede configurar de 0 a 10,080 minutos. El valor 0 desactiva el vencimiento por inactividad mientras el navegador permanezca abierto. La cookie sigue terminando al cerrar el navegador. No agrega migraciones nuevas y conserva el esquema SQLite 6. Las instalaciones que todavía tengan migraciones pendientes deben aplicarlas desde **Sistema → Administración del sistema**.

## Actualización a 1.2.28

Esta versión incorpora la duración global de sesión por inactividad. No cambia la base de datos, por lo que el esquema SQLite objetivo permanece en 6 y no requiere ejecutar una migración nueva. Antes de reemplazar archivos, descarga un respaldo completo desde **Sistema → Administración del sistema**. Sustituye los archivos de la aplicación y conserva intacto el almacenamiento externo (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/` y `app.key`). La configuración de sesión se guarda en el ajuste `security` ya existente y se aplica automáticamente; no necesitas volver a configurar usuarios ni destinatarios.

## Actualización a 1.2.27

Esta versión amplía el contraste de botones y controles del tema claro en todas las pantallas. No modifica el esquema SQLite ni agrega migraciones. Conserva el almacenamiento externo y las configuraciones de 1.2.26.

## Actualización a 1.2.26

Antes de sustituir archivos, crea un respaldo completo desde **Sistema → Administración del sistema**. Reemplaza los archivos de la aplicación sin sobrescribir la carpeta externa de datos (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`, los XLSX originales ni los reportes). El esquema objetivo sigue siendo 6 y esta versión no incorpora cambios de base de datos. Si la instalación muestra migraciones pendientes, aplica las que indique el sistema; se creará un respaldo SQLite antes de ejecutarlas. El aviso de actualización no enumera cambios concretos: muestra siempre el mismo texto y la obligatoriedad de completar las actualizaciones antes de continuar usando la plataforma.

## Requisitos mínimos

La aplicación requiere PHP 8.5 o superior en IIS/FastCGI y las extensiones `pdo_sqlite`, `zip`, `dom` y `openssl`. No requiere Composer ni dependencias externas. Conserva los originales XLSX, las salidas y la base SQLite bajo la ruta de datos externa.

## Actualización a 1.2.25

Esta versión agrega la migración `006_bulk_mail_batches.php`, que crea el registro de lotes de envío masivo y agrega la referencia `batch_id` a `mail_events`. La columna `users.email` ya existe desde el esquema inicial, por lo que no se requiere recrear usuarios ni copiar datos. En **Administración → Usuarios** puedes administrar el correo de cada persona; cada usuario también puede modificarlo desde **Mi cuenta**. Al terminar el envío masivo, el sistema intenta mandar el comprobante al correo de la cuenta que inició la operación.

Antes de reemplazar archivos, crea un respaldo completo desde **Sistema → Administración del sistema** o una copia consistente de SQLite junto con `private/app.key`. Sustituye los archivos de aplicación y conserva intacto el directorio externo de datos (`private/`, `uploads/`, `exports/`, `backups/`, `sessions/`, `app.key`, XLSX originales y reportes). Después ingresa como administrador, abre **Sistema → Administración del sistema** y aplica la migración 006. No edites ni elimines las migraciones anteriores. No se requieren extensiones nuevas ni cambios de permisos IIS.

El comprobante distingue los destinatarios aceptados por SMTP, los fallidos y el motivo disponible, además de departamentos omitidos. La aceptación SMTP no confirma llegada a bandeja ni lectura. Si la cuenta no tiene correo, el modal lo indica y los resultados del lote permanecen auditados; configura el correo en **Mi cuenta** para futuras operaciones.

## Actualización a 1.2.22

1. Haz un respaldo completo desde **Sistema → Administración del sistema** antes de sustituir archivos.
2. Reemplaza los archivos del sitio con este paquete. No sobrescribas ni elimines el directorio externo de datos, `private/zktime.sqlite`, `private/app.key`, `exports/` ni los reportes existentes.
3. No ejecutes migraciones: el esquema continúa en 5.
4. Procesa un XLSX de prueba. Comprueba el título, semana/periodo, pie de usuario/fecha y, si hay logo configurado, su imagen en la esquina superior izquierda de cada Excel departamental.
5. Abre el detalle de una ejecución y prueba **Regenerar reporte**. La acción es exclusiva de Administradores y busca primero `exports/{runId}/source.xlsx`; como compatibilidad, también reconoce `uploads/{runId}.xlsx`. Si recupera un XLSX histórico desde `uploads`, crea y verifica una copia privada `source.xlsx` para las siguientes regeneraciones. Verifica que el ZIP y los Excel apunten a los archivos nuevos y que el historial de correos previos siga visible.

El logotipo se limita al espacio superior izquierdo, con límite de 160 × 44 px; el título ocupa el encabezado y el subtítulo calculado se coloca inmediatamente debajo, en la fila 3. Así la imagen no tapa el título ni la semana.

La regeneración prepara primero los archivos en una carpeta temporal. Solo después de guardar las nuevas rutas en SQLite elimina las salidas antiguas. No envía correos automáticamente; los archivos regenerados quedan listos para descargar y reenviar desde el historial. El comando `php bin/zknet cleanup` conserva los XLSX de `uploads` cuyo nombre corresponda al ID de una ejecución registrada, aunque tengan más de un día; solo elimina cargas huérfanas. Los respaldos completos recuperan automáticamente esas fuentes históricas y las incluyen dentro de `data/exports/{runId}/source.xlsx`, sin incluir el directorio `uploads` completo.

El logotipo debe ser PNG, JPG/JPEG o GIF para incrustación directa en Excel. Un logo WebP se convierte con GD cuando está disponible; sin GD, el procesamiento continúa, pero los Excel se generan sin imagen y muestran un aviso. Para incrustación garantizada, usa PNG/JPG/GIF.

- Windows Server + IIS + PHP **8.5 NTS** mediante FastCGI (también se detectan Apache, Nginx y entornos Linux/macOS).
- Extensiones PHP: **`pdo_sqlite`, `zip`, `dom`, `openssl`**.
- HTTPS y acceso restringido a LAN/VPN.
- No se requiere Composer, acceso a Internet ni instalación de paquetes externos.

No es necesario habilitar `mbstring`, `iconv`, `fileinfo`, `ctype` ni `sqlite3` por separado. `pdo_sqlite` proporciona el controlador PDO utilizado por la aplicación.

## 1. Habilitar PHP y extensiones

En IIS, edita el `php.ini` que utiliza el handler FastCGI (no asumas que es el mismo que usa PHP CLI). En una distribución Windows típica, habilita:

```ini
extension=pdo_sqlite
extension=zip
extension=dom
extension=openssl
```

Reinicia el Application Pool después de modificar `php.ini`. Comprueba que las extensiones estén disponibles en el PHP del servidor web. El asistente también muestra el sistema operativo, servidor web, interfaz PHP y requisitos detectados antes de permitir la instalación.

## 2. Extraer el paquete

Descomprime el ZIP completo, por ejemplo en:

```text
C:\inetpub\wwwroot\zktime\
```

Configura el sitio o aplicación IIS para que su ruta física apunte a esa carpeta. `index.php` es la página predeterminada. No es necesario modificar la estructura del proyecto.

## 3. Preparar la carpeta de datos externa

Los datos persistentes deben quedar fuera del directorio público. La ruta sugerida depende del sistema operativo:

| Sistema | Ruta predeterminada |
|---|---|
| Windows | `C:\ProgramData\CYAlimentos\ZKTimeNet` |
| Linux | `/var/lib/zktimenet` |
| macOS | `/Library/Application Support/ZKTimeNet` |

En Windows, abre PowerShell como administrador y prepara la ruta (cambia `ZKTimeNet` si tu Application Pool tiene otro nombre):

```powershell
$dataPath = 'C:\ProgramData\CYAlimentos\ZKTimeNet'
New-Item -ItemType Directory -Force -Path $dataPath | Out-Null
icacls $dataPath /grant 'IIS AppPool\ZKTimeNet:(OI)(CI)M'
```

La identidad del Application Pool necesita **Modify** sobre la carpeta externa. El asistente prueba la escritura antes de continuar. Si prefieres una ruta distinta o administrada centralmente, configura la variable de entorno FastCGI `ZKTIME_DATA_DIR` con una ruta absoluta y otorga permisos sobre ella. Cuando esta variable existe, tiene prioridad y el campo de ubicación queda bloqueado en el asistente.

## 4. Permisos del código y configuración inicial

Concede solo lectura/ejecución sobre los archivos de aplicación. No concedas escritura permanente sobre el sitio, `src`, `database`, `views` o `vendor`.

Cuando **no** se utiliza `ZKTIME_DATA_DIR`, el asistente guarda la ruta elegida en `config/local.php`. Para permitirlo, concede temporalmente `Modify` a la identidad del Application Pool sobre la carpeta `config`:

```powershell
$configPath = 'C:\inetpub\wwwroot\zktime\config'
icacls $configPath /grant 'IIS AppPool\ZKTimeNet:(OI)(CI)M'
```

Una vez terminada la instalación, retira la concesión explícita que agregaste:

```powershell
icacls $configPath /remove:g 'IIS AppPool\ZKTimeNet'
```

`config/local.php` contiene únicamente la ruta de datos, nunca contraseñas ni hashes administrativos. La carpeta `config` está bloqueada para acceso HTTP por `web.config` y `.htaccess`. Si no deseas dar permiso temporal sobre `config`, define `ZKTIME_DATA_DIR` en el servidor antes de abrir el asistente.

## 5. Configuración PHP para reportes y restauración de respaldos

En el `php.ini` de IIS:

```ini
upload_max_filesize = 512M
post_max_size = 520M
max_execution_time = 0
max_input_time = 600
memory_limit = 256M
; Ejemplo de zona horaria PHP: date.timezone = America/Hermosillo
```

El límite interno del XLSX operativo permanece en `config/app.php` (`max_upload_bytes`, 25 MiB). El límite de restauración ZIP es 512 MiB; por eso PHP debe aceptar 512 MiB y el POST 520 MiB. `web.config` establece `maxAllowedContentLength` en aproximadamente 525 MiB para dejar margen al multipart/form-data. Después de editar php.ini, recicla el Application Pool.

## 6. Primera instalación o actualización de cuentas antiguas

Abre:

```text
https://servidor/zktime/install.php
```

También puedes abrir la dirección raíz: una instalación nueva se redirige automáticamente al asistente antes de crear SQLite. El asistente:

1. Detecta sistema operativo, servidor web, interfaz PHP y versión PHP.
2. Comprueba PHP 8.5 y las extensiones requeridas.
3. Muestra y valida una ruta absoluta, escribible y fuera del DocumentRoot.
4. Crea los directorios privados y la llave `private/app.key` sin sobrescribir una llave existente.
5. Solicita el nombre visible del administrador y su contraseña inicial (mínimo 8 caracteres, con confirmación).
6. Ejecuta las migraciones numeradas y crea la cuenta `administrador`. La contraseña se guarda en SQLite mediante `password_hash()`.
7. Registra el cierre de instalación fuera del sitio web y envía al login.

El asistente no tiene una contraseña predeterminada. El hash de la contraseña capturada se mantiene únicamente en memoria durante la migración histórica 003; no se escribe en `config/app.php` ni en `config/local.php`. La base SQLite de una instalación nueva se crea en esquema 9 e incluye la política de bloqueo persistente, la versión de sesión por usuario, el seguimiento de lotes de correo masivo, la auditoría por canal y la revisión de salidas de Excel.

### Actualizaciones existentes

- **Instalaciones en esquema 3, 4 o 5:** no se abre el asistente. Se conservan las cuentas, contraseñas, datos, reportes y llaves. Las migraciones pendientes (006–008 según el esquema de origen) se aplican desde **Sistema → Administración del sistema**.
- **Instalaciones en esquema 1 o 2:** el asistente de transición solicita establecer una nueva contraseña para `administrador`, porque el hash predefinido de versiones antiguas se elimina del código. Antes de migrar crea un respaldo SQLite; mantiene los usuarios existentes, departamentos, ajustes, historial y archivos. Después entra con `administrador` y la nueva contraseña.
- **Instalaciones nuevas:** se crea la cuenta desde cero. El nombre de usuario inicial es `administrador`; se puede cambiar después desde **Administración → Usuarios**.

No cambies manualmente el nombre de `private/app.key` ni copies una llave distinta a la base existente. Si la base ya existe y falta la llave, restaura la original desde el respaldo; el asistente no genera una nueva en una instalación preexistente.

## 7. Bloqueo de acceso, respaldos y restauración

En **Administración → Usuarios** configura la política global de inicio de sesión. El valor predeterminado es **5 intentos fallidos y 10 minutos de bloqueo**. El panel muestra la cuenta de intentos alcanzada mientras esté bloqueada; el contador se reinicia al desbloquear, al expirar el bloqueo y procesar un nuevo acceso, o al iniciar sesión correctamente. Se puede configurar entre 3 y 20 intentos y de 1 a 1,440 minutos. El bloqueo se almacena en SQLite y no se elimina al cerrar el navegador. Un administrador puede desbloquear cualquier otra cuenta bloqueada, incluso si su perfil es Administrador; el desbloqueo restablece el contador e invalida sesiones anteriores de esa cuenta.

En **Sistema → Administración del sistema** se muestran las rutas físicas de `data_root`, SQLite, `private`, `exports`, `backups`, `config/app.php` y `config/local.php`. Para un respaldo manual conserva junta la carpeta raíz de datos y el directorio de aplicación; nunca separes `private/zktime.sqlite` de `private/app.key`.

El botón **Descargar respaldo completo ZIP** genera un nombre con fecha y hora e incluye SQLite, `app.key`, los archivos privados (incluida la firma de correo), exportaciones permanentes, y `config/app.php`/`config/local.php` como referencias. No incluye sesiones, temporales, logs ni respaldos anteriores. El ZIP temporal se elimina del servidor al completar la descarga; los respaldos automáticos previos a una migración o restauración permanecen en la carpeta `backups` indicada en pantalla. Los dos archivos PHP de configuración se incluyen solo como referencia: no se ejecutan ni se sobrescriben en una restauración. Cuando un XLSX histórico solo existe en `uploads`, el respaldo lo copia en la carpeta permanente de su ejecución, junto a los reportes generados.

Para restaurar, selecciona un ZIP de esta versión y confirma la contraseña del administrador actual. El sistema valida manifiesto, checksums SHA-256, límites de tamaño, rutas ZIP, llave de cifrado e integridad de SQLite antes de cambiar datos. Antes de sustituir la información crea un respaldo automático del estado actual; si falla la aplicación, intenta recuperar ese estado automáticamente. Al completar la restauración se cierra la sesión y debes ingresar con las credenciales contenidas en el respaldo. La restauración requiere la misma versión de aplicación y la misma ruta raíz de datos que generó el ZIP. Mantén una copia independiente del ZIP fuera del servidor.

La recepción de ZIP de respaldo es de hasta 512 MiB comprimidos y el contenido expandido se limita a 2 GiB. Aumenta temporalmente el tiempo/memoria de ejecución según el tamaño real de tus exportaciones.

### Recuperación manual de emergencia

La restauración desde el panel necesita que SQLite permita autenticar a un administrador. Si una falla grave impide abrir el panel, el ZIP también puede recuperarse desde el servidor: detén el Application Pool de IIS; conserva una copia de la carpeta de datos actual; extrae el ZIP en una carpeta temporal y copia su contenido `data/private` a `<data_root>\private` y `data/exports` a `<data_root>\exports`. Antes de copiar, elimina los archivos `zktime.sqlite-wal` y `zktime.sqlite-shm` residuales de la carpeta destino. No copies `metadata/config-app.php` ni `metadata/config-local.php`: son referencias, no archivos ejecutables de restauración. Conserva los permisos NTFS del directorio de datos, vuelve a iniciar el Application Pool y accede con las credenciales que tenía el respaldo. Si la ubicación de datos o el código de aplicación cambió, corrige primero la configuración del servidor; el ZIP no instala ni reemplaza el código PHP. Esta operación manual también reemplaza los datos actuales y debe hacerse únicamente con el sitio detenido.

## 8. Configurar Nóminas

1. En **Departamentos**, revisa las etiquetas del reporte y configura responsables y destinatarios.
2. En **Correo y plantillas**, captura servidor SMTP, puerto, cifrado, autenticación, remitente y contraseña.
3. Guarda y envía un mensaje de prueba.
4. En **Procesar reporte**, carga un XLSX de ZKTimeNet sin activar el envío en la primera prueba.
5. Descarga el ZIP y comprueba las hojas antes de habilitar la distribución.

Cada destinatario recibe un correo independiente y solo su Excel departamental. El ZIP global se descarga desde la sesión autenticada y nunca se adjunta a los correos.

## 9. Seguridad y copias de respaldo

- Publica únicamente con HTTPS y limita el sitio por red interna o VPN. Si IIS está detrás de un proxy TLS, configura `ZKTIME_TRUSTED_PROXIES` con las IP exactas de los proxies confiables; no se confía en `X-Forwarded-Proto` desde clientes directos.
- No expongas el sistema directamente a Internet.
- Concede `Modify` solo a la carpeta de datos y, durante una instalación sin variable de entorno, temporalmente a `config`.
- Respalda juntos `private/zktime.sqlite`, `private/app.key`, los reportes y los directorios necesarios. Protege los respaldos y no los compartas por SMB.
- Si pierdes `app.key`, no podrás descifrar la contraseña SMTP guardada.
- IIS bloquea `storage`, `src`, `database`, `config`, `views`, `tests`, `bin` y `vendor`; no retires esos bloqueos.

## Actualizaciones y mantenimiento

La versión de esquema inicial 5 se aplica durante el asistente o la inicialización controlada. Para siguientes versiones, conserva las migraciones aplicadas y agrega un archivo nuevo con el siguiente número secuencial (`006_*.php`, `007_*.php`, etc.). La pantalla **Administración del sistema** permite crear respaldo y ejecutar migraciones pendientes. No edites migraciones históricas: en particular, `003_user_accounts_and_roles.php` mantiene su checksum y recibe el hash administrativo temporal desde el asistente.

Comandos CLI opcionales, usando el mismo PHP con las extensiones habilitadas:

```powershell
php bin/zknet version
php bin/zknet db:status
php bin/zknet db:migrate
php bin/zknet cleanup
php tests/smoke.php
php tests/account-lockout-smoke.php
php tests/configuration-backup-smoke.php
```

IIS no necesita PHP CLI para funcionar; los comandos anteriores son exclusivamente para mantenimiento o pruebas. La ejecución CLI del bootstrap requiere una instalación ya configurada.

## Diagnóstico de errores frecuentes

- **El asistente no permite continuar:** revisa PHP 8.5, `pdo_sqlite`, `zip`, `dom` y `openssl` en el PHP real del servidor web.
- **No se puede guardar `config/local.php`:** concede temporalmente `Modify` a la carpeta `config` o configura `ZKTIME_DATA_DIR` en el servidor.
- **No se puede crear SQLite o `app.key`:** confirma la ruta externa y los permisos `Modify` de la identidad exacta del Application Pool.
- **La ruta aparece bloqueada:** `ZKTIME_DATA_DIR` tiene prioridad; cambia la variable de entorno en IIS/PHP.
- **La base existe pero no se reconoce:** no la sobrescribas. Comprueba el esquema y restaura un respaldo válido antes de seguir.
- **La carga excede el límite:** revisa `upload_max_filesize`, `post_max_size`, `maxAllowedContentLength` y `max_upload_bytes`.
- **SMTP falla:** verifica DNS/firewall saliente, puerto, STARTTLS/SSL, usuario y autorización de envío.

## Por qué no se usa solo RAM

PHP sobre IIS/FastCGI procesa cada petición por separado. La memoria de una petición se libera al terminar y el Application Pool puede reciclarse. La base SQLite, la configuración de departamentos/destinatarios/SMTP, la llave de cifrado, las sesiones y los archivos del historial deben persistir en disco. El XLSX se procesa durante la petición y los archivos de trabajo se guardan en el directorio privado externo; no se necesita escritura en el sitio web.

## IIS: restricciones y seguridad

`web.config` bloquea por segmentos las rutas `storage`, `src`, `database`, `config`, `views`, `tests`, `bin` y `vendor`, desactiva la exploración de directorios y limita el tamaño de la solicitud. No deshabilites esos bloqueos.

- Publica únicamente con HTTPS.
- Limita el sitio por IP, red interna o VPN en IIS.
- No expongas el sistema a Internet. Utiliza LAN/VPN y HTTPS.
- Crea cuentas individuales desde **Usuarios** y asigna el perfil mínimo necesario.
- Usa una cuenta SMTP institucional con privilegios mínimos.

## Respaldo manual alternativo

Además del ZIP descargable desde **Sistema → Administración del sistema**, conserva copias periódicas en un destino cifrado y separado del servidor. Como mínimo, respalda juntos `private/zktime.sqlite` y `private/app.key`, así como `exports/` y los archivos de aplicación. La contraseña SMTP se cifra con AES-256-GCM y no puede recuperarse sin `app.key`.

La pantalla Administración del sistema muestra las rutas físicas reales de la instalación para que no dependas de la ruta predeterminada documentada en este archivo.

## Tema claro / oscuro

No requiere extensiones PHP, almacenamiento SQLite ni permisos adicionales. El navegador consulta `prefers-color-scheme` para seleccionar automáticamente el tema cuando la cookie `zk_personal_theme` no contiene una elección manual. El botón del encabezado recorre Sistema → Claro → Oscuro → Sistema. La preferencia se conserva un año con SameSite=Lax, Secure cuando se usa HTTPS y Path ajustado al subdirectorio IIS (`/nominas/`, por ejemplo). Los scripts `theme.js` y `app.js` llevan versión en su URL para invalidar las cachés de la versión anterior.


## Identidad visual configurable (1.0.6)

Después de iniciar sesión abre **Configuración → Identidad visual**. Desde ahí puedes editar el nombre de la empresa, siglas/monograma de marca, lema, etiqueta de plataforma, nombre del módulo, nombre de la aplicación y texto del pie de página. Los valores se guardan en la tabla `settings` de SQLite; no se requiere una migración adicional ni permisos nuevos.

Los cambios se reflejan en el menú lateral, el encabezado, la pantalla de acceso, el pie de página y los mensajes nuevos. También se pueden utilizar `{{empresa}}`, `{{aplicacion}}`, `{{plataforma}}` y `{{lema}}` en las plantillas de correo. La página de configuración se encuentra bajo el grupo **Configuración**.

## Actualización de identidad visual (1.0.6)

La versión 1.0.6 agregó la página **Configuración → Identidad visual**. Los valores se guardan en SQLite y no necesitan migración adicional. Los recursos del frontend se versionan en sus URL para evitar la caché de IIS.


## Enviar o reenviar archivos desde el historial (1.0.7)

Abre **Historial → Detalle** de una ejecución. Para cada departamento que tenga destinatarios habilitados actualmente en **Configuración → Departamentos**, el sistema ofrece **Enviar correo** (sin intentos previos) o **Reenviar correo** (con uno o más intentos previos). Si no existen destinatarios, muestra **Sin correo** y no permite el envío.

El envío vuelve a utilizar el XLSX guardado en el directorio privado de exportaciones y no regenera el reporte ni adjunta el ZIP general. Debe existir una configuración SMTP válida y el archivo debe estar disponible en el almacenamiento permanente. Cada operación se registra como un nuevo evento de auditoría, conservando los intentos anteriores. Esta función no modifica el esquema SQLite.


## Actualizar desde 1.0.6 a 1.0.7

1. Respalda SQLite y `private/app.key` en la carpeta de datos externa.
2. Sustituye los archivos de la aplicación por los del paquete 1.0.7. No sobrescribas ni borres el directorio de datos persistentes.
3. No se requiere migración de SQLite; se reutiliza la tabla `mail_events` que ya existe desde el esquema inicial.
4. Abre **Historial**, selecciona una ejecución y revisa las nuevas acciones por departamento.
5. Verifica primero un envío con un área de prueba y confirma que queda registrado en **Auditoría de entrega**.

La acción utiliza los destinatarios habilitados actualmente en el catálogo. Los destinatarios que se utilizaron en cada intento previo permanecen registrados en el evento de auditoría; modificar el catálogo no cambia esos eventos históricos.


## Reply-To múltiple (1.0.8)

En **Correo y plantillas → Servidor SMTP**, el campo Responder a acepta hasta 50 direcciones separadas por coma, punto y coma o saltos de línea. La casilla para agregar las direcciones configuradas en el departamento viene activada por defecto. El envío principal sigue siendo individual; todos los integrantes del área quedan disponibles al responder. No se requiere migración SQLite.

Para actualizar desde 1.0.7, sustituye el código de la aplicación y conserva intactos SQLite, `app.key` y los archivos de reportes.

## Corrección SMTP/MIME (1.0.9)

Se corrige la normalización CRLF del transporte SMTP. Los encabezados RFC 5322 y las partes MIME ahora conservan sus separadores, por lo que los clientes de correo pueden interpretar el asunto, el cuerpo y el adjunto XLSX. La prueba `tests/smtp-reply-to-smoke.php` valida el MIME completo y el payload Base64. No requiere migración SQLite ni cambios de configuración.

Para comprobar el formato MIME en el servidor, ejecuta `php tests/smtp-reply-to-smoke.php`. Esta prueba local no envía correo; realiza un envío de confirmación desde **Correo y plantillas → Probar SMTP** para validar la entrega.


## Actualización desde 1.0.9 a 1.1.0

1. Realiza el respaldo habitual de la carpeta privada de datos (SQLite y su llave) antes de actualizar.
2. Sustituye los archivos de aplicación por los de la versión 1.1.0, sin sobrescribir ni eliminar la ubicación privada de datos.
3. Inicia sesión y abre **Sistema → Administración del sistema** para ejecutar la migración `002_department_responsible.php`.
4. La migración agrega `responsible_email` con cadena vacía por defecto. No modifica los departamentos, destinatarios, configuraciones SMTP ni archivos históricos existentes.
5. En **Configuración → Departamentos**, edita cada área para capturar su responsable. Es opcional.

El nuevo Reply-To utiliza los correos generales configurados en SMTP más los del departamento (si la casilla de SMTP está activa), excluyendo la dirección del responsable. El responsable puede seguir incluido en Correos destinatarios y recibirá su archivo individual.

## Retención y envío masivo

Los reportes procesados (Excel por departamento y ZIP general) son permanentes y no se eliminan con `php bin/zknet cleanup`. Ese comando limpia únicamente cargas temporales huérfanas, con el plazo `temporary_upload_retention_days` (1 día por defecto). En el detalle de cada ejecución, el botón **Enviar a todos** distribuye manualmente los Excel individuales a los departamentos que tengan destinatarios vigentes y muestra avance por área.


## Actualización desde 1.1.0 a 1.1.2

1. Realiza una copia de seguridad de SQLite y de la carpeta privada de exportaciones.
2. Sustituye los archivos de aplicación por los de 1.1.2.
3. Conserva la ubicación de datos y no sobrescribas `zktime.sqlite` ni `app.key`.
4. No hay migraciones SQLite en esta versión. Los reportes XLSX y ZIP dejan de tener caducidad automática; el comando `php bin/zknet cleanup` solo elimina cargas temporales huérfanas.
5. Abre el detalle de una ejecución y usa **Enviar a todos** para distribuir manualmente los Excel de los departamentos con destinatarios configurados.


## Actualización desde 1.1.1 a 1.1.2

1. Conserva la carpeta de datos persistentes, SQLite, `app.key` y exportaciones.
2. Sustituye los archivos de aplicación por los de 1.1.2.
3. No se requieren migraciones ni cambios de configuración.


## Actualización 1.1.4

Reemplaza los archivos de aplicación y conserva el almacenamiento persistente. No hay migración SQLite. Desde esta versión el responsable recibe su Excel aunque no esté duplicado en Correos destinatarios; si se encuentra en ambas fuentes solo recibe un correo. Su dirección queda excluida de todos los encabezados Reply-To. La información técnica de PHP y versión se consulta en Sistema → Administración del sistema.


## Usuarios y permisos (1.2.0)

Nota histórica de 1.2.2: aquella versión introdujo el inicio de sesión individual y reutilizaba la contraseña administrativa anterior. En 1.2.18 el procedimiento vigente para instalaciones nuevas o bases de esquema 1/2 es el asistente `install.php`, descrito al inicio de este documento. Las instalaciones de esquema 3/4/5 conservan sus credenciales.

- **Administrador:** acceso completo a Operación, Departamentos, Correo y plantillas, Identidad visual, Usuarios y Actualizaciones.
- **Nominista:** acceso a Procesar reporte, Resumen, Historial, Configuración → Departamentos y Mi cuenta para cambiar su propia contraseña. No puede abrir los ajustes SMTP, identidad visual, usuarios o actualizaciones.

### Procedimiento histórico de actualización 1.1.4 (versiones anteriores a 1.2.16)

Las instrucciones siguientes documentan el mecanismo anterior. No las utilices para una actualización con 1.2.18: consulta el apartado **Primera instalación o actualización de cuentas antiguas** al inicio de este archivo.

1. Haz un respaldo de `private/zktime.sqlite` y `private/app.key` juntos; conserva `exports/`.
2. Sustituye el código por el ZIP 1.2.2 sin borrar la carpeta de datos externa.
3. Entra con usuario `administrador` y la contraseña que ya utilizabas. Si el esquema está en versión 2, el sistema permite la autenticación anterior únicamente para acceder a Administración del sistema.
4. Abre **Sistema → Administración del sistema** y aplica la migración 003. Se crea automáticamente la cuenta Administrador y las ejecuciones históricas sin autor se atribuyen a esa cuenta.
5. Cierra sesión y vuelve a ingresar con `administrador` y la misma contraseña.
6. Desde **Usuarios**, crea las cuentas noministas con nombre de persona, usuario y contraseña.

La migración genera un respaldo SQLite antes de cambiar el esquema. No borra SMTP, departamentos, responsables, destinatarios, identidad visual, archivos ni historial.


## 8. Actualización desde 1.2.1 a 1.2.2

1. Respalda conjuntamente `private/zktime.sqlite` y `private/app.key`. Conserva también la carpeta `exports/`, porque contiene los Excel y ZIP permanentes.
2. Sustituye el código del sitio por el ZIP 1.2.2. No sobrescribas ni borres el directorio persistente externo.
3. Inicia sesión con un usuario de perfil **Administrador**. Si la migración 004 está pendiente, la aplicación redirige al apartado **Sistema → Administración del sistema**. Las cuentas Nominista no podrán continuar hasta que el administrador termine.
4. En Administración del sistema, comprueba el respaldo automático y aplica la migración `004_department_discovery.php`. La migración agrega `departments.needs_configuration` con valor `0` para todas las áreas existentes.
5. Cierra sesión y vuelve a entrar. Confirma que el encabezado abre **Mi cuenta** y que cada usuario puede cambiar su propia contraseña indicando la actual.

### Nuevo comportamiento al procesar departamentos

- **Departamento configurado y habilitado:** se genera su Excel, se incluye en el ZIP y queda elegible para envío desde el historial.
- **Departamento existente pero deshabilitado:** se genera su Excel y se incluye en el ZIP; el estado queda como `Deshabilitado · correo omitido`. No se puede enviar individualmente ni por lote hasta que se habilite.
- **Etiqueta nueva encontrada en el XLSX:** se registra automáticamente en Departamentos con la etiqueta exacta del reporte y estado `Pendiente de configuración` (deshabilitado). Se genera su Excel y se incluye en el ZIP. Debe editarse para asignar responsable y destinatarios y luego habilitarse.
- **Departamento activo sin responsable o sin correos efectivos:** el archivo se genera normalmente; el aviso de la pantalla principal indica qué configuración falta.

Ninguno de los dos primeros casos detiene el resto del reporte ni elimina registros. Los envíos masivos solo consideran departamentos habilitados, configurados y con destinatarios efectivos.

### Cambio de contraseña del usuario

Cada persona puede hacer clic en su nombre/avatar del encabezado para abrir **Mi cuenta**. La contraseña actual es obligatoria; la nueva debe tener al menos 8 caracteres y debe coincidir con su confirmación. El acceso está disponible para Administrador y Nominista, pero no concede privilegios adicionales.

## Imagen de firma de correo (1.2.3)

En **Configuración → Correo y plantillas**, el Administrador puede cargar una imagen de firma que se insertará al final del mensaje HTML. Se admiten PNG, JPG/JPEG, GIF y WebP; máximo 2 MB, ancho 2400 px, alto 1200 px y 2.5 megapíxeles. No se admiten SVG ni HTML externo.

La imagen se guarda en el directorio privado externo de datos, no en el sitio IIS. La configuración queda asociada a `smtp.signature_image` dentro de SQLite; el esquema se mantiene en versión 4. Para reemplazarla, carga otra imagen y guarda. Para quitarla, marca **Quitar imagen actual** y guarda. La vista previa solo se sirve a un Administrador autenticado.

No se requieren extensiones PHP nuevas, Composer, CDN ni permisos adicionales fuera del directorio privado de datos ya asignado a la identidad del Application Pool. Al hacer copia de seguridad, conserva SQLite, `app.key` y los archivos del directorio privado juntos.

La imagen se envía como parte inline MIME (`Content-ID`) de modo que el cliente de correo pueda mostrarla dentro del cuerpo, similar a una firma gráfica. El Excel de asistencia sigue siendo un adjunto independiente. Recomendable enviar una prueba SMTP a Outlook antes de activar el uso operativo.

## Ayuda del sistema (1.2.3)

El botón **Ayuda**, al final del menú lateral, abre instrucciones rápidas. El contenido se selecciona por perfil; Administrador y Nominista ven tareas acordes a sus permisos. No necesita configuración ni migración.

## Actualización 1.2.2 → 1.2.3

1. Respalda SQLite (`private/zktime.sqlite`), `private/app.key` y el directorio privado de datos completo.
2. Sustituye únicamente los archivos del sitio por el ZIP 1.2.4; no borres la carpeta de datos externa.
3. Inicia sesión como Administrador y abre **Correo y plantillas**.
4. Si deseas una firma gráfica, selecciona una imagen admitida y guarda la configuración. No hace falta migración SQLite.
5. Abre **Ayuda** desde el final del menú y comprueba que el contenido corresponde al perfil actual.
6. Envía una prueba SMTP a una cuenta de Outlook y confirma que la firma aparece dentro del mensaje y que el XLSX continúa como adjunto.

La versión 1.2.4 conserva el esquema SQLite 4. No se cambian cuentas, roles, departamentos, destinatarios, historial ni reportes.



## Actualización 1.2.3 → 1.2.4

1. Sustituye los archivos del sitio por el paquete 1.2.4.
2. Conserva intactos SQLite, `app.key`, `exports/` y la carpeta de datos privada.
3. No ejecutes migraciones: el esquema permanece en 4.
4. No cambian los permisos del Application Pool ni se agregan extensiones.

Esta versión corrige el layout de las celdas de acciones en las tablas y hace explícitas las acciones **Habilitar/Deshabilitar** para usuarios distintos del usuario conectado.


## Actualización 1.2.4 → 1.2.5

1. Sustituye los archivos del sitio por el paquete 1.2.5.
2. Conserva SQLite, `app.key`, reportes permanentes y el directorio privado de datos.
3. No ejecutes migraciones: el esquema permanece en 4.
4. Se actualiza únicamente el texto de instrucciones del paso 3 en la pantalla principal; también se renuevan las referencias de caché estática.


## Actualización 1.2.5 → 1.2.6

1. Sustituye los archivos de aplicación por los del paquete 1.2.6.
2. Conserva SQLite, `app.key`, exportaciones y el almacenamiento privado.
3. No se requiere migración ni cambio de permisos IIS.
4. Noministas verán solamente la preparación de departamentos/destinatarios; SMTP y esquema local permanecen exclusivos del Administrador.


## Actualización 1.2.8

Reemplaza el código de aplicación. No requiere migración SQLite ni cambios en IIS. Conserva la carpeta privada de datos, la base de datos, `app.key` y los reportes históricos.


## Actualización 1.2.6 → 1.2.8

Esta actualización agrega la etiqueta visible **Tema** a la izquierda del selector de apariencia en el encabezado y en el inicio de sesión. Reemplaza los archivos de aplicación; no requiere migración SQLite ni cambios en IIS. Conserva SQLite, `app.key`, datos persistentes y reportes. Se renuevan las referencias de caché estática a `1.2.8`.


## Actualización 1.2.7 → 1.2.8

Esta actualización corrige el acomodo de la tarjeta de procesamiento en el panel: el botón **Cargar reporte**, el formato admitido y la indicación de semana permanecen en el flujo normal de la tarjeta y no se enciman. También cambia el texto del indicador a **Entregas confirmadas por servidor de correo**. Reemplaza los archivos de aplicación; no requiere migración SQLite ni cambios en IIS. Conserva SQLite, `app.key`, datos persistentes y reportes.


## Actualización 1.2.8 → 1.2.9

Esta actualización elimina la lista **Todos los reportes** de la vista de detalle de una ejecución. El listado general permanece en la página de Historial cuando no se selecciona un reporte. Los departamentos, los envíos, la auditoría y el enlace **Volver al historial** siguen disponibles dentro del detalle. Reemplaza los archivos de aplicación; no requiere migración SQLite ni cambios en IIS. Conserva la base de datos, `app.key`, el almacenamiento privado y los reportes permanentes.


## Actualización 1.2.9 → 1.2.12

Esta versión elimina la confirmación emergente del navegador al pulsar **Enviar a todos**. El modal de distribución abre directamente y muestra cuántos Excel individuales se enviarán, qué departamentos recibirán el reporte y que el ZIP general no se adjunta. El usuario confirma una sola vez pulsando **Iniciar envío**.

Reemplaza los archivos de aplicación y conserva SQLite, `app.key`, usuarios, configuraciones y reportes. No requiere migración de base de datos ni cambios en los permisos de IIS.


## Actualización 1.2.10 → 1.2.12

El botón de envío masivo ahora se identifica como **Enviar correo a todos** y utiliza un color rojo. La X del modal queda alineada con el título. Sustituye los archivos de aplicación; no requiere migración SQLite ni cambios en IIS. Conserva la base de datos, `app.key`, configuraciones y reportes.


## Actualización 1.2.11 → 1.2.12

Esta versión corrige únicamente la presentación del envío masivo: **Enviar correo a todos** es verde y la X de cierre del modal es roja, con el símbolo centrado. No requiere migración SQLite ni cambios en IIS. Sustituye los archivos de aplicación y conserva SQLite, `app.key` y los reportes.


## Actualización 1.2.12 → 1.2.14

1. Reemplaza los archivos de aplicación con el contenido del ZIP.
2. Conserva la carpeta privada de datos, SQLite, `app.key`, configuraciones y reportes permanentes.
3. No se requiere migración SQLite ni modificación de permisos IIS.
4. La versión 1.2.14 añade iconos SVG locales en los botones y acciones; no descarga recursos externos.


## Actualización 1.2.14 → 1.2.15

- Sustituye los archivos de aplicación por el paquete 1.2.15.
- No requiere migración SQLite ni cambios en permisos de IIS.
- Conserva el directorio de datos privado, SQLite, `app.key` y los reportes permanentes.
- El panel explica el formato `.xlsx` y el calendario ISO con un ejemplo; la acción **Procesar reporte** se mantiene en el encabezado.


## Logotipo de la empresa (1.2.20)

En **Sistema → Identidad visual**, selecciona una imagen PNG, JPG/JPEG, GIF o WebP (máximo 2 MB, 2400 × 1200 píxeles y 2.5 megapíxeles). La vista previa se actualiza antes de guardar. Puedes reemplazar el archivo o marcar **Quitar logotipo y usar las siglas**. Cuando no hay una imagen válida configurada, el sistema conserva las siglas como alternativa.

El archivo se almacena fuera del DocumentRoot, en el directorio privado que ya utiliza la aplicación. No se requieren permisos IIS adicionales, extensiones PHP nuevas ni migraciones. El logotipo se incluye en los respaldos completos junto con SQLite, `app.key` y los demás recursos privados.


## Migración 009 — Semanas procesadas

Al entrar por primera vez con la versión 1.2.39 se aplica la migración 009, después de crear un respaldo automático de SQLite. Registra las semanas ISO (año + número de semana) de cada ejecución histórica en `report_run_weeks`. No borra ni altera los reportes previos. Tras migrar, las cargas nuevas se comprueban contra este registro antes de procesar y se vuelven a comprobar en una transacción SQLite inmediata al guardar.

La eliminación de una ejecución está disponible exclusivamente para Administradores desde Historial. El servidor elimina de forma permanente sus datos relacionados y artefactos privados. No elimines manualmente filas ni archivos para liberar una semana; utiliza la acción confirmada del historial para que SQLite y el almacenamiento queden sincronizados.
