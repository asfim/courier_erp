<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customer\Http\Requests\StoreCustomerRequest;
use App\Modules\Customer\Http\Requests\UpdateCustomerRequest;
use App\Modules\Customer\Models\Customer;
use App\Modules\Identity\Services\AccessScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Customer::class);
        $user = $request->user();

        $customers = Customer::query()
            ->accessibleBy($user)
            ->with(['company:id,name', 'branch:id,name'])
            ->withCount('parcels')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->string('search')->toString().'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('customer_code', 'like', $term));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('modules.customer.index', compact('customers'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Customer::class);
        $user = $request->user();

        return view('modules.customer.create', [
            'companies' => $this->scopeService->accessibleCompanies($user),
            'branches' => $this->scopeService->accessibleBranches($user),
        ]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $this->authorize('create', Customer::class);
        $user = $request->user();
        $data = $request->validated();

        $companyId = $user->isSuperAdmin() ? (int) $data['company_id'] : (int) $user->company_id;
        $seq = (int) Customer::withTrashed()->where('company_id', $companyId)->count() + 1;
        $code = sprintf('CUS-%05d', $seq);
        while (Customer::withTrashed()->where('company_id', $companyId)->where('customer_code', $code)->exists()) {
            $seq++;
            $code = sprintf('CUS-%05d', $seq);
        }

        $customer = Customer::create(array_merge($data, [
            'company_id' => $companyId,
            'customer_code' => $code,
        ]));

        return redirect()->route('customers.show', $customer)->with('success', "Customer {$customer->name} created.");
    }

    public function show(Customer $customer): View
    {
        $this->authorize('view', $customer);
        $customer->load(['company', 'branch', 'addresses', 'feedbacks.parcel', 'feedbacks.responder']);
        $parcels = $customer->parcels()->with('charge')->latest('id')->paginate(10);

        return view('modules.customer.show', compact('customer', 'parcels'));
    }

    public function edit(Request $request, Customer $customer): View
    {
        $this->authorize('update', $customer);

        return view('modules.customer.edit', [
            'customer' => $customer,
            'branches' => $this->scopeService->accessibleBranches($request->user(), $customer->company_id),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $customer->update($request->validated());

        return redirect()->route('customers.show', $customer)->with('success', 'Customer updated.');
    }

    public function storeAddress(Request $request, Customer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'landmark' => ['nullable', 'string', 'max:180'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('is_default')) {
            $customer->addresses()->update(['is_default' => false]);
        }

        $customer->addresses()->create([
            'label' => $validated['label'],
            'recipient_name' => $validated['recipient_name'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'landmark' => $validated['landmark'] ?? null,
            'is_default' => $request->boolean('is_default'),
        ]);

        return back()->with('success', 'Customer address added to address book.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->authorize('delete', $customer);
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Customer archived.');
    }
}
