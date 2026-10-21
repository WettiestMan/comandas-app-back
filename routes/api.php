<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Settings\BranchController;
use App\Http\Controllers\Settings\DishController;
use App\Http\Controllers\Settings\GeneralController;
use App\Http\Controllers\Settings\KitchenAreaController;
use App\Http\Controllers\Settings\OrderStatusController;
use App\Http\Controllers\Settings\PaymentMethodController;
use App\Http\Controllers\Settings\PermissionController;
use App\Http\Controllers\Settings\ReasonController;
use App\Http\Controllers\Settings\RestaurantController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\SupplyController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\WarehouseController;
use App\Http\Controllers\TableController;
use App\Http\Middleware\CheckTokenVersion;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);

Route::post('/auth/refresh', [AuthController::class, 'refresh'])->name('auth.refresh');

Route::post('/auth/forgot-password', [AuthController::class, 'forgot']);
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);

Route::middleware(['auth:api', CheckTokenVersion::class])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    Route::get('/tables', [TableController::class, 'index'])->middleware('permission:mesas.ver');
    Route::get('/tables/waiters', [TableController::class, 'waiters'])->middleware('permission:mesas.ver');
    Route::get('/tables/{table}', [TableController::class, 'show'])->middleware('permission:mesas.ver');
    Route::get('/tables/{table}/service', [TableController::class, 'service'])->middleware('permission:mesas.ver');
    Route::post('/tables/{table}/open', [TableController::class, 'open'])->middleware('permission:mesas.sesion');
    Route::post('/tables/{table}/close', [TableController::class, 'close'])->middleware('permission:mesas.sesion');
    Route::patch('/tables/{table}/service-mode', [TableController::class, 'updateServiceMode'])->middleware('permission:mesas.sesion');
    Route::patch('/table-sessions/{tableSession}/service-mode', [TableController::class, 'updateSessionServiceMode'])->middleware('permission:mesas.sesion');

    Route::get('/catalog/products', [CatalogController::class, 'products'])->middleware('permission:comandas.crear');

    Route::get('/settings/payment-methods', [PaymentMethodController::class, 'index'])->middleware('permission:configuracion.administrar,ventas.cobrar');
    Route::get('/settings/reasons', [ReasonController::class, 'index'])->middleware('permission:configuracion.administrar,comandas.cancelar');
    Route::get('/settings/taxes', [PaymentMethodController::class, 'taxes'])->middleware('permission:configuracion.administrar,mesas.ver');
    Route::get('/settings/kitchen-areas', [KitchenAreaController::class, 'index'])->middleware('permission:configuracion.administrar,mesas.ver');
    Route::get('/settings/dishes', [DishController::class, 'index'])->middleware('permission:configuracion.administrar,comandas.crear');

    Route::middleware('permission:configuracion.administrar')->group(function () {
        Route::get('/settings/restaurant', [RestaurantController::class, 'show']);
        Route::put('/settings/restaurant', [RestaurantController::class, 'update']);

        Route::get('/settings/branches', [BranchController::class, 'index']);
        Route::post('/settings/branches', [BranchController::class, 'store']);
        Route::put('/settings/branches/{branch}', [BranchController::class, 'update']);
        Route::delete('/settings/branches/{branch}', [BranchController::class, 'destroy']);

        Route::post('/settings/kitchen-areas', [KitchenAreaController::class, 'store']);
        Route::put('/settings/kitchen-areas/{kitchenArea}', [KitchenAreaController::class, 'update']);
        Route::delete('/settings/kitchen-areas/{kitchenArea}', [KitchenAreaController::class, 'destroy']);

        Route::post('/settings/dishes', [DishController::class, 'store']);
        Route::post('/settings/dishes/{dish}/duplicate', [DishController::class, 'duplicate']);
        Route::put('/settings/dishes/{dish}', [DishController::class, 'update']);
        Route::delete('/settings/dishes/{dish}', [DishController::class, 'destroy']);

        Route::get('/settings/warehouses', [WarehouseController::class, 'index']);
        Route::post('/settings/warehouses', [WarehouseController::class, 'store']);
        Route::put('/settings/warehouses/{warehouse}', [WarehouseController::class, 'update']);
        Route::delete('/settings/warehouses/{warehouse}', [WarehouseController::class, 'destroy']);

        Route::get('/settings/supplies', [SupplyController::class, 'index']);
        Route::post('/settings/supplies', [SupplyController::class, 'store']);
        Route::put('/settings/supplies/{supply}', [SupplyController::class, 'update']);
        Route::delete('/settings/supplies/{supply}', [SupplyController::class, 'destroy']);

        Route::post('/settings/payment-methods', [PaymentMethodController::class, 'store']);
        Route::put('/settings/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update']);
        Route::delete('/settings/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy']);

        Route::put('/settings/taxes', [PaymentMethodController::class, 'updateTaxes']);

        Route::post('/settings/reasons', [ReasonController::class, 'store']);
        Route::put('/settings/reasons/{reason}', [ReasonController::class, 'update']);
        Route::delete('/settings/reasons/{reason}', [ReasonController::class, 'destroy']);

        Route::get('/settings/order-statuses', [OrderStatusController::class, 'index']);
        Route::post('/settings/order-statuses', [OrderStatusController::class, 'store']);
        Route::patch('/settings/order-statuses/reorder', [OrderStatusController::class, 'reorder']);
        Route::put('/settings/order-statuses/{orderStatus}', [OrderStatusController::class, 'update']);
        Route::delete('/settings/order-statuses/{orderStatus}', [OrderStatusController::class, 'destroy']);

        Route::get('/settings/checklist', [GeneralController::class, 'checklist']);
        Route::get('/settings/general', [GeneralController::class, 'show']);
        Route::put('/settings/general', [GeneralController::class, 'update']);

        Route::get('/settings/zones', [GeneralController::class, 'zones']);
        Route::post('/settings/zones', [GeneralController::class, 'storeZone']);
        Route::put('/settings/zones/{zone}', [GeneralController::class, 'updateZone']);
        Route::delete('/settings/zones/{zone}', [GeneralController::class, 'destroyZone']);

        Route::get('/settings/tables', [GeneralController::class, 'tables']);
        Route::post('/settings/tables', [GeneralController::class, 'storeTable']);
        Route::put('/settings/tables/{floorTable}', [GeneralController::class, 'updateTable']);
        Route::delete('/settings/tables/{floorTable}', [GeneralController::class, 'destroyTable']);

        Route::get('/settings/schedule', [GeneralController::class, 'schedule']);
        Route::put('/settings/schedule', [GeneralController::class, 'updateSchedule']);
    });

    Route::middleware('permission:usuarios.administrar')->group(function () {
        Route::get('/settings/users', [UserController::class, 'index']);
        Route::post('/settings/users', [UserController::class, 'store']);
        Route::put('/settings/users/{accessUser}', [UserController::class, 'update']);
        Route::delete('/settings/users/{accessUser}', [UserController::class, 'destroy']);

        Route::get('/settings/roles', [RoleController::class, 'index']);
        Route::post('/settings/roles', [RoleController::class, 'store']);
        Route::put('/settings/roles/{accessRole}', [RoleController::class, 'update']);
        Route::delete('/settings/roles/{accessRole}', [RoleController::class, 'destroy']);

        Route::get('/settings/permissions', [PermissionController::class, 'index']);
    });

    Route::post('/accounts', [AccountController::class, 'store'])->middleware('permission:cuentas.gestionar');
    Route::post('/accounts/{account}/split', [AccountController::class, 'split'])->middleware('permission:cuentas.gestionar');
    Route::delete('/accounts/{account}', [AccountController::class, 'discard'])->middleware('permission:cuentas.gestionar');
    Route::post('/accounts/{account}/items', [AccountController::class, 'moveItem'])->middleware('permission:cuentas.gestionar');
    Route::post('/accounts/{account}/pre-bill', [AccountController::class, 'preBill'])->middleware('permission:cuentas.gestionar');
    Route::post('/accounts/{account}/payments', [AccountController::class, 'payments'])->middleware('permission:ventas.cobrar');
    Route::get('/accounts/{account}/receipt', [AccountController::class, 'receipt'])->middleware('permission:ventas.cobrar');

    Route::middleware('admin-access')->prefix('cash-register')->group(function () {
        Route::get('/sessions', [CashRegisterController::class, 'index']);
        Route::get('/sessions/{sessionId}', [CashRegisterController::class, 'show']);
    });

    Route::middleware('permission:ventas.cobrar')->prefix('cash-register')->group(function () {
        Route::get('/current', [CashRegisterController::class, 'current']);
        Route::post('/open', [CashRegisterController::class, 'open']);
        Route::get('/closing-summary', [CashRegisterController::class, 'closingSummary']);
        Route::post('/close', [CashRegisterController::class, 'close']);
    });

    Route::post('/orders/drafts', [OrderController::class, 'draft'])->middleware('permission:comandas.crear');
    Route::patch('/orders/{order}', [OrderController::class, 'updateDraft'])->middleware('permission:comandas.modificar');
    Route::post('/orders/{order}/items', [OrderController::class, 'addItem'])->middleware('permission:comandas.crear');
    Route::post('/orders/{order}/send', [OrderController::class, 'send'])->middleware('permission:comandas.crear');
    Route::patch('/order-items/{orderItem}', [OrderController::class, 'updateItem'])->middleware('permission:comandas.modificar');
    Route::delete('/order-items/{orderItem}', [OrderController::class, 'destroyItem'])->middleware('permission:comandas.modificar');
    Route::post('/order-items/{orderItem}/cancel', [OrderController::class, 'cancelItem'])->middleware('permission:comandas.cancelar');
    Route::post('/order-items/{orderItem}/serve', [OrderController::class, 'serveItem'])->middleware('permission:comandas.modificar');

    Route::get('/kitchen/board', [KitchenController::class, 'board'])->middleware('permission:kds.ver');
    Route::get('/kitchen/pass', [KitchenController::class, 'pass'])->middleware('permission:kds.ver');
    Route::get('/kitchen/events', [KitchenController::class, 'events'])->middleware('permission:kds.ver,mesas.ver');
    Route::get('/kitchen/coordination', [KitchenController::class, 'coordination'])->middleware('permission:kds.ver');
    Route::get('/kitchen/dispatch', [KitchenController::class, 'dispatch'])->middleware('permission:kds.ver');
    Route::get('/kitchen/items/{orderItem}/history', [KitchenController::class, 'history'])->middleware('permission:kds.ver');
    Route::post('/kitchen/items/{orderItem}/start', [KitchenController::class, 'start'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/items/{orderItem}/ready', [KitchenController::class, 'ready'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/items/{orderItem}/release', [KitchenController::class, 'release'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/groups/release', [KitchenController::class, 'releaseGroup'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/items/{orderItem}/serve', [KitchenController::class, 'serve'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/dispatch/serve', [KitchenController::class, 'serveGroup'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/orders/{order}/serve', [KitchenController::class, 'serveOrder'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/items/{orderItem}/cancel', [KitchenController::class, 'cancel'])->middleware('permission:kds.gestionar');
    Route::post('/kitchen/items/{orderItem}/reject', [KitchenController::class, 'reject'])->middleware('permission:kds.gestionar');

    Route::middleware('permission:inventario.ver')->group(function () {
        Route::get('/inventory/stock', [InventoryController::class, 'stock']);
        Route::get('/inventory/kardex', [InventoryController::class, 'kardex']);
        Route::get('/inventory/wastes', [InventoryController::class, 'wastes']);
        Route::get('/inventory/meta', [InventoryController::class, 'meta']);
    });
    Route::post('/inventory/wastes', [InventoryController::class, 'storeWaste'])->middleware('permission:inventario.mermas');
    Route::post('/inventory/receipts', [InventoryController::class, 'storeReceipt'])->middleware('permission:inventario.compras');
    Route::post('/inventory/adjustments', [InventoryController::class, 'storeAdjustment'])->middleware('permission:inventario.ajustar');
    Route::post('/inventory/movements/{movement}/reverse', [InventoryController::class, 'reverse'])->middleware('permission:inventario.ajustar');

    Route::middleware('permission:reportes.ver')->group(function () {
        Route::get('/reports/overview', [ReportController::class, 'overview']);
        Route::get('/reports/sales', [ReportController::class, 'sales']);
        Route::get('/reports/payments', [ReportController::class, 'payments']);
        Route::get('/reports/products', [ReportController::class, 'products']);
        Route::get('/reports/kitchen', [ReportController::class, 'kitchen']);
        Route::get('/reports/wastes', [ReportController::class, 'wastes']);
        Route::get('/reports/export/{section}', [ReportController::class, 'export']);
    });
});
