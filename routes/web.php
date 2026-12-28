<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminOrderApproveController;
use App\Http\Controllers\Admin\AdminOrderFulfillmentController;
use App\Http\Controllers\Admin\AdminOrderIndexController;
use App\Http\Controllers\Admin\AdminOrderRefundController;
use App\Http\Controllers\Admin\AdminOrderRejectController;
use App\Http\Controllers\Admin\AdminOrderShowController;
use App\Http\Controllers\Admin\AdminReturnReviewController;
use App\Http\Controllers\Admin\CategoryDestroyController;
use App\Http\Controllers\Admin\CategoryIndexController;
use App\Http\Controllers\Admin\CategoryStoreController;
use App\Http\Controllers\Admin\CategoryUpdateController;
use App\Http\Controllers\Admin\ProductDestroyController;
use App\Http\Controllers\Admin\ProductIndexController;
use App\Http\Controllers\Admin\ProductStoreController;
use App\Http\Controllers\Admin\ProductUpdateController;
use App\Http\Controllers\Admin\StockAdjustmentController;
use App\Http\Controllers\Admin\StoreSettingsUpdateController;
use App\Http\Controllers\Admin\VariantStoreController;
use App\Http\Controllers\Auth\AuthLoginController;
use App\Http\Controllers\Auth\AuthLogoutController;
use App\Http\Controllers\Auth\AuthRegisterController;
use App\Http\Controllers\Auth\AuthShowLoginController;
use App\Http\Controllers\Auth\AuthShowRegisterController;
use App\Http\Controllers\Auth\RequestMagicLinkController;
use App\Http\Controllers\Auth\VerifyMagicLinkController;
use App\Http\Controllers\Cart\CartAddController;
use App\Http\Controllers\Cart\CartClearController;
use App\Http\Controllers\Cart\CartRemoveController;
use App\Http\Controllers\Cart\CartSyncController;
use App\Http\Controllers\Cart\CartUpdateController;
use App\Http\Controllers\Checkout\ApplyDiscountController;
use App\Http\Controllers\Checkout\CheckoutIndexController;
use App\Http\Controllers\Checkout\CheckoutProcessController;
use App\Http\Controllers\Customer\AddressDestroyController;
use App\Http\Controllers\Customer\AddressStoreController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Home\GiftBoxStoreController;
use App\Http\Controllers\Home\HomeController;
use App\Http\Controllers\MidtransController;
use App\Http\Controllers\Orders\DownloadController;
use App\Http\Controllers\Orders\OrderHistoryIndexController;
use App\Http\Controllers\Orders\OrderHistoryShowController;
use App\Http\Controllers\Orders\OrderHistoryUploadProofController;
use App\Http\Controllers\Orders\OrderReturnStoreController;
use App\Http\Controllers\Orders\ViewCheckoutOrderController;
use App\Http\Controllers\Reviews\StoreReviewController;
use App\Http\Controllers\Storefront\CatalogIndexController;
use App\Http\Controllers\Teams\TeamInvitationAcceptController;
use App\Http\Controllers\Teams\TeamInvitationDeclineController;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', HomeController::class)->name('home');
Route::get('/catalog', CatalogIndexController::class)->name('catalog.index');
Route::post('/gift-box', GiftBoxStoreController::class)->name('gift-box.store');
Route::post('/cart/add', CartAddController::class)->name('cart.add');
Route::patch('/cart/update', CartUpdateController::class)->name('cart.update');
Route::delete('/cart/remove/{product_id}', CartRemoveController::class)->name('cart.remove');
Route::delete('/cart/clear', CartClearController::class)->name('cart.clear');
Route::post('/cart/sync', CartSyncController::class)->name('cart.sync');

Route::get('/checkout', CheckoutIndexController::class)->name('checkout.index');
Route::post('/checkout/discount', ApplyDiscountController::class)->name('checkout.discount');
Route::post('/checkout/process', CheckoutProcessController::class)->name('checkout.process');
Route::post('/webhooks/midtrans', MidtransController::class)->name('webhooks.midtrans');

// Single-use signed read-only order view (FR-002 / FR-003)
Route::get('/orders/checkout/{order}/view', ViewCheckoutOrderController::class)->name('orders.checkout.view');

Route::middleware(['guest'])->group(function () {
    Route::get('/login', AuthShowLoginController::class)->name('login');
    Route::post('/login', AuthLoginController::class)->name('login.store');
    Route::get('/register', AuthShowRegisterController::class)->name('register');
    Route::post('/register', AuthRegisterController::class)->name('register.store');

    // Passwordless Magic Link Login (FR-004a)
    Route::post('/login/link', RequestMagicLinkController::class)->name('login.link.store');
    Route::get('/login/link/verify/{signer}', VerifyMagicLinkController::class)->name('login.link.verify');
});

Route::middleware(['auth'])->group(function () {
    Route::post('/logout', AuthLogoutController::class)->name('logout');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function (Request $request) {
        $team = $request->user()->currentTeam ?? $request->user()->personalTeam();

        return redirect()->route('dashboard', ['current_team' => $team->slug]);
    })->name('dashboard.redirect');
});

Route::get('/two-factor-challenge', function (Request $request) {
    if (! Auth::check() && ! $request->session()->has('login.id')) {
        return redirect()->route('login');
    }

    return Inertia::render('auth/two-factor-challenge');
})->name('two-factor.login');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
    });

Route::middleware(['auth'])->group(function () {
    Route::get('/orders', OrderHistoryIndexController::class)->name('orders.index');
    Route::get('/orders/{order}', OrderHistoryShowController::class)->name('orders.show');
    Route::post('/orders/{order}/payment-proof', OrderHistoryUploadProofController::class)->name('orders.payment-proof');
    Route::get('/orders/{order}/download/{product}', DownloadController::class)->name('orders.download');
    Route::post('/orders/{order}/returns', OrderReturnStoreController::class)->name('orders.returns.store');

    Route::post('/addresses', AddressStoreController::class)->name('addresses.store');
    Route::delete('/addresses/{address}', AddressDestroyController::class)->name('addresses.destroy');

    Route::post('/products/{id}/reviews', StoreReviewController::class)->name('products.reviews.store');
    Route::get('invitations/{invitation}/accept', TeamInvitationAcceptController::class)->name('invitations.accept');
    Route::delete('invitations/{invitation}', TeamInvitationDeclineController::class)->name('invitations.decline');
});

// Admin Routes (Guarded by EnsureAdminRole RBAC - TASK-SEC-003)
Route::middleware(['auth', EnsureAdminRole::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('/orders', AdminOrderIndexController::class)->name('orders.index');
    Route::get('/orders/{id}', AdminOrderShowController::class)->name('orders.show');
    Route::post('/orders/{id}/approve', AdminOrderApproveController::class)->name('orders.approve');
    Route::post('/orders/{id}/reject', AdminOrderRejectController::class)->name('orders.reject');
    Route::post('/orders/{order}/fulfillment', AdminOrderFulfillmentController::class)->name('orders.fulfillment');
    Route::post('/orders/{order}/refund', AdminOrderRefundController::class)->name('orders.refund');
    Route::post('/returns/{orderReturn}/review', AdminReturnReviewController::class)->name('returns.review');

    Route::get('/categories', CategoryIndexController::class)->name('categories.index');
    Route::post('/categories', CategoryStoreController::class)->name('categories.store');
    Route::put('/categories/{category}', CategoryUpdateController::class)->name('categories.update');
    Route::delete('/categories/{category}', CategoryDestroyController::class)->name('categories.destroy');

    Route::get('/products', ProductIndexController::class)->name('products.index');
    Route::post('/products', ProductStoreController::class)->name('products.store');
    Route::put('/products/{product}', ProductUpdateController::class)->name('products.update');
    Route::delete('/products/{product}', ProductDestroyController::class)->name('products.destroy');

    Route::post('/variants', VariantStoreController::class)->name('variants.store');
    Route::post('/inventory/adjust', StockAdjustmentController::class)->name('inventory.adjust');
    Route::post('/settings', StoreSettingsUpdateController::class)->name('settings.update');
});

require __DIR__.'/settings.php';
