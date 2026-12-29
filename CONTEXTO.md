# Guía vigente de producción — Un Toque de Luz

Actualizada: 2026-12-29. API Laravel 13.45 / PHP 8.3; frontend React/Vite. Esta es la única guía operativa vigente. Los resultados históricos se identifican por fecha y no sustituyen las verificaciones de un nuevo despliegue.

## Clases mensuales, cuotas y recuperaciones

En la interfaz, los ciclos se llaman **clases mensuales**; la API y la base de datos conservan el nombre `ciclo`.

- El precio configurado es la **cuota mensual**. Al inscribirse se genera automáticamente en Pagos una cuota por cada mes con clases reservadas. Si la inscripción es después del día 15, la cuota de ese mes es la mitad. Cada clase individual genera su propio cargo.
- Para subir (o corregir) la cuota se usa **Actualizar cuota** en administración, con el mes desde el que rige (el actual o uno futuro). Se actualizan las cuotas sin pagos desde ese mes; las pagadas, parciales o con importe manual no cambian, y los descuentos se conservan. El historial queda en `ciclo_cuotas`, así que inscripciones y ampliaciones usan el valor de cada mes. Con alumnos inscriptos, la cuota no se cambia desde **Editar**. El precio por clase individual sí, y vale para reservas nuevas. Requiere la migración `2026_12_29_020000_create_ciclo_cuotas_table` (probada solo en SQLite).
- Al dar de baja la inscripción se anulan las cuotas sin ningún pago de los meses siguientes; la del mes en curso se mantiene.
- Administración registra los pagos a mano y puede recorrer las cuotas por mes en **Pagos**. **Generar cuotas faltantes** crea las de inscripciones anteriores a esta regla; conviene revisar que no queden junto a un cargo único antiguo por el mismo período.
- Para usar un crédito de recuperación, la cuota del mes de la clase de origen debe estar pagada por completo y con importe mayor a cero, y el alumno no puede adeudar cargos de meses anteriores. El crédito se conserva y la pantalla explica el bloqueo; las reglas de vencimiento y cupo siguen vigentes.
- Los textos legales en borrador todavía describen ciclos y precio único; falta revisarlos.
- En **Pagos → Nuevo cargo**, al elegir un alumno se puede vincular el nuevo cargo manual a una de sus inscripciones. Luego hay que registrar y aplicar el pago completo; los cargos manuales existentes sin vínculo no habilitan recuperaciones. No se admiten cargos duplicados de la misma inscripción y mes ni cargos posteriores para un mes adicional al que el alumno ya se inscribió gratis.
- Administración puede ampliar un ciclo generado a una fecha posterior. Se generan solo las clases nuevas no pasadas; se conservan las reservas y no se inscribe ni cobra automáticamente a los alumnos existentes. Desde **Mis reservas** pueden inscribirse a cada mes adicional y ver la cuota antes de confirmar; se crea al hacerlo, con la misma regla de media cuota después del día 15. Los días agregados del mes en que terminó el período original no generan un cargo adicional. Repetir una ampliación dentro de un mes ya contratado no genera otro cargo.
- Quienes se inscriban por primera vez después de una ampliación reservan todas las clases futuras, con una cuota por cada mes.
- La migración `2026_12_29_010000_add_cycle_extensions` permite varios cargos mensuales por inscripción y guarda el fin original del ciclo. Se probó únicamente con SQLite temporal: respaldar la base y ejecutar `php artisan migrate` antes de usar la función. No se aplicó a la base real ni se verificaron migración o concurrencia en MySQL.
- Validación de las cuotas mensuales: suite de API con 180 pruebas (2 omitidas) sin fallos; frontend 60 de 61 (la de empaquetado no corre porque Windows tiene deshabilitados los scripts `.ps1`) y compilación correcta. No se probó en navegador ni con la base real.

## Cambio de hora de clases generadas

- En administración, **Cambiar horario** modifica la hora de las próximas clases programadas de un horario del ciclo, sin cambiar el día, las clases anteriores, las reservas ni otros ciclos que comparten ese horario. La hora del ciclo se conserva para futuras clases generadas e inscripciones.
- El aviso por correo a personas con reservas afectadas es opcional; se muestra la lista de fallos para avisar manualmente. El envío utiliza Resend y requiere su configuración. La operación conserva el cambio aunque falle un correo.
- La migración `2026_12_29_000000_add_cycle_schedule_start_override` se probó en SQLite temporal, pero no se aplicó a la base local real ni se verificó en producción. Respaldar la base y ejecutar `php artisan migrate` en el entorno correspondiente. No se verificó concurrencia MySQL ni envío real de avisos.

## Balance Fitboard y categorías de ciclos

- Al crear o editar un ciclo, administración selecciona **Yoga**, **Balance Fitboard** u **Otros** y puede agregar una descripción. La categoría es independiente del nombre. Los ciclos existentes se asignan a Yoga al migrar; se pueden reclasificar desde administración.
- La página `/balance-fitboard` muestra únicamente ciclos activos de Balance con sus clases futuras generadas, disponibilidad y precios. Comparte las cuentas y reservas de Yoga; el enlace a reservas conserva el filtro de Balance. La página pública de Yoga muestra solo sus ciclos.
- Los datos públicos se consultan en `GET /api/public/balance-fitboard/cycles` y `GET /api/public/yoga/cycles`. La pantalla de reservas sin categoría muestra Yoga; Balance y Otros se consultan con su categoría explícita. En administración, las clases generadas muestran el tipo y el nombre del ciclo, incluso si fue archivado.
- La migración `2026_12_22_030000_add_tipo_and_descripcion_to_ciclos_table` se probó en SQLite temporal, pero **no se aplicó a la base local real ni se verificó en producción**. Antes de usar la función, respaldar la base y aplicar las migraciones pendientes mediante el procedimiento del entorno.
- En una prueba integrada con SQLite temporal se creó un ciclo Balance, se generaron cinco clases y se reservó una clase individual; se verificaron el filtro y el cupo. También se comprobó que la página Yoga excluye Balance y que la vista móvil no tiene desbordamiento horizontal. No se verificó concurrencia MySQL.
- Con autorización se eliminó de la base local el ciclo archivado de prueba `fitboard` y sus cuatro clases, tras verificar que no tenía reservas ni inscripciones.

## Reservas de clases individuales

- En la pantalla de reservas, **Ciclos** y **Clases individuales** aparecen en secciones separadas, con accesos directos y tarjetas del mismo formato. El ciclo conserva su precio y su inscripción por horarios fijos; cada ciclo tiene además un precio independiente por clase individual.
- Administración configura el precio individual al crear o editar cada ciclo. Los ciclos existentes quedan sin ese precio hasta que se configure; mientras tanto, la pantalla informa que no está disponible e impide reservar individualmente.
- El alumno puede elegir varias clases futuras del mismo ciclo con cupo. Cada reserva individual genera una inscripción, una reserva y, si el precio es mayor que cero, un cargo por el precio vigente al reservar. No se permite duplicar una reserva de la misma clase. Las reservas se muestran en **Mis reservas** y en el listado administrativo de clases y alumnos.
- Al cancelar una reserva individual se aplican las reglas existentes de aviso y recuperación; el cargo se conserva como historial. La inscripción al ciclo completo y la reserva individual utilizan los mismos cupos.
- API autenticada: `GET /api/booking/cycles/active` informa las clases, cupos y precio individual; `POST /api/booking/classes/{clase}/enroll` registra la inscripción individual. El backend valida ciclo activo, precio configurado, fecha futura, cupo y reserva previa.

### Estado de la migración y despliegue

- La migración `2026_12_18_000000_add_individual_class_booking` se aplicó correctamente en la base local configurada el 2026-12-18. Se verificaron la clave foránea de clase y los índices de `inscripciones`; reemplaza la restricción anterior de una inscripción por alumno y ciclo para permitir varias clases individuales.
- El primer intento local falló porque `precio_clase_individual` ya existía tras una aplicación parcial. La migración se ajustó para continuar desde ese estado sin borrar datos y se completó después. No se comprobó su aplicación en producción.
- Antes de desplegar, respaldar la base y aplicar la migración pendiente en el entorno de destino mediante el procedimiento disponible. Si el hosting no ofrece consola, definir con el proveedor un procedimiento de migración seguro antes de publicar; el volcado inicial histórico descrito más abajo no demuestra que incluya esta migración.
- No revertir esta migración a ciegas: restaurar la restricción anterior puede fallar si ya hay varias inscripciones del mismo alumno en un ciclo. Ante una reversión, respaldar y conciliar los datos antes de decidir el procedimiento.

### Verificaciones realizadas

- `php artisan test --filter=CycleBookingTest`: 38 pruebas aprobadas, incluida la reserva de dos clases individuales del mismo ciclo y el rechazo de duplicados.
- `node --test tests\bookingStudent.test.js tests\cycleRegistrationFlow.test.js`: 4 pruebas aprobadas para las secciones, precios y flujo de selección.
- `npm run build`: correcto. En una ejecución anterior de `npm test` hubo 38 pruebas aprobadas y una fallida ajena a reservas en `mueblesLed.test.js`; no se repitió la suite completa después del cambio de pantalla.
- Las pruebas de concurrencia MySQL se omitieron en la suite ejecutada; no se verificó concurrencia de reservas individuales. `npm run check:legal` sigue fallando por los diez marcadores legales pendientes indicados abajo.

## Reservas de actividades

- Administración define encuentros con fecha, horario, cupo, precio total y seña. Las actividades sin encuentros configurados continúan siendo informativas.
- La reserva de un encuentro solicita correo, teléfono y aceptación de privacidad; no requiere una cuenta. El botón de WhatsApp conserva su comportamiento anterior.
- Una actividad se puede eliminar cuando todas sus reservas están canceladas; se eliminan sus encuentros y reservas. Administración debe elegir individualmente si conserva o elimina cada pago vinculado. Los pagos conservados mantienen datos históricos de la actividad y de la reserva, incluidos correo y teléfono.
- La migración `2026_12_22_020000_add_historial_eliminacion_to_pagos_independientes` se probó solo en SQLite temporal, no en la base local real ni en producción. También debe estar aplicada la migración previa de pagos individuales.
- Prueba integrada en SQLite temporal: una reserva activa bloqueó la eliminación; con la reserva cancelada se eliminó la actividad y sus reservas, conservando un pago y eliminando otro según lo elegido. No se verificó la concurrencia real en MySQL.
- Las reservas de todas las actividades se administran juntas. Una reserva pendiente de seña ocupa cupo sin vencimiento automático; administración confirma la seña manualmente o cancela la reserva para liberar el lugar. No hay pago online.
- Los datos de contacto y el historial de reservas requieren acceso restringido a administración. El texto legal continúa en borrador y debe revisarse antes de publicar.
- La migración `2026_12_18_010000_create_actividad_booking_tables` se aplicó correctamente en la base MySQL local el 2026-12-18 (lote 13); también se probó en SQLite temporal. No se verificó en producción. Respaldar la base de destino y aplicar las migraciones pendientes antes de habilitar la función.
- En una prueba integrada con base temporal se creó una actividad con encuentro, se reservó como invitado y se confirmó y canceló la reserva desde administración; se comprobó que la cancelación libera el cupo. No se verificó la concurrencia contra MySQL.

## Pagos individuales

- En Pagos, administración puede registrar importes para una actividad o un concepto libre indicando el nombre de la persona, sin exigir cuenta. Puede vincular opcionalmente una reserva de la actividad. El pago y su anulación no confirman ni modifican la reserva; la seña se confirma manualmente.
- Estos pagos se conservan separados de las cuentas corrientes de alumnos y se muestran por mes con su total vigente. La anulación conserva el historial y requiere motivo. Al eliminar una actividad, administración elige individualmente qué pagos conservar y cuáles eliminar definitivamente.
- La migración `2026_12_22_010000_create_pagos_independientes_table` se probó solo en SQLite temporal; no se aplicó a la base local real ni se verificó en producción. Respaldar la base de destino y aplicar las migraciones pendientes antes de usar la función.
- Se probó en navegador el registro de un pago libre y otro vinculado a una reserva, la anulación y el total; la reserva permaneció pendiente. El borrador legal requiere revisión antes de publicar.

## Entorno y configuración

- Dominio del frontend: `untoquedeluz.com.ar`.
- API: `api.untoquedeluz.com.ar`, con document root apuntando a `api.untoquedeluz/public`.
- PHP del hosting: 8.3. La base local real ya tiene aplicada la migración Sanctum; no ejecutar `migrate:fresh` sobre bases con información sin autorización y respaldo verificado.
- El seeder principal incluye `AdminInicialSeeder`: crea un administrador con email verificado usando `INITIAL_ADMIN_EMAIL` y `INITIAL_ADMIN_PASSWORD` del `.env` privado. La contraseña debe tener entre 12 y 100 caracteres. Si faltan credenciales, en consola interactiva las solicita y oculta la contraseña; en ejecución no interactiva deben configurarse antes. Al repetir el seed no cambia la contraseña de una cuenta existente con ese email y le asigna el perfil Admin. No guardar credenciales en el repositorio ni volcarlas al compartir un dump.
- Zona horaria: `America/Argentina/Buenos_Aires` en ambos ejemplos y en PHPUnit. Las reglas de 24 horas, cambio de mes, último día del mes, medianoche local y resumen de pagos tienen tests en esa zona.
- Producción: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=daily`, `LOG_DAYS=7`, `LOG_LEVEL=warning`.
- Cache/sesión/cola: `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`.
- Laravel 13 deja de derivar prefijos con guion bajo: `CACHE_PREFIX` y `SESSION_COOKIE` quedan fijados en `.env.example` y `.env.production.example` (en producción: `un_toque_de_luz_api_cache_` y `un_toque_de_luz_api_session`). Copiarlos al `.env` privado; si faltan, se usan los defaults nuevos (`-cache-`, `-session`).
- Endurecimiento: `config/cache.php` define `serializable_classes=false` y `config/session.php` define `serialization=json`. La app no guarda objetos en caché ni en sesión.
- Sanctum: emisión y expiración global a 30 días (`SANCTUM_TOKEN_TTL_MINUTES=43200`, `SANCTUM_EXPIRATION_MINUTES=43200`). Los tokens legacy con más de 30 días requieren nuevo login tras habilitar el límite global.
- Resend: `RESEND_VERIFY_SSL=true` en producción; el código solo permite omitir verificación TLS cuando `APP_ENV=local`. Configurar API key/remitente únicamente en el `.env` privado.
- Contacto: el formulario `/contacto` exige aceptar la Política de Privacidad y envía nombre, correo validado como `Reply-To`, rubro y mensaje por Resend a `CONTACT_RECIPIENT_EMAIL`. Configurar `RESEND_CONTACT_FROM_EMAIL` con una dirección del subdominio verificado en Resend y `RESEND_API_KEY`; los correos de verificación de cuenta, alta y recuperación usan `RESEND_FROM_EMAIL`, y `ADMIN_NOTIFICATION_EMAIL` continúa para avisos administrativos de registro. La API limita a 5 solicitudes por minuto por IP, rechaza el honeypot `company_website`, valida límites con `PublicContactRequest` y no envía respuesta automática ni guarda consultas en una tabla propia. Si Resend falla, responde con error; los logs no incluyen el mensaje ni el correo completo. Revisar antes de reenviar si el fallo de conexión deja incierto si el proveedor recibió el correo. La política sigue en borrador y requiere revisión antes de publicar.
- Tests de contacto: `api.untoquedeluz/tests/Feature/PublicContactTest.php` cubre From/To/Reply-To, honeypot, consentimiento, límites, `429` y fallo de Resend sin filtrar datos; `React.js/un_toque_de_luz/tests/contacto.test.js` cubre la validación del formulario. Ejecutar `php artisan test` desde la API y `npm test` desde el frontend.
- Recuperación de contraseña: `POST /api/password/reset-code` responde de forma genérica y envía un código de un solo uso al email registrado mediante Resend con `RESEND_FROM_EMAIL`; la tabla `password_reset_codes` guarda el hash asociado al ID de usuario, con vencimiento de 15 minutos y máximo cinco intentos. `POST /api/password/reset` valida el código y contraseña nueva, lo consume y revoca los tokens Sanctum existentes. Hay límite por IP y límite de tres solicitudes por hora y email. Probar con `php artisan test --filter=PasswordRecoveryTest` y `node --test tests/passwordRecovery.test.js`; el frontend se accede desde `/recuperar-contrasena`.
- Verificación de email: cuentas nuevas públicas y creadas por administración quedan sin verificar hasta ingresar el código de 6 dígitos en `/verificar-email`; el login no emite token antes de la verificación. `POST /api/email/verification-code` permite reenvío con respuesta genérica; `POST /api/email/verify` verifica y consume el código. `email_verification_codes` guarda solo el hash, expira en 15 minutos y admite hasta cinco intentos; límites por IP y tres solicitudes por hora por email. Los mensajes usan `RESEND_FROM_EMAIL`. Al cambiar email desde perfil o administración, la cuenta debe verificar la nueva dirección y se revocan sus sesiones. La migración `2026_12_26_020000_add_email_verified_at_to_yoguinis` marca verificadas las cuentas existentes; `2026_12_26_030000_create_email_verification_codes_table` crea el almacenamiento de códigos. No usar `migrate:fresh` en bases existentes. Probar con `php artisan test --filter=EmailVerificationTest`.
- Protección: límites probados para login, registro, cambio de contraseña, actividades públicas y ciclos públicos; cualquier exceso responde 429.

## Release sin SSH

El generador está en [deploy/build-release.ps1](deploy/build-release.ps1). El release completo **no se ejecutó**: primero revisar ese archivo y completar las decisiones legales listadas abajo. Requiere PHP 8.3, Composer, Node/npm y `React.js/un_toque_de_luz/.env.production` local. Verifica que `VITE_API_URL` use HTTPS y que `VITE_WHATSAPP_NUMBER` sea numérico, sin mostrar sus valores. El gate legal compara frontend, config Laravel staged y `.env.production.example` versionado de API; no lee el `.env.production` local para ese chequeo. El `.env` privado de API tampoco entra al ZIP ni se inspecciona; al configurarlo en hosting, mantener `LEGAL_POLICY_VERSION` y `LEGAL_POLICY_UPDATED_AT` alineados con el ejemplo versionado. Ante fallo elimina solo el directorio de release parcial creado por esa ejecución y restaura las variables de entorno temporales del checker. Produce tres ZIP bajo `release/`: API, frontend sin `imagenes-sitio/`, e imágenes iniciales; ignora env/tests/node_modules/logs/dumps y vuelve a inspeccionar los ZIP para rechazar archivos privados.

Secuencia sugerida después de revisar el script:

1. Generar una `APP_KEY` nueva con `php artisan key:generate --show` en el entorno local privado PHP 8.3. Pegarla directamente en el `.env` privado del hosting; no copiar la clave de desarrollo ni guardar el valor en el repo.
2. Crear el `.env` de producción desde `api.untoquedeluz/.env.production.example` en el administrador de archivos del hosting. Completar credenciales, `APP_KEY`, `TRUSTED_PROXIES` solo si corresponde, y variables privadas de Resend. No subir ningún `.env`.
3. Crear una base vacía con phpMyAdmin. Importar el volcado verificado descrito abajo.
4. Subir el ZIP de API fuera de la carpeta pública y extraerlo. Configurar el subdominio API con document root en la carpeta `public` de ese release.
5. Subir el ZIP de frontend y extraer su contenido en el document root de `untoquedeluz.com.ar`. En una instalación nueva, extraer también el ZIP de imágenes iniciales allí, para crear `imagenes-sitio/`; seguir las precauciones de actualización de la sección siguiente.
6. Activar SSL/AutoSSL desde el panel para el dominio y subdominio. Habilitar “Force HTTPS” en el panel; si no existe, aplicar la regla HTTPS del ejemplo `.htaccess` abajo.
7. En el selector PHP del panel, elegir PHP 8.3 y habilitar `ctype`, `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`, `bcmath` y `gd` si se procesan imágenes. No dejar un `phpinfo()` público.
8. Configurar permisos de escritura del usuario PHP sobre `storage`, `bootstrap/cache` y `public/storage/img`; no usar permisos globales 777.
9. Configurar DNS del dominio del front y un registro A/AAAA para `api.untoquedeluz.com.ar` hacia el hosting. Esperar propagación y verificar ambos hosts por HTTPS.
10. En Resend, verificar `untoquedeluz.com.ar`, copiar del panel sus registros DNS (DKIM/SPF), esperar el estado Verified y cargar el remitente/API key solo en el `.env` privado.
11. En el panel, crear un cron diario al horario indicado abajo. No hace falta un proceso residente ni SSH.
12. Completar la checklist manual al final de este documento antes de retirar el release anterior.

## Privacidad, términos y consentimiento

La fuente única del borrador está en `React.js/un_toque_de_luz/src/content/legalContent.js`: `borrador-2026-12-26-v5`, actualizado el `2026-12-26`. Las páginas públicas y el gate usan esa versión. No publicar como texto definitivo hasta resolver los marcadores y aprobar el contenido legalmente.

| Datos observados | Uso/riesgo relevante |
|---|---|
| Cuenta: nombre, apellido, domicilio, número, teléfono, fecha de nacimiento, email y hash de contraseña | La API actual autentica con `yoguinis`; cuentas nuevas y emails modificados requieren verificación con código. La tabla legacy `users` conserva campos 2FA. No hay edad mínima aplicada. |
| Inscripciones, horarios, reservas, asistencia/falta, cancelaciones y créditos | Historial operativo; vencimientos y cancelaciones se conservan. |
| Cargos, descuentos, pagos y aplicaciones | `nota`, referencias y motivos de descuento/anulación son texto libre y podrían contener datos personales o de salud escritos accidentalmente. |
| Notificaciones y tokens Sanctum | Notificaciones de registro incluyen nombre/email/fecha; tokens se guardan como hash. Resend envía avisos transaccionales configurados. |
| Consentimiento y recuperación | `consentimientos` registra usuario, tipo, versión y fecha/hora, sin IP. Los códigos de recuperación y verificación se guardan como hash; `password_resets` y `failed_jobs` legacy contienen email/token y payload/excepción, respectivamente. |
| Navegador e integraciones | Bearer token y datos de interfaz en `sessionStorage`; puede emitirse `XSRF-TOKEN` técnico. WhatsApp se abre por enlace. No se detectó analítica ni contenido remoto embebido. |

No hay campos estructurados para salud, lesiones o aptitud física, pero el texto libre puede recibirlos. La recuperación de contraseña y la verificación de email usan códigos de un solo uso enviados mediante Resend. La conservación no tiene purga automática general; los plazos legales y logs del hosting requieren confirmar con asesoría/proveedor. El borrado físico de una cuenta se rechaza cuando conserva reservas, inscripciones o consentimientos. Pagos/cargos se anulan y conservan; no se borran como historial.

El registro requiere aceptar ambos documentos. Una versión nueva vuelve a bloquear las funciones autenticadas hasta aceptar los documentos pendientes; aceptación y timestamp quedan asociados por tipo y versión. Perfil ofrece exportación JSON de los datos de esa cuenta (perfil, inscripciones, reservas, créditos, consentimientos, cargos, pagos y aplicaciones), sin contraseña ni token. La solicitud de supresión crea una notificación interna para administración y **no borra datos automáticamente**. Administración también puede consultar el historial de consentimiento y recibir esa solicitud.

Decisiones que bloquean la publicación definitiva y el release:

- Identidad legal, CUIT/DNI, domicilio y email de privacidad.
- La política indica que no se admiten menores de 18 años, pero el sistema aún no valida la edad. Definir su implementación y si se recolecta información de salud en campos libres.
- Plazo legal de conservación, jurisdicción y revisión de la limitación de responsabilidad/aptitud.
- Política de cancelación del estudio: el comportamiento actual expira créditos al final del mes; no reprograma automáticamente ni mantiene crédito sin vencimiento. Definir la política antes de afirmar otra cosa.
- Confirmar contrato, subprocesadores y región vigente de Resend/WhatsApp y los plazos de respuesta legal con asesoría.

El borrador de privacidad fue simplificado sin cambiar la versión compartida. Antes de publicar una versión revisada, actualizar la versión y fecha de forma coordinada en frontend y backend para que las aceptaciones reflejen el texto vigente.

`npm run check:legal` bloquea el release mientras existan marcadores deliberados o el contenido siga en borrador; no se deben reemplazar por datos inventados. El release debe permanecer bloqueado hasta completar la revisión.

El build del API se hace con `composer install --no-dev --optimize-autoloader`; el `composer.json` fija `config.platform.php=8.3`. En este hosting no usar `config:cache` ni `route:cache`: no hay consola para regenerarlas al cambiar el `.env`, y una cache vieja puede retener configuración anterior. La aplicación funciona con la carga normal de configuración.

## Carpetas públicas y `.htaccess`

```text
/home/USUARIO/apps/untoquedeluz-api/          API completa, vendor y .env privado
/home/USUARIO/apps/untoquedeluz-api/public/   document root de api.untoquedeluz.com.ar
/home/USUARIO/domains/untoquedeluz.com.ar/public_html/  contenido del ZIP frontend
```

El archivo `React.js/un_toque_de_luz/public/.htaccess` usa este fallback SPA; el build Vite lo copia a `dist/.htaccess`:

```apache
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteRule ^ /index.html [L]
</IfModule>
```

Para un servidor Apache que no fuerza HTTPS desde el panel, anteponer en ambos document roots (web y API), antes del fallback/router:

```apache
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteCond %{HTTPS} !=on
  RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
</IfModule>
```

Usar esta regla solo si Apache ve directamente la conexión TLS. Si el proveedor termina TLS en un proxy, preferir el redirect HTTPS del panel para evitar loops.

La API conserva `api.untoquedeluz/public/.htaccess` para enviar rutas dinámicas a `index.php`. No copiar el `.htaccess` de Laravel al document root del frontend.

## Imágenes y actualizaciones sin pérdida

- Clasificación del frontend: `imagenes-sitio/yoga/` contiene `principal.jpg` (antes `img/ActiYoga.jpg`), `Constelaciones4.jpg`, `CuencoAgua.png`, `Cuencoterapia4.jpg` y `logo_yoga.png`; `imagenes-sitio/balance-fitboard/` contiene `logo_balance.jpg` y `pestania_menu.png`; `imagenes-sitio/muebles-led/` contiene `logo_muebles_led.png` y `.gitkeep`; `imagenes-sitio/compartidas/` contiene `logo_principal.jpg`, usado en navegación y acceso, y los logos de marca conservados aunque no se usan actualmente `logo_luz.jpg` y `Logo-gota-de-Agua.jpg`. Se conservan nombres y mayúsculas. Subir archivos adicionales a estas carpetas **no crea una galería ni los muestra automáticamente**. Se puede reemplazar `yoga/principal.jpg` por un JPEG con exactamente esa ruta; hacer backup antes.
- En una primera instalación vacía, extraer el ZIP `*-imagenes-iniciales.zip` en el document root además del ZIP frontend. En actualizaciones, **no extraer el ZIP de imágenes iniciales sobre archivos existentes**: contiene originales y puede sobrescribir cambios. El ZIP frontend normal no contiene `imagenes-sitio/`; extraerlo sin borrar esa carpeta. Si se usa un document root nuevo o se limpia el existente, copiar antes la carpeta completa desde un backup verificado y restaurarla en el nuevo root antes de publicar.
- Antes de publicar esta actualización, revisar cada archivo de la clasificación en su nueva ruta: para los archivos trasladados desde `img/`, copiar primero la versión existente del hosting a la ruta nueva si falta, preservando personalizaciones y mayúsculas; no mover ni borrar los originales, necesarios para rollback y posibles enlaces externos. Para los logos nuevos y cualquier otro archivo aún faltante, copiar solo ese archivo desde el ZIP de imágenes iniciales tras comprobar que no existe. No sobrescribir destinos existentes. Verificar todas las URLs del frontend antes del cambio; el empaquetado y la extracción del frontend **no migran ni agregan automáticamente** estos archivos al hosting.
- El disco público de la API guarda las imágenes de actividades en `public/storage/img/` y las sirve por la URL de la API `/storage/img/`; no pertenecen a `imagenes-sitio/`. El ZIP de API excluye `public/storage` y crea directorios vacíos: **no migra ni preserva automáticamente** las subidas. Antes de actualizar, respaldar `public/storage/` completo, comprobar el backup y, si se cambia de directorio o document root, copiarlo al nuevo `public/storage/` antes de cambiar el root. Si se extrae sobre una instalación existente, no borrar ni reemplazar esa carpeta. Pausar subidas durante la copia y el cambio, verificar permisos y URLs, y conservar el original hasta validar. Incluir ambas carpetas de imágenes en los backups del hosting.
- Al reemplazar `principal.jpg` se mantiene la misma URL: navegador, proxy o CDN pueden conservar la versión anterior. Si el panel ofrece caché/CDN, invalidar `/imagenes-sitio/yoga/principal.jpg` allí; luego recargar forzando caché en el navegador (Ctrl+F5) o borrar los datos en caché y comprobar en una ventana privada. Si no se controla alguna caché, esperar su vencimiento o consultar al proveedor. No se genera una versión de URL automáticamente.

## Base vacía y volcado inicial

El esquema usa `utf8mb4_general_ci` para tablas legacy y `utf8mb4_unicode_ci` para el resto; no depende de collations recientes exclusivas de MySQL 8. El volcado se probó importándolo en una segunda base MariaDB 10.4.20 nueva: 17 tablas de aplicación, schema idéntico y sin errores. Las collations usadas (`utf8mb4_general_ci`, `utf8mb4_unicode_ci`) existen en MySQL y en versiones antiguas de MariaDB. No se probó en un servidor Oracle MySQL separado.

Procedimiento repetible, siempre con dos bases descartables y nombres únicos; nunca apuntar estas variables a `un_toque_de_luz`:

1. Crear `untoquedeluz_seed_export_tmp` vacía y asignarla a `DB_DATABASE` solo en el proceso local.
2. Configurar credenciales efímeras `INITIAL_ADMIN_EMAIL` e `INITIAL_ADMIN_PASSWORD` en el entorno privado de prueba, o ingresarlas en consola interactiva cuando las solicite el seeder. Verificar que la base seleccionada sea la descartable antes de continuar.
3. Ejecutar `php artisan migrate:fresh --seed --force`. Esto elimina todas las tablas de la base seleccionada y crea el esquema, el administrador inicial verificado, la configuración de aviso y los feriados. Eliminar después la cuenta de test del scratch antes de exportar y verificar que no quede su hash en el dump.
4. Desde ese scratch limpio, crear el dump fuera del repo y fuera de cualquier document root:

```sh
mysqldump --single-transaction --quick --no-tablespaces NOMBRE_DB > /RUTA_PRIVADA/untoquedeluz-seed.sql
```

5. Crear `untoquedeluz_seed_import_tmp` nueva, importarla con phpMyAdmin y comparar estructura/contadores. El import de prueba finalizó sin errores; los scratch y dumps temporales de esta sesión fueron eliminados.
6. Eliminar ambos scratch. Para producción, importar solo el dump sin cuenta admin de prueba; luego correr `AdminInicialSeeder` desde la consola del hosting si está disponible. Sin consola, crear/promover la cuenta con un procedimiento privado aprobado por el proveedor; nunca incrustar password o hash en el release ni en el SQL publicado.

No guardar el dump dentro del repo. El `.gitignore` raíz excluye `*.sql`, extensiones de dump/backup y carpetas de respaldos.

### Producción existente con SSH (alternativa)

Para una actualización de código sobre una instalación ya poblada, primero backup, luego `php artisan migrate --force` y verificación. **Nunca** usar `migrate:fresh` sobre esa base. Esta alternativa solo aplica si el plan superior habilita SSH/CLI.

## Cron y respaldos

`booking:expire-credits` figura en Artisan, calcula “hoy” con `America/Argentina/Buenos_Aires` y es idempotente. El panel permite cada 5 minutos; programarlo una vez por día a las 00:05 Buenos Aires, o 03:05 si el cron usa UTC. El cron ejecuta directamente el comando; no configurar el scheduler de Laravel:

```cron
5 0 * * * /RUTA/PHP-8.3 /home/USUARIO/apps/untoquedeluz-api/artisan booking:expire-credits
```

Backups:

1. Habilitar además el backup automático que ofrece el hosting (archivos + base).
2. Programar un dump diario fuera del document root, por ejemplo `/home/USUARIO/private-backups/`, con `mysqldump --single-transaction --quick --no-tablespaces` y compresión gzip.
3. Mantener una rotación mínima de 14 diarios y 3 mensuales; proteger credenciales con un option file de MySQL fuera de la carpeta pública y permisos privados del panel. No poner passwords en la línea de cron.
4. Restauración: crear una base nueva en phpMyAdmin, importar el último dump verificado, comprobar tablas/contadores, apuntar el release de API a esa base desde el `.env` privado y probar lectura/login antes de retirar la base dañada. Conservar el backup original hasta verificar el servicio.

Restauración segura: primero importar a una base nueva, verificar que las tablas y filas estén presentes y conservar la base actual. Cambiar el `.env` privado para apuntar a la restaurada solo durante una ventana controlada. Si hay escrituras posteriores al backup, conciliarlas antes de volver a abrir el sitio; nunca sobrescribir la única copia buena.

## Checklist manual post-despliegue

- [ ] HTTPS funciona en el dominio y subdominio; HTTP redirige a HTTPS y el certificado es válido.
- [ ] El frontend carga y navega por rutas SPA al recargar; todas las imágenes de la clasificación, incluidos ambos logos de inicio y el logo compartido, responden en el dominio frontend y las imágenes de actividades responden desde `/storage/img/` en el dominio API.
- [ ] Registrar un usuario desde un ciclo concreto; verificar el email con el código recibido antes de iniciar sesión y comprobar que el login lleva al ciclo preseleccionado.
- [ ] Login/logout y perfil; cambiar contraseña y confirmar correo de aviso sin exponer la clave.
- [ ] Aceptar Privacidad/Términos, comprobar el bloqueo antes de aceptar y verificar historial/timestamp de cada versión.
- [ ] Descargar el JSON de perfil y confirmar que solo contiene los datos de la cuenta autenticada, sin credenciales.
- [ ] Solicitar supresión y confirmar aviso interno a administración; verificar que la solicitud no borra la cuenta automáticamente.
- [ ] Reservar una clase; cancelar con 24 horas de margen y verificar crédito/mes de vencimiento; repetir con menos de 24 horas y comprobar que no se crea crédito.
- [ ] Configurar el precio individual de un ciclo, comprobar que se muestra por separado del precio del ciclo y reservar dos clases distintas; verificar ambos cargos y el rechazo de la misma clase duplicada.
- [ ] Usar un crédito de recuperación y confirmar que solo permite clases futuras del mes válido.
- [ ] Como admin, registrar un pago parcial y comprobar saldo pendiente; registrar excedente y comprobar saldo a favor; aplicar ese saldo a otro cargo.
- [ ] Confirmar aviso interno al administrador al registrar usuario y entrega de correo vía Resend; revisar que SSL permanece verificado y que las credenciales no aparecen en logs.
- [ ] Probar CORS desde el origen HTTPS del frontend y confirmar que un origen no permitido no recibe `Access-Control-Allow-Origin`.
- [ ] Verificar en el panel de cron la próxima ejecución y comprobar el log/resultado de `booking:expire-credits`.

## Reversión

Conservar el ZIP del release anterior y los backups previos de base e imágenes hasta completar la checklist. Si falla solo el código, restaurar el document root al release anterior preservando `imagenes-sitio/` y `public/storage/` de API; conciliar cualquier subida posterior al backup. Un frontend anterior puede necesitar además los archivos originales en `/img/`, incluido `/img/ActiYoga.jpg`. Si hay corrupción de datos, pausar escrituras, restaurar el backup a una base nueva, validar y cambiar el `.env` privado a esa base. No borrar el release ni el backup anterior durante la ventana de verificación.

## Tests históricos de la migración Laravel 12 → 13

Migración 12 → 13 (2026-12-03). En esa fecha la suite Laravel registró **112 tests = 110 aprobados + 2 omitidos** (714 assertions). Los 2 omitidos son las pruebas de concurrencia contra MySQL, que solo corren con sus guardas. Para las verificaciones posteriores de reservas individuales, consultar la sección correspondiente al inicio.

| Verificación | Antes (Laravel 12.70 / PHPUnit 11.5) | Después (Laravel 13.45 / PHPUnit 12.5) |
|---|---:|---:|
| Laravel SQLite (`php artisan test`) | 110 aprobados, 2 omitidos, 714 assertions | 110 aprobados, 2 omitidos, 714 assertions |
| Concurrencia cupos y pagos (MySQL, con guardas y backup) | No medido | 2 aprobados, 17 assertions; 0 filas residuales |
| Frontend (`npm test`) | No medido | 24 aprobados, 0 fallidos |
| Frontend (`npm run build`) | No medido | Correcto |
| `composer audit` | No medido | 0 advisories |
| `composer validate --strict` | No medido | Válido |
| Rutas (`route:list`) | 74 | 74; solo cambia la acción de `GET /up` (de `Closure` a `HealthCheck`) |
| Comandos propios (`booking:expire-credits`) | Registrado | Registrado |

Los 112 métodos de test coinciden con la línea base; no había anotaciones `@test` ni `@dataProvider` que migrar a atributos. Las cifras de 109/706 y 22 de la guía anterior eran anteriores a estos cambios y quedan reemplazadas.

Cambios de dependencias: `laravel/framework` 12.70 → 13.45, `laravel/tinker` 2.11 → 3.2 (movido a `require-dev`), `phpunit/phpunit` 11.5 → 12.5, `laravel/sanctum` 4.3 → 4.5, `laravel/pail` 1.2 → 1.3 y la familia `sebastian/*`. `guzzlehttp/guzzle` se fijó en `^7.8.2` (7.17.2); Guzzle 8 queda como mejora aparte. `config.platform.php` sigue en 8.3.0.

Validación en MySQL: el esquema de `migrate:fresh --seed` en una base descartable coincide con la base real, salvo 3 tablas heredadas (`users`, `password_resets`, `failed_jobs`) que ya no tienen migración en el repo. La base descartable se eliminó. Se hizo un backup previo (`backups/`, ignorado por git).

Los tests de concurrencia ahora borran también `consentimientos` del fixture y cuentan esa tabla en la verificación de filas.

No se leyó ni modificó un `.env` privado. `vendor` con `--no-dev` se verificó en una copia temporal con PHP 8.3.35 (76 paquetes, sin herramientas de desarrollo ni `laravel/tinker`, que pasó a `require-dev`; en el hosting ya no existe `php artisan tinker`); `deploy/build-release.ps1` completo todavía no se ejecutó (ver pendientes). La validación Linux de la tabla histórica siguiente no se repitió.

### Pendientes tras la migración

- Crear `React.js/un_toque_de_luz/.env.production` local y ejecutar `deploy/build-release.ps1` (el gate legal sigue con marcadores pendientes).
- Copiar `CACHE_PREFIX` y `SESSION_COOKIE` al `.env` privado local y del hosting.
- Decidir si se adopta Guzzle 8 y si se corrige el estilo que reporta `pint --test` en código anterior.
- Opcional: retirar las tablas heredadas `users`, `password_resets` y `failed_jobs` de la base local.
- Ejecutar la validación Linux y los upgrades del frontend indicados en la auditoría.

### Auditorías históricas (no repetidas)

| Verificación anterior | Resultado registrado |
|---|---:|
| Composer audit | 0 advisories |
| npm audit | 26 advisories: 2 críticas, 14 altas, 7 moderadas, 3 bajas |
| PSR-4 y casing de imports/assets | Correcto en Windows; no probado en kernel Linux |

## Auditoría y límite Linux

La inspección de Git no encontró SQL/dumps versionados: los únicos archivos `.env*` seguidos son ejemplos. Un escaneo de patrones comunes de llaves/tokens/passwords sobre todos los blobs Git encontró 0 matches; no sustituye rotar cualquier credencial expuesta anteriormente.

`npm audit` mostró advisories en `@babel/core`, `@babel/helpers`, `@babel/runtime`, `@remix-run/router`, `axios`, `body-parser`, `browserslist`, `compression`, `esbuild`, `express`, `express-session`, `follow-redirects`, `form-data`, `lodash`, `morgan`, `nanoid`, `on-headers`, `path-to-regexp`, `postcss`, `proxy-addr`, `qs`, `react-router`, `react-router-dom`, `rollup`, `source-map-js` y `vite`; fixes disponibles, pero no se aplicaron automáticamente. Planificar upgrades compatibles en otro cambio y no elevar major sin revisar.

WSL Ubuntu 24.04 existe, pero carece de runtimes PHP/Composer/Node Linux; el intento de instalar con `sudo -n` se detuvo sin contraseña. Docker Engine tampoco está activo. Para completar la corrida Linux, instalar PHP 8.3 con extensiones `pdo_mysql`, `sqlite3`, `mbstring`, `xml`, `curl`, `zip`, `bcmath`, `gd`, Composer y Node 18+, luego ejecutar `composer install` + `php artisan test` en el API y `npm ci`, `npm test`, `npm run build` en el frontend.

## Histórico

Las implementaciones anteriores de reservas por ciclo, créditos, pagos manuales, notificaciones, perfiles y avisos de Resend siguen en el código. Las notas operativas anteriores fueron reemplazadas por esta guía; usar solo las rutas, cron, dominios y resultados documentados aquí.