<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AvailabilityExceptionController;
use App\Http\Controllers\BusinessHourController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientLedgerController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryMovementController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MercadoPagoController;
use App\Http\Controllers\MpTestCardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnlineOrderController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\PageManagementController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use App\Models\ServicePackage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

// PAGINAS PÚBLICAS ===============================================================================
// ================================================================================================

// Ruta Raíz: Muestra el estado de carga (animación)
Route::get('/', function () {
    return Inertia::render('Loading');
});

Route::get('/inicio', [LandingController::class, 'index'])->name('landing.index');

Route::get('/proceso', [LandingController::class, 'process'])->name('landing.process');
Route::get('/productos', [LandingController::class, 'products'])->name('landing.products');
Route::get('/servicios/{category?}', [LandingController::class, 'services'])->name('landing.services');
Route::get('/portafolio/{category?}', [LandingController::class, 'portfolio'])->name('landing.portfolio');
Route::get('/contacto', [LandingController::class, 'contact'])->name('landing.contact');

// Rutas de Citas (Públicas)
// 1. Guardar cita
Route::resource('appointments', AppointmentController::class)->only(['store']);
// 2. [MOVIDO AQUÍ] Consultar días deshabilitados (público para el calendario)
Route::get('/appointments/disabled-days', [AppointmentController::class, 'disabledDays'])->name('appointments.disabled-days');
// 3. [MOVIDO AQUÍ] Checar disponibilidad de horas (público para el calendario)
Route::get('/appointments/check-availability', [AppointmentController::class, 'checkAvailability'])->name('appointments.check');

// NUEVA RUTA: Guardar mensajes de contacto
Route::post('/contacto-mensaje', [ContactMessageController::class, 'store'])->name('contact.store');

// TIENDA EN LÍNEA (Carrito y Checkout) ===========================================================
Route::get('/carrito', fn () => Inertia::render('Cart/Index'))->name('cart.index');
Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::post('/checkout/coupons', [CheckoutController::class, 'validateCoupons'])
    ->middleware('throttle:20,1')
    ->name('checkout.coupons.validate');
Route::get('/checkout/resultado/{reference}', [CheckoutController::class, 'result'])->name('checkout.result');
Route::get('/comprobante/{reference}', [CheckoutController::class, 'receipt'])->name('checkout.receipt');
Route::post('/mercadopago/webhook', [MercadoPagoController::class, 'webhook'])->name('mercadopago.webhook');

// Endpoint ligero para obtener lista de servicios en el Modal de Citas
Route::get('/api/services-list', function () {
    return ServicePackage::where('is_active', true)
        ->orderBy('title', 'asc')
        ->pluck('title');
})->name('api.services.list');

// RASTREO PÚBLICO DE PEDIDOS
Route::get('/rastrear-pedido', [OrderTrackingController::class, 'index'])->name('tracking.index');

// INTRANET (PANEL ADMINISTRATIVO) ================================================================
// ================================================================================================
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {

    // 0. Dashboard Principal
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ---------------------------- CONFIGURACIÓN / ROLES ----------------------------
    Route::resource('roles', RoleController::class)->except(['show', 'create', 'edit']);

    Route::post('/permissions', [RoleController::class, 'storePermission'])->name('permissions.store');
    Route::put('/permissions/{permission}', [RoleController::class, 'updatePermission'])->name('permissions.update');
    Route::delete('/permissions/{permission}', [RoleController::class, 'destroyPermission'])->name('permissions.destroy');

    // 1. Reportes
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

    // 2. Punto de Venta (POS)
    // RUTAS DEL PUNTO DE VENTA (POS)
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::post('/store', [PosController::class, 'store'])->name('store');

        // Endpoints para funcionalidades AJAX/Inertia dentro del POS
        Route::get('/search-clients', [PosController::class, 'searchClients'])->name('search-clients');
        Route::post('/quick-client', [PosController::class, 'storeQuickClient'])->name('quick-client');
        Route::get('/check-stock/{product}', [PosController::class, 'checkStock'])->name('check-stock');

        // Control de Caja desde el POS
        Route::post('/open-register', [PosController::class, 'openRegister'])->name('open-register');
        Route::post('/close-register', [PosController::class, 'closeRegister'])->name('close-register');
    });

    // ---------------- [NUEVOS MÓDULOS DE GESTIÓN] ---------------- //

    // Clientes
    Route::resource('clients', ClientController::class);
    // Ruta específica para registrar pagos/abonos a un cliente
    Route::post('/clients/{client}/payment', [ClientLedgerController::class, 'storePayment'])->name('clients.payment.store');

    // Inventario (Productos)
    Route::put('products/{product}/toggle-status', [ProductController::class, 'toggleStatus'])->name('products.toggle-status');
    Route::delete('products/{product}/media/{media}', [ProductController::class, 'deleteMedia'])->name('products.media.destroy');
    Route::resource('products', ProductController::class);
    Route::post('/inventory-movements', [InventoryMovementController::class, 'store'])->name('inventory-movements.store');

    // Proveedores
    Route::resource('suppliers', SupplierController::class);

    // Cajas Registradoras
    Route::resource('cash-registers', CashRegisterController::class);
    // La ruta para cierre de caja (si no la tenías ya)
    Route::post('/pos/close-register', [PosController::class, 'closeRegister'])->name('pos.close-register');

    // Ruta personalizada para devolución antes del resource
    Route::put('/orders/{order}/shipping', [OrderController::class, 'updateShippingStatus'])->name('orders.update-shipping');
    Route::put('/orders/{order}/return', [OrderController::class, 'returnOrder'])->name('orders.return');
    Route::resource('orders', OrderController::class);
    // ------------------------------------------------------------- //

    // 3. Gestión de Página (CMS)
    Route::prefix('cms')->name('cms.')->group(function () {
        // Vista principal
        Route::get('/', [PageManagementController::class, 'index'])->name('index');

        // Rutas para Paquetes
        Route::post('/packages', [PageManagementController::class, 'storePackage'])->name('packages.store');
        Route::put('/packages/{package}', [PageManagementController::class, 'updatePackage'])->name('packages.update');
        Route::delete('/packages/{package}', [PageManagementController::class, 'destroyPackage'])->name('packages.destroy');

        // Rutas para Portafolio
        Route::post('/portfolio', [PageManagementController::class, 'storePortfolioItem'])->name('portfolio.store');
        Route::post('/portfolio/{item}', [PageManagementController::class, 'updatePortfolioItem'])->name('portfolio.update');
        Route::delete('/portfolio/{item}', [PageManagementController::class, 'destroyPortfolioItem'])->name('portfolio.destroy');
    });

    // 4. Usuarios (Gestión de usuarios del sistema)
    Route::resource('users', UserController::class);
    Route::put('/users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');

    // 5. Citas (Gestión Administrativa)
    Route::resource('appointments-admin', AppointmentController::class)
        ->parameters(['appointments-admin' => 'appointment'])
        ->except(['store'])
        ->names('appointments');

    Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
    Route::delete('/appointments/{appointment}', [AppointmentController::class, 'destroy'])->name('appointments.destroy');

    // Ruta específica para cambio de estatus rápido
    Route::put('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])->name('appointments.update-status');

    // NOTA: Se movió 'check-availability' arriba para que sea pública
    // NOTA: Se movió 'disabled-days' arriba para que sea pública

    // 6. Mensajes de Contacto (Buzón de entrada)
    Route::resource('contact-messages', ContactMessageController::class)->only(['index', 'show', 'destroy'])->names('contact-messages');
    Route::put('/contact-messages/{contact_message}/mark-as-read', [ContactMessageController::class, 'markAsRead'])->name('contact-messages.mark-as-read');

    // Rutas de notificaciones
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::put('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
        Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('destroy');
        Route::post('/bulk-action', [NotificationController::class, 'bulkAction'])->name('bulk');
    });

    // ---------------------------- CONFIGURACIÓN GENERAL ----------------------------
    Route::get('/settings/general', [SettingController::class, 'index'])->name('settings.general.index');
    Route::put('/settings/general', [SettingController::class, 'update'])->name('settings.general.update');

    // Pasarela de pago (sección de desarrollador)
    Route::put('/settings/gateway', [SettingController::class, 'updateGateway'])->name('settings.gateway.update');
    Route::post('/settings/gateway/reveal', [SettingController::class, 'revealGateway'])
        ->middleware('throttle:6,1')
        ->name('settings.gateway.reveal');
    Route::post('/settings/gateway/check', [SettingController::class, 'checkGateway'])
        ->middleware('throttle:12,1')
        ->name('settings.gateway.check');

    // Tarjetas de prueba de Mercado Pago
    Route::post('/settings/test-cards', [MpTestCardController::class, 'store'])->name('settings.test-cards.store');
    Route::put('/settings/test-cards/{testCard}', [MpTestCardController::class, 'update'])->name('settings.test-cards.update');
    Route::delete('/settings/test-cards/{testCard}', [MpTestCardController::class, 'destroy'])->name('settings.test-cards.destroy');

    // Pedidos realizados desde la tienda en línea
    Route::get('/online-orders', [OnlineOrderController::class, 'index'])->name('online-orders.index');

    // Cupones de descuento (compras en línea)
    Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
    Route::post('/coupons', [CouponController::class, 'store'])->name('coupons.store');
    Route::put('/coupons/settings', [CouponController::class, 'updateSettings'])->name('coupons.settings.update');
    Route::patch('/coupons/{coupon}/toggle', [CouponController::class, 'toggle'])->name('coupons.toggle');
    Route::put('/coupons/{coupon}', [CouponController::class, 'update'])->name('coupons.update');
    Route::delete('/coupons/{coupon}', [CouponController::class, 'destroy'])->name('coupons.destroy');

    Route::put('/online-orders/{order}/status', [OnlineOrderController::class, 'updateStatus'])->name('online-orders.update-status');

    // ---------------------------- CONFIGURACIÓN DE AGENDA ----------------------------
    Route::get('/settings/calendar', [BusinessHourController::class, 'index'])->name('settings.calendar.index');
    Route::put('/settings/business-hours', [BusinessHourController::class, 'update'])->name('business-hours.update');

    Route::post('/settings/availability-exceptions', [AvailabilityExceptionController::class, 'store'])->name('availability-exceptions.store');
    Route::delete('/settings/availability-exceptions/{exception}', [AvailabilityExceptionController::class, 'destroy'])->name('availability-exceptions.destroy');

});

// eliminacion de archivo, imagen o video global
Route::delete('/media/{media}', function (Media $media) {
    try {
        $media->delete();
        // return response()->json(['message' => 'Archivo eliminado correctamente.'], 200);
    } catch (\Exception $e) {
        return response()->json(['error' => 'Error al eliminar el archivo.'], 500);
    }
})->name('media.delete-file');

// ============== COMANDOS ARTISAN ==============
Route::get('/clear-cache', function () {
    Artisan::call('cache:clear');
    Artisan::call('route:clear');
    Artisan::call('config:clear');
    Artisan::call('view:clear');

    return 'Cache, config, route y view limpiados correctamente ✔️';
});

Route::get('/storage-link', function () {
    Artisan::call('storage:link');

    return 'The storage link has been created.';
});
