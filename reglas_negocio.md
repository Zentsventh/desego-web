# Reglas de negocio — DESEGO

Reglas vigentes del sitio web, el panel administrativo, la API móvil y la aplicación Android. Se agrupan por área y describen el comportamiento actual del proyecto.

## Alcance y datos oficiales

| ID | Canal | Regla de negocio |
|---|---|---|
| RB001 | Web y App | La tienda web, el panel y la app Android usan el backend Laravel y la base MySQL/MariaDB configurada en el servidor. |
| RB002 | Web y App | MySQL/MariaDB es la fuente oficial para usuarios, catálogo, precios, disponibilidad, pedidos, reservas, pagos, inventario, fidelización y configuración. |
| RB003 | Web y App | La app Android no se conecta directamente a MySQL. Su base SQLite (desego-offline.db) conserva datos locales para lectura y cambios pendientes; una copia local no confirma por sí sola una operación comercial. |
| RB004 | Web y App | Cada cambio de negocio debe validarse en el servidor, aunque la interfaz ya haya validado o calculado un valor. |
| RB005 | Web y App | Los procesos que requieren confirmar pedidos, dinero, inventario o disponibilidad de mesas necesitan respuesta satisfactoria del servidor antes de mostrarse como confirmados. |

## Cuentas, roles y sesiones

| ID | Canal | Regla de negocio |
|---|---|---|
| RB006 | Web y App | El registro público crea una cuenta de cliente. El cliente no puede elegir `role_id`, `role_code` ni asignarse permisos de personal desde formularios o solicitudes API. |
| RB007 | App | La app móvil admite exclusivamente cuentas con rol de cliente. El personal usa el panel web y solo puede ejecutar acciones autorizadas por los permisos vigentes del servidor. |
| RB008 | App | Una cuenta inactiva no puede iniciar sesión. Los intentos fallidos se limitan y cinco contraseñas incorrectas provocan un bloqueo temporal de 15 minutos. |
| RB009 | Web y App | El inicio móvil utiliza sesión Laravel mediante cookies y requiere CSRF para solicitudes que modifican datos. La app conserva la cookie únicamente si corresponde según la opción “Recordarme”; no almacena la contraseña. |
| RB010 | Web y App | Cuando “Recordarme” está habilitado, el servidor entrega un token opaco de larga duración con vencimiento de 14 días y lo rota al restaurar la sesión. Android guarda las cookies cifradas con Android Keystore. |
| RB011 | Web y App | El registro y el ingreso nativo con Google activan persistencia por defecto en la app. Para Google, el servidor valida firma, emisor, audiencia, email verificado y un `nonce` temporal de un solo uso antes de autenticar. |
| RB012 | Web y App | Cerrar sesión invalida la sesión, revoca el token de “Recordarme” recibido y elimina la identidad y los datos privados en caché de esa cuenta en el dispositivo. |
| RB013 | Web y App | Una solicitud de recuperación de contraseña no debe revelar si el correo existe. El cambio de contraseña invalida tokens persistentes anteriores y sesiones vinculadas a la credencial antigua. |

## Propiedad y sincronización de datos

| ID | Canal | Regla de negocio |
|---|---|---|
| RB014 | App | Las consultas de cuenta, direcciones, pedidos, reservas, favoritos y recompensas deben limitarse al cliente autenticado en el servidor; nunca se debe confiar en un identificador de cliente aportado por la app. |
| RB015 | App | La caché Android se separa por ámbito público o por correo de cuenta normalizado. La cola de cambios de una cuenta solo puede enviarse si Laravel confirma la misma identidad. |
| RB016 | App | El catálogo se puede leer desde la última instantánea SQLite o desde la semilla incluida en la app mientras no haya conexión. Sus precios, disponibilidad e imágenes pueden estar desactualizados hasta completar la sincronización. |
| RB017 | App | La sincronización actual envía cambios pendientes antes de guardar la nueva instantánea. Solo se eliminan de la cola los cambios que el servidor confirma; los errores de validación quedan marcados para revisión. |
| RB018 | App | Actualmente pueden ponerse en cola favoritos y cambios básicos de perfil. Las operaciones de pedido, reserva, pago, canje de puntos, creación de direcciones y reseñas requieren conexión y confirmación remota. |
| RB019 | App | Un error de red no equivale a rechazo ni aceptación del servidor. La app conserva los datos locales y no debe repetir automáticamente una operación comercial no idempotente. |
| RB020 | App | Al cerrar sesión o detectar que el servidor ya no reconoce la sesión, se eliminan las instantáneas privadas y cambios pendientes del ámbito de esa cuenta para impedir cruces entre usuarios. |

## Catálogo, precios y pedidos

| ID | Canal | Regla de negocio |
|---|---|---|
| RB021 | Web y App | El servidor decide qué productos y categorías están activos y pueden pedirse. La app puede ocultar o deshabilitar productos según la última respuesta, pero el backend vuelve a validar su estado al recibir una compra. |
| RB022 | Web y App | El cliente envía producto y cantidad; el backend calcula los precios, descuentos, tarifas y total oficiales. El total calculado en Android nunca es autoridad de cobro. |
| RB023 | Web y App | Los pedidos deben contener líneas y cantidades válidas y referenciar productos existentes. La disponibilidad de ingredientes/recetas se vuelve a comprobar dentro de la operación de creación. |
| RB024 | Web y App | La creación del pedido y el descuento de inventario asociado deben ejecutarse de forma coherente. Si una receta requiere más ingredientes de los disponibles, se rechaza la operación; no se permite stock negativo por esa venta. |
| RB025 | Web y App | Si un producto no tiene receta de inventario completa en el flujo de mesa, se puede registrar la advertencia prevista para que cocina verifique manualmente; esa advertencia no debe ocultarse como si el control de inventario hubiera sido completo. |
| RB026 | Web y App | La clave de checkout identifica un intento de compra. Repetir la misma clave debe devolver o reconocer el mismo resultado en vez de crear un pedido duplicado. |
| RB027 | Web y App | Los estados de pedido solo cambian mediante acciones válidas del flujo y con los permisos del actor. La cancelación debe registrar motivo y restituir ingredientes únicamente cuando el estado y consumo previo permitan hacerlo, dejando el movimiento trazable. |
| RB028 | Web y App | Los pedidos de delivery deben usar una dirección válida y aplicar tarifas y condiciones configuradas en el servidor. La app no puede forzar una zona, tarifa o cupón que el backend rechace. |
| RB029 | Web y App | Un pedido desde el móvil no se confirma offline. Si la conexión se interrumpe durante el checkout, el cliente debe consultar el resultado mediante el identificador o clave idempotente antes de reintentar. |

## Reservas y mesas

| ID | Canal | Regla de negocio |
|---|---|---|
| RB030 | Web y App | La disponibilidad se calcula con los horarios, la duración y la capacidad de las mesas configurados para el restaurante. Una solicitud para una fecha u hora pasada no se acepta. |
| RB031 | Web y App | Una reserva no puede exceder la capacidad conjunta de las mesas asignadas ni ocupar mesas que se solapen con otra reserva activa. Los bloqueos temporales deben expirar o liberarse conforme al flujo de reserva. |
| RB032 | Web y App | La selección de varias mesas debe persistirse como una sola asignación lógica de reserva; la interfaz esquemática no representa dimensiones físicas reales del salón. |
| RB033 | Web y App | El personal puede confirmar, asignar, sentar, finalizar, cancelar y reembolsar únicamente con las acciones y permisos disponibles para su rol. Cada acción financiera o de estado debe conservar su registro. |
| RB034 | Web y App | Una reserva iniciada en web o app solo se muestra como aceptada después de la respuesta del servidor; su estado posterior depende de la disponibilidad, la verificación y el pago configurados. La app no crea reservas offline. |
| RB035 | Web y App | El QR de una mesa identifica el acceso a una visita. Un token de participante se limita a esa sesión de mesa y no equivale a una sesión de cuenta de cliente ni a un permiso administrativo. |
| RB036 | Web y App | Los pedidos de mesa deben incluir una clave idempotente. Solicitudes de atención y pagos deben asociarse a la visita y participante válidos y no deben exponer pedidos de otras visitas. |

## Pagos, cobros y reembolsos

| ID | Canal | Regla de negocio |
|---|---|---|
| RB037 | Web y App | El importe y la moneda del intento de pago se fijan en el servidor a partir del pedido, reserva o saldo de mesa correspondiente. |
| RB038 | Web y App | El estado pendiente no se convierte en pagado por una redirección del navegador, un mensaje del móvil o una captura de pantalla. La confirmación depende de verificar la respuesta del proveedor en el backend. |
| RB039 | Web y App | Las URL de checkout de Niubiz son firmadas y temporales. Las credenciales del comercio permanecen en el servidor; la app no almacena secretos del proveedor ni datos completos de tarjetas. |
| RB040 | Web y App | Los callbacks y reintentos del proveedor deben ser idempotentes: una misma autorización no registra dos pagos ni cambia dos veces el estado financiero. |
| RB041 | Web y App | Los reembolsos requieren una acción autorizada y no pueden exceder el importe cobrado. Deben conservar referencia al pago e identidad del actor. |
| RB042 | Web y App | Si el proveedor no está configurado o no confirma una operación, el sistema informa el resultado pendiente/error y no marca el pedido o reserva como pagado. |

## Inventario, compras y caja

| ID | Canal | Regla de negocio |
|---|---|---|
| RB043 | Web | El inventario se registra por ingrediente y unidad definida. Cada entrada, salida, venta, recepción o ajuste debe generar un movimiento con cantidades anterior y nueva, referencia y actor cuando corresponda. |
| RB044 | Web | Las salidas no pueden dejar stock negativo. Los ajustes deben reflejar el conteo físico autorizado, no permitir al cliente cambiar el stock desde la tienda. |
| RB045 | Web | La recepción de compras debe corresponder a una orden y proveedor válidos, y sus líneas deben coincidir con los ingredientes y cantidades ordenados. Las cantidades recibidas no pueden ser negativas ni exceder las reglas del proceso. |
| RB046 | Web | Los importes, cantidades y valoraciones deben respetar las restricciones de dominio del esquema: precios y costos no negativos, cantidades positivas para líneas, valoraciones dentro de 1–5 y coordenadas dentro de rangos válidos. |
| RB047 | Web | Las operaciones de caja se realizan con sesión/estado de caja abierto y permisos de personal. Los movimientos deben tener importe positivo y conservar su relación con caja, pedido y actor. |

## Promociones, puntos y reseñas

| ID | Canal | Regla de negocio |
|---|---|---|
| RB048 | Web y App | Una promoción debe estar activa y dentro de su vigencia; su descuento debe respetar el tipo, el porcentaje máximo, el subtotal mínimo y el descuento máximo configurados. |
| RB049 | Web y App | El backend vuelve a validar el cupón y su elegibilidad al cotizar y al crear el pedido. La app no aplica un descuento únicamente porque aparezca guardado localmente. |
| RB050 | Web y App | El saldo de puntos se deriva de transacciones de fidelización registradas. Un canje no puede superar el saldo disponible y debe registrar tanto el débito como la recompensa entregada. |
| RB051 | Web y App | Una reseña se limita a las reglas de compra/cliente establecidas por el backend y su calificación debe ser de 1 a 5. El móvil no puede crear o editar reseñas de otra cuenta. |
| RB052 | Web y App | Los favoritos son únicos por cliente y producto; repetir “favorito activado” o “desactivado” debe dejar el mismo resultado sin duplicar registros. |

## Chatbot, privacidad y auditoría

| ID | Canal | Regla de negocio |
|---|---|---|
| RB053 | Web y App | El chatbot puede informar carta, precio, disponibilidad y datos públicos del restaurante. No confirma pedidos ni reservas, no representa al personal y no garantiza ausencia de alérgenos o contaminación cruzada. |
| RB054 | Web y App | Ante preguntas de alergias, seguridad alimentaria o un dato no publicado, debe derivar al personal y evitar inventar una respuesta. |
| RB055 | Web y App | Los datos enviados a proveedores de IA se limitan al contexto público y a los mensajes necesarios para responder. No se envían contraseñas, tokens, credenciales de pago ni secretos de infraestructura. |
| RB056 | Web y App | El historial administrativo del chatbot solo está disponible para los roles autorizados. Cada conversación mantiene aislamiento por sesión propietaria. |
| RB057 | Web y App | Las acciones relevantes de acceso, pagos, caja, inventario, roles, usuarios y restauración deben quedar auditables. Los registros no deben guardar contraseñas, tokens completos ni credenciales; la cobertura integral de auditoría debe comprobarse por módulo. |

## Integridad, migraciones y copias

| ID | Canal | Regla de negocio |
|---|---|---|
| RB058 | Web | Las tablas de negocio usan InnoDB y `utf8mb4`; las relaciones deben tener claves compatibles, índices apropiados y reglas de borrado que no eliminen información financiera accidentalmente. |
| RB059 | Web | Las restricciones `CHECK`, claves foráneas y unicidad en base de datos son la última línea de defensa, además de las validaciones Laravel. |
| RB060 | Web | Una migración que incorpore nuevas restricciones debe comprobar datos incompatibles y abortar con un diagnóstico. No debe borrar ni normalizar datos de producción silenciosamente. |
| RB061 | Web | Antes de compartir/importar una base, se debe ejecutar la auditoría de integridad. La exportación SQL debe incluir definición, datos y restricciones, fijar `utf8mb4` y probarse en una base desechable compatible con el hosting. |
| RB062 | Web | El respaldo de recuperación se cifra y se verifica. Una restauración requiere identificar el respaldo, confirmación explícita y una copia de seguridad previa del estado actual. |
| RB063 | Web | Un archivo SQL de exportación y un respaldo cifrado son artefactos distintos: el primero sirve para migrar/importar; el segundo para recuperación controlada. |
| RB064 | Web | La publicación no debe usar `.env` de desarrollo ni incluir claves privadas. En producción `APP_DEBUG` debe permanecer desactivado y la conexión a base de datos debe apuntar al esquema y usuario asignados por el hosting. |

## Pagos, cuenta y soporte

| ID | Canal | Regla de negocio |
|---|---|---|
| RB065 | Web y App | Los métodos de pago guardados conservan únicamente los datos de identificación admitidos por el servidor; nunca se guarda una clave ni se muestra el número completo de tarjeta. |
| RB066 | Web y App | El cliente solo consulta y responde sus propios tickets. El personal accede desde el panel según los permisos asignados. |
| RB067 | Web y App | Un intento de pago pendiente debe consultarse o conciliarse antes de iniciar otro cobro para evitar duplicar una autorización. |

## Mesas y comunicación

| ID | Canal | Regla de negocio |
|---|---|---|
| RB068 | Web | Solo puede reproducirse un anuncio de voz por salón; ElevenLabs es la fuente principal y Web Speech API funciona como alternativa si falla. |
| RB069 | Web | El audio generado puede reutilizarse desde la caché durante siete días. |
| RB070 | Web | Las credenciales de ElevenLabs se configuran en el servidor y no se exponen al navegador; la excepción CSRF se limita a la ruta TTS correspondiente. |
| RB071 | Web | El cronómetro de una visita se calcula desde la fecha de inicio registrada por el servidor y la interfaz actualiza su estado mediante consultas periódicas. |
| RB072 | Web | El código de unión tiene seis dígitos y permite incorporarse a una visita abierta. |
| RB073 | Web y App | Iniciar una visita nueva requiere que la mesa esté disponible, activa y sin mantenimiento ni una reserva incompatible. |
| RB074 | Web y App | El enlace compartido de una mesa permite acceder a la visita mediante su código; compartirlo no registra por sí mismo a un participante. |
| RB075 | Web y App | La lista de participantes refleja a quienes ya se unieron a la visita y se actualiza con el estado consultado al servidor. |
