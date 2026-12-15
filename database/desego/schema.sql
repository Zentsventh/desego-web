-- DESEGO | Modelo físico revisado 2026-11-24
-- MySQL 8.4 LTS, InnoDB. Ejecutar en una base NUEVA de pruebas; no elimina ni modifica tablas existentes.
-- 62 tablas de negocio; 97 claves foráneas.
-- DDL revisado estáticamente, no ejecutado en MySQL. No sustituye migraciones Laravel ni pruebas de concurrencia.
SET time_zone = '+00:00';

CREATE TABLE `roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(40) NOT NULL,
  `descripcion` VARCHAR(200) NULL,
  `activo` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_1` (`codigo`),
  CONSTRAINT `ck_roles_1` CHECK (activo IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `permisos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(100) NOT NULL,
  `descripcion` VARCHAR(220) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permisos_1` (`codigo`)
) ENGINE=InnoDB;

CREATE TABLE `roles_permisos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rol_id` BIGINT UNSIGNED NOT NULL,
  `permiso_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_permisos_1` (`rol_id`, `permiso_id`)
) ENGINE=InnoDB;

CREATE TABLE `usuarios` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `correo` VARCHAR(254) NOT NULL,
  `clave_hash` VARCHAR(255) NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  `creado_en` DATETIME(6) NOT NULL,
  `ultimo_acceso_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuarios_1` (`correo`)
) ENGINE=InnoDB;

CREATE TABLE `usuarios_roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NOT NULL,
  `rol_id` BIGINT UNSIGNED NOT NULL,
  `asignado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuarios_roles_1` (`usuario_id`, `rol_id`)
) ENGINE=InnoDB;

CREATE TABLE `sesiones_acceso` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NOT NULL,
  `token_hash` VARCHAR(128) NOT NULL,
  `inicia_en` DATETIME(6) NOT NULL,
  `expira_en` DATETIME(6) NOT NULL,
  `revocada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sesiones_acceso_1` (`token_hash`),
  CONSTRAINT `ck_sesiones_acceso_1` CHECK (expira_en > inicia_en),
  CONSTRAINT `ck_sesiones_acceso_2` CHECK (revocada_en IS NULL OR revocada_en >= inicia_en)
) ENGINE=InnoDB;

CREATE TABLE `empleados` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `cargo` VARCHAR(100) NOT NULL,
  `fecha_ingreso` DATE NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_empleados_1` (`usuario_id`)
) ENGINE=InnoDB;

CREATE TABLE `turnos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(80) NOT NULL,
  `hora_inicio` TIME NOT NULL,
  `hora_fin` TIME NOT NULL,
  `activo` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_turnos_1` CHECK (activo IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `asignaciones_turno` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empleado_id` BIGINT UNSIGNED NOT NULL,
  `turno_id` BIGINT UNSIGNED NOT NULL,
  `fecha` DATE NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asignaciones_turno_1` (`empleado_id`, `turno_id`, `fecha`)
) ENGINE=InnoDB;

CREATE TABLE `asistencias` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asignacion_id` BIGINT UNSIGNED NOT NULL,
  `entrada_en` DATETIME(6) NULL,
  `salida_en` DATETIME(6) NULL,
  `observacion` VARCHAR(255) NULL,
  `registrada_por` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asistencias_1` (`asignacion_id`),
  CONSTRAINT `ck_asistencias_1` CHECK (salida_en IS NULL OR (entrada_en IS NOT NULL AND salida_en > entrada_en))
) ENGINE=InnoDB;

CREATE TABLE `solicitudes_ausencia` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empleado_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(30) NOT NULL,
  `fecha_inicio` DATE NOT NULL,
  `fecha_fin` DATE NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `aprobada_por` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_solicitudes_ausencia_1` CHECK (fecha_inicio <= fecha_fin)
) ENGINE=InnoDB;

CREATE TABLE `auditoria_eventos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NULL,
  `accion` VARCHAR(110) NOT NULL,
  `entidad` VARCHAR(90) NOT NULL,
  `registro_id` BIGINT UNSIGNED NULL,
  `datos_resumen` JSON NULL,
  `registrado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_auditoria_eventos_1` (`entidad`, `registro_id`, `registrado_en`)
) ENGINE=InnoDB;

CREATE TABLE `parametros_negocio` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `clave` VARCHAR(110) NOT NULL,
  `valor` JSON NOT NULL,
  `modificado_por` BIGINT UNSIGNED NOT NULL,
  `modificado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_parametros_negocio_1` (`clave`)
) ENGINE=InnoDB;

CREATE TABLE `eventos_integracion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `servicio` VARCHAR(60) NOT NULL,
  `evento_externo` VARCHAR(170) NULL,
  `resumen_hash` VARCHAR(128) NULL,
  `estado` VARCHAR(24) NOT NULL,
  `intentos` INT NOT NULL,
  `siguiente_intento_en` DATETIME(6) NULL,
  `recibido_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eventos_integracion_1` (`servicio`, `evento_externo`),
  KEY `ix_eventos_integracion_1` (`estado`, `siguiente_intento_en`),
  CONSTRAINT `ck_eventos_integracion_1` CHECK (intentos >= 0)
) ENGINE=InnoDB;

CREATE TABLE `solicitudes_idempotentes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `operacion` VARCHAR(80) NOT NULL,
  `clave` VARCHAR(130) NOT NULL,
  `hash_solicitud` VARCHAR(128) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `respuesta_resumen` JSON NULL,
  `creada_en` DATETIME(6) NOT NULL,
  `completada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_solicitudes_idempotentes_1` (`operacion`, `clave`)
) ENGINE=InnoDB;

CREATE TABLE `notificaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NULL,
  `reserva_id` BIGINT UNSIGNED NULL,
  `pedido_id` BIGINT UNSIGNED NULL,
  `canal` VARCHAR(24) NOT NULL,
  `tipo` VARCHAR(60) NOT NULL,
  `estado` VARCHAR(22) NOT NULL,
  `programada_en` DATETIME(6) NULL,
  `destinatario` VARCHAR(254) NULL,
  `referencia_proveedor` VARCHAR(160) NULL,
  `ultimo_error` VARCHAR(300) NULL,
  `enviada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  KEY `ix_notificaciones_1` (`estado`, `programada_en`)
) ENGINE=InnoDB;

CREATE TABLE `clientes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `telefono` VARCHAR(30) NULL,
  `correo` VARCHAR(254) NULL,
  `creado_en` DATETIME(6) NOT NULL,
  `canal_contacto_preferido` VARCHAR(24) NULL,
  `preferencias_declaradas` TEXT NULL,
  `estado` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clientes_1` (`usuario_id`)
) ENGINE=InnoDB;

CREATE TABLE `direcciones_cliente` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NOT NULL,
  `etiqueta` VARCHAR(50) NULL,
  `distrito` VARCHAR(90) NOT NULL,
  `direccion` VARCHAR(240) NOT NULL,
  `referencia` VARCHAR(240) NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_direcciones_cliente_1` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `consentimientos_cliente` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NOT NULL,
  `finalidad` VARCHAR(100) NOT NULL,
  `concedido` TINYINT(1) NOT NULL,
  `registrado_en` DATETIME(6) NOT NULL,
  `revocado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_consentimientos_cliente_1` CHECK (concedido IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `solicitudes_privacidad` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(40) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `solicitada_en` DATETIME(6) NOT NULL,
  `atendida_en` DATETIME(6) NULL,
  `responsable_id` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

CREATE TABLE `conversaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NULL,
  `canal` VARCHAR(24) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `asignado_a` BIGINT UNSIGNED NULL,
  `iniciada_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

CREATE TABLE `mensajes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversacion_id` BIGINT UNSIGNED NOT NULL,
  `autor_tipo` VARCHAR(24) NOT NULL,
  `contenido` TEXT NOT NULL,
  `autor_usuario_id` BIGINT UNSIGNED NULL,
  `id_externo` VARCHAR(160) NULL,
  `enviado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mensajes_1` (`conversacion_id`, `id_externo`),
  KEY `ix_mensajes_1` (`conversacion_id`, `enviado_en`)
) ENGINE=InnoDB;

CREATE TABLE `categorias_producto` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(120) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categorias_producto_1` (`nombre`),
  CONSTRAINT `ck_categorias_producto_1` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `estaciones_preparacion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(90) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_estaciones_preparacion_1` (`nombre`),
  CONSTRAINT `ck_estaciones_preparacion_1` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `productos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `categoria_id` BIGINT UNSIGNED NOT NULL,
  `estacion_id` BIGINT UNSIGNED NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `descripcion` TEXT NULL,
  `activo` TINYINT(1) NOT NULL,
  `tipo` VARCHAR(20) NOT NULL,
  `fotografia_url` VARCHAR(500) NULL,
  `ingredientes_publicados` TEXT NULL,
  `disponible` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_productos_1` CHECK (activo IN (0, 1)),
  CONSTRAINT `ck_productos_2` CHECK (disponible IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `variantes_producto` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `producto_id` BIGINT UNSIGNED NOT NULL,
  `nombre` VARCHAR(100) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_variantes_producto_1` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `opciones_producto` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  `precio_extra` DECIMAL(12,2) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_opciones_producto_1` CHECK (precio_extra >= 0),
  CONSTRAINT `ck_opciones_producto_2` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `grupos_opciones_producto` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `obligatorio` TINYINT(1) NOT NULL DEFAULT 0,
  `max_selecciones` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `grupos_opciones_producto_variante_id_foreign` (`variante_id`)
) ENGINE=InnoDB;

CREATE TABLE `variantes_opciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `opcion_id` BIGINT UNSIGNED NOT NULL,
  `cantidad_min` INT NOT NULL,
  `cantidad_max` INT NOT NULL,
  `grupo_id` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_variantes_opciones_1` (`variante_id`, `opcion_id`),
  KEY `variantes_opciones_grupo_id_foreign` (`grupo_id`),
  CONSTRAINT `ck_variantes_opciones_1` CHECK (cantidad_min >= 0),
  CONSTRAINT `ck_variantes_opciones_2` CHECK (cantidad_max >= cantidad_min)
) ENGINE=InnoDB;

CREATE TABLE `precios_variante` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `canal` VARCHAR(24) NOT NULL,
  `precio` DECIMAL(12,2) NOT NULL,
  `valido_desde` DATETIME(6) NOT NULL,
  `valido_hasta` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  KEY `ix_precios_variante_1` (`variante_id`, `canal`, `valido_desde`, `valido_hasta`),
  CONSTRAINT `ck_precios_variante_1` CHECK (precio >= 0),
  CONSTRAINT `ck_precios_variante_2` CHECK (valido_hasta IS NULL OR valido_hasta > valido_desde)
) ENGINE=InnoDB;

CREATE TABLE `promociones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(50) NOT NULL,
  `nombre` VARCHAR(130) NOT NULL,
  `descuento_pct` DECIMAL(7,2) NOT NULL,
  `desde` DATETIME(6) NOT NULL,
  `hasta` DATETIME(6) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  `tipo` VARCHAR(20) NOT NULL DEFAULT 'coupon',
  `tipo_descuento` VARCHAR(20) NOT NULL DEFAULT 'percentage',
  `descuento_valor` DECIMAL(12,2) NULL,
  `compra_minima` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `descuento_maximo` DECIMAL(12,2) NULL,
  `limite_usos` INT UNSIGNED NULL,
  `limite_cliente` INT UNSIGNED NOT NULL DEFAULT 0,
  `descripcion` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promociones_1` (`codigo`),
  CONSTRAINT `ck_promociones_1` CHECK (descuento_pct BETWEEN 0 AND 100),
  CONSTRAINT `ck_promociones_2` CHECK (desde < hasta),
  CONSTRAINT `ck_promociones_3` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `promociones_variantes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `promocion_id` BIGINT UNSIGNED NOT NULL,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promociones_variantes_1` (`promocion_id`, `variante_id`)
) ENGINE=InnoDB;

CREATE TABLE `alergenos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_alergenos_1` (`nombre`)
) ENGINE=InnoDB;

CREATE TABLE `productos_alergenos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `producto_id` BIGINT UNSIGNED NOT NULL,
  `alergeno_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_productos_alergenos_1` (`producto_id`, `alergeno_id`)
) ENGINE=InnoDB;

CREATE TABLE `componentes_combo` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `combo_variante_id` BIGINT UNSIGNED NOT NULL,
  `componente_variante_id` BIGINT UNSIGNED NOT NULL,
  `cantidad` INT NOT NULL,
  `obligatorio` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_componentes_combo_1` (`combo_variante_id`, `componente_variante_id`),
  CONSTRAINT `ck_componentes_combo_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_componentes_combo_2` CHECK (combo_variante_id <> componente_variante_id),
  CONSTRAINT `ck_componentes_combo_3` CHECK (obligatorio IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `disponibilidades_variante` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `canal` VARCHAR(24) NOT NULL,
  `disponible` TINYINT(1) NOT NULL,
  `hora_desde` TIME NULL,
  `hora_hasta` TIME NULL,
  `actualizado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_disponibilidades_variante_1` (`variante_id`, `canal`),
  CONSTRAINT `ck_disponibilidades_variante_1` CHECK (disponible IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `respuestas_frecuentes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pregunta` VARCHAR(280) NOT NULL,
  `respuesta` TEXT NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  `actualizada_en` DATETIME(6) NOT NULL,
  `actualizada_por` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_respuestas_frecuentes_1` (`pregunta`)
) ENGINE=InnoDB;

CREATE TABLE `mesas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(20) NOT NULL,
  `capacidad` INT NOT NULL,
  `sector` VARCHAR(60) NULL,
  `posicion_x` DECIMAL(8,2) NULL,
  `posicion_y` DECIMAL(8,2) NULL,
  `qr_codigo` VARCHAR(120) NULL,
  `estado` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mesas_1` (`codigo`),
  UNIQUE KEY `uq_mesas_2` (`qr_codigo`),
  CONSTRAINT `ck_mesas_1` CHECK (capacidad > 0)
) ENGINE=InnoDB;

CREATE TABLE `reservas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NULL,
  `contacto_nombre` VARCHAR(160) NOT NULL,
  `contacto_telefono` VARCHAR(30) NOT NULL,
  `personas` INT NOT NULL,
  `inicio_en` DATETIME(6) NOT NULL,
  `fin_en` DATETIME(6) NOT NULL,
  `retencion_expira_en` DATETIME(6) NULL,
  `anticipo_requerido` TINYINT(1) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `creada_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_reservas_1` (`inicio_en`, `fin_en`, `estado`),
  CONSTRAINT `ck_reservas_1` CHECK (personas > 0),
  CONSTRAINT `ck_reservas_2` CHECK (inicio_en < fin_en),
  CONSTRAINT `ck_reservas_3` CHECK (anticipo_requerido IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `bloqueos_mesa` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reserva_id` BIGINT UNSIGNED NOT NULL,
  `mesa_id` BIGINT UNSIGNED NOT NULL,
  `inicio_en` DATETIME(6) NOT NULL,
  `fin_en` DATETIME(6) NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_bloqueos_mesa_1` (`mesa_id`, `inicio_en`, `fin_en`, `estado`),
  CONSTRAINT `ck_bloqueos_mesa_1` CHECK (inicio_en < fin_en)
) ENGINE=InnoDB;

CREATE TABLE `sesiones_consumo` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reserva_id` BIGINT UNSIGNED NULL,
  `abierta_por` BIGINT UNSIGNED NULL,
  `estado` VARCHAR(22) NOT NULL,
  `abierta_en` DATETIME(6) NOT NULL,
  `cerrada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_sesiones_consumo_1` CHECK (cerrada_en IS NULL OR cerrada_en >= abierta_en)
) ENGINE=InnoDB;

CREATE TABLE `ocupaciones_mesa` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NOT NULL,
  `mesa_id` BIGINT UNSIGNED NOT NULL,
  `validada_por` BIGINT UNSIGNED NULL,
  `inicio_en` DATETIME(6) NOT NULL,
  `fin_en` DATETIME(6) NULL,
  `mesa_id_activa` BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN `fin_en` IS NULL THEN `mesa_id` ELSE NULL END) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ocupaciones_mesa_1` (`mesa_id_activa`),
  CONSTRAINT `ck_ocupaciones_mesa_1` CHECK (fin_en IS NULL OR fin_en > inicio_en)
) ENGINE=InnoDB;

CREATE TABLE `participantes_sesion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NOT NULL,
  `cliente_id` BIGINT UNSIGNED NULL,
  `nombre` VARCHAR(100) NULL,
  `token_hash` VARCHAR(128) NOT NULL,
  `expira_en` DATETIME(6) NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_participantes_sesion_1` (`token_hash`)
) ENGINE=InnoDB;

CREATE TABLE `solicitudes_atencion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(35) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `solicitada_en` DATETIME(6) NOT NULL,
  `atendida_por` BIGINT UNSIGNED NULL,
  `atendida_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

CREATE TABLE `limpiezas_mesa` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ocupacion_id` BIGINT UNSIGNED NOT NULL,
  `realizada_por` BIGINT UNSIGNED NOT NULL,
  `completada_en` DATETIME(6) NOT NULL,
  `validada` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_limpiezas_mesa_1` (`ocupacion_id`),
  CONSTRAINT `ck_limpiezas_mesa_1` CHECK (validada IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `cuentas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NULL,
  `cliente_id` BIGINT UNSIGNED NULL,
  `estado` VARCHAR(22) NOT NULL,
  `abierta_en` DATETIME(6) NOT NULL,
  `cerrada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cuentas_1` (`sesion_id`),
  CONSTRAINT `ck_cuentas_1` CHECK (cerrada_en IS NULL OR cerrada_en >= abierta_en)
) ENGINE=InnoDB;

CREATE TABLE `pedidos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cuenta_id` BIGINT UNSIGNED NOT NULL,
  `cliente_id` BIGINT UNSIGNED NULL,
  `creado_por` BIGINT UNSIGNED NULL,
  `canal` VARCHAR(20) NOT NULL,
  `modalidad` VARCHAR(24) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `clave_idempotencia` VARCHAR(130) NOT NULL,
  `creado_en` DATETIME(6) NOT NULL,
  `participante_id` BIGINT UNSIGNED NULL,
  `confirmado_en` DATETIME(6) NULL,
  `promocion_id` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pedidos_1` (`clave_idempotencia`),
  KEY `ix_pedidos_1` (`cuenta_id`, `estado`),
  KEY `ix_pedidos_2` (`canal`, `creado_en`),
  KEY `pedidos_promocion_id_foreign` (`promocion_id`)
) ENGINE=InnoDB;

CREATE TABLE `detalles_pedido` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pedido_id` BIGINT UNSIGNED NOT NULL,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `descripcion_snapshot` VARCHAR(220) NOT NULL,
  `cantidad` INT NOT NULL,
  `precio_unitario` DECIMAL(12,2) NOT NULL,
  `descuento_unitario` DECIMAL(12,2) NOT NULL,
  `observacion` VARCHAR(300) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_detalles_pedido_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_detalles_pedido_2` CHECK (precio_unitario >= 0),
  CONSTRAINT `ck_detalles_pedido_3` CHECK (descuento_unitario BETWEEN 0 AND precio_unitario)
) ENGINE=InnoDB;

CREATE TABLE `opciones_detalle_pedido` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `detalle_id` BIGINT UNSIGNED NOT NULL,
  `opcion_id` BIGINT UNSIGNED NOT NULL,
  `cantidad` INT NOT NULL,
  `precio_unitario` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_opciones_detalle_pedido_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_opciones_detalle_pedido_2` CHECK (precio_unitario >= 0)
) ENGINE=InnoDB;

CREATE TABLE `eventos_pedido` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pedido_id` BIGINT UNSIGNED NOT NULL,
  `usuario_id` BIGINT UNSIGNED NULL,
  `estado_anterior` VARCHAR(24) NULL,
  `estado_nuevo` VARCHAR(24) NOT NULL,
  `motivo` VARCHAR(255) NULL,
  `ocurrido_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_eventos_pedido_1` (`pedido_id`, `ocurrido_en`)
) ENGINE=InnoDB;

CREATE TABLE `preparaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `detalle_id` BIGINT UNSIGNED NOT NULL,
  `estacion_id` BIGINT UNSIGNED NOT NULL,
  `cantidad` INT NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `inicio_en` DATETIME(6) NULL,
  `fin_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  KEY `ix_preparaciones_1` (`estacion_id`, `estado`),
  CONSTRAINT `ck_preparaciones_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_preparaciones_2` CHECK (fin_en IS NULL OR (inicio_en IS NOT NULL AND fin_en >= inicio_en))
) ENGINE=InnoDB;

CREATE TABLE `eventos_preparacion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `preparacion_id` BIGINT UNSIGNED NOT NULL,
  `usuario_id` BIGINT UNSIGNED NOT NULL,
  `estado_nuevo` VARCHAR(24) NOT NULL,
  `motivo` VARCHAR(240) NULL,
  `registrado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_eventos_preparacion_1` (`preparacion_id`, `registrado_en`)
) ENGINE=InnoDB;

CREATE TABLE `zonas_reparto` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(110) NOT NULL,
  `tarifa` DECIMAL(12,2) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_zonas_reparto_1` (`nombre`),
  CONSTRAINT `ck_zonas_reparto_1` CHECK (tarifa >= 0),
  CONSTRAINT `ck_zonas_reparto_2` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE `despachos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pedido_id` BIGINT UNSIGNED NOT NULL,
  `zona_id` BIGINT UNSIGNED NOT NULL,
  `direccion_cliente_id` BIGINT UNSIGNED NULL,
  `direccion_snapshot` VARCHAR(250) NOT NULL,
  `repartidor_id` BIGINT UNSIGNED NULL,
  `estado` VARCHAR(24) NOT NULL,
  `empaquetado_por` BIGINT UNSIGNED NULL,
  `salida_en` DATETIME(6) NULL,
  `tarifa_aplicada` DECIMAL(12,2) NOT NULL,
  `entrega_confirmada_por` BIGINT UNSIGNED NULL,
  `liquidado_por` BIGINT UNSIGNED NULL,
  `liquidado_en` DATETIME(6) NULL,
  `entregado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_despachos_1` (`pedido_id`),
  KEY `ix_despachos_1` (`estado`, `salida_en`),
  CONSTRAINT `ck_despachos_1` CHECK (tarifa_aplicada >= 0),
  CONSTRAINT `ck_despachos_2` CHECK (entregado_en IS NULL OR entrega_confirmada_por IS NOT NULL),
  CONSTRAINT `ck_despachos_3` CHECK ((liquidado_en IS NULL) = (liquidado_por IS NULL))
) ENGINE=InnoDB;

CREATE TABLE `incidencias_despacho` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `despacho_id` BIGINT UNSIGNED NOT NULL,
  `reportada_por` BIGINT UNSIGNED NULL,
  `categoria` VARCHAR(65) NOT NULL,
  `detalle` TEXT NOT NULL,
  `registrada_en` DATETIME(6) NOT NULL,
  `resuelta_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

CREATE TABLE `pagos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cuenta_id` BIGINT UNSIGNED NULL,
  `reserva_id` BIGINT UNSIGNED NULL,
  `pedido_id` BIGINT UNSIGNED NULL,
  `medio` VARCHAR(30) NOT NULL,
  `monto` DECIMAL(12,2) NOT NULL,
  `moneda` VARCHAR(3) NOT NULL,
  `estado` VARCHAR(22) NOT NULL,
  `clave_idempotencia` VARCHAR(130) NOT NULL,
  `verificado_en` DATETIME(6) NULL,
  `registrado_por` BIGINT UNSIGNED NULL,
  `despacho_id` BIGINT UNSIGNED NULL,
  `recaudado_por` BIGINT UNSIGNED NULL,
  `creado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pagos_1` (`clave_idempotencia`),
  KEY `ix_pagos_1` (`cuenta_id`, `estado`),
  KEY `ix_pagos_2` (`pedido_id`, `estado`),
  KEY `ix_pagos_3` (`reserva_id`, `estado`),
  CONSTRAINT `ck_pagos_1` CHECK (monto > 0),
  CONSTRAINT `ck_pagos_2` CHECK (moneda = 'PEN'),
  CONSTRAINT `ck_pagos_3` CHECK ((cuenta_id IS NOT NULL) <> (reserva_id IS NOT NULL)),
  CONSTRAINT `ck_pagos_4` CHECK (pedido_id IS NULL OR cuenta_id IS NOT NULL)
) ENGINE=InnoDB;

CREATE TABLE `intentos_pasarela` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `proveedor` VARCHAR(35) NOT NULL,
  `referencia` VARCHAR(160) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `respuesta_hash` VARCHAR(128) NULL,
  `confirmado_en` DATETIME(6) NULL,
  `monto_solicitado` DECIMAL(12,2) NOT NULL,
  `medio` VARCHAR(30) NOT NULL,
  `creado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_intentos_pasarela_1` (`proveedor`, `referencia`),
  CONSTRAINT `ck_intentos_pasarela_1` CHECK (monto_solicitado > 0)
) ENGINE=InnoDB;

CREATE TABLE `aplicaciones_anticipo` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `cuenta_id` BIGINT UNSIGNED NOT NULL,
  `monto` DECIMAL(12,2) NOT NULL,
  `aplicado_en` DATETIME(6) NOT NULL,
  `revertido_en` DATETIME(6) NULL,
  `revertido_por` BIGINT UNSIGNED NULL,
  `motivo_reversion` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aplicaciones_anticipo_1` (`pago_id`),
  CONSTRAINT `ck_aplicaciones_anticipo_1` CHECK (monto > 0),
  CONSTRAINT `ck_aplicaciones_anticipo_2` CHECK ((revertido_en IS NULL AND revertido_por IS NULL AND motivo_reversion IS NULL) OR (revertido_en IS NOT NULL AND revertido_por IS NOT NULL AND motivo_reversion IS NOT NULL AND revertido_en >= aplicado_en))
) ENGINE=InnoDB;

CREATE TABLE `reembolsos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `referencia` VARCHAR(160) NULL,
  `monto` DECIMAL(12,2) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `solicitado_en` DATETIME(6) NOT NULL,
  `confirmado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reembolsos_1` (`pago_id`, `referencia`),
  KEY `ix_reembolsos_1` (`pago_id`, `estado`),
  CONSTRAINT `ck_reembolsos_1` CHECK (monto > 0),
  CONSTRAINT `ck_reembolsos_2` CHECK (confirmado_en IS NULL OR confirmado_en >= solicitado_en)
) ENGINE=InnoDB;

CREATE TABLE `conciliaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `desde_en` DATETIME(6) NOT NULL,
  `hasta_en` DATETIME(6) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `responsable_id` BIGINT UNSIGNED NULL,
  `cerrada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_conciliaciones_1` CHECK (desde_en < hasta_en)
) ENGINE=InnoDB;

CREATE TABLE `conciliacion_detalles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conciliacion_id` BIGINT UNSIGNED NOT NULL,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `importe` DECIMAL(12,2) NOT NULL,
  `resultado` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conciliacion_detalles_1` (`conciliacion_id`, `pago_id`)
) ENGINE=InnoDB;

CREATE TABLE `comprobantes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cuenta_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(20) NOT NULL,
  `serie` VARCHAR(20) NOT NULL,
  `numero` VARCHAR(35) NOT NULL,
  `importe` DECIMAL(12,2) NOT NULL,
  `emitido_en` DATETIME(6) NULL,
  `estado` VARCHAR(24) NOT NULL,
  `referencia_externa` VARCHAR(160) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comprobantes_1` (`tipo`, `serie`, `numero`),
  CONSTRAINT `ck_comprobantes_1` CHECK (importe >= 0)
) ENGINE=InnoDB;

ALTER TABLE `roles_permisos` ADD CONSTRAINT `fk_001` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`);
ALTER TABLE `roles_permisos` ADD CONSTRAINT `fk_002` FOREIGN KEY (`permiso_id`) REFERENCES `permisos` (`id`);
ALTER TABLE `usuarios_roles` ADD CONSTRAINT `fk_003` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `usuarios_roles` ADD CONSTRAINT `fk_004` FOREIGN KEY (`rol_id`) REFERENCES `roles` (`id`);
ALTER TABLE `sesiones_acceso` ADD CONSTRAINT `fk_005` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `empleados` ADD CONSTRAINT `fk_006` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `asignaciones_turno` ADD CONSTRAINT `fk_007` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`);
ALTER TABLE `asignaciones_turno` ADD CONSTRAINT `fk_008` FOREIGN KEY (`turno_id`) REFERENCES `turnos` (`id`);
ALTER TABLE `asistencias` ADD CONSTRAINT `fk_009` FOREIGN KEY (`asignacion_id`) REFERENCES `asignaciones_turno` (`id`);
ALTER TABLE `asistencias` ADD CONSTRAINT `fk_010` FOREIGN KEY (`registrada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `solicitudes_ausencia` ADD CONSTRAINT `fk_011` FOREIGN KEY (`empleado_id`) REFERENCES `empleados` (`id`);
ALTER TABLE `solicitudes_ausencia` ADD CONSTRAINT `fk_012` FOREIGN KEY (`aprobada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `auditoria_eventos` ADD CONSTRAINT `fk_013` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `parametros_negocio` ADD CONSTRAINT `fk_014` FOREIGN KEY (`modificado_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `notificaciones` ADD CONSTRAINT `fk_015` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `notificaciones` ADD CONSTRAINT `fk_016` FOREIGN KEY (`reserva_id`) REFERENCES `reservas` (`id`);
ALTER TABLE `notificaciones` ADD CONSTRAINT `fk_017` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`);
ALTER TABLE `clientes` ADD CONSTRAINT `fk_018` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `direcciones_cliente` ADD CONSTRAINT `fk_019` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `consentimientos_cliente` ADD CONSTRAINT `fk_020` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `solicitudes_privacidad` ADD CONSTRAINT `fk_021` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `solicitudes_privacidad` ADD CONSTRAINT `fk_022` FOREIGN KEY (`responsable_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `conversaciones` ADD CONSTRAINT `fk_023` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `conversaciones` ADD CONSTRAINT `fk_024` FOREIGN KEY (`asignado_a`) REFERENCES `usuarios` (`id`);
ALTER TABLE `mensajes` ADD CONSTRAINT `fk_025` FOREIGN KEY (`conversacion_id`) REFERENCES `conversaciones` (`id`);
ALTER TABLE `mensajes` ADD CONSTRAINT `fk_026` FOREIGN KEY (`autor_usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `productos` ADD CONSTRAINT `fk_027` FOREIGN KEY (`categoria_id`) REFERENCES `categorias_producto` (`id`);
ALTER TABLE `productos` ADD CONSTRAINT `fk_028` FOREIGN KEY (`estacion_id`) REFERENCES `estaciones_preparacion` (`id`);
ALTER TABLE `variantes_producto` ADD CONSTRAINT `fk_029` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`);
ALTER TABLE `variantes_opciones` ADD CONSTRAINT `fk_030` FOREIGN KEY (`variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `variantes_opciones` ADD CONSTRAINT `fk_031` FOREIGN KEY (`opcion_id`) REFERENCES `opciones_producto` (`id`);
ALTER TABLE `grupos_opciones_producto` ADD CONSTRAINT `grupos_opciones_producto_variante_id_foreign` FOREIGN KEY (`variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `variantes_opciones` ADD CONSTRAINT `variantes_opciones_grupo_id_foreign` FOREIGN KEY (`grupo_id`) REFERENCES `grupos_opciones_producto` (`id`);
ALTER TABLE `precios_variante` ADD CONSTRAINT `fk_032` FOREIGN KEY (`variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `promociones_variantes` ADD CONSTRAINT `fk_033` FOREIGN KEY (`promocion_id`) REFERENCES `promociones` (`id`);
ALTER TABLE `promociones_variantes` ADD CONSTRAINT `fk_034` FOREIGN KEY (`variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `productos_alergenos` ADD CONSTRAINT `fk_035` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`);
ALTER TABLE `productos_alergenos` ADD CONSTRAINT `fk_036` FOREIGN KEY (`alergeno_id`) REFERENCES `alergenos` (`id`);
ALTER TABLE `componentes_combo` ADD CONSTRAINT `fk_037` FOREIGN KEY (`combo_variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `componentes_combo` ADD CONSTRAINT `fk_038` FOREIGN KEY (`componente_variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `disponibilidades_variante` ADD CONSTRAINT `fk_039` FOREIGN KEY (`variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `respuestas_frecuentes` ADD CONSTRAINT `fk_040` FOREIGN KEY (`actualizada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `reservas` ADD CONSTRAINT `fk_041` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `bloqueos_mesa` ADD CONSTRAINT `fk_042` FOREIGN KEY (`reserva_id`) REFERENCES `reservas` (`id`);
ALTER TABLE `bloqueos_mesa` ADD CONSTRAINT `fk_043` FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`);
ALTER TABLE `sesiones_consumo` ADD CONSTRAINT `fk_044` FOREIGN KEY (`reserva_id`) REFERENCES `reservas` (`id`);
ALTER TABLE `sesiones_consumo` ADD CONSTRAINT `fk_045` FOREIGN KEY (`abierta_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `ocupaciones_mesa` ADD CONSTRAINT `fk_046` FOREIGN KEY (`sesion_id`) REFERENCES `sesiones_consumo` (`id`);
ALTER TABLE `ocupaciones_mesa` ADD CONSTRAINT `fk_047` FOREIGN KEY (`mesa_id`) REFERENCES `mesas` (`id`);
ALTER TABLE `ocupaciones_mesa` ADD CONSTRAINT `fk_048` FOREIGN KEY (`validada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `participantes_sesion` ADD CONSTRAINT `fk_049` FOREIGN KEY (`sesion_id`) REFERENCES `sesiones_consumo` (`id`);
ALTER TABLE `participantes_sesion` ADD CONSTRAINT `fk_050` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `solicitudes_atencion` ADD CONSTRAINT `fk_051` FOREIGN KEY (`sesion_id`) REFERENCES `sesiones_consumo` (`id`);
ALTER TABLE `solicitudes_atencion` ADD CONSTRAINT `fk_052` FOREIGN KEY (`atendida_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `limpiezas_mesa` ADD CONSTRAINT `fk_053` FOREIGN KEY (`ocupacion_id`) REFERENCES `ocupaciones_mesa` (`id`);
ALTER TABLE `limpiezas_mesa` ADD CONSTRAINT `fk_054` FOREIGN KEY (`realizada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `cuentas` ADD CONSTRAINT `fk_055` FOREIGN KEY (`sesion_id`) REFERENCES `sesiones_consumo` (`id`);
ALTER TABLE `cuentas` ADD CONSTRAINT `fk_056` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `pedidos` ADD CONSTRAINT `fk_057` FOREIGN KEY (`cuenta_id`) REFERENCES `cuentas` (`id`);
ALTER TABLE `pedidos` ADD CONSTRAINT `fk_058` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`);
ALTER TABLE `pedidos` ADD CONSTRAINT `fk_059` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `pedidos` ADD CONSTRAINT `fk_060` FOREIGN KEY (`participante_id`) REFERENCES `participantes_sesion` (`id`);
ALTER TABLE `pedidos` ADD CONSTRAINT `pedidos_promocion_id_foreign` FOREIGN KEY (`promocion_id`) REFERENCES `promociones` (`id`);
ALTER TABLE `detalles_pedido` ADD CONSTRAINT `fk_061` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`);
ALTER TABLE `detalles_pedido` ADD CONSTRAINT `fk_062` FOREIGN KEY (`variante_id`) REFERENCES `variantes_producto` (`id`);
ALTER TABLE `opciones_detalle_pedido` ADD CONSTRAINT `fk_063` FOREIGN KEY (`detalle_id`) REFERENCES `detalles_pedido` (`id`);
ALTER TABLE `opciones_detalle_pedido` ADD CONSTRAINT `fk_064` FOREIGN KEY (`opcion_id`) REFERENCES `opciones_producto` (`id`);
ALTER TABLE `eventos_pedido` ADD CONSTRAINT `fk_065` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`);
ALTER TABLE `eventos_pedido` ADD CONSTRAINT `fk_066` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `preparaciones` ADD CONSTRAINT `fk_067` FOREIGN KEY (`detalle_id`) REFERENCES `detalles_pedido` (`id`);
ALTER TABLE `preparaciones` ADD CONSTRAINT `fk_068` FOREIGN KEY (`estacion_id`) REFERENCES `estaciones_preparacion` (`id`);
ALTER TABLE `eventos_preparacion` ADD CONSTRAINT `fk_069` FOREIGN KEY (`preparacion_id`) REFERENCES `preparaciones` (`id`);
ALTER TABLE `eventos_preparacion` ADD CONSTRAINT `fk_070` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_071` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_072` FOREIGN KEY (`zona_id`) REFERENCES `zonas_reparto` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_073` FOREIGN KEY (`direccion_cliente_id`) REFERENCES `direcciones_cliente` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_074` FOREIGN KEY (`repartidor_id`) REFERENCES `empleados` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_075` FOREIGN KEY (`empaquetado_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_076` FOREIGN KEY (`entrega_confirmada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `despachos` ADD CONSTRAINT `fk_077` FOREIGN KEY (`liquidado_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `incidencias_despacho` ADD CONSTRAINT `fk_078` FOREIGN KEY (`despacho_id`) REFERENCES `despachos` (`id`);
ALTER TABLE `incidencias_despacho` ADD CONSTRAINT `fk_079` FOREIGN KEY (`reportada_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `pagos` ADD CONSTRAINT `fk_080` FOREIGN KEY (`cuenta_id`) REFERENCES `cuentas` (`id`);
ALTER TABLE `pagos` ADD CONSTRAINT `fk_081` FOREIGN KEY (`reserva_id`) REFERENCES `reservas` (`id`);
ALTER TABLE `pagos` ADD CONSTRAINT `fk_082` FOREIGN KEY (`pedido_id`) REFERENCES `pedidos` (`id`);
ALTER TABLE `pagos` ADD CONSTRAINT `fk_083` FOREIGN KEY (`registrado_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `pagos` ADD CONSTRAINT `fk_084` FOREIGN KEY (`despacho_id`) REFERENCES `despachos` (`id`);
ALTER TABLE `pagos` ADD CONSTRAINT `fk_085` FOREIGN KEY (`recaudado_por`) REFERENCES `empleados` (`id`);
ALTER TABLE `intentos_pasarela` ADD CONSTRAINT `fk_086` FOREIGN KEY (`pago_id`) REFERENCES `pagos` (`id`);
ALTER TABLE `aplicaciones_anticipo` ADD CONSTRAINT `fk_087` FOREIGN KEY (`pago_id`) REFERENCES `pagos` (`id`);
ALTER TABLE `aplicaciones_anticipo` ADD CONSTRAINT `fk_088` FOREIGN KEY (`cuenta_id`) REFERENCES `cuentas` (`id`);
ALTER TABLE `aplicaciones_anticipo` ADD CONSTRAINT `fk_089` FOREIGN KEY (`revertido_por`) REFERENCES `usuarios` (`id`);
ALTER TABLE `reembolsos` ADD CONSTRAINT `fk_090` FOREIGN KEY (`pago_id`) REFERENCES `pagos` (`id`);
ALTER TABLE `conciliaciones` ADD CONSTRAINT `fk_091` FOREIGN KEY (`responsable_id`) REFERENCES `usuarios` (`id`);
ALTER TABLE `conciliacion_detalles` ADD CONSTRAINT `fk_092` FOREIGN KEY (`conciliacion_id`) REFERENCES `conciliaciones` (`id`);
ALTER TABLE `conciliacion_detalles` ADD CONSTRAINT `fk_093` FOREIGN KEY (`pago_id`) REFERENCES `pagos` (`id`);
ALTER TABLE `comprobantes` ADD CONSTRAINT `fk_094` FOREIGN KEY (`cuenta_id`) REFERENCES `cuentas` (`id`);
