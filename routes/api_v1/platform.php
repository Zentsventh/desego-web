<?php

use App\Http\Controllers\Api\V1\CatalogoPedidosApiController;
use App\Http\Controllers\Api\V1\IdentidadApiController;
use App\Http\Controllers\Api\V1\PagosAtencionApiController;
use App\Http\Controllers\Api\V1\ReservasSalonApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Contrato Oficial REST /api/v1 — 33 Operaciones Línea Base (§19, §53, §56.3)
|--------------------------------------------------------------------------
*/

// 1–5. Identidad y perfil (5 operaciones + alias /auth/yo)
Route::post('/auth/login', [IdentidadApiController::class, 'login'])->middleware('throttle:restaurant-auth')->name('api.v1.auth.login');
Route::post('/auth/registro', [IdentidadApiController::class, 'registro'])->middleware('throttle:restaurant-auth')->name('api.v1.auth.register');
Route::get('/me', [IdentidadApiController::class, 'yo'])->middleware('throttle:60,1')->name('api.v1.me');
Route::get('/auth/yo', [IdentidadApiController::class, 'yo'])->middleware('throttle:60,1')->name('api.v1.auth.me');
Route::post('/auth/logout', [IdentidadApiController::class, 'logout'])->middleware('throttle:30,1')->name('api.v1.auth.logout');
Route::patch('/perfil', [IdentidadApiController::class, 'actualizarPerfil'])->middleware('throttle:30,1')->name('api.v1.perfil.update');

// 6–7. Catálogo gastronómico (2 operaciones)
Route::get('/catalogo/productos', [CatalogoPedidosApiController::class, 'productos'])->middleware('throttle:120,1')->name('api.v1.catalogo.productos');
Route::get('/catalogo/productos/{id}', [CatalogoPedidosApiController::class, 'detalleProducto'])->middleware('throttle:120,1')->name('api.v1.catalogo.detalle');

// 8–13. Pedidos y preparación KDS (6 operaciones)
Route::post('/pedidos/cotizacion', [CatalogoPedidosApiController::class, 'cotizar'])->middleware('throttle:60,1')->name('api.v1.pedidos.cotizacion');
Route::post('/pedidos', [CatalogoPedidosApiController::class, 'crearPedido'])->middleware('throttle:15,1')->name('api.v1.pedidos.store');
Route::get('/pedidos', [CatalogoPedidosApiController::class, 'listarPedidos'])->middleware('throttle:60,1')->name('api.v1.pedidos.index');
Route::get('/pedidos/{id}', [CatalogoPedidosApiController::class, 'detallePedido'])->middleware('throttle:60,1')->name('api.v1.pedidos.show');
Route::post('/pedidos/{id}/cancelar', [CatalogoPedidosApiController::class, 'cancelarPedido'])->middleware('throttle:15,1')->name('api.v1.pedidos.cancel');
Route::get('/pedidos/{id}/preparaciones', [CatalogoPedidosApiController::class, 'preparacionesPedido'])->middleware('throttle:60,1')->name('api.v1.pedidos.preparaciones');

// 14–20. Reservas y disponibilidad (7 operaciones)
Route::get('/reservas/disponibilidad', [ReservasSalonApiController::class, 'disponibilidad'])->middleware('throttle:120,1')->name('api.v1.reservas.disponibilidad');
Route::post('/reservas', [ReservasSalonApiController::class, 'crearReserva'])->middleware('throttle:10,1')->name('api.v1.reservas.store');
Route::get('/reservas', [ReservasSalonApiController::class, 'listarReservas'])->middleware('throttle:60,1')->name('api.v1.reservas.index');
Route::get('/reservas/{id}', [ReservasSalonApiController::class, 'detalleReserva'])->middleware('throttle:60,1')->name('api.v1.reservas.show');
Route::post('/reservas/{id}/confirmacion', [ReservasSalonApiController::class, 'confirmarReserva'])->middleware('throttle:15,1')->name('api.v1.reservas.confirm');
Route::post('/reservas/{id}/pagos', [ReservasSalonApiController::class, 'iniciarPagoReserva'])->middleware('throttle:10,1')->name('api.v1.reservas.pay');
Route::post('/reservas/{id}/cancelar', [ReservasSalonApiController::class, 'cancelarReserva'])->middleware('throttle:10,1')->name('api.v1.reservas.cancel');

// 21–25. Salón, mesas y sesiones QR (5 operaciones)
Route::get('/mesas', [ReservasSalonApiController::class, 'listarMesas'])->middleware('throttle:60,1')->name('api.v1.mesas.index');
Route::post('/mesas/{id}/sesiones', [ReservasSalonApiController::class, 'abrirSesionMesa'])->middleware('throttle:20,1')->name('api.v1.mesas.sesiones.store');
Route::post('/sesiones/{id}/participantes', [ReservasSalonApiController::class, 'unirParticipante'])->middleware('throttle:20,1')->name('api.v1.sesiones.participantes.store');
Route::get('/sesiones/{id}', [ReservasSalonApiController::class, 'detalleSesion'])->middleware('throttle:60,1')->name('api.v1.sesiones.show');
Route::post('/sesiones/{id}/solicitudes', [ReservasSalonApiController::class, 'solicitarAtencion'])->middleware('throttle:30,1')->name('api.v1.sesiones.solicitudes.store');

// 26–29. Caja y pagos electrónicos (4 operaciones)
Route::post('/pedidos/{id}/pagos', [PagosAtencionApiController::class, 'iniciarPagoPedido'])->middleware('throttle:10,1')->name('api.v1.pedidos.pay');
Route::post('/cuentas/{id}/pagos', [PagosAtencionApiController::class, 'iniciarPagoCuenta'])->middleware('throttle:10,1')->name('api.v1.cuentas.pay');
Route::get('/pagos/{id}', [PagosAtencionApiController::class, 'consultarPago'])->middleware('throttle:60,1')->name('api.v1.pagos.show');
Route::post('/webhooks/niubiz', [PagosAtencionApiController::class, 'webhookNiubiz'])->middleware('throttle:120,1')->name('api.v1.webhooks.niubiz');

// 30–32. Atención omnicanal e IA (3 operaciones)
Route::post('/atencion/consultas', [PagosAtencionApiController::class, 'consultarAsistente'])->middleware('throttle:20,1')->name('api.v1.atencion.consultas');
Route::get('/atencion/conversaciones/{id}', [PagosAtencionApiController::class, 'detalleConversacion'])->middleware('throttle:60,1')->name('api.v1.atencion.conversaciones.show');
Route::post('/atencion/conversaciones/{id}/derivar', [PagosAtencionApiController::class, 'derivarConversacion'])->middleware('throttle:15,1')->name('api.v1.atencion.conversaciones.handoff');

// 33. Integraciones externas — Webhook oficial WhatsApp Business (1 recurso webhook)
Route::get('/webhooks/whatsapp', [PagosAtencionApiController::class, 'verificarWhatsapp'])->middleware('throttle:60,1')->name('api.v1.webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [PagosAtencionApiController::class, 'webhookWhatsapp'])->middleware('throttle:120,1')->name('api.v1.webhooks.whatsapp.receive');
