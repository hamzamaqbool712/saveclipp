<?php

use App\Http\Controllers\Admin\AdvancedMediaPresetController;
use App\Http\Controllers\Admin\AdvancedMediaToolsController as AdminAdvancedMediaToolsController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\BlogController as AdminBlogController;
use App\Http\Controllers\Admin\BulkActionController as AdminBulkActionController;
use App\Http\Controllers\Admin\ContactInboxController as AdminContactInboxController;
use App\Http\Controllers\Admin\ContentController as AdminContentController;
use App\Http\Controllers\Admin\ContentRestrictionController as AdminContentRestrictionController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DownloadController as AdminDownloadController;
use App\Http\Controllers\Admin\DownloadExperienceController as AdminDownloadExperienceController;
use App\Http\Controllers\Admin\EmailController as AdminEmailController;
use App\Http\Controllers\Admin\FooterController as AdminFooterController;
use App\Http\Controllers\Admin\InvoiceController as AdminInvoiceController;
use App\Http\Controllers\Admin\OperationsController as AdminOperationsController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Admin\RatingController as AdminRatingController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Admin\TrustedStatisticsController as AdminTrustedStatisticsController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AdvancedMediaToolController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerSubscriptionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\RatingController;
use App\Http\Controllers\StripeWebhookController;
use App\Models\EmailLog;
use App\Services\EmailTemplateService;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', [MarketingController::class, 'home'])->name('home');
Route::get('/features', [MarketingController::class, 'features'])->name('features');
Route::get('/pricing', [MarketingController::class, 'pricing'])->name('pricing');
Route::get('/preferences/locale/{locale}', [PreferenceController::class, 'locale'])->where('locale', '[A-Za-z-]+')->name('preferences.locale');
Route::get('/preferences/currency/{currency}', [PreferenceController::class, 'currency'])->where('currency', '[A-Za-z]{3}')->name('preferences.currency');
Route::get('/supported-sites', [MarketingController::class, 'supportedSites'])->name('supported-sites');
Route::get('/faq', [MarketingController::class, 'faq'])->name('faq');
Route::get('/help', [MarketingController::class, 'faq'])->name('help');
Route::get('/contact', [MarketingController::class, 'contact'])->name('contact');
Route::get('/tools', [AdvancedMediaToolController::class, 'index'])->name('advanced-media.tools.index');
Route::get('/tools/{tool}', [AdvancedMediaToolController::class, 'show'])->name('advanced-media.tools.show');
Route::post('/tools/{tool}/batch/analyze', [AdvancedMediaToolController::class, 'batchAnalyze'])->middleware('throttle:10,1')->name('advanced-media.batch.analyze');
Route::post('/tools/batch/start', [AdvancedMediaToolController::class, 'batchStart'])->middleware('throttle:20,1')->name('advanced-media.batch.start');
Route::get('/tools/batch/{batch}/status', [AdvancedMediaToolController::class, 'batchStatus'])->middleware('signed:relative')->name('advanced-media.batch.status');
Route::post('/tools/batch/{batch}/items/{item}/cancel', [AdvancedMediaToolController::class, 'batchCancelItem'])->middleware(['signed:relative', 'throttle:20,1'])->name('advanced-media.batch.item.cancel');
Route::post('/tools/batch/{batch}/items/{item}/retry', [AdvancedMediaToolController::class, 'batchRetryItem'])->middleware(['signed:relative', 'throttle:20,1'])->name('advanced-media.batch.item.retry');
Route::delete('/tools/batch/{batch}/items/{item}', [AdvancedMediaToolController::class, 'batchRemoveItem'])->middleware(['signed:relative', 'throttle:20,1'])->name('advanced-media.batch.item.remove');
Route::get('/tools/batch/{batch}/items/{item}/file', [AdvancedMediaToolController::class, 'batchItemFile'])->middleware('signed:relative')->name('advanced-media.batch.item.file');
Route::get('/tools/batch/{batch}/zip', [AdvancedMediaToolController::class, 'batchZip'])->middleware('signed:relative')->name('advanced-media.batch.zip');
Route::post('/tools/{tool}/jobs', [AdvancedMediaToolController::class, 'store'])->middleware('throttle:10,1')->name('advanced-media.jobs.store');
Route::get('/tools/jobs/{job}/status', [AdvancedMediaToolController::class, 'status'])->middleware('signed:relative')->name('advanced-media.jobs.status');
Route::post('/tools/jobs/{job}/cancel', [AdvancedMediaToolController::class, 'cancel'])->middleware(['signed:relative', 'throttle:10,1'])->name('advanced-media.jobs.cancel');
Route::get('/tools/jobs/{job}/file', [AdvancedMediaToolController::class, 'file'])->middleware('signed:relative')->name('advanced-media.jobs.file');
Route::post('/contact', [MarketingController::class, 'contactSubmit'])->middleware('throttle:5,1')->name('contact.submit');
Route::post('/contact/verify', [MarketingController::class, 'contactVerify'])->middleware('throttle:10,1')->name('contact.verify');
Route::post('/contact/resend', [MarketingController::class, 'contactResend'])->middleware('throttle:5,1')->name('contact.resend');
Route::post('/newsletter', [MarketingController::class, 'newsletter'])->middleware('throttle:5,1')->name('newsletter');
Route::post('/ratings', [RatingController::class, 'store'])->middleware('throttle:5,1')->name('ratings.store');
Route::get('/blog', [MarketingController::class, 'blog'])->name('blog');
Route::get('/sitemap.xml', [MarketingController::class, 'sitemap'])->name('sitemap');
Route::get('/blog/{slug}', [MarketingController::class, 'blogDetail'])->name('blog.detail');

Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::get('/plans/{plan}/start', [CustomerSubscriptionController::class, 'start'])->name('subscription.start');

Route::middleware(['auth:web', 'account.active'])->group(function () {
    Route::get('/email/verify', [AuthController::class, 'showVerificationNotice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        $user = $request->user();
        if (! EmailLog::query()->where('recipient', $user->email)->where('template_key', 'welcome')->exists()) {
            app(EmailTemplateService::class)->queue('welcome', $user->email, ['user_name' => $user->name, 'user_email' => $user->email, 'dashboard_url' => route('dashboard'), 'website_name' => config('app.name'), 'support_email' => config('mail.from.address')], 'Authentication · welcome');
        }

        return redirect()->route($request->session()->has('pending_plan_slug') ? 'subscription.checkout' : 'dashboard');
    })->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1')->name('verification.send');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['auth:web', 'verified', 'account.active'])->get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

Route::middleware(['auth:web', 'verified', 'account.active'])->group(function () {
    Route::get('/account/profile', [CustomerAccountController::class, 'profile'])->name('profile.edit');
    Route::put('/account/profile', [CustomerAccountController::class, 'updateProfile'])->name('profile.update');
    Route::put('/account/password', [CustomerAccountController::class, 'updatePassword'])->name('password.change');
    Route::get('/account/downloads', [CustomerAccountController::class, 'downloads'])->name('account.downloads');
    Route::get('/account/payments', [CustomerAccountController::class, 'payments'])->name('account.payments');
    Route::get('/account/invoices', [InvoiceController::class, 'index'])->name('account.invoices');
    Route::get('/account/invoices/{invoice}', [InvoiceController::class, 'show'])->name('account.invoices.show');
    Route::get('/account/invoices/{invoice}/download', [InvoiceController::class, 'download'])->name('account.invoices.download');
    Route::post('/account/invoices/{invoice}/email', [InvoiceController::class, 'email'])->middleware('throttle:5,1')->name('account.invoices.email');
    Route::get('/account/subscription', [CustomerSubscriptionController::class, 'index'])->name('account.subscription');
    Route::patch('/account/subscription/cancel', [CustomerSubscriptionController::class, 'cancel'])->name('subscription.cancel');
    Route::patch('/account/subscription/reactivate', [CustomerSubscriptionController::class, 'reactivate'])->name('subscription.reactivate');
});

Route::middleware('auth:web')->group(function () {
    Route::get('/account/checkout', [CustomerSubscriptionController::class, 'checkout'])->name('subscription.checkout');
    Route::post('/account/checkout/free', [CustomerSubscriptionController::class, 'activateFree'])->name('subscription.checkout.free');
    Route::post('/account/checkout/paid', [CustomerSubscriptionController::class, 'paidCheckout'])->name('subscription.checkout.paid');
});

Route::get('/privacy', [MarketingController::class, 'legalPage'])->defaults('slug', 'privacy')->name('privacy');
Route::get('/terms', [MarketingController::class, 'legalPage'])->defaults('slug', 'terms')->name('terms');
Route::get('/dmca', [MarketingController::class, 'legalPage'])->defaults('slug', 'dmca')->name('dmca');
Route::get('/disclaimer', [MarketingController::class, 'legalPage'])->defaults('slug', 'disclaimer')->name('disclaimer');
Route::get('/cookie-policy', [MarketingController::class, 'legalPage'])->defaults('slug', 'cookie-policy')->name('cookie-policy');
Route::get('/refund-policy', [MarketingController::class, 'legalPage'])->defaults('slug', 'refund-policy')->name('refund-policy');

Route::post('/downloads/analyze', [DownloadController::class, 'analyze'])
    ->middleware('throttle:10,1')
    ->name('downloads.analyze');
Route::post('/downloads/playlist-items', [DownloadController::class, 'playlistItems'])
    ->middleware('throttle:10,1')
    ->name('downloads.playlist-items');
Route::post('/downloads/subtitles/preview', [DownloadController::class, 'subtitlePreview'])
    ->middleware('throttle:10,1')
    ->name('downloads.subtitles.preview');
Route::post('/downloads/subtitles/package', [DownloadController::class, 'subtitlePackage'])
    ->middleware('throttle:5,1')
    ->name('downloads.subtitles.package');
Route::post('/downloads/start', [DownloadController::class, 'start'])
    ->middleware('throttle:10,1')
    ->name('downloads.start');
Route::get('/downloads/status/{download}', [DownloadController::class, 'status'])->middleware('signed:relative')->name('downloads.status');
Route::get('/downloads/file/{download}', [DownloadController::class, 'file'])->middleware('signed:relative')->name('downloads.file');
Route::get('/downloads/preview/{download}', [DownloadController::class, 'preview'])->middleware('signed:relative')->name('downloads.preview');
Route::post('/downloads/cancel/{download}', [DownloadController::class, 'cancel'])->middleware(['signed:relative', 'throttle:10,1'])->name('downloads.cancel');
Route::post('/stripe/webhook', StripeWebhookController::class)->withoutMiddleware([PreventRequestForgery::class])->name('stripe.webhook');

Route::middleware('guest:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1')->name('login.store');
    Route::get('/forgot-password', [AdminAuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AdminAuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AdminAuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AdminAuthController::class, 'resetPassword'])->name('password.update');
});

Route::middleware(['auth:admin', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [AdminProfileController::class, 'edit'])->middleware('admin:dashboard.view')->name('profile');
    Route::put('/profile', [AdminProfileController::class, 'update'])->middleware('admin:dashboard.view')->name('profile.update');
    Route::put('/profile/password', [AdminProfileController::class, 'updatePassword'])->middleware('admin:dashboard.view')->name('profile.password');
    Route::get('/', [AdminDashboardController::class, 'index'])->middleware('admin:dashboard.view')->name('dashboard');

    Route::get('/users', [AdminUserController::class, 'index'])->middleware('admin:users.manage')->name('users.index');
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->middleware('admin:users.manage')->name('users.show');
    Route::put('/users/{user}', [AdminUserController::class, 'update'])->middleware('admin:users.manage')->name('users.update');
    Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])->middleware('admin:users.manage')->name('users.status');
    Route::post('/users/{user}/subscription', [AdminUserController::class, 'manageSubscription'])->middleware('admin:users.manage')->name('users.subscription');
    Route::post('/users/{user}/email', [AdminUserController::class, 'sendEmail'])->middleware('admin:users.manage')->name('users.email');
    Route::post('/users/{user}/resend-verification', [AdminUserController::class, 'resendVerification'])->middleware('admin:users.manage')->name('users.resend-verification');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->middleware('admin:users.manage')->name('users.destroy');
    Route::post('/users/bulk', AdminBulkActionController::class)->defaults('resource', 'users')->middleware('admin:users.manage')->name('users.bulk');

    Route::get('/downloads', [AdminDownloadController::class, 'index'])->middleware('admin:downloads.manage')->name('downloads.index');
    Route::get('/downloads/export', [AdminDownloadController::class, 'export'])->middleware('admin:downloads.manage')->name('downloads.export');
    Route::get('/downloads/failed-requests', [AdminDownloadController::class, 'failedRequests'])->middleware('admin:downloads.manage')->name('downloads.failed-requests');
    Route::get('/downloads/failed-requests/export', [AdminDownloadController::class, 'exportFailedRequests'])->middleware('admin:downloads.manage')->name('downloads.failed-requests.export');
    Route::get('/downloads/failed-requests/{errorLog}', [AdminDownloadController::class, 'failedRequest'])->middleware('admin:downloads.manage')->name('downloads.failed-requests.show');
    Route::post('/downloads/failed-requests/{errorLog}/retry', [AdminDownloadController::class, 'retryFailedRequest'])->middleware('admin:downloads.manage')->name('downloads.failed-requests.retry');
    Route::get('/downloads/{download}/file', [AdminDownloadController::class, 'file'])->middleware('admin:downloads.manage')->name('downloads.file');
    Route::get('/downloads/{download}/media', [AdminDownloadController::class, 'media'])->middleware('admin:downloads.manage')->name('downloads.media');
    Route::post('/downloads/{download}/retry', [AdminDownloadController::class, 'retry'])->middleware('admin:downloads.manage')->name('downloads.retry');
    Route::post('/downloads/{download}/cancel', [AdminDownloadController::class, 'cancel'])->middleware('admin:downloads.manage')->name('downloads.cancel');
    Route::post('/downloads/{download}/refresh-metadata', [AdminDownloadController::class, 'refreshMetadata'])->middleware('admin:downloads.manage')->name('downloads.refresh-metadata');
    Route::post('/downloads/{download}/moderate', [AdminDownloadController::class, 'moderate'])->middleware('admin:downloads.manage')->name('downloads.moderate');
    Route::post('/downloads/{download}/review', [AdminDownloadController::class, 'review'])->middleware('admin:downloads.manage')->name('downloads.review');
    Route::post('/downloads/{download}/unban', [AdminDownloadController::class, 'unban'])->middleware('admin:downloads.manage')->name('downloads.unban');
    Route::delete('/downloads/{download}/file', [AdminDownloadController::class, 'deleteFile'])->middleware('admin:downloads.manage')->name('downloads.file.destroy');
    Route::get('/downloads/{download}', [AdminDownloadController::class, 'show'])->middleware('admin:downloads.manage')->name('downloads.show');
    Route::delete('/downloads/{download}', [AdminDownloadController::class, 'destroy'])->middleware('admin:downloads.manage')->name('downloads.destroy');
    Route::post('/downloads/bulk', AdminBulkActionController::class)->defaults('resource', 'downloads')->middleware('admin:downloads.manage')->name('downloads.bulk');

    Route::get('/download-experience', [AdminDownloadExperienceController::class, 'index'])->middleware('admin:settings.manage')->name('download-experience.index');
    Route::put('/download-experience/features/{feature}', [AdminDownloadExperienceController::class, 'updateFeature'])->middleware('admin:settings.manage')->name('download-experience.features.update');
    Route::patch('/download-experience/plans/{plan}/features/{feature}', [AdminDownloadExperienceController::class, 'updatePlanFeature'])->middleware('admin:subscriptions.manage')->name('download-experience.plan-features.update');
    Route::post('/download-experience/plans/features/bulk', [AdminDownloadExperienceController::class, 'bulkUpdatePlanFeatures'])->middleware('admin:subscriptions.manage')->name('download-experience.plan-features.bulk');
    Route::post('/download-experience/resolutions', [AdminDownloadExperienceController::class, 'storeResolution'])->middleware('admin:settings.manage')->name('download-experience.resolutions.store');
    Route::put('/download-experience/plans/{plan}', [AdminDownloadExperienceController::class, 'updatePlan'])->middleware('admin:subscriptions.manage')->name('download-experience.plans.update');
    Route::put('/download-experience/settings', [AdminDownloadExperienceController::class, 'updateSettings'])->middleware('admin:settings.manage')->name('download-experience.settings.update');
    Route::post('/download-experience/reset-defaults', [AdminDownloadExperienceController::class, 'resetDefaults'])->middleware('admin:settings.manage')->name('download-experience.reset-defaults');

    Route::get('/advanced-media-tools', [AdminAdvancedMediaToolsController::class, 'index'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.index');
    Route::put('/advanced-media-tools/tools/{tool}', [AdminAdvancedMediaToolsController::class, 'updateTool'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.tools.update');
    Route::patch('/advanced-media-tools/tools/{tool}/toggle', [AdminAdvancedMediaToolsController::class, 'toggleTool'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.tools.toggle');
    Route::post('/advanced-media-tools/tools/bulk', [AdminAdvancedMediaToolsController::class, 'bulkUpdateTools'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.tools.bulk');
    Route::put('/advanced-media-tools/settings', [AdminAdvancedMediaToolsController::class, 'updateSettings'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.settings.update');
    Route::put('/advanced-media-tools/limits', [AdminAdvancedMediaToolsController::class, 'updateLimits'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.limits.update');
    Route::post('/advanced-media-tools/reset-defaults', [AdminAdvancedMediaToolsController::class, 'resetDefaults'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.reset-defaults');
    Route::post('/advanced-media-tools/jobs/{job}/retry', [AdminAdvancedMediaToolsController::class, 'retryJob'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.jobs.retry');
    Route::post('/advanced-media-tools/jobs/{job}/cancel', [AdminAdvancedMediaToolsController::class, 'cancelJob'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.jobs.cancel');
    Route::post('/advanced-media-tools/presets', [AdvancedMediaPresetController::class, 'store'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.presets.store');
    Route::put('/advanced-media-tools/presets/{preset}', [AdvancedMediaPresetController::class, 'update'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.presets.update');
    Route::post('/advanced-media-tools/presets/{preset}/duplicate', [AdvancedMediaPresetController::class, 'duplicate'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.presets.duplicate');
    Route::patch('/advanced-media-tools/presets/{preset}/toggle', [AdvancedMediaPresetController::class, 'toggle'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.presets.toggle');
    Route::delete('/advanced-media-tools/presets/{preset}', [AdvancedMediaPresetController::class, 'destroy'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.presets.destroy');
    Route::post('/advanced-media-tools/presets/reset-defaults', [AdvancedMediaPresetController::class, 'resetDefaults'])->middleware('admin:advanced_media.manage')->name('advanced-media-tools.presets.reset-defaults');

    Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->middleware('admin:subscriptions.manage')->name('subscriptions.index');
    Route::post('/plans', [AdminSubscriptionController::class, 'storePlan'])->middleware('admin:subscriptions.manage')->name('plans.store');
    Route::patch('/plans/{plan}', [AdminSubscriptionController::class, 'updatePlan'])->middleware('admin:subscriptions.manage')->name('plans.update');
    Route::patch('/plans/{plan}/toggle', [AdminSubscriptionController::class, 'togglePlan'])->middleware('admin:subscriptions.manage')->name('plans.toggle');
    Route::delete('/plans/{plan}', [AdminSubscriptionController::class, 'destroyPlan'])->middleware('admin:subscriptions.manage')->name('plans.destroy');
    Route::post('/coupons', [AdminSubscriptionController::class, 'storeCoupon'])->middleware('admin:subscriptions.manage')->name('coupons.store');
    Route::put('/coupons/{coupon}', [AdminSubscriptionController::class, 'updateCoupon'])->middleware('admin:subscriptions.manage')->name('coupons.update');
    Route::patch('/coupons/{coupon}/toggle', [AdminSubscriptionController::class, 'toggleCoupon'])->middleware('admin:subscriptions.manage')->name('coupons.toggle');
    Route::delete('/coupons/{coupon}', [AdminSubscriptionController::class, 'destroyCoupon'])->middleware('admin:subscriptions.manage')->name('coupons.destroy');

    Route::get('/payments', [AdminPaymentController::class, 'index'])->middleware('admin:payments.view')->name('payments.index');
    Route::get('/payments/export', [AdminPaymentController::class, 'export'])->middleware('admin:payments.view')->name('payments.export');
    Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])->middleware('admin:payments.view')->name('payments.show');
    Route::get('/payments/{payment}/receipt', [AdminPaymentController::class, 'receipt'])->middleware('admin:payments.view')->name('payments.receipt');

    Route::get('/invoices', [AdminInvoiceController::class, 'index'])->middleware('admin:payments.view')->name('invoices.index');
    Route::get('/invoices/create', [AdminInvoiceController::class, 'create'])->middleware('admin:payments.view')->name('invoices.create');
    Route::post('/invoices', [AdminInvoiceController::class, 'store'])->middleware('admin:payments.view')->name('invoices.store');
    Route::get('/invoices/export', [AdminInvoiceController::class, 'export'])->middleware('admin:payments.view')->name('invoices.export');
    Route::get('/invoices/{invoice}', [AdminInvoiceController::class, 'show'])->middleware('admin:payments.view')->name('invoices.show');
    Route::get('/invoices/{invoice}/preview', [AdminInvoiceController::class, 'preview'])->middleware('admin:payments.view')->name('invoices.preview');
    Route::get('/invoices/{invoice}/download', [AdminInvoiceController::class, 'download'])->middleware('admin:payments.view')->name('invoices.download');
    Route::post('/invoices/{invoice}/issue', [AdminInvoiceController::class, 'issue'])->middleware('admin:payments.view')->name('invoices.issue');
    Route::post('/invoices/{invoice}/send', [AdminInvoiceController::class, 'send'])->middleware('admin:payments.view')->name('invoices.send');
    Route::post('/invoices/{invoice}/payment', [AdminInvoiceController::class, 'recordPayment'])->middleware('admin:payments.view')->name('invoices.payment');
    Route::post('/invoices/{invoice}/void', [AdminInvoiceController::class, 'void'])->middleware('admin:payments.view')->name('invoices.void');
    Route::delete('/invoices/{invoice}', [AdminInvoiceController::class, 'destroy'])->middleware('admin:payments.view')->name('invoices.destroy');

    Route::get('/settings', [AdminSettingsController::class, 'index'])->middleware('admin:settings.manage')->name('settings.index');
    Route::get('/settings/maintenance/preview', [AdminSettingsController::class, 'previewMaintenance'])->middleware('admin:settings.manage')->name('settings.maintenance.preview');
    Route::put('/settings', [AdminSettingsController::class, 'update'])->middleware('admin:settings.manage')->name('settings.update');
    Route::put('/settings/invoices', [AdminSettingsController::class, 'updateInvoiceSettings'])->middleware('admin:settings.manage')->name('settings.invoices.update');
    Route::put('/settings/stripe', [AdminSettingsController::class, 'updateStripe'])->middleware('admin:settings.manage')->name('settings.stripe.update');
    Route::post('/settings/stripe/test', [AdminSettingsController::class, 'testStripe'])->middleware('admin:settings.manage')->name('settings.stripe.test');
    Route::put('/settings/download-engine', [AdminSettingsController::class, 'updateEngine'])->middleware('admin:settings.manage')->name('settings.download-engine.update');
    Route::post('/settings/download-engine/test', [AdminSettingsController::class, 'testEngine'])->middleware('admin:settings.manage')->name('settings.download-engine.test');
    Route::post('/settings/download-engine/providers', [AdminSettingsController::class, 'storeEngineProvider'])->middleware('admin:settings.manage')->name('settings.download-engine.providers.store');
    Route::put('/settings/download-engine/providers/{provider}', [AdminSettingsController::class, 'updateEngineProvider'])->middleware('admin:settings.manage')->name('settings.download-engine.providers.update');
    Route::patch('/settings/download-engine/providers/{provider}/toggle', [AdminSettingsController::class, 'toggleEngineProvider'])->middleware('admin:settings.manage')->name('settings.download-engine.providers.toggle');
    Route::post('/settings/download-engine/providers/{provider}/test', [AdminSettingsController::class, 'testEngineProvider'])->middleware('admin:settings.manage')->name('settings.download-engine.providers.test');
    Route::delete('/settings/download-engine/providers/{provider}', [AdminSettingsController::class, 'destroyEngineProvider'])->middleware('admin:settings.manage')->name('settings.download-engine.providers.destroy');
    Route::patch('/settings/sites/{site}/toggle', [AdminSettingsController::class, 'toggleSite'])->middleware('admin:settings.manage')->name('settings.sites.toggle');
    Route::patch('/settings/sites/{site}/flag', [AdminSettingsController::class, 'toggleSiteFlag'])->middleware('admin:settings.manage')->name('settings.sites.flag');
    Route::post('/settings/sites/bulk', [AdminSettingsController::class, 'bulkSites'])->middleware('admin:settings.manage')->name('settings.sites.bulk');
    Route::post('/settings/sites/import', [AdminSettingsController::class, 'importSites'])->middleware('admin:settings.manage')->name('settings.sites.import');
    Route::get('/settings/sites/export', [AdminSettingsController::class, 'exportSites'])->middleware('admin:settings.manage')->name('settings.sites.export');
    Route::get('/settings/sites/export.xlsx', [AdminSettingsController::class, 'exportSitesXlsx'])->middleware('admin:settings.manage')->name('settings.sites.export.xlsx');
    Route::get('/settings/sites/template', [AdminSettingsController::class, 'platformTemplate'])->middleware('admin:settings.manage')->name('settings.sites.template');
    Route::get('/settings/sites/template.xlsx', [AdminSettingsController::class, 'platformTemplateXlsx'])->middleware('admin:settings.manage')->name('settings.sites.template.xlsx');
    Route::post('/settings/sites', [AdminSettingsController::class, 'storeSite'])->middleware('admin:settings.manage')->name('settings.sites.store');
    Route::put('/settings/sites/{site}', [AdminSettingsController::class, 'updateSite'])->middleware('admin:settings.manage')->name('settings.sites.update');
    Route::delete('/settings/sites/{site}', [AdminSettingsController::class, 'destroySite'])->middleware('admin:settings.manage')->name('settings.sites.destroy');
    Route::get('/settings/email', [AdminEmailController::class, 'index'])->middleware('admin:settings.manage')->name('settings.email');
    Route::put('/settings/email', [AdminEmailController::class, 'saveSettings'])->middleware('admin:settings.manage')->name('settings.email.update');
    Route::post('/settings/email/test-connection', [AdminEmailController::class, 'testConnection'])->middleware('admin:settings.manage')->name('settings.email.test-connection');
    Route::post('/settings/email/send-test', [AdminEmailController::class, 'sendTest'])->middleware('admin:settings.manage')->name('settings.email.send-test');
    Route::post('/settings/email/media', [AdminEmailController::class, 'uploadMedia'])->middleware('admin:settings.manage')->name('settings.email.media.store');
    Route::delete('/settings/email/media/{media}', [AdminEmailController::class, 'destroyMedia'])->middleware('admin:settings.manage')->name('settings.email.media.destroy');
    Route::put('/settings/{section}', [AdminSettingsController::class, 'updateSection'])
        ->whereIn('section', ['general', 'branding', 'downloader', 'monetization', 'seo', 'authentication', 'security', 'contact-security', 'maintenance'])
        ->middleware('admin:settings.manage')
        ->name('settings.section.update');
    Route::post('/settings/contact-security/reset', [AdminSettingsController::class, 'resetContactSecurity'])->middleware('admin:settings.manage')->name('settings.contact-security.reset');

    Route::get('/analytics', [AdminOperationsController::class, 'analytics'])->middleware('admin:analytics.view')->name('analytics');
    Route::get('/analytics/export', [AdminOperationsController::class, 'exportAnalytics'])->middleware('admin:analytics.view')->name('analytics.export');
    Route::get('/advertisements', [AdminOperationsController::class, 'advertisements'])->middleware('admin:content.manage')->name('advertisements');
    Route::put('/advertisements/settings', [AdminOperationsController::class, 'updateAdvertisementSettings'])->middleware('admin:content.manage')->name('advertisements.settings');
    Route::post('/advertisements/dummy/enable', [AdminOperationsController::class, 'enableDummyAdvertisements'])->middleware('admin:content.manage')->name('advertisements.dummy.enable');
    Route::post('/advertisements/dummy/disable', [AdminOperationsController::class, 'disableDummyAdvertisements'])->middleware('admin:content.manage')->name('advertisements.dummy.disable');
    Route::post('/advertisements/dummy/reset', [AdminOperationsController::class, 'resetDummyAdvertisements'])->middleware('admin:content.manage')->name('advertisements.dummy.reset');
    Route::post('/advertisements', [AdminOperationsController::class, 'storeAdvertisement'])->middleware('admin:content.manage')->name('advertisements.store');
    Route::put('/advertisements/{advertisement}', [AdminOperationsController::class, 'updateAdvertisement'])->middleware('admin:content.manage')->name('advertisements.update');
    Route::patch('/advertisements/{advertisement}/toggle', [AdminOperationsController::class, 'toggleAdvertisement'])->middleware('admin:content.manage')->name('advertisements.toggle');
    Route::delete('/advertisements/{advertisement}', [AdminOperationsController::class, 'destroyAdvertisement'])->middleware('admin:content.manage')->name('advertisements.destroy');
    Route::post('/advertisements/bulk', AdminBulkActionController::class)->defaults('resource', 'advertisements')->middleware('admin:content.manage')->name('advertisements.bulk');
    Route::get('/contact-messages', [AdminOperationsController::class, 'messages'])->middleware('admin:content.manage')->name('messages');
    Route::patch('/contact-messages/{message}', [AdminOperationsController::class, 'updateMessage'])->middleware('admin:content.manage')->name('messages.update');
    Route::get('/contact-inbox', [AdminContactInboxController::class, 'index'])->middleware('admin:contact.view')->name('contact-inbox.index');
    Route::get('/contact-inbox/{message}', [AdminContactInboxController::class, 'show'])->middleware('admin:contact.view')->name('contact-inbox.show');
    Route::patch('/contact-inbox/{message}', [AdminContactInboxController::class, 'update'])->middleware('admin:contact.manage')->name('contact-inbox.update');
    Route::post('/contact-inbox/{message}/reply', [AdminContactInboxController::class, 'reply'])->middleware('admin:contact.reply')->name('contact-inbox.reply');
    Route::get('/newsletter', [AdminOperationsController::class, 'newsletter'])->middleware('admin:content.manage')->name('newsletter');
    Route::get('/newsletter/export', [AdminOperationsController::class, 'exportNewsletter'])->middleware('admin:content.manage')->name('newsletter.export');
    Route::patch('/newsletter/{subscriber}/subscribe', [AdminOperationsController::class, 'subscribeNewsletter'])->middleware('admin:content.manage')->name('newsletter.subscribe');
    Route::patch('/newsletter/{subscriber}/unsubscribe', [AdminOperationsController::class, 'unsubscribeNewsletter'])->middleware('admin:content.manage')->name('newsletter.unsubscribe');
    Route::get('/notifications', [AdminOperationsController::class, 'notifications'])->middleware('admin:dashboard.view')->name('notifications');
    Route::patch('/notifications/read-all', [AdminOperationsController::class, 'markAllNotificationsRead'])->middleware('admin:dashboard.view')->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [AdminOperationsController::class, 'markNotificationRead'])->middleware('admin:dashboard.view')->name('notifications.read');
    Route::get('/staff', [AdminOperationsController::class, 'staff'])->middleware('admin:settings.manage')->name('staff');
    Route::patch('/staff/{user}', [AdminOperationsController::class, 'updateStaff'])->middleware('admin:settings.manage')->name('staff.update');
    Route::post('/staff', [AdminOperationsController::class, 'storeStaff'])->middleware('admin:settings.manage')->name('staff.store');
    Route::patch('/staff/{user}/password', [AdminOperationsController::class, 'resetStaffPassword'])->middleware('admin:settings.manage')->name('staff.password');
    Route::delete('/staff/{user}', [AdminOperationsController::class, 'destroyStaff'])->middleware('admin:settings.manage')->name('staff.destroy');
    Route::get('/activity', [AdminOperationsController::class, 'activity'])->middleware('admin:settings.manage')->name('activity');

    Route::get('/content', [AdminContentController::class, 'index'])->middleware('admin:content.manage')->name('content.index');
    Route::get('/content/landing-page', [AdminContentController::class, 'landingPage'])->middleware('admin:content.manage')->name('content.landing-page');
    Route::put('/content/landing-page/hero-media', [AdminContentController::class, 'updateHeroMedia'])->middleware('admin:content.manage')->name('content.landing-page.hero-media.update');
    Route::get('/content/articles', [AdminBlogController::class, 'index'])->middleware('admin:content.manage')->name('content.articles');
    Route::get('/content/articles/create', [AdminBlogController::class, 'create'])->middleware('admin:content.manage')->name('content.articles.create');
    Route::get('/content/articles/import', [AdminBlogController::class, 'import'])->middleware('admin:content.manage')->name('content.articles.import-page');
    Route::get('/content/articles/export', [AdminBlogController::class, 'export'])->middleware('admin:content.manage')->name('content.articles.export');
    Route::get('/content/articles/{article}/edit', [AdminBlogController::class, 'edit'])->middleware('admin:content.manage')->name('content.articles.edit');
    Route::get('/content/articles/{article}/preview', [AdminBlogController::class, 'preview'])->middleware('admin:content.manage')->name('content.articles.preview');
    Route::post('/content/articles', [AdminBlogController::class, 'store'])->middleware('admin:content.manage')->name('content.articles.store');
    Route::put('/content/articles/{article}', [AdminBlogController::class, 'update'])->middleware('admin:content.manage')->name('content.articles.update');
    Route::post('/content/articles/{article}/autosave', [AdminBlogController::class, 'autosave'])->middleware('admin:content.manage')->name('content.articles.autosave');
    Route::post('/content/articles/{article}/duplicate', [AdminBlogController::class, 'duplicate'])->middleware('admin:content.manage')->name('content.articles.duplicate');
    Route::patch('/content/articles/{article}/status', [AdminBlogController::class, 'setStatus'])->middleware('admin:content.manage')->name('content.articles.status');
    Route::post('/content/articles/{article}/restore', [AdminBlogController::class, 'restore'])->middleware('admin:content.manage')->name('content.articles.restore');
    Route::delete('/content/articles/{article}', [AdminBlogController::class, 'destroy'])->middleware('admin:content.manage')->name('content.articles.destroy');
    Route::delete('/content/articles/{article}/force', [AdminBlogController::class, 'forceDelete'])->middleware('admin:content.manage')->name('content.articles.force-delete');
    Route::post('/content/articles/bulk', [AdminBlogController::class, 'bulk'])->middleware('admin:content.manage')->name('content.articles.bulk');
    Route::post('/content/articles/seo/analyze', [AdminBlogController::class, 'analyze'])->middleware('admin:content.manage')->name('content.articles.seo.analyze');
    Route::post('/content/articles/import', [AdminContentController::class, 'importArticles'])->middleware('admin:content.manage')->name('content.articles.import');
    Route::get('/content/blog/categories', [AdminBlogController::class, 'categories'])->middleware('admin:content.manage')->name('content.blog.categories');
    Route::post('/content/blog/categories', [AdminBlogController::class, 'storeCategory'])->middleware('admin:content.manage')->name('content.blog.categories.store');
    Route::get('/content/blog/tags', [AdminBlogController::class, 'tags'])->middleware('admin:content.manage')->name('content.blog.tags');
    Route::post('/content/blog/tags', [AdminBlogController::class, 'storeTag'])->middleware('admin:content.manage')->name('content.blog.tags.store');
    Route::get('/content/blog/media', [AdminBlogController::class, 'media'])->middleware('admin:content.manage')->name('content.blog.media');
    Route::post('/content/blog/media', [AdminBlogController::class, 'storeMedia'])->middleware('admin:content.manage')->name('content.blog.media.store');
    Route::get('/content/blog/analytics', [AdminBlogController::class, 'analytics'])->middleware('admin:content.manage')->name('content.blog.analytics');
    Route::get('/content/blog/settings', [AdminBlogController::class, 'settings'])->middleware('admin:content.manage')->name('content.blog.settings');
    Route::put('/content/blog/settings', [AdminBlogController::class, 'updateSettings'])->middleware('admin:content.manage')->name('content.blog.settings.update');
    Route::get('/content/legal-pages', [AdminContentController::class, 'legalPages'])->middleware('admin:content.manage')->name('content.legal-pages');
    Route::get('/content/legal-pages/{page}/edit', [AdminContentController::class, 'editLegalPage'])->middleware('admin:content.manage')->name('content.legal-pages.edit');
    Route::get('/content/legal-pages/{page}/preview', [AdminContentController::class, 'previewLegalPage'])->middleware('admin:content.manage')->name('content.legal-pages.preview');
    Route::put('/content/legal-pages/{page}', [AdminContentController::class, 'updateLegalPage'])->middleware('admin:content.manage')->name('content.legal-pages.update');
    Route::get('/content/pricing', [AdminContentController::class, 'pricing'])->middleware('admin:content.manage')->name('content.pricing');
    Route::get('/content/trusted-statistics', [AdminTrustedStatisticsController::class, 'index'])->middleware('admin:content.manage')->name('content.trusted-statistics');
    Route::put('/content/trusted-statistics/settings', [AdminTrustedStatisticsController::class, 'updateSettings'])->middleware('admin:content.manage')->name('content.trusted-statistics.settings');
    Route::post('/content/trusted-statistics', [AdminTrustedStatisticsController::class, 'store'])->middleware('admin:content.manage')->name('content.trusted-statistics.store');
    Route::put('/content/trusted-statistics/{statistic}', [AdminTrustedStatisticsController::class, 'update'])->middleware('admin:content.manage')->name('content.trusted-statistics.update');
    Route::patch('/content/trusted-statistics/{statistic}/toggle', [AdminTrustedStatisticsController::class, 'toggle'])->middleware('admin:content.manage')->name('content.trusted-statistics.toggle');
    Route::delete('/content/trusted-statistics/{statistic}', [AdminTrustedStatisticsController::class, 'destroy'])->middleware('admin:content.manage')->name('content.trusted-statistics.destroy');
    Route::post('/content/pricing/faqs', [AdminContentController::class, 'storeFaq'])->middleware('admin:content.manage')->name('content.pricing.faqs.store');
    Route::put('/content/pricing/faqs/{faq}', [AdminContentController::class, 'updateFaq'])->middleware('admin:content.manage')->name('content.pricing.faqs.update');
    Route::delete('/content/pricing/faqs/{faq}', [AdminContentController::class, 'destroyFaq'])->middleware('admin:content.manage')->name('content.pricing.faqs.destroy');
    Route::get('/content/footer', [AdminFooterController::class, 'index'])->middleware('admin:content.manage')->name('content.footer');

    Route::get('/settings/content-restrictions', [AdminContentRestrictionController::class, 'index'])->middleware('admin:settings.manage')->name('settings.content-restrictions');
    Route::put('/settings/content-restrictions', [AdminContentRestrictionController::class, 'updateSettings'])->middleware('admin:settings.manage')->name('settings.content-restrictions.update');
    Route::post('/settings/content-restrictions/domains', [AdminContentRestrictionController::class, 'storeDomain'])->middleware('admin:settings.manage')->name('settings.content-restrictions.domains.store');
    Route::put('/settings/content-restrictions/domains/{domain}', [AdminContentRestrictionController::class, 'updateDomain'])->middleware('admin:settings.manage')->name('settings.content-restrictions.domains.update');
    Route::patch('/settings/content-restrictions/domains/{domain}/toggle', [AdminContentRestrictionController::class, 'toggleDomain'])->middleware('admin:settings.manage')->name('settings.content-restrictions.domains.toggle');
    Route::delete('/settings/content-restrictions/domains/{domain}', [AdminContentRestrictionController::class, 'destroyDomain'])->middleware('admin:settings.manage')->name('settings.content-restrictions.domains.destroy');
    Route::post('/settings/content-restrictions/domains/import', [AdminContentRestrictionController::class, 'bulkImport'])->middleware('admin:settings.manage')->name('settings.content-restrictions.domains.import');
    Route::get('/settings/content-restrictions/domains/export', [AdminContentRestrictionController::class, 'exportDomains'])->middleware('admin:settings.manage')->name('settings.content-restrictions.domains.export');
    Route::post('/settings/content-restrictions/bulk-toggle', [AdminContentRestrictionController::class, 'bulkToggle'])->middleware('admin:settings.manage')->name('settings.content-restrictions.bulk-toggle');
    Route::post('/settings/content-restrictions/urls', [AdminContentRestrictionController::class, 'storeUrl'])->middleware('admin:settings.manage')->name('settings.content-restrictions.urls.store');
    Route::put('/settings/content-restrictions/urls/{url}', [AdminContentRestrictionController::class, 'updateUrl'])->middleware('admin:settings.manage')->name('settings.content-restrictions.urls.update');
    Route::patch('/settings/content-restrictions/urls/{url}/toggle', [AdminContentRestrictionController::class, 'toggleUrl'])->middleware('admin:settings.manage')->name('settings.content-restrictions.urls.toggle');
    Route::delete('/settings/content-restrictions/urls/{url}', [AdminContentRestrictionController::class, 'destroyUrl'])->middleware('admin:settings.manage')->name('settings.content-restrictions.urls.destroy');
    Route::post('/settings/content-restrictions/keywords', [AdminContentRestrictionController::class, 'storeKeyword'])->middleware('admin:settings.manage')->name('settings.content-restrictions.keywords.store');
    Route::put('/settings/content-restrictions/keywords/{keyword}', [AdminContentRestrictionController::class, 'updateKeyword'])->middleware('admin:settings.manage')->name('settings.content-restrictions.keywords.update');
    Route::patch('/settings/content-restrictions/keywords/{keyword}/toggle', [AdminContentRestrictionController::class, 'toggleKeyword'])->middleware('admin:settings.manage')->name('settings.content-restrictions.keywords.toggle');
    Route::delete('/settings/content-restrictions/keywords/{keyword}', [AdminContentRestrictionController::class, 'destroyKeyword'])->middleware('admin:settings.manage')->name('settings.content-restrictions.keywords.destroy');
    Route::get('/settings/content-restrictions/logs/export', [AdminContentRestrictionController::class, 'exportLogs'])->middleware('admin:settings.manage')->name('settings.content-restrictions.logs.export');
    Route::get('/content/email-templates', [AdminEmailController::class, 'index'])->middleware('admin:content.manage')->name('content.email-templates');
    Route::put('/content/email-templates/{template}', [AdminEmailController::class, 'updateTemplate'])->middleware('admin:content.manage')->name('content.email-templates.update');
    Route::post('/content/email-templates/{template}/duplicate', [AdminEmailController::class, 'duplicateTemplate'])->middleware('admin:content.manage')->name('content.email-templates.duplicate');
    Route::delete('/content/email-templates/{template}', [AdminEmailController::class, 'destroyTemplate'])->middleware('admin:content.manage')->name('content.email-templates.destroy');
    Route::post('/content/email-templates/{key}/restore', [AdminEmailController::class, 'restoreTemplate'])->middleware('admin:content.manage')->name('content.email-templates.restore');
    Route::post('/content/email-templates/test', [AdminEmailController::class, 'sendTest'])->middleware('admin:content.manage')->name('content.email-templates.test');
    Route::post('/content/email-logs/{log}/retry', [AdminEmailController::class, 'retryLog'])->middleware('admin:content.manage')->name('content.email-logs.retry');
    Route::get('/content/email-logs/export', [AdminEmailController::class, 'exportLogs'])->middleware('admin:content.manage')->name('content.email-logs.export');
    Route::put('/content/footer/settings', [AdminFooterController::class, 'updateSettings'])->middleware('admin:content.manage')->name('content.footer.settings');
    Route::put('/content/footer/newsletter', [AdminFooterController::class, 'updateNewsletter'])->middleware('admin:content.manage')->name('content.footer.newsletter');
    Route::put('/content/footer/appearance', [AdminFooterController::class, 'updateAppearance'])->middleware('admin:content.manage')->name('content.footer.appearance');
    Route::delete('/content/footer/logo', [AdminFooterController::class, 'removeLogo'])->middleware('admin:content.manage')->name('content.footer.logo.destroy');
    Route::post('/content/footer/sections', [AdminFooterController::class, 'storeSection'])->middleware('admin:content.manage')->name('content.footer.sections.store');
    Route::patch('/content/footer/sections/reorder', [AdminFooterController::class, 'reorderSections'])->middleware('admin:content.manage')->name('content.footer.sections.reorder');
    Route::put('/content/footer/sections/{section}', [AdminFooterController::class, 'updateSection'])->middleware('admin:content.manage')->name('content.footer.sections.update');
    Route::patch('/content/footer/sections/{section}/toggle', [AdminFooterController::class, 'toggleSection'])->middleware('admin:content.manage')->name('content.footer.sections.toggle');
    Route::delete('/content/footer/sections/{section}', [AdminFooterController::class, 'destroySection'])->middleware('admin:content.manage')->name('content.footer.sections.destroy');
    Route::post('/content/footer/links', [AdminFooterController::class, 'storeLink'])->middleware('admin:content.manage')->name('content.footer.links.store');
    Route::put('/content/footer/links/{link}', [AdminFooterController::class, 'updateLink'])->middleware('admin:content.manage')->name('content.footer.links.update');
    Route::patch('/content/footer/links/{link}/toggle', [AdminFooterController::class, 'toggleLink'])->middleware('admin:content.manage')->name('content.footer.links.toggle');
    Route::delete('/content/footer/links/{link}', [AdminFooterController::class, 'destroyLink'])->middleware('admin:content.manage')->name('content.footer.links.destroy');
    Route::patch('/content/footer/sections/{section}/links/reorder', [AdminFooterController::class, 'reorderLinks'])->middleware('admin:content.manage')->name('content.footer.links.reorder');
    Route::post('/content/footer/socials', [AdminFooterController::class, 'storeSocial'])->middleware('admin:content.manage')->name('content.footer.socials.store');
    Route::patch('/content/footer/socials/reorder', [AdminFooterController::class, 'reorderSocials'])->middleware('admin:content.manage')->name('content.footer.socials.reorder');
    Route::put('/content/footer/socials/{social}', [AdminFooterController::class, 'updateSocial'])->middleware('admin:content.manage')->name('content.footer.socials.update');
    Route::patch('/content/footer/socials/{social}/toggle', [AdminFooterController::class, 'toggleSocial'])->middleware('admin:content.manage')->name('content.footer.socials.toggle');
    Route::delete('/content/footer/socials/{social}', [AdminFooterController::class, 'destroySocial'])->middleware('admin:content.manage')->name('content.footer.socials.destroy');
    Route::post('/content/footer/sections/bulk', AdminBulkActionController::class)->defaults('resource', 'footer-sections')->middleware('admin:content.manage')->name('content.footer.sections.bulk');
    Route::post('/content/footer/socials/bulk', AdminBulkActionController::class)->defaults('resource', 'footer-socials')->middleware('admin:content.manage')->name('content.footer.socials.bulk');
    Route::post('/content/trusted-statistics/bulk', AdminBulkActionController::class)->defaults('resource', 'statistics')->middleware('admin:content.manage')->name('content.trusted-statistics.bulk');

    Route::get('/ratings', [AdminRatingController::class, 'index'])->middleware('admin:content.manage')->name('ratings.index');
    Route::get('/ratings/export', [AdminRatingController::class, 'export'])->middleware('admin:content.manage')->name('ratings.export');
    Route::get('/ratings/{rating}', [AdminRatingController::class, 'show'])->middleware('admin:content.manage')->name('ratings.show');
    Route::put('/ratings/settings', [AdminRatingController::class, 'updateSettings'])->middleware('admin:content.manage')->name('ratings.settings.update');
    Route::patch('/ratings/{rating}/approve', [AdminRatingController::class, 'approve'])->middleware('admin:content.manage')->name('ratings.approve');
    Route::patch('/ratings/{rating}/flag', [AdminRatingController::class, 'flag'])->middleware('admin:content.manage')->name('ratings.flag');
    Route::post('/ratings/bulk', [AdminRatingController::class, 'bulk'])->middleware('admin:content.manage')->name('ratings.bulk');
    Route::delete('/ratings/{rating}', [AdminRatingController::class, 'destroy'])->middleware('admin:content.manage')->name('ratings.destroy');
});
