# Requerimientos funcionales — DESEGO Cevichería

## Alcance y criterio de lectura

Este documento consolida el alcance funcional del proyecto en los 20 módulos acordados. Incluye **140 requerimientos**, identificados de forma consecutiva y agrupados en siete por módulo. Se contrastaron con el panel web, la tienda, las rutas Laravel, los controladores y los flujos de la app móvil descritos en el repositorio.

La columna **Estado** evita confundir funcionalidades presentes con necesidades que aún requieren completar: **Implementado** indica que existe un flujo funcional en el proyecto; **Parcial** señala que hay soporte pero falta cobertura o automatización; **Pendiente** identifica una capacidad que el proyecto todavía no cubre de forma suficiente. Los requisitos pendientes sirven como alcance propuesto y no declaran una función ya disponible. Los canales son Web (tienda o panel), App (cliente móvil), Servidor (procesamiento backend) y Externo (proveedores o sistemas conectados).

## Módulos consolidados

| N.º | Módulo | Absorbe |
|---:|---|---|
| 1 | Identidad y acceso | Autenticación, onboarding, perfil, gestión de clientes |
| 2 | Personal, roles y turnos | Personal, horarios y turnos, roles, usuarios APP |
| 3 | Catálogo | Menú/productos, categorías, búsqueda y filtros |
| 4 | Recetas e ingredientes | Ingredientes, alérgenos y escandallos |
| 5 | Carrito y pedidos | Carrito, pedidos, reordenar |
| 6 | Delivery | Delivery, direcciones y zonas, geolocalización, repartidores |
| 7 | Salón: mesas, reservas y QR | Reservas, mesas y QR |
| 8 | POS y caja | Caja y toma de pedidos |
| 9 | Cocina (KDS) | Cocina |
| 10 | Pagos y facturación | Pagos, facturación y comprobantes |
| 11 | Inventario | Inventario |
| 12 | Compras y proveedores | Compras y proveedores |
| 13 | Promociones y fidelización | Promociones y fidelización |
| 14 | Reseñas y favoritos | Reseñas y favoritos |
| 15 | Notificaciones | Notificaciones |
| 16 | Soporte | Soporte y chat |
| 17 | Reportes y analítica | Reportes y analítica |
| 18 | Sucursales y configuración | Configuración y sucursales |
| 19 | Auditoría y seguridad | Auditoría |
| 20 | Integraciones y API | API e integraciones |

## 1. Identidad y acceso

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF001 | Web / App | Permitir que un cliente cree una cuenta con los datos obligatorios y credenciales aceptadas por el servidor. | Implementado |
| RF002 | Web / App | Permitir iniciar y cerrar sesión para clientes y personal según el tipo de cuenta y el canal habilitado. | Implementado |
| RF003 | Web / App | Permitir autenticación de clientes con Google cuando las credenciales y la validación del proveedor estén configuradas. | Implementado |
| RF004 | Web / App | Permitir solicitar la recuperación de contraseña y completar el cambio mediante un enlace o código válido. | Implementado |
| RF005 | Web / App | Permitir consultar y actualizar los datos de perfil propios, cambiar contraseña y gestionar la verificación del correo. | Implementado |
| RF006 | Panel | Permitir al personal autorizado buscar clientes y consultar o actualizar sus datos y estado. | Implementado |
| RF007 | Web / App | Permitir al cliente solicitar la desactivación o eliminación de su cuenta y consultar la respuesta del servidor. | Implementado |

## 2. Personal, roles y turnos

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF008 | Panel | Permitir registrar, consultar, editar y desactivar cuentas de personal. | Implementado |
| RF009 | Panel | Permitir asignar a cada cuenta un rol de trabajo y los permisos asociados a ese rol. | Implementado |
| RF010 | Panel / Servidor | Restringir cada módulo y acción administrativa según los permisos vigentes del usuario autenticado. | Implementado |
| RF011 | Panel | Permitir mantener perfiles de personal y sus datos de contacto y estado laboral disponibles en el sistema. | Implementado |
| RF012 | Panel | Permitir crear y mantener horarios o turnos de trabajo para el personal. | Implementado |
| RF013 | Panel | Permitir consultar la planificación de turnos por persona y periodo. | Implementado |
| RF014 | Panel | Permitir registrar asistencia, tardanzas, ausencias y cambios de turno con historial consultable. | Parcial |

## 3. Catálogo

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF015 | Panel | Permitir crear, consultar, editar, activar, desactivar y archivar productos de la carta. | Implementado |
| RF016 | Panel | Permitir definir para cada producto nombre, descripción, precio, imagen, estado y datos de presentación disponibles. | Implementado |
| RF017 | Panel | Permitir crear, ordenar, actualizar y cambiar el estado de las categorías de productos. | Implementado |
| RF018 | Web / App | Permitir explorar categorías y productos visibles, consultar su precio y mostrar su disponibilidad comunicada por el servidor. | Implementado |
| RF019 | Web / App | Permitir buscar productos por texto y refinar resultados con las categorías o filtros disponibles en el canal. | Implementado |
| RF020 | Panel | Permitir configurar opciones o variantes de producto admitidas por el flujo de pedido. | Parcial |
| RF021 | Web / App | Impedir que un producto inactivo o no disponible se confirme en un nuevo pedido. | Implementado |

## 4. Recetas e ingredientes

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF022 | Panel | Permitir crear, editar, activar y consultar ingredientes con unidad, costo y umbral mínimo de stock. | Implementado |
| RF023 | Panel | Permitir crear y mantener alérgenos y asociarlos con los ingredientes o productos correspondientes. | Implementado |
| RF024 | Panel | Permitir asociar ingredientes a productos y definir la cantidad requerida por porción en la unidad base. | Parcial |
| RF025 | Panel | Calcular el costo de una porción a partir de cantidades de receta y costos vigentes de sus ingredientes. | Pendiente |
| RF026 | Panel | Permitir versionar escandallos con fecha de vigencia, rendimiento, merma y responsable del cambio. | Pendiente |
| RF027 | Servidor | Descontar los ingredientes de la receta al confirmar una venta y rechazar consumos que dejarían stock negativo. | Parcial |
| RF028 | Panel | Advertir cuando una receta carezca de cantidades o alérgenos revisados y permitir identificar esa cobertura incompleta. | Parcial |

## 5. Carrito y pedidos

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF029 | Web / App | Permitir agregar productos disponibles al carrito, cambiar cantidades y retirar líneas antes del checkout. | Implementado |
| RF030 | Web / App | Mostrar un resumen de productos, cantidades, descuentos, tarifas y total calculado por el servidor antes de confirmar. | Implementado |
| RF031 | Web / App | Permitir confirmar pedidos para los canales de servicio habilitados y recibir un identificador de pedido del servidor. | Implementado |
| RF032 | Servidor | Evitar pedidos duplicados cuando se repite una solicitud de checkout con la misma clave de idempotencia. | Implementado |
| RF033 | Web / App | Permitir consultar el historial, detalle y estado actualizado de los pedidos propios. | Implementado |
| RF034 | Web / App | Permitir cancelar o modificar un pedido cuando su estado y las reglas operativas admitan esa acción. | Implementado |
| RF035 | Web / App | Permitir volver a pedir productos de un pedido anterior, verificando nuevamente su disponibilidad y precio. | Parcial |

## 6. Delivery

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF036 | Panel | Permitir definir zonas de cobertura, distritos y condiciones o tarifas de delivery. | Implementado |
| RF037 | Web / App | Permitir al cliente guardar, editar, eliminar y elegir una dirección de entrega predeterminada. | Implementado |
| RF038 | Web / App | Validar que la dirección y zona elegidas sean compatibles con la cobertura vigente antes de aceptar el pedido. | Implementado |
| RF039 | Panel | Permitir consultar pedidos de delivery y registrar o actualizar su estado operativo. | Implementado |
| RF040 | Panel | Permitir asignar un repartidor a un pedido y consultar la asignación vigente. | Parcial |
| RF041 | Web / App | Mostrar información de entrega, instrucciones y estado comunicado por el restaurante en el detalle del pedido. | Implementado |
| RF042 | Panel / App | Permitir visualizar ubicación del repartidor en un mapa y actualizarla durante el reparto. | Pendiente |

## 7. Salón: mesas, reservas y QR

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF043 | Web / App | Consultar disponibilidad de reservas a partir del horario, duración, capacidad y mesas configuradas. | Implementado |
| RF044 | Web / App | Permitir al cliente crear, consultar, cancelar o reprogramar sus reservas según las reglas vigentes. | Implementado |
| RF045 | Panel | Permitir confirmar, asignar mesa, registrar llegada, sentar, finalizar o cancelar una reserva. | Implementado |
| RF046 | Panel | Permitir crear y actualizar mesas, capacidad, estado y agrupaciones disponibles para asignación. | Implementado |
| RF047 | Web / App | Permitir acceder a una mesa mediante su QR o token y unirse a la visita abierta. | Implementado |
| RF048 | Web / App | Permitir que participantes de la visita consulten la cuenta y soliciten pedido, atención o cobro para esa mesa. | Implementado |
| RF049 | Panel | Permitir visualizar el estado del salón y las visitas activas para coordinar el servicio. | Implementado |

## 8. POS y caja

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF050 | Panel | Permitir abrir una sesión de caja indicando el fondo inicial y el responsable. | Implementado |
| RF051 | Panel | Permitir registrar ingresos, egresos y otros movimientos de caja con importe, tipo y referencia. | Implementado |
| RF052 | Panel | Permitir tomar pedidos de mostrador o mesa desde las vistas operativas disponibles. | Implementado |
| RF053 | Panel | Vincular los cobros registrados con el pedido y con la sesión de caja correspondiente. | Implementado |
| RF054 | Panel | Calcular el saldo esperado y permitir registrar el monto contado y las notas al cerrar caja. | Implementado |
| RF055 | Panel | Mostrar diferencias entre saldo esperado y contado y conservar el resultado del cierre. | Implementado |
| RF056 | Panel | Permitir consultar sesiones y movimientos anteriores de caja con filtros por periodo y estado. | Parcial |

## 9. Cocina (KDS)

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF057 | Panel | Mostrar a cocina los pedidos que requieren preparación con sus productos y cantidades. | Implementado |
| RF058 | Panel | Permitir avanzar un pedido por los estados de preparación admitidos por el flujo operativo. | Implementado |
| RF059 | Panel | Mostrar el canal, hora, mesa o datos de entrega asociados a cada comanda. | Implementado |
| RF060 | Panel | Permitir consultar instrucciones u observaciones del pedido durante la preparación. | Parcial |
| RF061 | Panel | Permitir filtrar o priorizar comandas según estado, antigüedad o canal de servicio. | Parcial |
| RF062 | Web / App | Comunicar al cliente los cambios de estado de preparación informados por el servidor. | Implementado |
| RF063 | Panel | Registrar tiempos de preparación por estación y generar alertas cuando una comanda exceda el tiempo objetivo. | Pendiente |

## 10. Pagos y facturación

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF064 | Web / App | Permitir iniciar un pago para pedidos, reservas o consumos de mesa mediante los métodos habilitados. | Implementado |
| RF065 | Servidor | Verificar con el proveedor el resultado del pago antes de marcar la operación como pagada. | Implementado |
| RF066 | Web / App | Permitir consultar el estado del intento de pago y el resultado asociado al pedido o reserva. | Implementado |
| RF067 | Panel | Permitir registrar pagos confirmados y consultar los cobros vinculados a una venta. | Implementado |
| RF068 | Panel | Permitir emitir y anular comprobantes internos vinculados a pedidos, conservando la razón de anulación. | Implementado |
| RF069 | Panel / Web | Permitir consultar facturas, boletas internas y detalle de sus líneas desde los reportes disponibles. | Implementado |
| RF070 | Externo | Emitir comprobantes electrónicos con validación y envío directo a SUNAT, y consultar su aceptación o rechazo. | Pendiente |

## 11. Inventario

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF071 | Panel | Consultar existencias, unidad, costo, stock mínimo y estado de cada ingrediente. | Implementado |
| RF072 | Panel | Registrar entradas, salidas, ventas, mermas y ajustes con cantidad, costo, referencia y actor disponible. | Implementado |
| RF073 | Panel | Consultar el historial de movimientos por ingrediente y periodo. | Implementado |
| RF074 | Panel | Identificar insumos bajo el stock mínimo para priorizar una reposición. | Implementado |
| RF075 | Panel | Consultar valor estimado del inventario y tendencias de entradas, salidas y ajustes para el periodo elegido. | Implementado |
| RF076 | Servidor | Mantener coherencia entre cantidad anterior, movimiento y cantidad nueva al registrar transacciones. | Implementado |
| RF077 | Panel | Generar sugerencias de compra según consumo histórico, plazo del proveedor y stock de seguridad configurable. | Pendiente |

## 12. Compras y proveedores

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF078 | Panel | Permitir registrar y actualizar proveedores, contactos, datos comerciales y estado. | Implementado |
| RF079 | Panel | Permitir crear órdenes de compra con proveedor, insumos, cantidades, costos y fecha prevista. | Implementado |
| RF080 | Panel | Consultar órdenes de compra por proveedor, estado y periodo. | Implementado |
| RF081 | Panel | Permitir recibir total o parcialmente una orden y registrar las cantidades efectivamente recibidas. | Implementado |
| RF082 | Servidor | Actualizar inventario y costo trazable a partir de una recepción válida de compra. | Implementado |
| RF083 | Panel | Permitir consultar el historial de compras y recepciones asociado a un proveedor. | Implementado |
| RF084 | Panel | Comparar precios y plazos de proveedores para un mismo insumo y sugerir la mejor alternativa. | Pendiente |

## 13. Promociones y fidelización

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF085 | Panel | Permitir crear, editar, activar y desactivar promociones con vigencia y condiciones configurables. | Implementado |
| RF086 | Panel | Permitir administrar cupones, límites de uso y requisitos de elegibilidad disponibles. | Implementado |
| RF087 | Web / App | Permitir consultar promociones vigentes y presentar cupones disponibles para el pedido. | Implementado |
| RF088 | Servidor | Validar nuevamente vigencia, elegibilidad, subtotal y límites del cupón al cotizar y confirmar la compra. | Implementado |
| RF089 | Panel | Consultar saldo de puntos, transacciones, recompensas y canjes por cliente. | Implementado |
| RF090 | Web / App | Permitir al cliente consultar puntos y solicitar el canje de una recompensa disponible. | Implementado |
| RF091 | Panel | Permitir configurar reglas de acumulación, monto mínimo y vigencia de puntos. | Implementado |

## 14. Reseñas y favoritos

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF092 | Web / App | Permitir a un cliente autenticado registrar una reseña para un producto según las reglas de elegibilidad. | Implementado |
| RF093 | Panel | Permitir consultar reseñas y moderar su estado mediante las acciones administrativas disponibles. | Implementado |
| RF094 | Web / App | Mostrar las reseñas públicas y su calificación junto al producto cuando estén habilitadas. | Implementado |
| RF095 | Web / App | Permitir agregar o retirar un producto de favoritos en la cuenta del cliente. | Implementado |
| RF096 | Web / App | Permitir consultar y sincronizar la lista de favoritos de la cuenta autenticada. | Implementado |
| RF097 | Panel | Permitir consultar métricas agregadas de reseñas y productos mejor valorados. | Parcial |
| RF098 | Panel | Permitir responder públicamente a una reseña desde el panel y notificar al autor de la respuesta. | Pendiente |

## 15. Notificaciones

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF099 | Panel | Permitir redactar y publicar avisos para los destinatarios o vistas admitidos por el sistema. | Implementado |
| RF100 | Web / App | Mostrar notificaciones dirigidas al usuario o avisos generales que le correspondan. | Implementado |
| RF101 | Web / App | Permitir marcar una notificación como leída y consultar las pendientes de lectura. | Implementado |
| RF102 | Panel | Permitir consultar el historial de avisos publicados y su contenido. | Parcial |
| RF103 | Servidor | Crear notificaciones asociadas a eventos de pedido, reserva, pago o soporte según las reglas configuradas. | Parcial |
| RF104 | Web / App | Permitir configurar las preferencias de avisos disponibles para la cuenta del cliente. | Implementado |
| RF105 | Externo | Entregar notificaciones push, SMS o correo transaccional y consultar el resultado de entrega. | Parcial |

## 16. Soporte

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF106 | Web / App | Permitir que un cliente cree un ticket de soporte con asunto y descripción. | Implementado |
| RF107 | Web / App | Permitir al cliente consultar sus tickets y responder en la conversación asociada. | Implementado |
| RF108 | Panel | Permitir al personal consultar, asignar, priorizar y actualizar el estado de tickets según sus permisos. | Implementado |
| RF109 | Panel / Web | Permitir consultar conversaciones del asistente virtual desde la vista administrativa autorizada. | Implementado |
| RF110 | Panel | Permitir que el personal tome control de una conversación, responda y la devuelva al asistente cuando corresponda. | Implementado |
| RF111 | Web / App | Permitir consultar actualizaciones de una conversación y marcar mensajes como leídos. | Implementado |
| RF112 | Web / App | Permitir medir tiempos de primera respuesta, resolución y satisfacción por ticket o agente. | Pendiente |

## 17. Reportes y analítica

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF113 | Panel | Consultar indicadores de ventas y operación para el periodo seleccionado. | Implementado |
| RF114 | Panel | Filtrar reportes disponibles por fechas, estado, canal u otras dimensiones habilitadas. | Implementado |
| RF115 | Panel | Consultar ventas, pedidos, pagos, reservas y comprobantes en vistas de reporte disponibles. | Implementado |
| RF116 | Panel | Consultar tendencias comparativas de ingresos, pedidos y desempeño de productos. | Implementado |
| RF117 | Panel | Consultar indicadores de inventario, entradas, salidas, mermas y valorización del stock. | Implementado |
| RF118 | Panel | Exportar los reportes disponibles en un formato descargable para revisión externa. | Parcial |
| RF119 | Panel | Permitir definir reportes programados y distribuirlos automáticamente a responsables. | Pendiente |

## 18. Sucursales y configuración

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF120 | Panel | Consultar y actualizar los datos comerciales, contacto y dirección de la sucursal principal. | Implementado |
| RF121 | Panel | Configurar horarios de atención y los periodos operativos del restaurante. | Implementado |
| RF122 | Panel | Configurar disponibilidad y condiciones generales de reservas. | Implementado |
| RF123 | Panel | Permitir registrar y editar sucursales adicionales con dirección, contacto y estado. | Parcial |
| RF124 | Panel / Servidor | Permitir seleccionar la sucursal activa para consultar sus pedidos, caja, inventario y reportes. | Pendiente |
| RF125 | Panel | Permitir definir parámetros de operación, tienda y experiencia digital expuestos en configuración. | Implementado |
| RF126 | Panel | Permitir configurar accesos y permisos administrativos vinculados a la sucursal seleccionada. | Pendiente |

## 19. Auditoría y seguridad

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF127 | Panel | Registrar acciones sensibles con actor, evento, fecha y datos de contexto no secretos. | Implementado |
| RF128 | Panel | Permitir consultar y filtrar el historial de auditoría según permisos administrativos. | Implementado |
| RF129 | Servidor | Limitar intentos de autenticación y aplicar bloqueo temporal ante intentos fallidos repetidos. | Implementado |
| RF130 | Servidor | Proteger acciones privadas con autenticación, autorización y validaciones de propiedad del recurso. | Implementado |
| RF131 | Panel | Permitir generar respaldos y verificar su integridad mediante las herramientas administrativas disponibles. | Implementado |
| RF132 | Panel | Permitir restaurar un respaldo seleccionado después de confirmar y resguardar el estado actual. | Implementado |
| RF133 | Panel | Permitir revisar eventos de seguridad, sesiones activas y revocar accesos desde una consola central. | Parcial |

## 20. Integraciones y API

| ID | Canal | Requerimiento funcional | Estado |
|---|---|---|---|
| RF134 | Servidor / App | Exponer servicios para que la app consulte catálogo, cuenta, pedidos, reservas y otras funciones móviles habilitadas. | Implementado |
| RF135 | Panel | Permitir registrar integraciones con nombre, categoría, endpoint, entorno y estado habilitado. | Implementado |
| RF136 | Panel | Permitir comprobar una integración y consultar el resultado y los eventos recientes de verificación. | Implementado |
| RF137 | Panel | Permitir crear y revocar tokens de API con los ámbitos disponibles y consultar su estado. | Implementado |
| RF138 | Servidor | Autenticar solicitudes externas con token, verificar ámbito y limitar frecuencia de uso. | Implementado |
| RF139 | Servidor | Permitir consultar la disponibilidad técnica del backend mediante un endpoint de salud. | Implementado |
| RF140 | Panel / Externo | Publicar una especificación versionada de API con contratos, ejemplos y política de compatibilidad. | Pendiente |

## Observaciones de alcance

- La lista separa lo que ya existe de lo que conviene completar; los estados **Parcial** y **Pendiente** requieren validación y planificación antes de comprometerlos como alcance entregado.
- El proyecto tiene flujos de integración de pagos Niubiz, autenticación Google, notificaciones, tokens de API, respaldos y comprobantes internos. La emisión de comprobantes internos **no equivale** a facturación electrónica integrada con SUNAT.
- La gestión de recetas tiene ingredientes, alérgenos y relaciones producto–ingrediente; el escandallo completo con costo por porción, rendimiento, mermas y versionado sigue siendo una brecha funcional.
- El panel dispone de módulos de sucursales y personal, pero el control operativo multi-sucursal y la asistencia integral necesitan validarse como capacidades transversales.
