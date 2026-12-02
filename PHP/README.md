# Acceso a Smart Business

Los estilos de la interfaz se encuentran en `Estilos_CSS` en la raíz del proyecto: `login.css` para el inicio de sesión y `portal.css` para las páginas internas.
Los archivos JavaScript se encuentran en `Desarrollos_JS` en la raíz del proyecto.

## Requisitos y prueba local

- PHP 8.0 o posterior con la extensión `pdo_mysql`.
- MySQL o MariaDB y una base de datos llamada `extranet_business`.
- Apache o Nginx con PHP para servirla en producción. La raíz pública del sitio debe apuntar a la carpeta del proyecto para que `index.php`, `PHP/`, `Estilos_CSS/`, `Desarrollos_JS/` y `Logo/` queden en las rutas esperadas.

Para una prueba local en Windows o Linux, abre una terminal en la raíz del proyecto y ejecuta:

```text
php -S 127.0.0.1:8000
```

Visita `http://127.0.0.1:8000/`. El servidor integrado de PHP es solo para desarrollo y demostraciones locales; no lo uses como servidor de producción.

## Configuración local de MySQL

1. Crea el archivo de configuración fuera del directorio público del servidor web y limita su acceso al administrador y a la cuenta que ejecuta PHP. No compartas ni subas este archivo al repositorio. Por defecto, en XAMPP se busca `C:\xampp\private\smart-business-db.php`; en Linux se busca `/etc/smart-business/smart-business-db.php`. Para usar otra ubicación, define `SMART_BUSINESS_DB_CONFIG` con la ruta absoluta del archivo.
2. Escribe la configuración siguiente, sustituyendo el usuario y la contraseña por las credenciales de MySQL. La base de datos `extranet_business` debe existir. Durante la instalación el usuario necesita permisos para crear tablas, consultar e insertar datos; durante el funcionamiento necesita SELECT, INSERT y UPDATE en las tablas de la aplicación.

   ```php
   <?php
   return [
       'host' => '127.0.0.1',
       'database' => 'extranet_business',
       'username' => 'USUARIO_MYSQL',
       'password' => 'CONTRASEÑA_MYSQL',
   ];
   ```

3. Crea el usuario administrador desde la raíz del proyecto:

   ```powershell
   powershell -ExecutionPolicy Bypass -File .\PHP\crear-administrador.ps1
   ```

   Si usas una ubicación distinta de la predeterminada en AlmaLinux con PHP-FPM, configura la variable en el pool (por ejemplo, en `/etc/php-fpm.d/www.conf`) y reinicia PHP-FPM. Para ejecutar comandos PHP desde la terminal con esa ubicación personalizada, exporta la misma variable antes del comando:

   ```ini
   env[SMART_BUSINESS_DB_CONFIG] = /etc/smart-business/smart-business-db.php
   ```

   ```bash
   export SMART_BUSINESS_DB_CONFIG=/etc/smart-business/smart-business-db.php
   ```

   Para el instalador, desde la raíz del proyecto, ejecuta:

   ```bash
   read -r -s -p "Contraseña inicial de vcanova: " ADMIN_PASSWORD
   printf '\n'
   printf '%s\n' "$ADMIN_PASSWORD" | php PHP/install-admin.php
   unset ADMIN_PASSWORD
   ```

   En Windows, el script solicita dos veces la contraseña para confirmarla; en AlmaLinux, el comando la solicita una vez. No la compartas. Debe tener entre 8 y 72 bytes en UTF-8. El instalador crea las tablas `usuarios`, `roles`, `modulos` y `permisos` si no existen; no modifica ni reemplaza un usuario `vcanova` existente. El rol inicial Administrador tiene acceso completo y el rol Usuario parte sin permisos.

4. Abre la URL que corresponda a la raíz pública configurada en Apache/Nginx e inicia sesión con `vcanova` y la contraseña elegida. Después de la instalación, reduce los permisos de la cuenta de MySQL a los necesarios para el funcionamiento.

## Seguridad y alcance

Las contraseñas de los usuarios se guardan como hashes; la contraseña de MySQL permanece en el archivo privado. El inicio de sesión usa sesiones y tokens CSRF. La sesión termina al cerrar el navegador o después de dos horas de inactividad. El formulario no incluye recuperación de contraseña ni sesiones persistentes.

Los administradores pueden crear roles, configurar permisos y gestionar usuarios. Los demás roles empiezan sin permisos; solo pueden acceder a los módulos y acciones autorizados. Solo un administrador puede asignar otros roles o modificar sus permisos.

El portal muestra en el menú lateral y en los accesos rápidos únicamente las opciones disponibles para el usuario. En escritorio se puede reducir el menú lateral; en móviles y tablets el botón «Menú» permite mostrar u ocultar la navegación.

El módulo Clientes permite registrar y editar clientes desde Área Comercial. El buscador filtra los clientes activos por razón social, RUC, certificado y año de registro; requiere JavaScript. Se guarda la fecha de los nuevos clientes; los anteriores aparecen en «Sin fecha» porque su fecha de registro no se conoce. El certificado se selecciona entre OEA, BASC, ISO 2800 y No-Tiene; los valores anteriores se conservan al editar. Su estado se selecciona manualmente. Con el permiso «Eliminar» de Clientes se puede archivar un cliente y restaurarlo desde «Clientes archivados»; sus datos no se eliminan. El administrador puede asignar los permisos de Clientes desde Roles y permisos; los demás roles no reciben acceso automáticamente.

En Clientes, el filtro de homologación distingue «Homologado», «No homologado (pendiente)» y «Sin indicar». El motivo es obligatorio al registrar o guardar un cliente con estado «Pendiente» y se selecciona entre «Falta de respuesta», «Falta documentación» y «Falta contacto»; quienes tienen el permiso correspondiente de Clientes pueden modificarlo. Los motivos de texto anteriores se conservan al editar; los registros anteriores sin motivo muestran «Sin registrar» hasta que se completen. El filtro de criticidad solo aparece con «Ver» de BASC Comercial, además del acceso a Clientes; limita ese permiso a los roles autorizados. La criticidad usa la evaluación de la matriz de clientes homologados; los no homologados se consideran «No evaluado» aunque conserven una evaluación anterior. Los filtros se combinan con el año y la búsqueda y requieren JavaScript.

En BASC → Comercial, la matriz muestra los mismos clientes activos cuyo estado es «Homologado», independientemente de su certificado. El rubro y las cinco respuestas se guardan por cliente y no se rellenan automáticamente con datos supuestos. El puntaje cuenta los «Sí», incluso con respuestas pendientes: 0 queda sin clasificar, 1–2 es «NO CRÍTICO» y 3–5 es «CRÍTICO». La matriz señala cuando faltan respuestas. El filtro de criticidad permite mostrar clientes críticos o no críticos; «Todas» incluye también los que están sin clasificar. Se combina con el año de registro y la búsqueda y requiere JavaScript. Si el cliente deja de estar homologado o se archiva, desaparece de la matriz; su evaluación se conserva por si vuelve a estar activo y homologado. El administrador puede asignar los permisos independientes «Ver» y «Editar» del módulo «BASC Comercial» desde Roles y permisos; los demás roles no reciben acceso automáticamente.

El código, la versión y la fecha del documento se guardan de forma compartida. Para modificarlos se necesita «Ver» de BASC Comercial y el permiso independiente «Editar» de BASC Documento; el administrador tiene acceso completo. El permiso de BASC Documento se configura desde Roles y permisos y no concede permiso para modificar las evaluaciones de clientes.

En «Procedimientos y Manuales» se consultan documentos por área. El menú lateral muestra los documentos disponibles y el visor presenta sus páginas como imágenes, sin enviar el PDF original ni permitir seleccionar su texto. Solo el administrador y los usuarios con «Ver» y al menos uno de los permisos «Crear», «Editar» o «Eliminar» pueden descargar el PDF original, dentro de las áreas autorizadas. Esto no impide guardar las imágenes, hacer capturas de pantalla o fotografiar el documento; además, el visor por imágenes no ofrece selección de texto ni lectura del contenido mediante lector de pantalla. El menú independiente «Administrar manuales» permite gestionarlos con esos mismos permisos de acceso. Cada operación requiere su permiso correspondiente; eliminar borra definitivamente el documento. El administrador puede seleccionar cualquier área y asigna el área de cada usuario desde Usuarios y roles. Los demás usuarios pueden acceder a su propia área o, si tienen «Ver» del permiso independiente «Manuales de todas las áreas», a todas las áreas; este permiso no reemplaza los permisos de «Manuales y procedimientos». Las cuentas sin área solo pueden acceder si tienen ese permiso adicional. El administrador configura estos permisos desde Roles y permisos; los roles existentes no los reciben automáticamente al instalar el módulo.

El visor requiere `pdfinfo` y `pdftoppm` de Poppler y la función `proc_open` de PHP. En AlmaLinux instala `poppler-utils` y asegúrate de que ambos ejecutables estén en `/usr/bin`; en Windows instala Poppler y crea `C:\xampp\private\smart-business-poppler.php` con `<?php return 'C:\\ruta\\a\\poppler\\bin';`, indicando el directorio que contiene ambos ejecutables. En Linux se puede usar `/etc/smart-business/smart-business-poppler.php` del mismo modo; alternativamente, configura `SMART_BUSINESS_POPPLER_DIR` en el entorno de PHP con esa ruta. PHP necesita permiso de ejecución, un `max_execution_time` de al menos 90 segundos y acceso de lectura y escritura a un directorio temporal fuera de la raíz pública, restringido a la cuenta del servidor. El visor crea archivos temporales y los elimina al finalizar; cada página se convierte bajo demanda. Los PDF cifrados que requieran contraseña no se pueden visualizar.

Recursos Humanos → Personal contiene fichas de personal y sus documentos, incluidos datos bancarios, familiares y de salud. El administrador tiene acceso completo; los demás roles necesitan el permiso «Ver» y el permiso específico «Crear», «Editar» o «Eliminar» para cada operación. «Eliminar» permite archivar y restaurar fichas y eliminar definitivamente adjuntos; dar de baja requiere «Editar» y una fecha de cese. Los permisos no se asignan automáticamente. Todos los usuarios con «Ver» pueden consultar todos los campos y descargar los documentos, incluso los de fichas archivadas; limita ese permiso a personal autorizado. La foto admite JPG o PNG hasta 5 MiB y los adjuntos PDF, JPG o PNG hasta 50 MiB por archivo. Para agregar contratos, contactos e hijos adicionales se requiere JavaScript. Los bancos de sueldo y CTS se seleccionan entre BBVA, BCP y Scotiabank; el régimen pensionario ofrece SNP - ONP (DL 19990), SNP (DL 20530), Integra, Horizonte, Profuturo, Prima, Habitat y sin régimen pensionario. Los valores anteriores fuera de estas listas se conservan al editar cada ficha. Los campos cuyos catálogos no estaban especificados se ingresan como texto libre. Los datos se almacenan en la base de datos sin cifrado específico de aplicación: protege el servidor y los respaldos, usa HTTPS y limita el acceso a la base de datos. Incluye `personal` y `personal_documentos` en los respaldos.

Recursos Humanos → Contratos permite buscar por nombre o documento, ordenar por próximo vencimiento, activar o desactivar el color y seleccionar una persona para ver su detalle. Muestra únicamente el último contrato según el orden guardado en la ficha de cada persona, no necesariamente el de inicio más reciente; los anteriores permanecen en la ficha de Personal. Los estados se calculan únicamente a partir de la fecha de fin: 7 o más días es «Vigente», de 1 a 6 es «Por vencer» y 0 o menos es «Vencido»; una fecha de fin vacía se muestra como pendiente, no como contrato indefinido. La fecha actual corresponde a la zona horaria configurada en PHP. El resumen cuenta el último contrato por persona y, por separado, las personas sin contratos; refleja los resultados de la búsqueda. La consulta incluye las fichas activas, inactivas y archivadas, con indicación cuando corresponda. Es de solo lectura y requiere «Ver» de Recursos Humanos; los contratos se agregan o modifican exclusivamente en la ficha de Personal, sin duplicar la información.

En la ficha de Personal, el tipo de contrato se selecciona de la lista de modalidades solicitadas, identificadas por los códigos 01–14, 98 y 99. Los tipos de texto registrados anteriormente se conservan al editar cada contrato; no se convierten automáticamente a un código.

Recursos Humanos → Control de documentos muestra los documentos de identidad, la lista de documentos y los archivos adjuntos de las fichas activas, inactivas y archivadas, agrupados por trabajador. Al ordenar por próximo vencimiento se ordenan los documentos de cada trabajador y los trabajadores por su primer resultado. Es de consulta y utiliza la misma clasificación de vencimientos de Contratos; una fecha vacía significa pendiente, no ausencia de vencimiento. La ficha solo dispone de una fecha de vencimiento de identidad, que se muestra para los documentos de identidad en conjunto; no indica a cuál de ellos corresponde. Al subir un adjunto en Personal se pueden indicar tipo y vencimiento opcionales; quienes tienen «Editar» de Recursos Humanos pueden completar o cambiar esos datos en adjuntos anteriores. Los archivos PDF, JPG y PNG se pueden visualizar en otra pestaña o descargar; la visualización depende del navegador y no impide guardar el archivo. Los datos se guardan en Personal, no en el control. El acceso corresponde a «Ver» de Recursos Humanos o al permiso independiente «Ver» de Control de documentos, además del administrador. Este permiso independiente también permite visualizar y descargar todos los adjuntos de personal, pero no acceder a las fichas completas, fotos ni modificar documentos; asígnalo solo a roles autorizados desde Roles y permisos. Los roles existentes no lo reciben automáticamente.

La lista de documentos de cada ficha se marca manualmente y es independiente de los archivos adjuntos y sus fechas. Las casillas empiezan sin marcar, incluso si hay adjuntos anteriores; esto no determina si se recibió el documento. Para modificarla se necesita «Editar» de Recursos Humanos; las fichas archivadas son de solo lectura. Se introduce una fecha de vencimiento por tipo cuando corresponda: las indicaciones «Cada 3 meses» y «Cada 2 años» son referencias, no cálculos automáticos. Una fecha vacía queda pendiente; al desmarcar un documento se conserva su fecha. Acuerdo de confidencialidad, certificado de estudios, CV y estudio de seguridad para empleados se indican como «No vence» una vez recibidos. Los demás tipos permiten una fecha manual. Incluye `personal_documentos_checklist` en los respaldos. Tras sincronizar código en una instalación existente, ejecuta `php PHP/actualizar-personal.php` con permisos de creación de tablas.

Recursos Humanos → Entrega de Boletas controla los estados «Pendiente», «Entregado» y «No aplica» de cada mes, las gratificaciones de julio y diciembre y las CTS de mayo y noviembre, sin subir archivos ni registrar depósitos. Los totales de boletas y CTS son independientes y cuentan solo las entregas marcadas como entregadas. El desplegable incluye desde 2020 o el ingreso más antiguo hasta el año siguiente, además de años anteriores con registros. Las fichas inactivas y archivadas permanecen visibles; las archivadas son de solo lectura. Los estados no registrados aparecen como pendientes, sin determinar automáticamente si corresponden al período laboral. Guarda los cambios por trabajador antes de editar otro: al guardar se recarga la página. Con JavaScript se advierte antes de descartar cambios pendientes.

El cuadro de vacaciones suma 30 días por cada aniversario completo desde la fecha de ingreso de Personal, hasta la fecha de cese si existe; para un ingreso el 29 de febrero se considera el 1 de marzo en años no bisiestos. El año seleccionado es calendario: el corte es el 31 de diciembre de ese año o la fecha actual, si es anterior. Los períodos gozados se registran con fechas y días, admitiendo dos decimales; deben haber concluido, estar dentro del período laboral y del año seleccionado, no superponerse con otros y no exceder en días la duración del período. Divide los períodos que cruzan de año. El saldo pendiente acumulado es el total ganado menos todos los períodos gozados hasta el corte, y puede ser negativo. Es imprescindible registrar todo el historial desde el ingreso para obtener un saldo correcto; los períodos se pueden eliminar para corregirlos. Sin fecha de ingreso no se calcula el saldo. El cálculo no contempla reglas especiales de regímenes laborales ni suspensión de acumulación.

Para boletas, CTS y vacaciones se requieren los permisos independientes «Ver» y, para modificar, «Editar» de Entrega de boletas; el administrador tiene acceso completo. Los roles existentes no reciben permisos automáticamente. Incluye `entrega_boletas` y `personal_vacaciones` en los respaldos. Tras sincronizar código en una instalación existente, ejecuta `php PHP/actualizar-personal.php` con permisos de creación de tablas.

El menú Cobranzas muestra la cartera importada en Clientes por Cobrar. Para el período mensual o anual, las deudas positivas se clasifican por `Fch. Vcto.` (columna D) o, si está vacía, por `Fch. Emisión` (columna A). Los saldos negativos y los documentos con saldo cero se clasifican por emisión, en cada moneda independientemente. Los cargos y abonos son los valores del reporte de los documentos así seleccionados, no un historial de pagos por fecha. Los saldos positivos se muestran como deuda y los negativos por separado como saldos a favor; soles y dólares no se convierten ni se suman.

El estado y la antigüedad de la deuda se calculan con la columna D y la fecha actual de MySQL, sobre los saldos de la carga seleccionada. Una deuda sin fecha en D figura como «Sin vencimiento»; usar la emisión para ubicarla en el período no supone que esté vencida. El rango «Desde/Hasta» es el rango del reporte, no garantiza que los saldos estén actualizados. La actividad del robot, Yape y confirmación de pagos siguen sin integración.

El listado de clientes con deuda del dashboard agrupa por código y nombre del reporte los documentos con saldo positivo de la carga, moneda y período seleccionados. Muestra la cantidad y los números de esos documentos, la deuda vencida, la no vencida, la deuda sin vencimiento y la deuda positiva total, sin compensar saldos a favor. Ordena primero por deuda vencida y luego por deuda total. «Buscar documentos» busca el código en toda la carga seleccionada y puede mostrar resultados fuera del período o coincidencias parciales.

El análisis gráfico del dashboard utiliza los mismos filtros y saldos positivos. Presenta hasta diez clientes ordenados por deuda total y distribuye las deudas entre no vencidas, los rangos de 1–30, 31–60, 61–90 y 91–180 días vencidos, más de 180 días y sin vencimiento. El número de documentos con deuda cuenta filas del reporte con saldo positivo, no documentos con saldo cero o a favor.

Los filtros del dashboard permiten elegir un cliente por código, año, mes y moneda. Con JavaScript, escribe el nombre o RUC/código y selecciona el cliente de la lista; borra la búsqueda para ver todos. Sin JavaScript se utiliza el selector de clientes. «Todos» en el año consulta todos los años de la carga: con un mes concreto, incluye ese mes de cada año; con «Todos los meses», incluye toda la carga. Para un año concreto, «Todos los meses» consulta el año completo. «Todas las monedas» muestra paneles independientes para soles y dólares, sin convertir ni sumar importes. La selección de carga sigue disponible; al cambiar de carga, un cliente que no exista en ella queda seleccionado y mostrará resultados vacíos hasta elegir otro.

Clientes por Cobrar admite el reporte SIFI «Cuentas por cobrar - resumidos» en formato `.xls` con las mismas columnas, estructura agrupada y totales del modelo, hasta 10 MiB y 10 000 filas. Comprueba los totales por cliente y general, rechaza fórmulas, formatos incorrectos y archivos ya importados, y guarda cada carga completa en una transacción. La última carga es la cartera vigente; el historial se consulta desde el selector y no se mezcla con ella. El archivo original no se almacena, pero sí sus datos, nombre, rango, usuario y fecha de carga. El selector de año utiliza las mismas fechas de clasificación que el dashboard y ofrece los años con datos de la carga y moneda seleccionadas. El buscador sugiere clientes de la carga consultada por nombre y RUC o código; también admite texto libre para buscar documentos u órdenes. Al elegir una sugerencia se busca su código, que puede coincidir parcialmente con otros clientes. Tanto el resumen como la tabla aplican el año, la búsqueda y el estado; el resumen incluye todas las páginas del resultado. Para obtener el saldo total de un cliente de todos los años, selecciona «Todos» en Año y Estado y búscalo por su nombre o código.

En Clientes por Cobrar, para soles, «Cargo (Q)» muestra el cargo del documento, «Abono (R)» su abono y «Saldo (S)» su saldo importado. La tarjeta «Deuda Total por Cobrar» suma los valores positivos y negativos de la columna S de los documentos que coinciden con los filtros seleccionados. «Total General del Cliente» suma los saldos positivos sin descontar los saldos a favor; si los filtros coinciden con varios clientes, incluye a todos ellos. «Saldos a favor / Abono» muestra por separado los saldos negativos, no la suma de todos los abonos de la columna R.

Consultar Cobranzas requiere «Ver»; subir reportes requiere además «Crear» de Cobranzas. El administrador tiene acceso completo y los roles existentes no reciben permisos automáticamente. Incluye `cobranzas_importaciones` y `cobranzas_documentos` en los respaldos; limita su acceso y utiliza HTTPS, pues contienen información financiera.

Para instalar el lector Excel, se necesitan PHP 8.1 o posterior, Composer y las extensiones PHP `gd`, `zip`, `mbstring`, `fileinfo`, `dom`, `xml`, `xmlreader`, `xmlwriter`, `simplexml`, `iconv` y `zlib`. Desde la raíz ejecuta `composer install --no-dev --no-interaction`; en el servidor web deben estar habilitadas las mismas extensiones. Configura `upload_max_filesize` al menos en `10M`, `post_max_size` por encima de ese valor y `memory_limit` en `512M`; reinicia PHP después de modificar su configuración. La carpeta `vendor` no se sincroniza con Git, por lo que Composer debe ejecutarse también en cada servidor de despliegue.

En una instalación existente ejecuta `C:\xampp\php\php.exe .\PHP\actualizar-cobranzas.php` en XAMPP o `php PHP/actualizar-cobranzas.php` en Linux con la configuración privada de base de datos disponible y permisos para crear tablas e insertar módulos. El proceso es aditivo y no asigna permisos. El usuario de aplicación necesita SELECT e INSERT sobre ambas tablas. Después asigna «Ver» y, para cargar archivos, «Crear» al rol correspondiente desde Roles y permisos. Las instalaciones nuevas incluyen el esquema.

En una instalación existente ejecuta `C:\xampp\php\php.exe .\PHP\actualizar-personal.php` en XAMPP o `php PHP/actualizar-personal.php` en Linux; crea o actualiza las tablas y registra los módulos sin asignar permisos. El usuario de instalación necesita permisos de creación, modificación e inserción; el usuario de la aplicación necesita SELECT, INSERT, UPDATE y DELETE para los adjuntos. La instalación nueva incorpora el esquema. PHP requiere las extensiones `mbstring` y `fileinfo`; para adjuntos de 50 MiB se aplican los límites de PHP y MySQL indicados para los manuales.

Los PDF se almacenan en la base de datos y se admiten archivos de hasta 50 MB (50 MiB). PHP necesita la extensión `fileinfo`. Para permitir ese tamaño configura en el servidor PHP `upload_max_filesize = 50M`, `post_max_size = 64M` y `memory_limit = 256M` o superior; en MySQL configura `max_allowed_packet = 64M` o superior. Reinicia los servicios después de cambiar su configuración. Los respaldos de la base de datos deben incluir la tabla `manuales`.

En una instalación existente, ejecuta `C:\xampp\php\php.exe .\PHP\actualizar-manuales.php` en XAMPP o `php PHP/actualizar-manuales.php` en Linux para agregar el área a los usuarios y crear la tabla y el módulo de manuales. Como alternativa, se puede ejecutar el archivo local `SQL/actualizar-manuales.sql` sobre la base de datos de la extranet; los archivos SQL están ignorados por Git y no se incluyen en el repositorio. Ambos procedimientos conservan los usuarios existentes y pueden ejecutarse más de una vez. Se requieren permisos para consultar `information_schema`, crear y modificar tablas e insertar módulos. Después asigna áreas y permisos a los usuarios correspondientes. En instalaciones nuevas el instalador inicial crea este esquema.

En una instalación existente, ejecuta desde la raíz del proyecto `C:\xampp\php\php.exe .\PHP\actualizar-clientes.php` en XAMPP o `php PHP/actualizar-clientes.php` en Linux para crear o actualizar las tablas y registrar los módulos sin modificar los datos existentes. Se requieren permisos de creación y modificación de tablas e inserción. En una instalación nueva, el instalador inicial crea los módulos.

HTTP es apropiado solo para pruebas locales: antes de publicar o usar la extranet en una red, configura HTTPS, protección frente a intentos repetidos de acceso a nivel de servidor y permisos restringidos para la configuración y la base de datos. El bloqueo actual tras cinco intentos fallidos solo afecta a la sesión del navegador y no sustituye una protección contra fuerza bruta. No hay recuperación automática de contraseñas.
