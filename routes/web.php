<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Agency\DashboardController as AgencyDashboardController;
use App\Http\Controllers\Agent;
use App\Http\Controllers\Contractor;
use App\Http\Controllers\Landlord;
use App\Http\Controllers\Tenant;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ContractorController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\EnsureRoleEnabled;
use App\Http\Controllers\Public\AdviceController;
use App\Http\Controllers\Public\AgencyController;
use App\Http\Controllers\Public\CalculatorController;
use App\Http\Controllers\Public\DemoRequestController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\InquiryController;
use App\Http\Controllers\Public\TourRequestController;
use App\Http\Controllers\Public\LegalController;
use App\Http\Controllers\Public\ListingController;
use Illuminate\Support\Facades\Route;

// Agency websites ({subdomain}.propertybasket.co.za / custom domains). Must be
// registered first: their host-constrained routes reuse portal paths like /properties.
require __DIR__.'/sites.php';

// Installable app + service worker (web push alerts while the site is closed).
Route::get('manifest.webmanifest', [\App\Http\Controllers\PushController::class, 'manifest'])->name('pwa.manifest');
Route::get('sw.js', [\App\Http\Controllers\PushController::class, 'serviceWorker'])->name('pwa.sw');

// Public property portal — switched off per site with PUBLIC_SITE=false (careline),
// which redirects these pages to the login screen.
Route::middleware(\App\Http\Middleware\EnsurePublicSite::class)->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/properties', [ListingController::class, 'index'])->name('properties.index');
    Route::get('/properties/{slug}', [ListingController::class, 'show'])->name('properties.show');
    Route::post('/inquiries', [InquiryController::class, 'store'])->name('inquiries.store');
    Route::post('/tour-requests', [TourRequestController::class, 'store'])->name('tour-requests.store');
    Route::middleware(EnsureRoleEnabled::class . ':agency_admin')->group(function () {
        Route::get('/agencies', [AgencyController::class, 'index'])->name('agencies.index');
        Route::get('/agencies/{slug}', [AgencyController::class, 'show'])->name('agencies.show');
    });
    Route::get('/advice', [AdviceController::class, 'index'])->name('advice.index');
    Route::get('/advice/{slug}', [AdviceController::class, 'show'])->name('advice.show');
    Route::get('/calculator', CalculatorController::class)->name('calculator');
    Route::post('/demos', [DemoRequestController::class, 'store'])->name('demos.store');

    // Marketing overview — serves the self-contained landing page (workflow videos embedded).
    Route::get('/overview', function () {
        abort_unless(is_file(public_path('property-basket-overview.html')), 404);
        return response()->file(public_path('property-basket-overview.html'));
    })->name('overview');

    // How-to / help centre — self-contained tutorial page.
    Route::get('/how-to', function () {
        abort_unless(is_file(public_path('how-to.html')), 404);
        return response()->file(public_path('how-to.html'));
    })->name('how-to');
});

// Agency listing packs shared by agents (always the current version).
Route::get('/docs/{token}/{category}', [\App\Http\Controllers\AgencyDocumentsController::class, 'shared'])->middleware('throttle:60,1')->name('documents.shared');

// Self-service rental application (link sent by an agent; no account needed).
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/apply/{token}', [\App\Http\Controllers\Public\RentalApplicationController::class, 'show'])->name('apply.show');
    Route::post('/apply/{token}/save', [\App\Http\Controllers\Public\RentalApplicationController::class, 'save'])->name('apply.save');
    Route::post('/apply/{token}/documents', [\App\Http\Controllers\Public\RentalApplicationController::class, 'upload'])->name('apply.upload');
    Route::delete('/apply/{token}/documents/{document}', [\App\Http\Controllers\Public\RentalApplicationController::class, 'removeDocument'])->name('apply.documents.destroy');
    Route::post('/apply/{token}/submit', [\App\Http\Controllers\Public\RentalApplicationController::class, 'submit'])->name('apply.submit');
});

Route::get('/privacy-policy',         [LegalController::class, 'privacyPolicy'])->name('legal.privacy');
Route::get('/privacy-portal',         [LegalController::class, 'privacyPortal'])->name('legal.privacyPortal');
Route::post('/privacy-portal',        [LegalController::class, 'submitPrivacyRequest'])->name('legal.privacyPortal.submit');
Route::get('/terms-and-conditions',   [LegalController::class, 'termsAndConditions'])->name('legal.terms');

// Paystack webhook (no auth, no CSRF — verified via HMAC signature)
Route::post('/webhooks/paystack', [\App\Http\Controllers\Payments\PaystackController::class, 'webhook'])
    ->name('webhooks.paystack');

// Paystack browser callback (after user returns from hosted checkout)
Route::get('/payments/paystack/callback', [\App\Http\Controllers\Payments\PaystackController::class, 'callback'])
    ->middleware('auth')
    ->name('payments.paystack.callback');

// Guest auth
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store']);

    Route::get('invite/{token}', [InvitationController::class, 'show'])->name('invite.show');
    Route::post('invite/{token}', [InvitationController::class, 'accept'])->name('invite.accept');

    // Password reset (forgot password → emailed link → set new password)
    Route::get('forgot-password',        [\App\Http\Controllers\Auth\PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password',       [\App\Http\Controllers\Auth\PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('reset-password/{token}', [\App\Http\Controllers\Auth\NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password',        [\App\Http\Controllers\Auth\NewPasswordController::class, 'store'])->name('password.store');
});

// Authenticated
Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('contractors', [ContractorController::class, 'index'])->name('contractors.index');

    Route::post('notifications/{id}/read', [\App\Http\Controllers\NotificationsController::class, 'markRead'])->name('notifications.read');
    // Web push: switch alerts on/off for this browser.
    Route::get('push/key', [\App\Http\Controllers\PushController::class, 'key'])->name('push.key');
    Route::post('push/subscriptions', [\App\Http\Controllers\PushController::class, 'store'])->middleware('throttle:30,1')->name('push.subscribe');
    Route::delete('push/subscriptions', [\App\Http\Controllers\PushController::class, 'destroy'])->name('push.unsubscribe');
    Route::post('push/test', [\App\Http\Controllers\PushController::class, 'test'])->middleware('throttle:6,1')->name('push.test');
    Route::post('notifications/read-all',  [\App\Http\Controllers\NotificationsController::class, 'markAllRead'])->name('notifications.read-all');

    // Property owners' signed mandates: shared by the agency and the listing's agent (checked per mandate).
    Route::get('mandates/{mandate}/document', [\App\Http\Controllers\MandatesController::class, 'document'])->name('mandates.document');
    Route::post('mandates/{mandate}', [\App\Http\Controllers\MandatesController::class, 'update'])->name('mandates.update');

    // Settings → Appearance (every dashboard role): accent colour + custom logo.
    Route::post('settings/appearance', [\App\Http\Controllers\AppearanceController::class, 'updateAccent'])->name('appearance.accent');
    Route::post('settings/logo',       [\App\Http\Controllers\AppearanceController::class, 'uploadLogo'])->name('appearance.logo');
    Route::delete('settings/logo',     [\App\Http\Controllers\AppearanceController::class, 'destroyLogo'])->name('appearance.logo.destroy');

    // Subscription paywall (agencies & landlords). Reachable while unsubscribed —
    // must NOT sit behind the `subscribed` gate or it would loop.
    Route::get('billing/select',   [\App\Http\Controllers\Billing\SubscriptionController::class, 'select'])->name('billing.select');
    Route::post('billing/checkout',[\App\Http\Controllers\Billing\SubscriptionController::class, 'checkout'])->name('billing.checkout');
    Route::post('billing/promo',   [\App\Http\Controllers\Billing\SubscriptionController::class, 'applyPromo'])->name('billing.promo');
    Route::get('billing/callback', [\App\Http\Controllers\Billing\SubscriptionController::class, 'callback'])->name('billing.callback');

    Route::prefix('agency')->name('agency.')->middleware([EnsureRoleEnabled::class . ':agency_admin', 'agency_admin', 'subscribed'])->group(function () {
        Route::get('/', [AgencyDashboardController::class, 'overview'])->name('overview');
        Route::get('help', [\App\Http\Controllers\HelpController::class, 'agency'])->name('help');

        Route::get('agents', [\App\Http\Controllers\Agency\AgentsController::class, 'index'])->name('agents.index');
        Route::post('agents/invite', [\App\Http\Controllers\Agency\AgentsController::class, 'invite'])->name('agents.invite');
        Route::delete('agents/{agencyAgent}', [\App\Http\Controllers\Agency\AgentsController::class, 'destroy'])->name('agents.destroy');

        Route::get('tenants', [\App\Http\Controllers\Agency\TenantsController::class, 'index'])->name('tenants.index');
        // Tenants → Applications: self-service rental application links.
        Route::post('tenants/applications', [\App\Http\Controllers\RentalApplicationsController::class, 'store'])->name('applications.store');
        Route::post('tenants/applications/{application}/send', [\App\Http\Controllers\RentalApplicationsController::class, 'send'])->name('applications.send');
        Route::patch('tenants/applications/{application}', [\App\Http\Controllers\RentalApplicationsController::class, 'decide'])->name('applications.decide');
        Route::post('tenants/applications/{application}/lease', [\App\Http\Controllers\RentalApplicationsController::class, 'createLease'])->middleware('agency_ffc')->name('applications.lease');
        Route::delete('tenants/applications/{application}', [\App\Http\Controllers\RentalApplicationsController::class, 'destroy'])->name('applications.destroy');
        Route::get('tenants/applications/{application}/documents/{document}', [\App\Http\Controllers\RentalApplicationsController::class, 'document'])->name('applications.document');
        Route::post('tenants/{lease}/deposit-received', [\App\Http\Controllers\Agency\TenantsController::class, 'markDepositReceived'])->name('tenants.deposit-received');

        Route::get('contractors',  [\App\Http\Controllers\Agency\ContractorsController::class, 'index'])->name('contractors.index');
        Route::post('contractors', [\App\Http\Controllers\Agency\ContractorsController::class, 'store'])->name('contractors.store');

        Route::get('trust-account',   [\App\Http\Controllers\Agency\TrustAccountController::class, 'show'])->name('trust-account.show');
        Route::patch('trust-account', [\App\Http\Controllers\Agency\TrustAccountController::class, 'update'])->name('trust-account.update');

        Route::get('compliance',              [\App\Http\Controllers\Agency\EaabController::class, 'show'])->name('compliance.show');
        Route::post('compliance',             [\App\Http\Controllers\Agency\EaabController::class, 'update'])->name('compliance.update');
        Route::get('compliance/certificate',  [\App\Http\Controllers\Agency\EaabController::class, 'certificate'])->name('compliance.certificate');

        Route::get('billing',         [\App\Http\Controllers\Agency\BillingController::class, 'show'])->name('billing.show');
        Route::post('billing/switch', [\App\Http\Controllers\Agency\BillingController::class, 'switch'])->name('billing.switch');

        Route::get('maintenance',                         [\App\Http\Controllers\Agency\MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::post('maintenance/{maintenanceRequest}/assign',      [\App\Http\Controllers\Agency\MaintenanceController::class, 'assign'])->name('maintenance.assign');
        Route::post('maintenance/{maintenanceRequest}/marketplace', [\App\Http\Controllers\Agency\MaintenanceController::class, 'marketplace'])->name('maintenance.marketplace');
        Route::post('maintenance/{maintenanceRequest}/rate',        [\App\Http\Controllers\Agency\MaintenanceController::class, 'rate'])->name('maintenance.rate');
        Route::get('maintenance/quotes',                  [\App\Http\Controllers\Agency\QuotesController::class, 'index'])->name('maintenance.quotes.index');
        Route::post('maintenance/quotes/{quote}/accept',  [\App\Http\Controllers\Agency\QuotesController::class, 'accept'])->name('maintenance.quotes.accept');
        Route::post('maintenance/quotes/{quote}/reject',  [\App\Http\Controllers\Agency\QuotesController::class, 'reject'])->name('maintenance.quotes.reject');
        Route::post('maintenance/quotes/{quote}/send-to-owner', [\App\Http\Controllers\Agency\QuotesController::class, 'sendToOwner'])->name('maintenance.quotes.owner');

        Route::get('commissions', [\App\Http\Controllers\Agency\CommissionController::class, 'index'])->name('commissions.index');
        Route::post('commissions/approve', [\App\Http\Controllers\Agency\CommissionController::class, 'approve'])->name('commissions.approve');
        Route::post('commissions/payout', [\App\Http\Controllers\Agency\CommissionController::class, 'runPayout'])->name('commissions.payout');
        Route::get('commissions/batches/{batch}/eft.csv', [\App\Http\Controllers\Agency\CommissionController::class, 'eftFile'])->name('commissions.batches.eft');
        Route::post('commissions/batches/{batch}/paid', [\App\Http\Controllers\Agency\CommissionController::class, 'markBatchPaid'])->name('commissions.batches.paid');
        Route::post('commissions/batches/{batch}/release', [\App\Http\Controllers\Agency\CommissionController::class, 'releaseBatch'])->name('commissions.batches.release');
        Route::post('payouts/investec', [\App\Http\Controllers\Agency\InvestecController::class, 'connect'])->name('payouts.investec.connect');
        Route::delete('payouts/investec', [\App\Http\Controllers\Agency\InvestecController::class, 'disconnect'])->name('payouts.investec.disconnect');
        Route::get('payouts/investec/agents', [\App\Http\Controllers\Agency\InvestecController::class, 'agents'])->name('payouts.investec.agents');
        Route::post('payouts/bank-link', [\App\Http\Controllers\Agency\BankLinkController::class, 'request'])->name('payouts.bank-link.request');
        Route::delete('payouts/bank-link', [\App\Http\Controllers\Agency\BankLinkController::class, 'cancel'])->name('payouts.bank-link.cancel');
        Route::post('commissions/invoices/{invoice}/pay', [\App\Http\Controllers\Agency\CommissionController::class, 'payInvoice'])->name('commissions.invoices.pay');
        Route::post('commissions/rates', [\App\Http\Controllers\Agency\CommissionController::class, 'updateRates'])->name('commissions.rates');

        Route::get('landlords',  [\App\Http\Controllers\Agency\LandlordsController::class, 'index'])->name('landlords.index');
        Route::post('landlords', [\App\Http\Controllers\Agency\LandlordsController::class, 'storeLandlord'])->name('landlords.store');
        Route::patch('landlords/{managedLandlord}',  [\App\Http\Controllers\Agency\LandlordsController::class, 'updateLandlord'])->name('landlords.update');
        Route::delete('landlords/{managedLandlord}', [\App\Http\Controllers\Agency\LandlordsController::class, 'destroyLandlord'])->name('landlords.destroy');
        Route::post('landlords/link-property',        [\App\Http\Controllers\Agency\LandlordsController::class, 'linkProperty'])->name('landlords.link');
        Route::post('landlords/properties/{listing}/unlink', [\App\Http\Controllers\Agency\LandlordsController::class, 'unlinkProperty'])->name('landlords.unlink');
        Route::post('landlords/run-payout',           [\App\Http\Controllers\Agency\LandlordsController::class, 'runMonthlyPayout'])->name('landlords.payout');
        Route::post('landlords/{managedLandlord}/verify-bank', [\App\Http\Controllers\Agency\LandlordsController::class, 'verifyBank'])->name('landlords.verify-bank');
        Route::get('landlords/{managedLandlord}/bank-letter',  [\App\Http\Controllers\Agency\LandlordsController::class, 'bankLetter'])->name('landlords.bank-letter');

        // Generated agency website ({subdomain}.propertybasket.co.za) — served by routes/sites.php.
        Route::middleware(\App\Http\Middleware\EnsureAgencySitesEnabled::class)->group(function () {
            Route::get('website',                 [\App\Http\Controllers\Agency\WebsiteController::class, 'show'])->name('website.show');
            Route::post('website',                [\App\Http\Controllers\Agency\WebsiteController::class, 'update'])->name('website.update');
            Route::post('website/images',         [\App\Http\Controllers\Agency\WebsiteController::class, 'uploadImage'])->name('website.images.upload');
            Route::post('website/images/remove',  [\App\Http\Controllers\Agency\WebsiteController::class, 'removeImage'])->name('website.images.remove');
            Route::post('website/publish',        [\App\Http\Controllers\Agency\WebsiteController::class, 'publish'])->name('website.publish');
            Route::post('website/domain',         [\App\Http\Controllers\Agency\WebsiteController::class, 'saveDomain'])->name('website.domain');
            Route::post('website/domain/verify',  [\App\Http\Controllers\Agency\WebsiteController::class, 'verifyDomain'])->name('website.domain.verify');
            Route::patch('website/agents/{agencyAgent}', [\App\Http\Controllers\Agency\WebsiteController::class, 'updateAgent'])->name('website.agents.update');
        });

        Route::get('settings', [\App\Http\Controllers\Agency\SettingsController::class, 'show'])->name('settings.show');
        Route::match(['post', 'patch'], 'settings', [\App\Http\Controllers\Agency\SettingsController::class, 'update'])->name('settings.update');

        // CRM — read-only view over every agent's farming, outreach and pipeline.
        Route::get('crm',          [\App\Http\Controllers\Agency\CrmController::class, 'overview'])->name('crm.overview');
        Route::get('crm/farming',  [\App\Http\Controllers\Agency\CrmController::class, 'farming'])->name('crm.farming');
        Route::get('crm/schemes/{scheme}/export', [\App\Http\Controllers\Agency\CrmController::class, 'exportProspects'])->name('crm.schemes.export');
        Route::get('crm/pipeline', [\App\Http\Controllers\Agency\PipelineController::class, 'index'])->name('pipeline.index');
        Route::get('crm/whatsapp', [\App\Http\Controllers\Agency\CrmController::class, 'whatsapp'])->name('crm.whatsapp');
        Route::redirect('pipeline', '/agency/crm/pipeline')->name('pipeline.legacy');
        Route::post('pipeline/leads/{inquiry}/register', [\App\Http\Controllers\Agency\PipelineController::class, 'register'])->name('pipeline.leads.register');

        Route::get('listings', [\App\Http\Controllers\Agency\ListingsAllocationController::class, 'index'])->name('listings.index');
        Route::get('listings/create', [\App\Http\Controllers\Agency\ListingsController::class, 'create'])->name('listings.create');
        // Import listings from another CRM's export (Entegral, Prop Data, spreadsheet).
        Route::get('listings/import', [\App\Http\Controllers\Agency\ListingImportController::class, 'index'])->name('listings.import');

        Route::middleware('agency_ffc')->group(function () {
            Route::post('listings/import', [\App\Http\Controllers\Agency\ListingImportController::class, 'store'])->middleware('throttle:120,1')->name('listings.import.store');
            Route::post('listings/import/publish', [\App\Http\Controllers\Agency\ListingImportController::class, 'publish'])->name('listings.import.publish');
            Route::post('listings/import/discard', [\App\Http\Controllers\Agency\ListingImportController::class, 'discard'])->name('listings.import.discard');
            Route::post('listings/import/{listing}/photo', [\App\Http\Controllers\Agency\ListingImportController::class, 'photo'])->middleware('throttle:600,1')->name('listings.import.photo');
            Route::post('listings', [\App\Http\Controllers\Agency\ListingsController::class, 'store'])->name('listings.store');
            Route::post('listings/{listing}/assign', [\App\Http\Controllers\Agency\ListingsAllocationController::class, 'assignListing'])->name('listings.assign');
            Route::post('listings/{listing}/auto-assign', [\App\Http\Controllers\Agency\ListingsAllocationController::class, 'autoAssignListing'])->name('listings.auto-assign');
            Route::post('leads/{inquiry}/reassign', [\App\Http\Controllers\Agency\ListingsAllocationController::class, 'reassignLead'])->name('leads.reassign');
        });

        Route::get('reports', [\App\Http\Controllers\Agency\ReportsController::class, 'index'])->name('reports.index');

        // Messages → Email: the user's own mailbox (POP3/IMAP + SMTP).
        Route::get('messages/email', [\App\Http\Controllers\EmailController::class, 'index'])->name('email.index');
        Route::post('messages/email/account', [\App\Http\Controllers\EmailController::class, 'connect'])->name('email.connect');
        Route::delete('messages/email/account', [\App\Http\Controllers\EmailController::class, 'disconnect'])->name('email.disconnect');
        Route::post('messages/email/sync', [\App\Http\Controllers\EmailController::class, 'sync'])->name('email.sync');
        Route::post('messages/email/send', [\App\Http\Controllers\EmailController::class, 'send'])->name('email.send');
        Route::get('messages', [\App\Http\Controllers\Agency\MessagesController::class, 'index'])->name('messages.index');
        Route::post('messages/{conversation}', [\App\Http\Controllers\Agency\MessagesController::class, 'store'])->name('messages.store');
        Route::post('messages-broadcast', [\App\Http\Controllers\Agency\MessagesController::class, 'broadcast'])->name('messages.broadcast');
        // Documentation: lease agreement + listing packs (versioned).
        Route::get('documents', [\App\Http\Controllers\AgencyDocumentsController::class, 'index'])->name('documents.index');
        Route::post('documents', [\App\Http\Controllers\AgencyDocumentsController::class, 'store'])->name('documents.store');
        Route::get('documents/{document}', [\App\Http\Controllers\AgencyDocumentsController::class, 'show'])->name('documents.show');
        Route::post('documents/{document}/restore', [\App\Http\Controllers\AgencyDocumentsController::class, 'restore'])->name('documents.restore');
        Route::delete('documents/{document}', [\App\Http\Controllers\AgencyDocumentsController::class, 'destroy'])->name('documents.destroy');
    });

    Route::prefix('agent')->name('agent.')->middleware([EnsureRoleEnabled::class . ':agent', 'ffc'])->group(function () {
        Route::get('ffc',         [Agent\FfcController::class, 'index'])->name('ffc.index');
        Route::post('ffc',        [Agent\FfcController::class, 'update'])->name('ffc.update');
        Route::get('ffc/certificate', [Agent\FfcController::class, 'certificate'])->name('ffc.certificate');
        Route::get('/',           [Agent\DashboardController::class, 'overview'])->name('overview');
        Route::get('help',        [\App\Http\Controllers\HelpController::class, 'agent'])->name('help');
        // CRM — outreach overview, property farming tracker, pipeline.
        Route::get('crm',         [Agent\CrmController::class, 'overview'])->name('crm.overview');
        Route::get('crm/farming', [Agent\CrmController::class, 'farming'])->name('crm.farming');
        Route::post('crm/regions', [Agent\CrmController::class, 'storeRegion'])->name('crm.regions.store');
        Route::post('crm/suburbs', [Agent\CrmController::class, 'storeSuburb'])->name('crm.suburbs.store');
        Route::post('crm/schemes', [Agent\CrmController::class, 'storeScheme'])->name('crm.schemes.store');
        Route::patch('crm/schemes/{scheme}', [Agent\CrmController::class, 'updateScheme'])->name('crm.schemes.update');
        Route::delete('crm/schemes/{scheme}', [Agent\CrmController::class, 'destroyScheme'])->name('crm.schemes.destroy');
        Route::post('crm/schemes/{scheme}/prospects', [Agent\CrmController::class, 'storeProspect'])->name('crm.prospects.store');
        Route::post('crm/schemes/{scheme}/import', [Agent\CrmController::class, 'importProspects'])->name('crm.prospects.import');
        Route::get('crm/schemes/{scheme}/export', [Agent\CrmController::class, 'exportProspects'])->name('crm.prospects.export');
        Route::patch('crm/prospects/{prospect}', [Agent\CrmController::class, 'updateProspect'])->name('crm.prospects.update');
        Route::patch('crm/prospects/{prospect}/status', [Agent\CrmController::class, 'updateProspectStatus'])->name('crm.prospects.status');
        Route::delete('crm/prospects/{prospect}', [Agent\CrmController::class, 'destroyProspect'])->name('crm.prospects.destroy');
        Route::post('crm/prospects/{prospect}/pipeline', [Agent\CrmController::class, 'sendToPipeline'])->name('crm.prospects.pipeline');
        Route::post('crm/activities', [Agent\CrmController::class, 'storeActivity'])->name('crm.activities.store');
        Route::delete('crm/activities/{activity}', [Agent\CrmController::class, 'destroyActivity'])->name('crm.activities.destroy');
        Route::get('crm/pipeline', [Agent\PipelineController::class, 'index'])->name('pipeline.index');
        // CRM → WhatsApp: the agent's own WhatsApp Business (Cloud API) number.
        Route::get('crm/whatsapp', [Agent\WhatsAppController::class, 'index'])->name('crm.whatsapp');
        Route::post('crm/whatsapp/account', [Agent\WhatsAppController::class, 'connect'])->name('crm.whatsapp.connect');
        Route::post('crm/whatsapp/embedded', [Agent\WhatsAppController::class, 'connectEmbedded'])->middleware('throttle:10,1')->name('crm.whatsapp.embedded');
        Route::delete('crm/whatsapp/account', [Agent\WhatsAppController::class, 'disconnect'])->name('crm.whatsapp.disconnect');
        Route::post('crm/whatsapp/schedule', [Agent\WhatsAppController::class, 'updateSchedule'])->name('crm.whatsapp.schedule');
        Route::post('crm/whatsapp/templates/sync', [Agent\WhatsAppController::class, 'syncTemplates'])->name('crm.whatsapp.templates.sync');
        Route::post('crm/whatsapp/templates', [Agent\WhatsAppController::class, 'storeTemplate'])->name('crm.whatsapp.templates.store');
        Route::get('crm/whatsapp/campaigns/new', [Agent\WhatsAppController::class, 'createCampaign'])->name('crm.whatsapp.campaigns.create');
        Route::post('crm/whatsapp/campaigns', [Agent\WhatsAppController::class, 'storeCampaign'])->name('crm.whatsapp.campaigns.store');
        Route::get('crm/whatsapp/campaigns/{campaign}', [Agent\WhatsAppController::class, 'showCampaign'])->name('crm.whatsapp.campaigns.show');
        Route::post('crm/whatsapp/campaigns/{campaign}/pause', [Agent\WhatsAppController::class, 'pauseCampaign'])->name('crm.whatsapp.campaigns.pause');
        Route::post('crm/whatsapp/campaigns/{campaign}/resume', [Agent\WhatsAppController::class, 'resumeCampaign'])->name('crm.whatsapp.campaigns.resume');
        Route::post('crm/whatsapp/campaigns/{campaign}/cancel', [Agent\WhatsAppController::class, 'cancelCampaign'])->name('crm.whatsapp.campaigns.cancel');
        Route::get('crm/whatsapp/chat', [Agent\WhatsAppController::class, 'chat'])->name('crm.whatsapp.chat');
        Route::post('crm/whatsapp/chat', [Agent\WhatsAppController::class, 'reply'])->name('crm.whatsapp.reply');
        Route::post('crm/whatsapp/chat/template', [Agent\WhatsAppController::class, 'sendChatTemplate'])->name('crm.whatsapp.chat.template');
        Route::get('crm/whatsapp/media/{message}', [Agent\WhatsAppController::class, 'media'])->name('crm.whatsapp.media');
        Route::post('crm/whatsapp/catalogues', [Agent\WhatsAppController::class, 'storeCatalogue'])->name('crm.whatsapp.catalogues.store');
        Route::delete('crm/whatsapp/catalogues/{catalogue}', [Agent\WhatsAppController::class, 'destroyCatalogue'])->name('crm.whatsapp.catalogues.destroy');
        Route::get('crm/whatsapp/catalogues/{catalogue}/file', [Agent\WhatsAppController::class, 'catalogueFile'])->name('crm.whatsapp.catalogues.file');
        Route::redirect('pipeline', '/agent/crm/pipeline')->name('pipeline.legacy');
        Route::post('pipeline/leads', [Agent\PipelineController::class, 'storeLead'])->name('pipeline.leads.store');
        Route::patch('pipeline/leads/{inquiry}/status', [Agent\PipelineController::class, 'updateLeadStatus'])->name('pipeline.leads.status');
        Route::patch('pipeline/leads/{inquiry}/viewing', [Agent\PipelineController::class, 'scheduleViewing'])->name('pipeline.leads.viewing');
        Route::get('listings',    [Agent\ListingsController::class,  'index'])->name('listings.index');
        Route::get('listings/create', [Agent\ListingsController::class, 'create'])->name('listings.create');
        Route::get('listings/{listing}/edit', [Agent\ListingsController::class, 'edit'])->name('listings.edit');
        Route::delete('listings/{listing}', [Agent\ListingsController::class, 'destroy'])->name('listings.destroy');

        Route::middleware('agency_ffc')->group(function () {
            Route::post('listings',                          [Agent\ListingsController::class, 'store'])->name('listings.store');
            Route::post('listings/{listing}',                [Agent\ListingsController::class, 'update'])->name('listings.update');
            Route::post('listings/{listing}/invite-tenant',  [Agent\ListingsController::class, 'inviteTenant'])->name('listings.invite-tenant');
            Route::post('listings/{listing}/reactivate',     [Agent\ListingsController::class, 'reactivate'])->name('listings.reactivate');
            Route::post('listings/{listing}/mark-sold',      [Agent\ListingsController::class, 'markSold'])->name('listings.mark-sold');
            Route::post('listings/{listing}/mark-leased',    [Agent\ListingsController::class, 'markLeased'])->name('listings.mark-leased');
        });
        Route::get('viewings',    [Agent\ViewingsController::class,  'index'])->name('viewings.index');
        Route::post('viewings',   [Agent\ViewingsController::class,  'store'])->name('viewings.store');
        Route::post('viewings/reminders',              [Agent\ViewingsController::class, 'storeReminder'])->name('viewings.reminders.store');
        Route::patch('viewings/reminders/{reminder}',  [Agent\ViewingsController::class, 'toggleReminder'])->name('viewings.reminders.toggle');
        Route::delete('viewings/reminders/{reminder}', [Agent\ViewingsController::class, 'destroyReminder'])->name('viewings.reminders.destroy');
        Route::get('maintenance', [Agent\MaintenanceController::class, 'index'])->name('maintenance.index');

        Route::get('inspections', [Agent\InspectionsController::class, 'index'])->name('inspections.index');
        Route::get('inspections/create', [Agent\InspectionsController::class, 'create'])->name('inspections.create');
        Route::post('inspections', [Agent\InspectionsController::class, 'store'])->name('inspections.store');
        Route::get('inspections/{inspection}', [Agent\InspectionsController::class, 'show'])->name('inspections.show');
        Route::get('inspections/{inspection}/pdf', [Agent\InspectionsController::class, 'download'])->name('inspections.download');
        // Messages → Email: the user's own mailbox (POP3/IMAP + SMTP).
        Route::get('messages/email', [\App\Http\Controllers\EmailController::class, 'index'])->name('email.index');
        Route::post('messages/email/account', [\App\Http\Controllers\EmailController::class, 'connect'])->name('email.connect');
        Route::delete('messages/email/account', [\App\Http\Controllers\EmailController::class, 'disconnect'])->name('email.disconnect');
        Route::post('messages/email/sync', [\App\Http\Controllers\EmailController::class, 'sync'])->name('email.sync');
        Route::post('messages/email/send', [\App\Http\Controllers\EmailController::class, 'send'])->name('email.send');
        Route::get('messages',    [Agent\MessagesController::class,  'index'])->name('messages.index');
        Route::post('messages/{conversation}', [Agent\MessagesController::class, 'store'])->name('messages.store');
        Route::get('documents', [\App\Http\Controllers\AgencyDocumentsController::class, 'index'])->name('documents.index');
        Route::get('documents/{document}', [\App\Http\Controllers\AgencyDocumentsController::class, 'show'])->name('documents.show');
        Route::get('commission',  [Agent\CommissionController::class, 'index'])->name('commission.index');
        Route::get('analytics',   [Agent\AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('tenants',     [Agent\TenantsController::class,   'index'])->name('tenants.index');
        Route::get('owners',      [Agent\OwnersController::class,    'index'])->name('owners.index');
        // Tenants → Applications: self-service rental application links.
        Route::post('tenants/applications', [\App\Http\Controllers\RentalApplicationsController::class, 'store'])->name('applications.store');
        Route::post('tenants/applications/{application}/send', [\App\Http\Controllers\RentalApplicationsController::class, 'send'])->name('applications.send');
        Route::patch('tenants/applications/{application}', [\App\Http\Controllers\RentalApplicationsController::class, 'decide'])->name('applications.decide');
        Route::post('tenants/applications/{application}/lease', [\App\Http\Controllers\RentalApplicationsController::class, 'createLease'])->middleware('agency_ffc')->name('applications.lease');
        Route::delete('tenants/applications/{application}', [\App\Http\Controllers\RentalApplicationsController::class, 'destroy'])->name('applications.destroy');
        Route::get('tenants/applications/{application}/documents/{document}', [\App\Http\Controllers\RentalApplicationsController::class, 'document'])->name('applications.document');
        Route::get('settings',    [Agent\SettingsController::class,  'index'])->name('settings.index');
        Route::post('settings/profile',       [Agent\SettingsController::class, 'updateProfile'])->name('settings.profile');
        Route::post('settings/password',      [Agent\SettingsController::class, 'updatePassword'])->name('settings.password');
        Route::post('settings/notifications', [Agent\SettingsController::class, 'updateNotifications'])->name('settings.notifications');
        Route::post('settings/banking',       [Agent\SettingsController::class, 'updateBanking'])->name('settings.banking');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/',              [Admin\OverviewController::class,      'index'])->name('overview');
        Route::get('help',           [\App\Http\Controllers\HelpController::class, 'admin'])->name('help');
        Route::get('overview.pdf',   [Admin\OverviewController::class,      'exportPdf'])->name('overview.pdf');
        Route::get('agencies',       [Admin\AgenciesController::class,      'index'])->name('agencies.index')->middleware(EnsureRoleEnabled::class . ':agency_admin');
        Route::get('websites',                        [Admin\WebsitesController::class, 'index'])->name('websites.index')->middleware(\App\Http\Middleware\EnsureAgencySitesEnabled::class);
        Route::post('websites/{website}/mark-live',   [Admin\WebsitesController::class, 'markLive'])->name('websites.mark-live')->middleware(\App\Http\Middleware\EnsureAgencySitesEnabled::class);
        Route::post('websites/{website}/disconnect',  [Admin\WebsitesController::class, 'disconnect'])->name('websites.disconnect')->middleware(\App\Http\Middleware\EnsureAgencySitesEnabled::class);
        Route::post('agencies/{agency}/approve',      [Admin\AgenciesController::class, 'approve'])->name('agencies.approve');
        Route::post('agencies/{agency}/suspend',      [Admin\AgenciesController::class, 'suspend'])->name('agencies.suspend');
        Route::post('agencies/{agency}/reactivate',   [Admin\AgenciesController::class, 'reactivate'])->name('agencies.reactivate');
        Route::post('agencies/{agency}/verify-eaab',  [Admin\AgenciesController::class, 'verifyEaab'])->name('agencies.verifyEaab');
        Route::post('agencies/{agency}/verify-trust', [Admin\AgenciesController::class, 'verifyTrust'])->name('agencies.verifyTrust');
        Route::get('landlords',      [Admin\LandlordsController::class,     'index'])->name('landlords.index');
        Route::post('landlords/{landlord}/verify-fica', [Admin\LandlordsController::class, 'verifyFica'])->name('landlords.verifyFica');
        Route::post('landlords/{landlord}/activate',    [Admin\LandlordsController::class, 'activate'])->name('landlords.activate');
        Route::post('landlords/{landlord}/suspend',     [Admin\LandlordsController::class, 'suspend'])->name('landlords.suspend');
        Route::get('contractors',    [Admin\ContractorsController::class,   'index'])->name('contractors.index');
        Route::post('contractors/{contractor}/verify',   [Admin\ContractorsController::class, 'verifyDocument'])->name('contractors.verify');
        Route::post('contractors/{contractor}/activate', [Admin\ContractorsController::class, 'activate'])->name('contractors.activate');
        Route::post('contractors/{contractor}/suspend',  [Admin\ContractorsController::class, 'suspend'])->name('contractors.suspend');
        Route::get('users',          [Admin\UsersController::class,         'index'])->name('users.index');
        Route::post('users/{user}/activate', [Admin\UsersController::class, 'activate'])->name('users.activate');
        Route::post('users/{user}/suspend',  [Admin\UsersController::class, 'suspend'])->name('users.suspend');
        Route::delete('users/{user}',        [Admin\UsersController::class, 'destroy'])->name('users.destroy');
        Route::get('roles',          [Admin\RolesController::class,         'index'])->name('roles.index');
        Route::post('roles/save',           [Admin\RolesController::class, 'save'])->name('roles.save');
        Route::post('roles/reset',          [Admin\RolesController::class, 'reset'])->name('roles.reset');
        Route::post('roles/new-role',       [Admin\RolesController::class, 'createRole'])->name('roles.createRole');
        Route::delete('roles/{roleKey}',    [Admin\RolesController::class, 'deleteRole'])->name('roles.deleteRole');
        Route::get('subscriptions',  [Admin\SubscriptionsController::class, 'index'])->name('subscriptions.index');
        Route::patch('subscriptions/{key}', [Admin\SubscriptionsController::class, 'update'])->name('subscriptions.update');
        Route::get('promo-codes',                 [Admin\PromoCodesController::class, 'index'])->name('promo-codes.index');
        Route::post('promo-codes',                [Admin\PromoCodesController::class, 'store'])->name('promo-codes.store');
        Route::patch('promo-codes/{promoCode}/toggle', [Admin\PromoCodesController::class, 'toggle'])->name('promo-codes.toggle');
        Route::delete('promo-codes/{promoCode}',  [Admin\PromoCodesController::class, 'destroy'])->name('promo-codes.destroy');
        Route::get('transactions',         [Admin\TransactionsController::class, 'index'])->name('transactions.index');
        Route::get('bank-links',                [Admin\BankLinksController::class, 'index'])->name('bank-links.index');
        Route::patch('bank-links/{link}',       [Admin\BankLinksController::class, 'update'])->name('bank-links.update');
        Route::post('bank-links/{link}/test',   [Admin\BankLinksController::class, 'test'])->name('bank-links.test');
        Route::post('bank-links/{link}/poll',   [Admin\BankLinksController::class, 'poll'])->name('bank-links.poll');
        Route::get('transactions/export',  [Admin\TransactionsController::class, 'export'])->name('transactions.export');
        Route::get('announcements',  [Admin\AnnouncementsController::class, 'index'])->name('announcements.index');
        Route::post('announcements', [Admin\AnnouncementsController::class, 'store'])->name('announcements.store');
        Route::get('settings',       [Admin\SettingsController::class,      'index'])->name('settings.index');
        Route::patch('settings',     [Admin\SettingsController::class,      'update'])->name('settings.update');
        Route::post('settings/reset',[Admin\SettingsController::class,      'reset'])->name('settings.reset');
        Route::get('system',         [Admin\SystemController::class,        'index'])->name('system.index');

        Route::get('blog',                 [Admin\BlogController::class, 'index'])->name('blog.index');
        Route::get('blog/create',          [Admin\BlogController::class, 'create'])->name('blog.create');
        Route::post('blog',                [Admin\BlogController::class, 'store'])->name('blog.store');
        Route::get('blog/{post}/edit',     [Admin\BlogController::class, 'edit'])->name('blog.edit');
        Route::post('blog/{post}',         [Admin\BlogController::class, 'update'])->name('blog.update');
        Route::delete('blog/{post}',       [Admin\BlogController::class, 'destroy'])->name('blog.destroy');
    });

    Route::prefix('contractor')->name('contractor.')->group(function () {
        Route::get('/',           [Contractor\DashboardController::class, 'overview'])->name('overview');
        Route::get('help',        [\App\Http\Controllers\HelpController::class, 'contractor'])->name('help');
        Route::get('requests',    [Contractor\RequestsController::class,  'index'])->name('requests.index');
        Route::post('requests/{maintenanceRequest}/accept',  [Contractor\RequestsController::class, 'accept'])->name('requests.accept');
        Route::post('requests/{maintenanceRequest}/decline', [Contractor\RequestsController::class, 'decline'])->name('requests.decline');
        Route::get('jobs',        [Contractor\JobsController::class,      'index'])->name('jobs.index');
        Route::post('jobs/{maintenanceRequest}/start',    [Contractor\JobsController::class, 'start'])->name('jobs.start');
        Route::post('jobs/{maintenanceRequest}/complete', [Contractor\JobsController::class, 'complete'])->name('jobs.complete');
        Route::get('quotes',      [Contractor\QuotesController::class,    'index'])->name('quotes.index');
        Route::post('quotes',     [Contractor\QuotesController::class,    'store'])->name('quotes.store');
        Route::get('invoices',    [Contractor\InvoicesController::class,  'index'])->name('invoices.index');
        Route::post('invoices',   [Contractor\InvoicesController::class,  'store'])->name('invoices.store');
        Route::get('invoices/{invoice}/pdf', [Contractor\InvoicesController::class, 'download'])->name('invoices.download');
        Route::get('finance',     [Contractor\FinanceController::class,   'index'])->name('finance.index');
        Route::get('messages',    [Contractor\MessagesController::class,  'index'])->name('messages.index');
        Route::post('messages/{conversation}', [Contractor\MessagesController::class, 'store'])->name('messages.store');

        Route::get('settings',                       [Contractor\SettingsController::class, 'show'])->name('settings.show');
        Route::patch('settings/profile',             [Contractor\SettingsController::class, 'updateProfile'])->name('settings.profile.update');
        Route::patch('settings/password',            [Contractor\SettingsController::class, 'updatePassword'])->name('settings.password.update');
        Route::patch('settings/banking',             [Contractor\SettingsController::class, 'updateBanking'])->name('settings.banking.update');
        Route::patch('settings/portfolio',           [Contractor\SettingsController::class, 'updatePortfolio'])->name('settings.portfolio.update');
        Route::post('settings/portfolio/photos',     [Contractor\SettingsController::class, 'uploadPortfolioPhoto'])->name('settings.portfolio.photos.store');
        Route::delete('settings/portfolio/photos/{index}', [Contractor\SettingsController::class, 'deletePortfolioPhoto'])->name('settings.portfolio.photos.destroy')->whereNumber('index');
    });

    Route::prefix('landlord')->name('landlord.')->middleware('subscribed')->group(function () {
            Route::get('/',           [Landlord\DashboardController::class,   'overview'])->name('overview');
            Route::get('properties',  [Landlord\PropertiesController::class,  'index'])->name('properties.index');
            Route::get('listings/create', [Landlord\ListingsController::class, 'create'])->name('listings.create');
            Route::post('listings',  [Landlord\ListingsController::class,    'store'])->name('listings.store');
            Route::get('tenants',     [Landlord\TenantsController::class,     'index'])->name('tenants.index');
            Route::post('listings/{listing}/invite-tenant', [Landlord\TenantsController::class, 'inviteTenant'])->name('listings.invite-tenant');
            Route::post('leases/{lease}/resend-invite',     [Landlord\TenantsController::class, 'resendInvitation'])->name('leases.resend-invite');
            Route::post('leases/{lease}/agreement',         [Landlord\TenantsController::class, 'uploadAgreement'])->name('leases.agreement.upload');
            Route::get('leases/{lease}/agreement',          [Landlord\TenantsController::class, 'showAgreement'])->name('leases.agreement.show');
            Route::delete('leases/{lease}/agreement',       [Landlord\TenantsController::class, 'destroyAgreement'])->name('leases.agreement.destroy');
            Route::get('maintenance', [Landlord\MaintenanceController::class, 'index'])->name('maintenance.index');
            Route::post('maintenance/{maintenanceRequest}/assign', [Landlord\MaintenanceController::class, 'assign'])->name('maintenance.assign');
            Route::post('finance/eft/{eft}/confirm', [Landlord\EftPaymentsController::class, 'confirm'])->name('finance.eft.confirm');
            Route::post('finance/eft/{eft}/reject',  [Landlord\EftPaymentsController::class, 'reject'])->name('finance.eft.reject');
            Route::get('finance/eft/{eft}/proof',    [Landlord\EftPaymentsController::class, 'proof'])->name('finance.eft.proof');
            Route::post('maintenance/{maintenanceRequest}/rate',   [Landlord\MaintenanceController::class, 'rate'])->name('maintenance.rate');
            Route::post('maintenance/quotes/{quote}/accept',       [Landlord\MaintenanceController::class, 'acceptQuote'])->name('maintenance.quotes.accept');
            Route::post('maintenance/quotes/{quote}/reject',       [Landlord\MaintenanceController::class, 'rejectQuote'])->name('maintenance.quotes.reject');
            Route::post('maintenance/invoices/{invoice}/paid',     [Landlord\MaintenanceController::class, 'markInvoicePaid'])->name('maintenance.invoices.paid');
            Route::get('contractors',                 [Landlord\ContractorsController::class, 'index'])->name('contractors.index');
            Route::post('contractors',                [Landlord\ContractorsController::class, 'store'])->name('contractors.store');
            Route::delete('contractors/{contractor}', [Landlord\ContractorsController::class, 'destroy'])->name('contractors.destroy');
            Route::get('finance',     [Landlord\FinanceController::class,     'index'])->name('finance.index');
            Route::get('finance/statement.pdf', [Landlord\FinanceController::class, 'statement'])->name('finance.statement');
            Route::get('messages',    [Landlord\MessagesController::class,    'index'])->name('messages.index');
            Route::post('messages/{conversation}', [Landlord\MessagesController::class, 'store'])->name('messages.store');

            Route::get('settings',          [Landlord\SettingsController::class, 'show'])->name('settings.show');
            Route::get('help',              [\App\Http\Controllers\HelpController::class, 'landlord'])->name('help');
            Route::patch('settings/profile',[Landlord\SettingsController::class, 'updateProfile'])->name('settings.profile');
            Route::patch('settings/banking',[Landlord\SettingsController::class, 'updateBanking'])->name('settings.banking');
            Route::patch('settings/penalties/{lease}', [Landlord\SettingsController::class, 'updatePenalty'])->name('settings.penalties.update');
            Route::post('settings/penalties/charges/{payment}/waive', [Landlord\SettingsController::class, 'waivePenalty'])->name('settings.penalties.waive');
        });

    Route::prefix('tenant')->name('tenant.')->group(function () {
        Route::get('/',            [Tenant\DashboardController::class,   'overview'])->name('overview');
        Route::get('lease',        [Tenant\LeaseController::class,       'index'])->name('lease.index');
        Route::get('lease/agreement.pdf', [Tenant\LeaseController::class, 'agreement'])->name('lease.agreement');
        Route::post('lease/sign',  [Tenant\LeaseController::class,       'sign'])->name('lease.sign');
        Route::get('payments',     [Tenant\PaymentsController::class,    'index'])->name('payments.index');
        Route::get('payments/{payment}/receipt.pdf', [Tenant\PaymentsController::class, 'receipt'])->name('payments.receipt');
        Route::get('payments/statement.pdf',         [Tenant\PaymentsController::class, 'statement'])->name('payments.statement');
        Route::post('payments/pay', [\App\Http\Controllers\Payments\PaystackController::class, 'initialize'])->name('payments.pay');
        Route::post('payments/eft', [Tenant\EftPaymentController::class, 'store'])->name('payments.eft');
        Route::get('maintenance',  [Tenant\MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::post('maintenance', [Tenant\MaintenanceController::class, 'store'])->name('maintenance.store');
        Route::post('maintenance/{maintenanceRequest}/rate', [Tenant\MaintenanceController::class, 'rate'])->name('maintenance.rate');
        Route::get('documents',    [Tenant\DocumentsController::class,   'index'])->name('documents.index');
        Route::get('messages',     [Tenant\MessagesController::class,    'index'])->name('messages.index');
        Route::post('messages/{conversation}', [Tenant\MessagesController::class, 'store'])->name('messages.store');

        Route::post('debit-order',       [Tenant\DebitOrderController::class, 'store'])->name('debit-order.store');
        Route::post('debit-order/cancel',[Tenant\DebitOrderController::class, 'cancel'])->name('debit-order.cancel');

        Route::get('settings',           [Tenant\SettingsController::class, 'show'])->name('settings.show');
        Route::get('help',               [\App\Http\Controllers\HelpController::class, 'tenant'])->name('help');
        Route::patch('settings/profile', [Tenant\SettingsController::class, 'updateProfile'])->name('settings.profile');
        Route::patch('settings/password',[Tenant\SettingsController::class, 'updatePassword'])->name('settings.password');
        Route::patch('settings/banking', [Tenant\SettingsController::class, 'updateBanking'])->name('settings.banking');
    });

    // ── Property Owner portal (owners invited by their agent) ─────────────
    Route::prefix('owner')->name('owner.')->middleware('owner_portal')->group(function () {
        $o = \App\Http\Controllers\Owner\OwnerPortalController::class;
        Route::get('/',                         [$o, 'overview'])->name('overview');
        Route::get('properties',                [$o, 'properties'])->name('properties');
        Route::get('finance',                   [$o, 'finance'])->name('finance');
        Route::post('expenses',                 [$o, 'storeExpense'])->name('expenses.store');
        Route::delete('expenses/{expense}',     [$o, 'destroyExpense'])->name('expenses.destroy');
        Route::get('expenses/{expense}/receipt',[$o, 'expenseReceipt'])->name('expenses.receipt');
        Route::get('statements/{period}.pdf',   [$o, 'statement'])->name('statements');
        Route::get('maintenance',               [$o, 'maintenance'])->name('maintenance');
        Route::post('maintenance/quotes/{quote}/decide', [$o, 'decide'])->middleware('throttle:30,1')->name('quotes.decide');
        Route::post('approval-limit',           [$o, 'updateLimit'])->name('limit');
        Route::get('documents',                 [$o, 'documents'])->name('documents');
        Route::get('leases/{lease}/agreement.pdf',          [$o, 'leaseAgreement'])->name('leases.agreement');
        Route::get('inspections/{inspection}/report.pdf',   [$o, 'inspectionReport'])->name('inspections.report');
        Route::get('banking',                   [$o, 'banking'])->name('banking');
        Route::post('banking',                  [$o, 'updateBanking'])->middleware('throttle:6,1')->name('banking.update');
        Route::get('messages',                  [\App\Http\Controllers\Owner\MessagesController::class, 'index'])->name('messages');
        Route::post('messages/{conversation}',  [\App\Http\Controllers\Owner\MessagesController::class, 'store'])->name('messages.store');
    });

    // Invite a property owner to the portal (their agent or the agency admin).
    Route::post('owners/{managedLandlord}/invite', \App\Http\Controllers\InviteOwnerController::class)->middleware('throttle:10,1')->name('owners.invite');
});

// ---- LOCAL-ONLY: render any notification email as HTML for visual preview.
Route::get('/__email-preview/{notification}', function (string $notification) {
    abort_unless(app()->environment('local'), 404);

    $user = new \App\Models\User();
    $user->id    = 1;
    $user->name  = 'Malwandla Khosa';
    $user->email = 'malwandla@example.com';
    $user->role  = \App\Enums\Role::Agent;

    if ($notification === 'welcome') {
        $notif   = new \App\Notifications\WelcomeUser($user);
        $message = $notif->toMail($user);
    } elseif ($notification === 'inquiryreceived') {
        $listing = new \App\Models\Listing();
        $listing->id    = 1;
        $listing->title = '3 Bedroom Apartment in Sandton Central';
        $listing->slug  = 'sandton-central-3bed';

        $inquiry = new \App\Models\Inquiry();
        $inquiry->id      = 42;
        $inquiry->name    = 'Tshepo Khumalo';
        $inquiry->email   = 'tshepo.khumalo@example.test';
        $inquiry->phone   = '+27 82 345 6789';
        $inquiry->message = 'Hi, I\'m interested in viewing this property. Is it still available? I can come this Saturday morning.';
        $inquiry->setRelation('listing', $listing);

        $notif   = new \App\Notifications\InquiryReceived($inquiry);
        $message = $notif->toMail($user);

    } elseif ($notification === 'userinvited') {
        $invitation = new \App\Models\Invitation();
        $invitation->id         = 1;
        $invitation->email      = 'sipho@sandton-realty.test';
        $invitation->role       = 'agent';
        $invitation->token      = 'preview-token-abc123';
        $invitation->expires_at = now()->addDays(7);
        // Fake the invitedBy relation
        $inviter = new \App\Models\User();
        $inviter->id   = 2;
        $inviter->name = 'Sandton Realty';
        $invitation->setRelation('invitedBy', $inviter);

        $notif   = new \App\Notifications\UserInvited($invitation);
        $message = $notif->toMail($user);
    } else {
        abort(404);
    }

    $markdown = app(\Illuminate\Mail\Markdown::class);

    return $markdown->render($message->markdown ?? 'notifications::email', $message->data());
})->name('__email-preview');
