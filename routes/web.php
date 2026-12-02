<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\AgencyController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\MerchantController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Agency\OrderController as AgencyOrderController; // 管理画面用
use App\Http\Controllers\Admin\OrderController as AdminOrderController; // 管理画面用
use App\Http\Controllers\Admin\UserController as AdminUserController; 
use App\Http\Controllers\Agency\UserController as AgencynUserController; 
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\MerchantController as AdminMerchantController;
use App\Http\Controllers\Admin\LogController as AdminLogController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SalesController as AdminSalesController;
use App\Http\Controllers\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Admin\RichMenuController as AdminRichMenuController;
use App\Http\Controllers\Agency\DashboardController as AgencyDashboardController;
use App\Http\Controllers\Agency\MerchantController as AgencyMerchantController; 
use App\Http\Controllers\Agency\AuthController as AgencyAuthController;

use App\Http\Controllers\OrderController as UserOrderController; // ユーザー用
use App\Http\Controllers\MerchantController as UserMerchantController; // ユーザー用
use App\Http\Controllers\UserController;
use App\Models\Agency;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

// プライバシーポリシー（公開ページ・認証不要）
Route::get('/privacy-policy', function () {
    $privacyPolicy = \App\Models\Setting::getValue('privacy_policy', '');
    return view('privacy_policy', compact('privacyPolicy'));
})->name('privacy_policy');

// ご利用ガイド（公開ページ・認証不要）
Route::get('/user-guide', function () {
    $userGuide = \App\Models\Setting::getValue('user_guide', '');
    return view('user_guide', compact('userGuide'));
})->name('user_guide');

// 特定商取引法（公開ページ・認証不要）
Route::get('/commercial-law', function () {
    $commercialLaw = \App\Models\Setting::getValue('commercial_law', '');
    return view('commercial_law', compact('commercialLaw'));
})->name('commercial_law');

// 注文画面
Route::get('/order/list', [UserOrderController::class, 'list'])->name('order.list');
Route::match(['get', 'post'], '/order/register', [UserOrderController::class, 'register'])->name('order.register');
Route::post('/order/store', [UserOrderController::class, 'store'])->name('order.store');
Route::get('/order/history', [UserOrderController::class, 'history'])->name('order.history');
Route::get('/order/detail/{order}', [UserOrderController::class, 'detail'])->name('order.detail');

// API
Route::post('/api/order/history', [UserOrderController::class, 'getOrderHistory']);
Route::post('/api/order/message_failed', [UserOrderController::class, 'logMessageFailed'])->name('order.message_failed');
Route::post('/api/merchant/member_list', [UserMerchantController::class, 'getMemberList']);
Route::post('/api/merchant/member_permission', [UserMerchantController::class, 'updateMemberPermission']);
Route::post('/api/merchant/member_rank', [UserOrderController::class, 'getMemberRank']);
Route::post('/api/merchant/invoice_list', [UserMerchantController::class, 'getInvoiceList']);
Route::post('/api/order/cancel', [UserOrderController::class, 'cancel'])->name('order.cancel');


Route::get('/register', [UserController::class, 'create'])->name('register.create');
Route::post('/register', [UserController::class, 'store'])->name('register.store');
// Route::resource('merchants', UserMerchantController::class)->except(['show']);
Route::get('merchants', [UserMerchantController::class, 'index'])->name('merchants.index');
Route::get('merchants/create', [UserMerchantController::class, 'create'])->name('merchants.create');
Route::post('merchants', [UserMerchantController::class, 'store'])->name('merchants.store');
Route::get('merchants/edit/{id}', [UserMerchantController::class, 'edit'])->name('merchants.edit'); // IDを渡す
Route::put('merchants/{id}', [UserMerchantController::class, 'update'])->name('merchants.update'); // IDを渡す
Route::delete('merchants/{merchant}', [UserMerchantController::class, 'destroy'])->name('merchants.destroy');
Route::get('/merchants/add_member', [UserMerchantController::class, 'add_member'])->name('merchants.add_member');
Route::post('/merchants/store_member', [UserMerchantController::class, 'storeMember'])->name('merchants.store_member');
Route::get('/merchants/information', [UserMerchantController::class, 'information'])->name('merchants.information');
Route::get('/merchants/member_list', [UserMerchantController::class, 'memberList'])->name('merchants.member_list');
Route::get('/merchants/invoices', [UserMerchantController::class, 'invoices'])->name('merchants.invoices');
Route::get('/merchants/invoice/{merchant}/{month}', [UserMerchantController::class, 'invoicePdf'])
    ->where('month', '[0-9]{4}-[0-9]{2}')
    ->name('merchants.invoice');
Route::delete('/merchants/member/{id}', [UserMerchantController::class, 'destroy_member'])->name('merchant.member.destroy');

Route::post('/get-user-id', [UserController::class, 'getUserId']);
Route::post('/get-registration-status', [UserController::class, 'registrationStatus']);
Route::post('/get-merchant-information', [UserMerchantController::class, 'getMerchantInformation']);



Route::get('/order/success', function () {
    return view('order.success');
})->name('order.success');

// Admin 用ルート
Route::prefix('admin')->name('admin.')->group(function () {
    // ダッシュボードのリダイレクト
    Route::get('/', function () {
        return redirect()->route('admin.dashboard');
    });
    // ログイン機能
    Route::get('login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('login', [AdminAuthController::class, 'login']);
    Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth:admin', 'admin.permission'])->group(function () {
        // ダッシュボード
        Route::get('index', [AdminDashboardController::class, 'index'])->name('dashboard');
        // サロン分析
        Route::get('analytics', [AdminAnalyticsController::class, 'index'])->name('analytics');
        Route::get('analytics/new-merchants', [AdminAnalyticsController::class, 'newMerchants'])->name('analytics.new_merchants');
        Route::get('analytics/product-sales', [AdminAnalyticsController::class, 'productSales'])->name('analytics.product_sales');
        Route::get('analytics/product-sales/all', [AdminAnalyticsController::class, 'productSalesAll'])->name('analytics.product_sales_all');
        Route::get('analytics/csv/{type}', [AdminAnalyticsController::class, 'csv'])->name('analytics.csv');
        Route::get('analytics/salon/{merchant}', [AdminAnalyticsController::class, 'salon'])->name('analytics.salon');
        Route::get('analytics/agency/{agency}', [AdminAnalyticsController::class, 'agency'])->name('analytics.agency');
        // 商品管理
        Route::resource('products', ProductController::class);
        Route::post('products/update-status', [ProductController::class, 'updateStatus'])->name('products.updateStatus');
        Route::resource('categories', CategoryController::class);
        Route::resource('agencies', AgencyController::class);
        Route::get('agencies/{agency}/edit-password', [AgencyController::class, 'editPassword'])->name('agencies.edit-password');
    Route::post('agencies/{agency}/update-password', [AgencyController::class, 'updatePassword'])->name('agencies.update-password');
        Route::post('agencies/update/{agency}', [AgencyController::class,'update'])->name('agencies.update');
        // resource より前に置く。後ろだと merchants/{merchant} に食われる
        Route::get('merchants/list', [AdminMerchantController::class, 'listPartial'])->name('merchants.list');
        Route::resource('merchants', AdminMerchantController::class);
        Route::resource('orders', AdminOrderController::class)->only(['index', 'show', 'edit']);
        Route:: PUT('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.updateStatus');
        Route:: PUT('orders/{order}/shipping-fee', [AdminOrderController::class, 'updateShippingFee'])->name('admin.orders.updateShippingFee');
        Route:: PUT('orders/{order}/confirm', [AdminOrderController::class, 'confirm'])->name('orders.confirm');
        Route::put('orders/{order}/shipped-at', [AdminOrderController::class, 'updateShippedAt'])->name('orders.updateShippedAt');
        Route::post('orders/bulk-update', [AdminOrderController::class, 'bulkUpdate'])->name('orders.bulk-update');
        Route::resource('users', AdminUserController::class);
        Route::post('/users/{user}/update-richmenu', [AdminUserController::class, 'updateRichmenu'])->name('admin.users.update-richmenu');
        Route::post('/users/{user}/update-notify-target', [AdminUserController::class, 'updateNotifyTarget'])->name('users.update-notify-target');
        // csvエクスポート
        Route::get('export/orders', [ExportController::class, 'exportOrders'])->name('export.orders');

        // ログ一覧
        Route::get('logs', [AdminLogController::class, 'index'])->name('logs.index');

        // 売上管理
        Route::get('sales', [AdminSalesController::class, 'index'])->name('sales.index');
        Route::get('sales/{merchant}/invoice', [AdminSalesController::class, 'invoice'])->name('sales.invoice');
        Route::get('sales/{merchant}', [AdminSalesController::class, 'show'])->name('sales.show');
        Route::post('sales/{merchant}/payment-confirm', [AdminSalesController::class, 'togglePaymentConfirm'])->name('sales.payment_confirm');
        Route::post('sales/{merchant}/send-invoice', [AdminSalesController::class, 'sendInvoiceLine'])->name('sales.send_invoice');
        Route::post('sales/{merchant}/payment-reminder', [AdminSalesController::class, 'sendPaymentReminder'])->name('sales.payment_reminder');
        Route::post('sales/payment-reminder-message', [AdminSalesController::class, 'updateReminderMessage'])->name('sales.payment_reminder_message');

        // 設定
        Route::get('settings/custom-css', [AdminSettingController::class, 'customCss'])->name('settings.custom_css');
        Route::post('settings/custom-css', [AdminSettingController::class, 'updateCustomCss'])->name('settings.update_custom_css');
        Route::get('settings/privacy-policy', [AdminSettingController::class, 'privacyPolicy'])->name('settings.privacy_policy');
        Route::post('settings/privacy-policy', [AdminSettingController::class, 'updatePrivacyPolicy'])->name('settings.update_privacy_policy');
        Route::get('settings/user-guide', [AdminSettingController::class, 'userGuide'])->name('settings.user_guide');
        Route::post('settings/user-guide', [AdminSettingController::class, 'updateUserGuide'])->name('settings.update_user_guide');
        Route::get('settings/commercial-law', [AdminSettingController::class, 'commercialLaw'])->name('settings.commercial_law');
        Route::post('settings/commercial-law', [AdminSettingController::class, 'updateCommercialLaw'])->name('settings.update_commercial_law');
        Route::get('settings/cart-notice', [AdminSettingController::class, 'cartNotice'])->name('settings.cart_notice');
        Route::post('settings/cart-notice', [AdminSettingController::class, 'updateCartNotice'])->name('settings.update_cart_notice');
        Route::get('settings/company-info', [AdminSettingController::class, 'companyInfo'])->name('settings.company_info');
        Route::post('settings/company-info', [AdminSettingController::class, 'updateCompanyInfo'])->name('settings.update_company_info');
        Route::get('settings/shipping', [AdminSettingController::class, 'shipping'])->name('settings.shipping');
        Route::post('settings/shipping', [AdminSettingController::class, 'updateShipping'])->name('settings.update_shipping');
        Route::get('settings/invoice-line', [AdminSettingController::class, 'invoiceLine'])->name('settings.invoice_line');
        Route::post('settings/invoice-line', [AdminSettingController::class, 'updateInvoiceLine'])->name('settings.update_invoice_line');
        Route::post('settings/invoice-line/test', [AdminSettingController::class, 'testInvoiceLine'])->name('settings.test_invoice_line');
        Route::get('settings/merchant-registered-line', [AdminSettingController::class, 'merchantRegisteredLine'])->name('settings.merchant_registered_line');
        Route::post('settings/merchant-registered-line', [AdminSettingController::class, 'updateMerchantRegisteredLine'])->name('settings.update_merchant_registered_line');
        // リッチメニュー（割り当て・既存ユーザーへの再適用・作成）
        Route::get('settings/richmenu', [AdminRichMenuController::class, 'index'])->name('settings.richmenu');
        Route::post('settings/richmenu/assign', [AdminRichMenuController::class, 'updateAssignments'])->name('settings.richmenu.assign');
        Route::post('settings/richmenu/reapply/{slot}', [AdminRichMenuController::class, 'reapply'])->name('settings.richmenu.reapply');
        Route::post('settings/richmenu/recalculate', [AdminRichMenuController::class, 'recalculate'])->name('settings.richmenu.recalculate');
        Route::post('settings/richmenu', [AdminRichMenuController::class, 'store'])->name('settings.richmenu.store');
        Route::delete('settings/richmenu/{richMenuId}', [AdminRichMenuController::class, 'destroy'])->name('settings.richmenu.destroy');

    });
});

// Merchants 用ルート
Route::prefix('agencies')->name('agencies.')->group(function () {
    // ログイン機能
    Route::get('login', [AgencyAuthController::class, 'showLoginForm'])->name('login');
    Route::post('login', [AgencyAuthController::class, 'login']);
    Route::post('logout', [AgencyAuthController::class, 'logout'])->name('logout');

    Route::middleware('auth:agencies')->group(function () {
        Route::get('index', [AgencyDashboardController::class, 'index'])->name('dashboard');
        // 注文管理
        Route::get('orders/list', [AgencyOrderController::class,'list'])->name('orders.list');
        Route::post('orders/confirmation', [AgencyOrderController::class,'confirmation'])->name('orders.confirmation');
        Route::match(['get', 'post'],'orders/register', [AgencyOrderController::class,'register'])->name('orders.register');
        Route::post('orders/store', [AgencyOrderController::class,'store'])->name('orders.store');
        Route::get('orders/success', [AgencyOrderController::class,'success'])->name('orders.success');
        Route::post('orders/bulk-update', [AgencyOrderController::class, 'bulkUpdate'])->name('orders.bulk-update');
        Route::get('orders/complete', function () {
            return view('agencies.orders.complete');
        })->name('orders.complete');
        Route::resource('orders', AgencyOrderController::class);
        Route:: PUT('orders/{order}/status', [AgencyOrderController::class, 'updateStatus'])->name('orders.updateStatus');
        Route::get('/merchants/invite', [AgencyMerchantController::class, 'invite'])->name('merchants.invite');
        Route::resource('merchants', AgencyMerchantController::class);
        Route::post('merchants/update/{merchant}', [AgencyMerchantController::class,'update'])->name('merchants.update');

        Route::resource('users', AgencynUserController::class);
        Route::post('/users/{user}/update-richmenu', [AgencynUserController::class, 'updateRichmenu'])->name('users.update-richmenu');
    });
});