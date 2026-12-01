<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Cod\Models\BranchCashDeposit;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Cod\Policies\BranchCashDepositPolicy;
use App\Modules\Cod\Policies\CodCollectionPolicy;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Policies\CustomerPolicy;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Policies\DeliveryAssignmentPolicy;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Models\ParcelTransfer;
use App\Modules\Hub\Policies\HubPolicy;
use App\Modules\Hub\Policies\ParcelTransferPolicy;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Merchant\Policies\MerchantPolicy;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Policies\BranchPolicy;
use App\Modules\Organization\Policies\CompanyPolicy;
use App\Modules\Organization\Policies\DepartmentPolicy;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Policies\ParcelPolicy;
use App\Modules\Pickup\Models\PickupRequest;
use App\Modules\Pickup\Policies\PickupRequestPolicy;
use App\Modules\Pricing\Models\MerchantPricing;
use App\Modules\Pricing\Models\PricingRule;
use App\Modules\Pricing\Models\PromoCode;
use App\Modules\Pricing\Policies\MerchantPricingPolicy;
use App\Modules\Pricing\Policies\PricingRulePolicy;
use App\Modules\Pricing\Policies\PromoCodePolicy;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Policies\MerchantSettlementPolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Merchant::class, MerchantPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Parcel::class, ParcelPolicy::class);
        Gate::policy(PickupRequest::class, PickupRequestPolicy::class);
        Gate::policy(Hub::class, HubPolicy::class);
        Gate::policy(ParcelTransfer::class, ParcelTransferPolicy::class);
        Gate::policy(DeliveryAssignment::class, DeliveryAssignmentPolicy::class);
        Gate::policy(CodCollection::class, CodCollectionPolicy::class);
        Gate::policy(BranchCashDeposit::class, BranchCashDepositPolicy::class);
        Gate::policy(MerchantSettlement::class, MerchantSettlementPolicy::class);
        Gate::policy(PricingRule::class, PricingRulePolicy::class);
        Gate::policy(MerchantPricing::class, MerchantPricingPolicy::class);
        Gate::policy(PromoCode::class, PromoCodePolicy::class);

        View::composer('layouts.app', function ($view): void {
            $user = Auth::user();
            if (! $user) {
                return;
            }

            /** @var AccessScopeService $scope */
            $scope = app(AccessScopeService::class);
            $activeCompanyId = $scope->activeCompanyId($user);
            $activeBranchId = $scope->activeBranchId($user);

            $view->with([
                'erpMenu' => $scope->navigationMenu($user),
                'accessibleCompanies' => $scope->accessibleCompanies($user),
                'accessibleBranches' => $scope->accessibleBranches($user, $activeCompanyId),
                'activeCompanyId' => $activeCompanyId,
                'activeBranchId' => $activeBranchId,
            ]);
        });
    }
}
