<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin\AdminAccountController;
use App\Http\Controllers\Api\Admin\AdminAttributeController;
use App\Http\Controllers\Api\Admin\AdminCategoryController;
use App\Http\Controllers\Api\Admin\AdminChunkedUploadController;
use App\Http\Controllers\Api\Admin\AdminCustomerController;
use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\AdminHomepageImageController;
use App\Http\Controllers\Api\Admin\AdminHomepageVideoController;
use App\Http\Controllers\Api\Admin\AdminOrderController;
use App\Http\Controllers\Api\Admin\AdminPaymentController;
use App\Http\Controllers\Api\Admin\AdminProductController;
use App\Http\Controllers\Api\Admin\AdminShippingInfoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\CustomerOrderController;
use App\Http\Controllers\Api\HomepageImageController;
use App\Http\Controllers\Api\HomepageVideoController;
use App\Http\Controllers\Api\MediaStreamController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ShippingInfoController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth')->name('api.register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth')->name('api.login');
Route::get('/homepage-images', [HomepageImageController::class, 'index'])->name('api.homepage-images.index');
Route::get('/homepage-videos', [HomepageVideoController::class, 'index'])->name('api.homepage-videos.index');
Route::get('/media/videos/{filename}', [MediaStreamController::class, 'streamVideo'])->name('api.media.videos.stream');
Route::get('/categories', [CategoryController::class, 'index'])->name('api.categories.index');
Route::get('/products', [ProductController::class, 'index'])->name('api.products.index');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('api.products.show');
Route::get('/shipping-info', [ShippingInfoController::class, 'index'])->name('api.shipping-info.index');
Route::post('/webhooks/chapa', [WebhookController::class, 'handleChapa'])->name('api.webhooks.chapa');

// Protected routes (Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::get('/user', [AuthController::class, 'me'])->name('api.user');
    Route::put('/account/password', [AuthController::class, 'updatePassword'])->name('api.account.password');
    Route::get('/addresses', [AddressController::class, 'index'])->name('api.addresses.index');
    Route::post('/addresses', [AddressController::class, 'store'])->name('api.addresses.store');
    Route::put('/addresses/{id}', [AddressController::class, 'update'])->name('api.addresses.update');
    Route::patch('/addresses/{id}', [AddressController::class, 'update'])->name('api.addresses.patch');
    Route::delete('/addresses/{id}', [AddressController::class, 'destroy'])->name('api.addresses.destroy');
    Route::get('/user/addresses', [AddressController::class, 'index'])->name('api.user.addresses.index');
    Route::post('/user/addresses', [AddressController::class, 'store'])->name('api.user.addresses.store');
    Route::put('/user/addresses/{id}', [AddressController::class, 'update'])->name('api.user.addresses.update');
    Route::patch('/user/addresses/{id}', [AddressController::class, 'update'])->name('api.user.addresses.patch');
    Route::delete('/user/addresses/{id}', [AddressController::class, 'destroy'])->name('api.user.addresses.destroy');
    Route::get('/orders', [CustomerOrderController::class, 'index'])->name('api.orders.index');
    Route::get('/orders/{orderNumber}', [CustomerOrderController::class, 'show'])->name('api.orders.show');
    Route::post('/orders/{orderNumber}/pay', [CustomerOrderController::class, 'pay'])->name('api.orders.pay');
    Route::post('/orders/{orderNumber}/verify', [CustomerOrderController::class, 'verify'])->name('api.orders.verify');
    Route::post('/checkout', [CheckoutController::class, 'checkout'])->name('api.checkout');
    Route::post('/checkout/verify', [CheckoutController::class, 'verify'])->name('api.checkout.verify');

    // Admin routes
    Route::middleware([EnsureAdmin::class])->prefix('admin')->group(function () {
        // Attributes & Option Values
        Route::get('/attributes', [AdminAttributeController::class, 'index'])->name('api.admin.attributes.index');
        Route::post('/attributes', [AdminAttributeController::class, 'store'])->name('api.admin.attributes.store');
        Route::put('/attributes/{id}', [AdminAttributeController::class, 'update'])->name('api.admin.attributes.update');
        Route::delete('/attributes/{id}', [AdminAttributeController::class, 'destroy'])->name('api.admin.attributes.destroy');
        Route::post('/attributes/{id}/values', [AdminAttributeController::class, 'storeValue'])->name('api.admin.attributes.values.store');
        Route::put('/attributes/{id}/values/{valueId}', [AdminAttributeController::class, 'updateValue'])->name('api.admin.attributes.values.update');
        Route::delete('/attributes/{id}/values/{valueId}', [AdminAttributeController::class, 'destroyValue'])->name('api.admin.attributes.values.destroy');
        Route::get('/products', [AdminProductController::class, 'index'])->name('api.admin.products.index');
        Route::post('/products', [AdminProductController::class, 'store'])->name('api.admin.products.store');
        Route::get('/products/{id}', [AdminProductController::class, 'show'])->name('api.admin.products.show');
        Route::put('/products/{id}', [AdminProductController::class, 'update'])->name('api.admin.products.update');
        Route::patch('/products/{id}', [AdminProductController::class, 'update'])->name('api.admin.products.patch');
        Route::delete('/products/{id}', [AdminProductController::class, 'destroy'])->name('api.admin.products.destroy');
        Route::patch('/products/{id}/status', [AdminProductController::class, 'toggleStatus'])->name('api.admin.products.status');
        Route::patch('/products/{id}/featured', [AdminProductController::class, 'toggleFeatured'])->name('api.admin.products.featured');
        Route::patch('/products/{id}/stock', [AdminProductController::class, 'updateStock'])->name('api.admin.products.stock');
        Route::post('/products/{id}/images', [AdminProductController::class, 'uploadImages'])->name('api.admin.products.images.upload');
        Route::delete('/products/{id}/images/{imageId}', [AdminProductController::class, 'deleteImage'])->name('api.admin.products.images.destroy');
        Route::patch('/products/{id}/images/reorder', [AdminProductController::class, 'reorderImages'])->name('api.admin.products.images.reorder');

        // Dashboard metrics & runtime config
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('api.admin.dashboard');

        // Homepage Hero & Department Images
        Route::get('/homepage-images', [AdminHomepageImageController::class, 'index'])->name('api.admin.homepage-images.index');
        Route::post('/homepage-images/{key}', [AdminHomepageImageController::class, 'update'])->name('api.admin.homepage-images.update');
        Route::delete('/homepage-images/{key}', [AdminHomepageImageController::class, 'reset'])->name('api.admin.homepage-images.reset');

        // Homepage Lookbook Video
        Route::get('/homepage-videos', [AdminHomepageVideoController::class, 'index'])->name('api.admin.homepage-videos.index');
        Route::post('/homepage-videos/{key}', [AdminHomepageVideoController::class, 'update'])->name('api.admin.homepage-videos.update');
        Route::delete('/homepage-videos/{key}', [AdminHomepageVideoController::class, 'destroyVideo'])->name('api.admin.homepage-videos.destroy');

        // Chunked Large Media Uploads & ImageKit Optimization
        Route::post('/uploads/init', [AdminChunkedUploadController::class, 'init'])->name('api.admin.uploads.init');
        Route::post('/uploads/{uploadId}/chunk', [AdminChunkedUploadController::class, 'chunk'])->name('api.admin.uploads.chunk');
        Route::post('/uploads/{uploadId}/complete', [AdminChunkedUploadController::class, 'complete'])->name('api.admin.uploads.complete');

        // Admin Account Security
        Route::put('/account/password', [AdminAccountController::class, 'updatePassword'])->name('api.admin.account.password');

        // Admin Orders
        Route::get('/orders', [AdminOrderController::class, 'index'])->name('api.admin.orders.index');
        Route::get('/orders/{orderNumber}', [AdminOrderController::class, 'show'])->name('api.admin.orders.show');
        Route::patch('/orders/{id}/status', [AdminOrderController::class, 'updateStatus'])->name('api.admin.orders.status');

        // Admin Customers & Payments
        Route::get('/customers', [AdminCustomerController::class, 'index'])->name('api.admin.customers.index');
        Route::get('/payments', [AdminPaymentController::class, 'index'])->name('api.admin.payments.index');

        // Admin Categories
        Route::get('/categories', [AdminCategoryController::class, 'index'])->name('api.admin.categories.index');
        Route::post('/categories', [AdminCategoryController::class, 'store'])->name('api.admin.categories.store');
        Route::put('/categories/{id}', [AdminCategoryController::class, 'update'])->name('api.admin.categories.update');
        Route::patch('/categories/{id}', [AdminCategoryController::class, 'update'])->name('api.admin.categories.patch');
        Route::delete('/categories/{id}', [AdminCategoryController::class, 'destroy'])->name('api.admin.categories.destroy');

        // Admin Settings: Shipping Information
        Route::get('/shipping-info', [AdminShippingInfoController::class, 'index'])->name('api.admin.shipping-info.index');
        Route::post('/shipping-info', [AdminShippingInfoController::class, 'store'])->name('api.admin.shipping-info.store');
        Route::put('/shipping-info/{id}', [AdminShippingInfoController::class, 'update'])->name('api.admin.shipping-info.update');
        Route::delete('/shipping-info/{id}', [AdminShippingInfoController::class, 'destroy'])->name('api.admin.shipping-info.destroy');
    });
});
