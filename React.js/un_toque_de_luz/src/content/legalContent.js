export const POLICY_VERSION = 'borrador-2026-12-26-v5'
export const POLICY_UPDATED_AT = '2026-12-26'
export const POLICY_DRAFT = true

export const legalContent = {
  privacidad: {
    title: 'Política de Privacidad',
    introduction: 'Esta Política de Privacidad explica cómo Un Toque de Luz recopila, utiliza, conserva y protege los datos personales de usuarios, alumnos, compradores, Coaches, postulantes y personas que interactúan con nuestro sitio y servicios.',
    sections: [
      {
        title: 'Responsable',
        paragraphs: [
          '[COMPLETAR NOMBRE O RAZÓN SOCIAL]',
          '[COMPLETAR CUIT/DNI]',
          '[COMPLETAR DOMICILIO]',
          '[COMPLETAR EMAIL DE CONTACTO PRIVACIDAD]',
        ],
      },
      {
        title: 'Alcance de esta Política',
        paragraphs: [
          'Esta Política se aplica a los datos personales tratados por Un Toque de Luz a través del sitio web, formularios, cuentas de usuario, procesos de compra, comunicaciones, cursos, programas y demás servicios relacionados.',
          'Cuando un servicio específico requiera condiciones adicionales de privacidad, dichas condiciones podrán informarse de manera complementaria.',
        ],
      },
      {
        title: 'Datos que trata el sistema',
        paragraphs: [
          'Para crear una cuenta se solicitan nombre, apellido, domicilio, número, teléfono, fecha de nacimiento, email y contraseña. La contraseña se almacena como hash y no se devuelve en las respuestas normales de la API.',
          'Las cuentas nuevas deben verificar el email mediante un código de un solo uso enviado por correo antes de iniciar sesión. El código se almacena como hash, vence a los 15 minutos y permite hasta cinco intentos. Si se modifica el email del perfil, se solicita verificar la nueva dirección y se cierra la sesión actual.',
          'El formulario público `/contacto` recibe nombre, correo electrónico, rubro seleccionado (Yoga o Muebles LED) y mensaje. Para enviarlo se requiere aceptar esta Política de Privacidad. Los datos se utilizan para responder la consulta y no se guardan en una tabla propia por la implementación actual.',
          'Para limitar abuso, el servicio público usa transitoriamente la dirección IP como clave de límite (hasta 5 solicitudes por minuto por IP).',
          'Para gestionar clases se asocian a la cuenta las inscripciones, horarios elegidos, reservas, asistencia/falta, cancelaciones y créditos de recuperación con su fecha de vencimiento.',
          'Para reservar encuentros de actividades, con o sin cuenta, se solicitan correo electrónico y teléfono. Se conservan el encuentro, el estado de la reserva, el precio y la seña publicados, junto con la fecha y versión de aceptación de esta política.',
          'Para administrar cargos y pagos se registran períodos, importes, descuentos, estado, medio de pago, referencia, quién registró la operación y, cuando corresponde, notas y motivos de anulación. Esos campos de texto libre podrían recibir información personal o sensible si alguien la escribe allí.',
          'Administración también puede registrar pagos individuales sin cuenta, indicando el nombre de la persona y un concepto o actividad, con una reserva vinculada opcionalmente. Esos pagos se conservan por separado de las cuentas de alumnos.',
          'También se guardan notificaciones de registro con nombre, email y fecha; los tokens de acceso se guardan como hash junto con su titular, permisos y fechas de uso/vencimiento. La tabla legacy `users` contiene además campos de autenticación de dos factores; la API actual autentica con `yoguinis`.',
          'El sistema registra cada aceptación de Privacidad y Términos con la cuenta, el tipo de documento, su versión y la fecha/hora. No guarda la dirección IP en ese registro.',
          'La base legacy conserva `password_resets` (email, token y fecha). Para recuperar el acceso, la API envía un código de 6 dígitos al correo registrado; guarda solo el hash del código vinculado a la cuenta, vence a los 15 minutos y permite hasta cinco intentos por código. `failed_jobs` conserva payload/excepción de un trabajo fallido; la aplicación usa cola síncrona para los nuevos procesos.',
          'No hay campos estructurados para salud, lesiones ni antecedentes médicos. Los campos libres `nota`, `motivo_descuento`, `motivo_anulacion` y el contenido de notificaciones podrían incluir accidentalmente observaciones de salud: [DEFINIR SI SE RECOLECTAN OBSERVACIONES DE SALUD].',
        ],
      },
      {
        title: 'Qué datos personales podemos recopilar',
        paragraphs: [
          'Los datos tratados dependerán de la forma en que cada persona interactúe con Un Toque de Luz.',
          'Podemos recopilar, entre otros:',
          '* Nombre y apellido.',
          '* Correo electrónico.',
          '* Número de teléfono.',
          '* Documento o información identificatoria cuando resulte necesaria.',
          '* CUIT o información fiscal cuando corresponda.',
          '* Domicilio de facturación.',
          '* Domicilio de entrega.',
          '* Ciudad, provincia y país.',
          '* Información relacionada con compras y pedidos.',
          '* Información necesaria para gestionar una cuenta de usuario.',
          '* Información enviada mediante formularios de contacto.',
          '* Información relacionada con cursos, programas o contenidos utilizados.',
          '* Comunicaciones mantenidas con Un Toque de Luz.',
          '* Dirección IP.',
          '* Tipo de navegador y dispositivo.',
          '* Información técnica relacionada con la navegación por el sitio.',
          '* Identificadores asociados a cookies u otras tecnologías similares.',
        ],
      },
      {
        title: 'Datos sensibles',
        paragraphs: [
          'Un Toque de Luz no solicita datos sensibles como regla general mediante sus formularios de contacto o procesos comerciales ordinarios.',
          'Recomendamos no enviar voluntariamente información médica, diagnósticos, antecedentes clínicos u otros datos sensibles a través de formularios generales o correos electrónicos salvo que resulte estrictamente necesario para una finalidad previamente informada.',
          'Las consultas relacionadas con condiciones de salud deben ser evaluadas por los profesionales correspondientes y no sustituyen una consulta médica o profesional.',
        ],
      },
      {
        title: 'Cómo obtenemos los datos',
        paragraphs: [
          'Podemos obtener información directamente de la persona cuando:',
          '* Completa un formulario.',
          '* Se comunica por correo electrónico.',
          '* Crea una cuenta.',
          '* Realiza una Reserva.',
          '* Solicita información.',
          '* Accede a un curso o programa.',
          '* Se registra como alumno.',
          '* Se comunica con nuestro equipo.',
          'También pueden generarse automáticamente determinados datos técnicos cuando una persona navega por el sitio.',
        ],
      },
      {
        title: 'Para qué utilizamos los datos',
        paragraphs: [
          'Los datos se usan para crear y administrar cuentas, verificar el correo de cuentas nuevas y cambios de email, mostrar actividades, organizar ciclos y horarios, gestionar inscripciones, reservas, asistencia y créditos, registrar cargos/pagos manuales, recuperar el acceso mediante un código enviado al correo registrado y enviar avisos de alta o cambio de contraseña.',
          'Los datos del formulario público se usan exclusivamente para remitir la consulta al destinatario administrativo configurado y posibilitar su respuesta.',
          'El acceso administrativo permite consultar datos de alumnos y gestionar clases y pagos según los permisos del sistema.',
          'Utilizamos los datos para responder consultas, administrar cuentas, organizar clases y actividades, gestionar reservas y pagos, enviar comunicaciones relacionadas con los servicios y proteger el sitio.',
          'También podemos tratarlos para cumplir obligaciones legales y atender solicitudes o reclamos.',
          'Proteger la seguridad del sitio y sus usuarios.',
          'Analizar y mejorar el funcionamiento del sitio.',
          'Comprender de manera agregada cómo se utilizan nuestros contenidos.',
          'Enviar comunicaciones relacionadas con los servicios contratados.',
          'Enviar otras comunicaciones cuando exista una base válida para hacerlo.',
        ],
      },
      {
        title: 'Proveedores y enlaces externos',
        paragraphs: [
          'Resend recibe los emails transaccionales configurados: al registrar una cuenta, el mensaje al administrador puede incluir nombre, email y fecha; para recuperar el acceso, Resend recibe el correo registrado y el código de un solo uso; al cambiar contraseña, el aviso al correo anterior incluye nombre y fecha, nunca la contraseña. El DPA público de Resend informa que sus operaciones primarias de procesamiento tienen lugar en Estados Unidos; verificá contrato, cuenta y subprocesadores vigentes antes de publicar.',
          'Para verificar una cuenta o una nueva dirección de email, Resend recibe el correo destinatario y un código de un solo uso. Estos mensajes usan `RESEND_FROM_EMAIL`.',
          'Resend es un proveedor externo de envío de correo y recibe los datos incluidos en la consulta de `/contacto` para entregarlos al destinatario administrativo. El remitente se configura con `RESEND_CONTACT_FROM_EMAIL`, que debe pertenecer a un subdominio verificado en Resend; el destinatario se configura con `CONTACT_RECIPIENT_EMAIL`. El servicio también requiere `RESEND_API_KEY`. Si falta o falla la configuración, la API devuelve un error de servicio y no anuncia un envío exitoso. Los correos de alta y recuperación de contraseña usan el remitente `RESEND_FROM_EMAIL`.',
          'El sitio puede abrir enlaces `wa.me` al hacer clic en WhatsApp. El enlace incluye el número de destino y el texto de consulta; la persona continúa en WhatsApp y decide si envía el mensaje. El código no permite determinar el país/región en que WhatsApp/Meta procesa esa conversación.',
          'No se encontraron mapas, videos, redes sociales embebidas, fuentes remotas ni servicios de analítica cargados por el frontend. Los paquetes de frontend se descargan durante el build, no desde el navegador del alumno.',
          'Podemos recurrir a proveedores de alojamiento, correo electrónico y otros servicios tecnológicos para operar el sitio. Estos proveedores acceden a los datos que necesitan para prestar sus servicios y pueden procesarlos fuera de Argentina, de acuerdo con la normativa aplicable.',
          'El sitio puede contener enlaces a servicios externos, como WhatsApp, que tienen sus propias políticas de privacidad.',
        ],
      },
      {
        title: 'Almacenamiento en el navegador',
        paragraphs: [
          'El sitio utiliza el almacenamiento del navegador para mantener la sesión mientras usás la pestaña. La información de sesión se elimina al cerrar sesión.',
        ],
      },
      {
        title: 'Conservación y seguridad',
        paragraphs: [
          'Los datos se conservan durante el tiempo necesario para las finalidades informadas y para cumplir obligaciones legales o atender eventuales reclamos.',
          'Se adoptan medidas destinadas a proteger los datos personales frente a accesos o usos no autorizados.',
          'Sin embargo, ningún sistema informático, servicio de Internet o mecanismo de almacenamiento puede garantizar seguridad absoluta.',
          'Cuando los datos ya no resulten necesarios y no exista una obligación que requiera conservarlos, podrán eliminarse, anonimizarse o bloquearse, según corresponda.',
        ],
      },
      {
        title: 'Tus derechos',
        paragraphs: [
          'Podés solicitar acceso a tus datos personales, su rectificación o actualización y, cuando corresponda, su supresión. Para ejercer estos derechos, escribí al contacto de privacidad indicado en la sección Responsable.',
        ],
      },
      {
        title: 'Autoridad de control',
        paragraphs: [
          '“La AGENCIA DE ACCESO A LA INFORMACIÓN PÚBLICA, en su carácter de Órgano de Control de la Ley N° 25.326, tiene la atribución de atender las denuncias y reclamos que interpongan quienes resulten afectados en sus derechos por incumplimiento de las normas vigentes en materia de protección de datos personales.”',
        ],
        link: { href: 'https://www.argentina.gob.ar/aaip', label: 'www.argentina.gob.ar/aaip' },
      },
      {
        title: 'Personas menores de edad',
        paragraphs: [
          'Los servicios están destinados a personas de 18 años o más. No se admiten menores de edad. Actualmente, el sitio no verifica la edad automáticamente.',
        ],
      },
      {
        title: 'Cambios y contacto',
        paragraphs: [
          'Esta política puede actualizarse para reflejar cambios en los servicios, herramientas, proveedores o tratamientos de datos, o cuando existan cambios tecnológicos, operativos o en la normativa aplicable. La versión vigente se publicará en esta página y mostrará la fecha de su última actualización.',
          'Para consultas sobre privacidad, utilizá el contacto indicado en la sección Responsable.',
        ],
      },
    ],
  },
  terminos: {
    title: 'Términos y Condiciones',
    introduction: 'Estos Términos y Condiciones regulan el acceso y uso del sitio web Un Toque de Luz, así como la contratación de productos, contenidos, cursos, programas y servicios ofrecidos a través de la plataforma. Al acceder o usar el servicio, aceptás estas condiciones de manera plena y sin reservas.',
    sections: [
      {
        title: 'Ciclos, horarios e inscripción',
        paragraphs: [
          'Las clases se organizan en ciclos con fechas, horarios semanales, cupos y precio publicados. Para inscribirse al ciclo, la persona crea una cuenta, elige la cantidad de horarios indicada y confirma la inscripción. También puede reservar clases individuales de los ciclos disponibles al precio individual publicado. Las reservas se generan para cada clase futura disponible.',
          'El ciclo puede pausarse, eliminarse o archivarse por administración. El sistema conserva el historial de clases, reservas e inscripciones.',
          'Los encuentros de actividades pueden reservarse con o sin cuenta, sujeto a cupo. La reserva queda pendiente de seña y ocupa un lugar hasta que administración la confirme o la dé de baja.',
        ],
      },
      {
        title: 'Aceptación de documentos',
        paragraphs: [
          'Para registrar una cuenta se requiere marcar una casilla de aceptación. Cuando se publica una nueva versión, la aplicación solicita aceptar los documentos pendientes antes de habilitar las funciones autenticadas. La versión y la fecha/hora se guardan por tipo de documento.',
        ],
      },
      {
        title: 'Cancelaciones por parte del alumno',
        paragraphs: [
          'La cancelación de una reserva genera un crédito de recuperación cuando se realiza con al menos 24 horas de anticipación al inicio de la clase. El valor se obtiene de la configuración vigente del sistema.',
          'El crédito vence el último día del mes en que se dictaba la clase cancelada. Puede usarse en una clase futura del mismo mes, sujeto a cupo y disponibilidad, y queda asociado a la cuenta que lo generó. La aplicación no permite transferirlo a otra cuenta ni canjearlo por dinero.',
          'Con menos del aviso mínimo no se genera crédito. Si se cancela una reserva de recuperación con aviso, el crédito original puede volver a quedar disponible sin crear una cadena de créditos.',
          'Si no se cumple con el aviso mínimo, no se genera crédito y la reserva queda como cancelada sin recuperación.',
          'Un toque de Luz se reserva el derecho de modificar o decidir unilateralmente estas políticas de cancelación en cualquier momento ante cualquier circunstancia de conflicto, notificando a los usuarios según corresponda.',
        ],
      },
      {
        title: 'Cancelaciones por parte del estudio',
        paragraphs: [
          'Cuando administración cancela una clase futura, el sistema marca la clase como cancelada y genera o devuelve créditos a las reservas afectadas. El comportamiento implementado hace vencer los créditos generados al final del mes de la clase; no hay reprogramación automática ni crédito sin vencimiento. La política solicitada de reprogramación o acreditación sin vencimiento dentro del mes no coincide completamente con ese flujo: [DEFINIR POLÍTICA PARA CANCELACIONES DEL ESTUDIO].',
        ],
      },
      {
        title: 'Pagos y saldos',
        paragraphs: [
          'La aplicación registra pagos manualmente desde administración; no integra una pasarela de pago ni cobra automáticamente. Los pagos pueden aplicarse a cargos, registrar pagos parciales o generar saldo a favor, que se calcula como dinero recibido menos aplicaciones vigentes. Administración puede aplicar ese saldo a cargos pendientes.',
          'Para los encuentros de actividades se informa el precio total y la seña; administración verifica la seña y confirma la reserva manualmente.',
          'Las señas de los encuentros son compromiso de asistencia y no son reembolsables.',
          'Los cargos mantienen estados pendiente, parcial, pagado o anulado. El sistema registra vencimientos cuando se informan, pero no calcula intereses, recargos automáticos ni acciones de cobranza por mora.',
        ],
      },
      {
        title: 'Aptitud para la práctica y responsabilidad',
        paragraphs: [
          'El sistema no solicita ni registra una declaración de aptitud física, lesiones o antecedentes de salud. Los usuarios son responsables de su propia aptitud para participar en las actividades ofrecidas.',
          'Los usuarios deberán presentar un certificado de aptitud física firmado por un profesional competente cuando sea requerido por la administración.',
          'La responsabilidad por cualquier lesión o daño durante la participación en las actividades recae exclusivamente en el usuario.',
          'Ante una lesión, condición médica, rehabilitación, embarazo u otra situación particular, corresponde consultar al profesional adecuado antes de iniciar o modificar una práctica de actividad física.',
          'Los usuarios deberán informar cualquier condición médica, lesión, operación o limitación física que pueda afectar su participación en las actividades.',
          'La administración se reserva el derecho de solicitar documentación adicional o restringir la participación en actividades según corresponda para garantizar la seguridad de los usuarios.',
        ],
      },
      {
        title: 'Funcionamiento y responsabilidad',
        paragraphs: [
          'Un Toque de Luz procura mantener el sitio, sus contenidos y la información comercial disponibles y actualizados.',
          'No obstante, no se garantiza la disponibilidad continua ni la exactitud de la información, y los usuarios participan bajo su propio riesgo.',
          'Sin perjuicio de los derechos que correspondan legalmente, el funcionamiento del sitio puede verse temporalmente afectado por tareas de mantenimiento, actualizaciones, problemas tecnológicos, servicios de terceros o circunstancias externas al control razonable de Un Toque de Luz.',
          'La administración no se hace responsable por daños, pérdidas o perjuicios derivados del uso del sitio o de la información proporcionada.',
        ],
      },
      {
        title: 'Legislación aplicable',
        paragraphs: [
          'Estos Términos y Condiciones se interpretarán conforme a la legislación aplicable en la República Argentina.',
          'Esta disposición se entiende sin perjuicio de las normas imperativas y derechos que puedan corresponder a consumidores y usuarios.',
        ],
      },
    ],
  },
}