<?php

use App\Modules\Cod\Http\Controllers\CodController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Delivery\Http\Controllers\DeliveryController;
use App\Modules\Hub\Http\Controllers\BagController;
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
use App\Modules\Organization\Http\Controllers\BranchController;
use App\Modules\Organization\Http\Controllers\CompanyController;
use App\Modules\Organization\Http\Controllers\DepartmentController;
use App\Modules\Parcel\Http\Controllers\ParcelController;
use App\Modules\Parcel\Http\Controllers\PublicTrackingController;
use App\Modules\Parcel\Http\Controllers\ScanController;
use App\Modules\Pickup\Http\Controllers\PickupController;
use App\Modules\Pricing\Http\Controllers\PricingController;
use App\Modules\Report\Http\Controllers\DashboardController;
use App\Modules\Settlement\Http\Controllers\SettlementController;
use App\Modules\System\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'));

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
});
