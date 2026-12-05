<?php

use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\Cod\Http\Controllers\CodController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Customer\Http\Controllers\CustomerPortalController;
use App\Modules\Delivery\Http\Controllers\DeliveryController;
use App\Modules\Fleet\Http\Controllers\FleetController;
use App\Modules\HR\Http\Controllers\HrController;
use App\Modules\Hub\Http\Controllers\BagController;
use App\Modules\Integration\Http\Controllers\IntegrationController;
use App\Modules\Integration\Http\Controllers\PwaSyncController;
use App\Modules\Support\Http\Controllers\SupportTicketController;
use App\Modules\Hub\Http\Controllers\HubController;
use App\Modules\Hub\Http\Controllers\TransferController;
use App\Modules\Identity\Http\Controllers\AuditController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\ContextSwitchController;
use App\Modules\Identity\Http\Controllers\ProfileSecurityController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\UserController;
use App\Modules\Location\Http\Controllers\LocationController;
use App\Modules\Merchant\Http\Controllers\MerchantController;
use App\Modules\Organization\Http\Controllers\BookingSetupController;
use App\Modules\Organization\Http\Controllers\BranchController;
use App\Modules\Organization\Http\Controllers\CompanyController;
use App\Modules\Organization\Http\Controllers\DepartmentController;
use App\Modules\Parcel\Http\Controllers\ParcelController;
use App\Modules\Parcel\Http\Controllers\PublicTrackingController;
use App\Modules\Parcel\Http\Controllers\ScanController;
use App\Modules\Pickup\Http\Controllers\PickupController;
use App\Modules\Pricing\Http\Controllers\PricingController;
use App\Modules\Report\Http\Controllers\DashboardController;
use App\Modules\Report\Http\Controllers\ReportController;
use App\Modules\ReturnExchange\Http\Controllers\ReturnExchangeController;
use App\Modules\Settlement\Http\Controllers\SettlementController;
use App\Modules\System\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'));

Route::get('/offline', [PwaSyncController::class, 'offline'])->name('pwa.offline');
Route::get('/track', [PublicTrackingController::class, 'index'])->name('public.track');
Route::get('/track/{trackingNumber}', [PublicTrackingController::class, 'show'])->name('public.track.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1')->name('login.attempt');
    Route::get('/invitations/{token}', [AuthController::class, 'showAcceptInvitation'])->name('invitation.accept');
    Route::post('/invitations/{token}', [AuthController::class, 'acceptInvitation'])->name('invitation.complete');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/two-factor-challenge', [AuthController::class, 'showTwoFactorChallenge'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [AuthController::class, 'verifyTwoFactorChallenge'])->middleware('throttle:10,1')->name('two-factor.verify');
});

Route::middleware(['auth', 'active', '2fa'])->group(function () {
    Route::get('/profile', [ProfileSecurityController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileSecurityController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [ProfileSecurityController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/2fa/initiate', [ProfileSecurityController::class, 'initiateTwoFactor'])->name('profile.2fa.initiate');
    Route::post('/profile/2fa/confirm', [ProfileSecurityController::class, 'confirmTwoFactor'])->name('profile.2fa.confirm');
    Route::delete('/profile/2fa', [ProfileSecurityController::class, 'disableTwoFactor'])->name('profile.2fa.disable');
    Route::delete('/profile/sessions/{sessionId}', [ProfileSecurityController::class, 'revokeSession'])->name('profile.sessions.revoke');
});

Route::middleware(['auth', 'active', '2fa', 'password.changed'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/context/switch', [ContextSwitchController::class, 'switch'])->name('context.switch');

    Route::get('booking-setup', [BookingSetupController::class, 'index'])->name('booking-setup.index');
    Route::resource('companies', CompanyController::class);
    Route::resource('branches', BranchController::class);
    Route::post('branches/{branch}/assign-users', [BranchController::class, 'assignUsers'])->name('branches.assign-users');
    Route::resource('departments', DepartmentController::class)->except(['show']);

    Route::resource('users', UserController::class);
    Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
    Route::post('users/{user}/resend-invite', [UserController::class, 'resendInvite'])->name('users.resend-invite');

    Route::resource('roles', RoleController::class)->except(['show']);

    Route::get('audit-logs', [AuditController::class, 'auditLogs'])->name('audit-logs.index');
    Route::get('login-histories', [AuditController::class, 'loginHistories'])->name('login-histories.index');

    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

    // Phase 2: Locations & Cascading Geo API
    Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
    Route::post('locations/zones', [LocationController::class, 'storeZone'])->name('locations.zones.store');
    Route::delete('locations/zones/{zone}', [LocationController::class, 'destroyZone'])->name('locations.zones.destroy');
    Route::post('locations/areas', [LocationController::class, 'storeArea'])->name('locations.areas.store');
    Route::get('locations/ajax/districts/{division}', [LocationController::class, 'districts'])->name('locations.ajax.districts');
    Route::get('locations/ajax/upazilas/{district}', [LocationController::class, 'upazilas'])->name('locations.ajax.upazilas');
    Route::get('locations/ajax/areas/{upazila}', [LocationController::class, 'areas'])->name('locations.ajax.areas');

    // Phase 2: Merchants
    Route::resource('merchants', MerchantController::class);
    Route::post('merchants/{merchant}/approve', [MerchantController::class, 'approve'])->name('merchants.approve');
    Route::post('merchants/{merchant}/reject', [MerchantController::class, 'reject'])->name('merchants.reject');
    Route::post('merchants/{merchant}/addresses', [MerchantController::class, 'storeAddress'])->name('merchants.addresses.store');

    // Phase 2: Customers
    Route::resource('customers', CustomerController::class);
    Route::post('customers/{customer}/addresses', [CustomerController::class, 'storeAddress'])->name('customers.addresses.store');

    // Phase 2: Parcels & Tracking
    Route::get('parcels/bulk', [ParcelController::class, 'bulkCreate'])->name('parcels.bulk.create');
    Route::post('parcels/bulk', [ParcelController::class, 'bulkStore'])->name('parcels.bulk.store');
    Route::get('parcels/labels/bulk', [ParcelController::class, 'bulkLabels'])->name('parcels.labels.bulk');
    Route::get('parcels/template', [ParcelController::class, 'downloadTemplate'])->name('parcels.template');
    Route::post('parcels/import', [ParcelController::class, 'importCsv'])->name('parcels.import');
    Route::get('parcels/export', [ParcelController::class, 'exportCsv'])->name('parcels.export');
    Route::post('parcels/estimate-charge', [ParcelController::class, 'estimateCharge'])->name('parcels.estimate');
    Route::resource('parcels', ParcelController::class)->except(['destroy']);
    Route::post('parcels/{parcel}/cancel', [ParcelController::class, 'cancel'])->name('parcels.cancel');
    Route::post('parcels/{parcel}/approve', [ParcelController::class, 'approve'])->name('parcels.approve');
    Route::post('parcels/{parcel}/transition', [ParcelController::class, 'transition'])->name('parcels.transition');
    Route::get('parcels/{parcel}/label', [ParcelController::class, 'label'])->name('parcels.label');
    Route::get('parcels/{parcel}/invoice', [ParcelController::class, 'invoice'])->name('parcels.invoice');

    // Phase 3: Pickup Management
    Route::resource('pickups', PickupController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('pickups/{pickup}/approve', [PickupController::class, 'approve'])->name('pickups.approve');
    Route::post('pickups/{pickup}/reject', [PickupController::class, 'reject'])->name('pickups.reject');
    Route::post('pickups/{pickup}/assign', [PickupController::class, 'assign'])->name('pickups.assign');
    Route::post('pickups/{pickup}/complete', [PickupController::class, 'complete'])->name('pickups.complete');
    Route::post('pickups/{pickup}/fail', [PickupController::class, 'fail'])->name('pickups.fail');
    Route::post('pickups/{pickup}/receive-branch', [PickupController::class, 'receiveAtBranch'])->name('pickups.receive-branch');

    // Phase 3: Barcode & QR Scanning Console
    Route::get('scans', [ScanController::class, 'index'])->name('scans.index');
    Route::post('scans', [ScanController::class, 'scan'])->name('scans.store');

    // Phase 3: Hubs, Bags & Inter-Branch Transfers
    Route::get('hubs/discrepancies', [HubController::class, 'discrepancyReport'])->name('hubs.discrepancies');
    Route::resource('hubs', HubController::class)->except(['destroy']);
    Route::post('hubs/{hub}/assign-staff', [HubController::class, 'assignStaff'])->name('hubs.assign-staff');

    Route::get('bags', [BagController::class, 'index'])->name('bags.index');
    Route::post('bags', [BagController::class, 'store'])->name('bags.store');
    Route::get('bags/{bag}', [BagController::class, 'show'])->name('bags.show');
    Route::post('bags/{bag}/add-parcel', [BagController::class, 'addParcel'])->name('bags.add-parcel');
    Route::post('bags/{bag}/seal', [BagController::class, 'seal'])->name('bags.seal');

    Route::resource('transfers', TransferController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('transfers/{transfer}/approve', [TransferController::class, 'approve'])->name('transfers.approve');
    Route::post('transfers/{transfer}/dispatch', [TransferController::class, 'dispatch'])->name('transfers.dispatch');
    Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->name('transfers.receive');
    Route::get('transfers/{transfer}/manifest', [TransferController::class, 'manifest'])->name('transfers.manifest');

    // Phase 4: Delivery Operations & POD
    Route::get('deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
    Route::get('deliveries/assign', [DeliveryController::class, 'assignForm'])->name('deliveries.assign.form');
    Route::post('deliveries/bulk-assign', [DeliveryController::class, 'bulkAssign'])->name('deliveries.bulk-assign');
    Route::get('deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
    Route::post('deliveries/{delivery}/out-for-delivery', [DeliveryController::class, 'startOutForDelivery'])->name('deliveries.out-for-delivery');
    Route::post('deliveries/{delivery}/confirm', [DeliveryController::class, 'confirm'])->name('deliveries.confirm');
    Route::post('deliveries/{delivery}/fail', [DeliveryController::class, 'fail'])->name('deliveries.fail');
    Route::post('deliveries/{delivery}/reattempt', [DeliveryController::class, 'reattempt'])->name('deliveries.reattempt');
    Route::post('deliveries/{delivery}/reassign', [DeliveryController::class, 'reassign'])->name('deliveries.reassign');

    // Phase 5: COD Management & Branch Cash Reconciliation
    Route::get('cod', [CodController::class, 'index'])->name('cod.index');
    Route::get('cod/export', [CodController::class, 'export'])->name('cod.export');
    Route::get('cod/deposits', [CodController::class, 'deposits'])->name('cod.deposits');
    Route::post('cod/deposits', [CodController::class, 'submitDeposit'])->name('cod.deposits.store');
    Route::get('cod/deposits/{deposit}', [CodController::class, 'showDeposit'])->name('cod.deposits.show');
    Route::post('cod/deposits/{deposit}/verify', [CodController::class, 'verifyDeposit'])->name('cod.deposits.verify');
    Route::post('cod/collections/{codCollection}/adjust', [CodController::class, 'adjust'])->name('cod.adjust');

    // Phase 5: Merchant Wallets & Settlements
    Route::get('my-wallet', [SettlementController::class, 'myWallet'])->name('settlements.my-wallet');
    Route::get('merchants/{merchant}/wallet', [SettlementController::class, 'showWallet'])->name('settlements.wallet');
    Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
    Route::get('settlements/create', [SettlementController::class, 'create'])->name('settlements.create');
    Route::post('settlements', [SettlementController::class, 'store'])->name('settlements.store');
    Route::get('settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');
    Route::post('settlements/{settlement}/approve', [SettlementController::class, 'approve'])->name('settlements.approve');
    Route::post('settlements/{settlement}/reject', [SettlementController::class, 'reject'])->name('settlements.reject');
    Route::post('settlements/{settlement}/payments', [SettlementController::class, 'recordPayment'])->name('settlements.pay');
    Route::post('settlements/{settlement}/reverse', [SettlementController::class, 'reverse'])->name('settlements.reverse');
    Route::get('settlements/{settlement}/statement', [SettlementController::class, 'statement'])->name('settlements.statement');

    // Phase 6: Dynamic Pricing & Charge Engine
    Route::get('pricing', [PricingController::class, 'index'])->name('pricing.index');
    Route::post('pricing/simulate', [PricingController::class, 'simulate'])->name('pricing.simulate');
    Route::post('pricing/rules', [PricingController::class, 'storeRule'])->name('pricing.rules.store');
    Route::put('pricing/rules/{pricingRule}', [PricingController::class, 'updateRule'])->name('pricing.rules.update');
    Route::delete('pricing/rules/{pricingRule}', [PricingController::class, 'destroyRule'])->name('pricing.rules.destroy');
    Route::post('pricing/merchant-overrides', [PricingController::class, 'storeMerchantPricing'])->name('pricing.merchants.store');
    Route::delete('pricing/merchant-overrides/{merchantPricing}', [PricingController::class, 'destroyMerchantPricing'])->name('pricing.merchants.destroy');
    Route::post('pricing/promos', [PricingController::class, 'storePromo'])->name('pricing.promos.store');
    Route::post('pricing/promos/{promoCode}/toggle', [PricingController::class, 'togglePromo'])->name('pricing.promos.toggle');
    Route::delete('pricing/promos/{promoCode}', [PricingController::class, 'destroyPromo'])->name('pricing.promos.destroy');

    // Phase 7: Return, Exchange & Reverse Logistics
    Route::get('returns', [ReturnExchangeController::class, 'index'])->name('returns.index');
    Route::get('returns/create', [ReturnExchangeController::class, 'create'])->name('returns.create');
    Route::post('returns', [ReturnExchangeController::class, 'store'])->name('returns.store');
    Route::get('returns/{returnRequest}', [ReturnExchangeController::class, 'show'])->name('returns.show');
    Route::post('returns/{returnRequest}/approve', [ReturnExchangeController::class, 'approve'])->name('returns.approve');
    Route::post('returns/{returnRequest}/reject', [ReturnExchangeController::class, 'reject'])->name('returns.reject');
    Route::post('returns/{returnRequest}/dispatch', [ReturnExchangeController::class, 'dispatch'])->name('returns.dispatch');
    Route::post('returns/{returnRequest}/receive-branch', [ReturnExchangeController::class, 'receiveAtBranch'])->name('returns.receive-branch');
    Route::post('returns/{returnRequest}/complete', [ReturnExchangeController::class, 'complete'])->name('returns.complete');

    Route::post('exchanges', [ReturnExchangeController::class, 'storeExchange'])->name('returns.exchanges.store');
    Route::get('exchanges/{exchangeOrder}', [ReturnExchangeController::class, 'showExchange'])->name('returns.exchanges.show');
    Route::post('exchanges/{exchangeOrder}/approve', [ReturnExchangeController::class, 'approveExchange'])->name('returns.exchanges.approve');
    Route::post('exchanges/{exchangeOrder}/reject', [ReturnExchangeController::class, 'rejectExchange'])->name('returns.exchanges.reject');
    Route::post('exchanges/{exchangeOrder}/complete', [ReturnExchangeController::class, 'completeExchange'])->name('returns.exchanges.complete');

    // Phase 7: Customer Portal & Feedback
    Route::get('customer-portal', [CustomerPortalController::class, 'index'])->name('customer.portal');
    Route::post('customer-portal/addresses', [CustomerPortalController::class, 'storeAddress'])->name('customer.portal.addresses.store');
    Route::delete('customer-portal/addresses/{address}', [CustomerPortalController::class, 'destroyAddress'])->name('customer.portal.addresses.destroy');
    Route::post('customer-portal/feedback', [CustomerPortalController::class, 'storeFeedback'])->name('customer.portal.feedback.store');
    Route::post('customer-feedback/{feedback}/respond', [CustomerPortalController::class, 'respondFeedback'])->name('customer.feedback.respond');

    // Phase 8: Double-Entry Accounting & General Ledger
    Route::get('accounting', [AccountingController::class, 'index'])->name('accounting.index');
    Route::get('accounting/reports', [AccountingController::class, 'reports'])->name('accounting.reports');
    Route::post('accounting/accounts', [AccountingController::class, 'storeAccount'])->name('accounting.accounts.store');
    Route::get('accounting/accounts/{account}', [AccountingController::class, 'showAccount'])->name('accounting.accounts.show');
    Route::get('accounting/journals/create', [AccountingController::class, 'createJournal'])->name('accounting.journals.create');
    Route::post('accounting/journals', [AccountingController::class, 'storeJournal'])->name('accounting.journals.store');
    Route::get('accounting/journals/{journalEntry}', [AccountingController::class, 'showJournal'])->name('accounting.journals.show');
    Route::post('accounting/journals/{journalEntry}/reverse', [AccountingController::class, 'reverseJournal'])->name('accounting.journals.reverse');
    Route::post('accounting/incomes', [AccountingController::class, 'storeIncome'])->name('accounting.incomes.store');
    Route::post('accounting/expenses', [AccountingController::class, 'storeExpense'])->name('accounting.expenses.store');
    Route::post('accounting/periods/{accountingPeriod}/toggle-lock', [AccountingController::class, 'togglePeriodLock'])->name('accounting.periods.toggle-lock');

    // Phase 9: HR, Attendance, Leaves, Advances, Payroll & Self-Service
    Route::get('hr', [HrController::class, 'index'])->name('hr.index');
    Route::post('hr/employees', [HrController::class, 'storeEmployee'])->name('hr.employees.store');
    Route::post('hr/meta', [HrController::class, 'storeMeta'])->name('hr.meta.store');
    Route::post('hr/attendance', [HrController::class, 'markAttendance'])->name('hr.attendance.mark');
    Route::post('hr/leaves/{leaveRequest}/review', [HrController::class, 'reviewLeave'])->name('hr.leaves.review');
    Route::post('hr/advances', [HrController::class, 'storeAdvance'])->name('hr.advances.store');
    Route::post('hr/payrolls', [HrController::class, 'generatePayroll'])->name('hr.payrolls.store');
    Route::post('hr/payrolls/{payroll}/approve', [HrController::class, 'approvePayroll'])->name('hr.payrolls.approve');
    Route::post('hr/payrolls/{payroll}/pay', [HrController::class, 'payPayroll'])->name('hr.payrolls.pay');
    Route::get('hr/payrolls/{payroll}/payslip', [HrController::class, 'payslip'])->name('hr.payrolls.payslip');

    Route::get('my-attendance', [HrController::class, 'myAttendance'])->name('hr.my-attendance');
    Route::post('my-attendance/check-in', [HrController::class, 'checkIn'])->name('hr.my-attendance.check-in');
    Route::post('my-attendance/check-out', [HrController::class, 'checkOut'])->name('hr.my-attendance.check-out');
    Route::post('my-attendance/leave', [HrController::class, 'requestMyLeave'])->name('hr.my-attendance.leave');

    // Phase 9: Vehicle & Fleet Management
    Route::get('fleet', [FleetController::class, 'index'])->name('fleet.index');
    Route::post('fleet/vehicles', [FleetController::class, 'storeVehicle'])->name('fleet.vehicles.store');
    Route::get('fleet/vehicles/{vehicle}', [FleetController::class, 'show'])->name('fleet.show');
    Route::post('fleet/vehicles/{vehicle}/trips', [FleetController::class, 'startTrip'])->name('fleet.trips.store');
    Route::post('fleet/trips/{trip}/complete', [FleetController::class, 'completeTrip'])->name('fleet.trips.complete');
    Route::post('fleet/vehicles/{vehicle}/fuel', [FleetController::class, 'storeFuel'])->name('fleet.fuel.store');
    Route::post('fleet/vehicles/{vehicle}/maintenance', [FleetController::class, 'storeMaintenance'])->name('fleet.maintenance.store');

    Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::post('integrations/api-keys', [IntegrationController::class, 'storeApiKey'])->name('integrations.api-keys.store');
    Route::delete('integrations/api-keys/{apiKey}', [IntegrationController::class, 'destroyApiKey'])->name('integrations.api-keys.destroy');
    Route::post('integrations/webhooks', [IntegrationController::class, 'storeWebhook'])->name('integrations.webhooks.store');
    Route::post('integrations/webhooks/deliveries/{delivery}/retry', [IntegrationController::class, 'retryWebhook'])->name('integrations.webhooks.retry');
    Route::delete('integrations/webhooks/{webhook}', [IntegrationController::class, 'destroyWebhook'])->name('integrations.webhooks.destroy');
    Route::post('integrations/templates', [IntegrationController::class, 'storeTemplate'])->name('integrations.templates.store');

    Route::get('notifications', [IntegrationController::class, 'notifications'])->name('notifications.index');
    Route::post('notifications/{notificationLog}/read', [IntegrationController::class, 'markNotificationRead'])->name('notifications.read');

    Route::get('support', [SupportTicketController::class, 'index'])->name('support.index');
    Route::get('support/create', [SupportTicketController::class, 'create'])->name('support.create');
    Route::post('support', [SupportTicketController::class, 'store'])->name('support.store');
    Route::get('support/{supportTicket}', [SupportTicketController::class, 'show'])->name('support.show');
    Route::post('support/{supportTicket}/reply', [SupportTicketController::class, 'reply'])->name('support.reply');
    Route::post('support/{supportTicket}/assign', [SupportTicketController::class, 'assign'])->name('support.assign');

    // Phase 11: Business Intelligence Reports & PWA Offline Sync
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{reportKey}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('reports/{reportKey}/csv', [ReportController::class, 'exportCsv'])->name('reports.csv');
    Route::get('reports/{reportKey}/print', [ReportController::class, 'printView'])->name('reports.print');

    Route::post('pwa/offline-sync', [PwaSyncController::class, 'sync'])->name('pwa.offline-sync');
});
