# API Mesas / Comandas

Contrato consumido por el frontend. Laravel responde siempre en `snake_case`.

Base: `/api`  
Auth: `Authorization: Bearer <token>` + `CheckTokenVersion`

Formato de éxito:

```json
{ "success": true, "message": "...", "data": {} }
```

Errores: `422` validación (`errors`), `409` negocio, `404` no encontrado, `403` sin permiso, `401` no autenticado.

## Endpoints

| Método | URL | Permiso | Request | Response | Validaciones / errores | Reglas |
|--------|-----|---------|---------|----------|------------------------|--------|
| GET | `/api/tables` | `mesas.ver` | — | Lista de `table` | 403 | Estado operativo, sin zonas |
| GET | `/api/tables/waiters` | `mesas.ver` | — | `{id,name}` usuarios rol `mesero` | 403 | Se reutilizan usuarios, no hay maestro paralelo |
| GET | `/api/tables/{id}` | `mesas.ver` | — | `table` | 404 mesa | — |
| GET | `/api/tables/{id}/service` | `mesas.ver` | — | Snapshot `service` | 404 | Mesa libre: `session=null` y arrays vacíos |
| POST | `/api/tables/{id}/open` | `mesas.sesion` | `diner_count`, `waiter_id`, `notes?` | Snapshot | 422 comensales/mesero, 409 ocupada/fuera de servicio | Transacción + lock. Crea sesión OPEN y Cuenta General |
| POST | `/api/tables/{id}/close` | `mesas.sesion` | — | `{session, table}` | 409 saldo o draft con items | No borra historial. Mesa `AVAILABLE` |
| GET | `/api/catalog/products` | `comandas.crear` | — | products, categories, modifier_groups, allergens, kitchen_areas | — | Maestros reales, no hardcode |
| POST | `/api/accounts` | `cuentas.gestionar` | `session_id`, `name`, `diner_count`, `assigned_diner_ids?` | `account` 201 | 404 sesión | Totales calculados en backend |
| POST | `/api/accounts/{id}/split` | `cuentas.gestionar` | `BY_PRODUCTS` / `BY_AMOUNT` / `EQUAL_PARTS` | Cuentas de la sesión | 409 PAID/CANCELLED | No duplica `order_items`. Solo allocations + lock |
| POST | `/api/accounts/{id}/items` | `cuentas.gestionar` | `order_item_id` | `data: null` | 409 destino pagada / item cancelado | Solo mueve cobro |
| POST | `/api/accounts/{id}/pre-bill` | `cuentas.gestionar` | — | Pre-cuenta | — | No cierra la cuenta. Puede pasar mesa a `PAYMENT_PENDING` |
| POST | `/api/accounts/{id}/payments` | `ventas.cobrar` | `lines[]` | Lista de `payment` | 409 sobrepago / método inválido | Mixto. `requires_reference` / `allows_change`. lock cuenta |
| POST | `/api/orders/drafts` | `comandas.crear` | `session_id` | `order` DRAFT | 404 sesión | Máximo un DRAFT por sesión |
| POST | `/api/orders/{id}/items` | `comandas.crear` | producto, mods, alergias | `order_item` 201 | 409 no DRAFT / cuenta pagada | Precio y kitchen_area desde BD |
| PATCH | `/api/order-items/{id}` | `comandas.modificar` | campos opcionales | `order_item` | 409 no DRAFT | Recalcula line_total y allocations |
| DELETE | `/api/order-items/{id}` | `comandas.modificar` | — | `data: null` | 409 no DRAFT | Borra allocations |
| POST | `/api/orders/{id}/send` | `comandas.crear` | — | `order` SENT | 409 vacía o ya enviada | Items PENDING. Kitchen tickets por área |
| POST | `/api/order-items/{id}/cancel` | `comandas.cancelar` | `reason_id`, `note?` | item CANCELLED | 409 DRAFT/SERVED/CANCELLED | Motivos de `cancellation_reasons` |
| POST | `/api/order-items/{id}/serve` | `comandas.modificar` | — | item SERVED | 409 si no está listo | Solo READY / READY_TO_SERVE / WAITING_COORDINATION |
| GET | `/api/settings/payment-methods` | `ventas.cobrar` o `configuracion.administrar` | — | todos los métodos (`is_active` incluido) | — | Tabla `payment_methods`. Mesas filtra activos |
| GET | `/api/settings/reasons?kind=cancellation` | `comandas.cancelar` o `configuracion.administrar` | — | motivos | — | Sin `kind` devuelve cancelación + merma |
| GET | `/api/settings/taxes` | `mesas.ver` o `configuracion.administrar` | — | `{igv_percent, include_tax_in_prices, invoice_prefix}` | — | IGV en `taxes` + prefijo en `settings` |
| GET | `/api/settings/kitchen-areas` | `mesas.ver` o `configuracion.administrar` | — | áreas con `warning_percent` / `delay_percent` | — | `preparation_areas` |
| GET | `/api/settings/dishes` | `comandas.crear` o `configuracion.administrar` | paginación | `{items,total,page,page_size,total_pages}` | — | `products` |

## IDs

El esquema actual usa `bigint`. La API los serializa como **string** (`"1"`), compatible con el contrato (`id: string`). No se migró a UUID para no romper FKs existentes.

## Eventos (extensión inventario)

- `OrderSent`
- `OrderItemCancelled`
- `OrderItemServed`
- `AccountPaid`
