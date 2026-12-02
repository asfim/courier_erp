<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerAddress;
use App\Modules\Customer\Models\CustomerFeedback;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\ReturnExchange\Models\ExchangeOrder;
use App\Modules\ReturnExchange\Models\ReturnRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerPortalController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user->hasRole('Customer')) {
            abort(403, 'This portal is restricted to customer accounts.');
        }

        $customer = $this->resolveCustomer($user);

        $parcels = Parcel::query()
            ->where('customer_id', $customer->id)
            ->with(['originBranch:id,name', 'destinationBranch:id,name', 'charge:parcel_id,total_charge'])
            ->latest('id')
            ->paginate(10, ['*'], 'parcel_page')
            ->withQueryString();

        $addresses = $customer->addresses()->orderByDesc('is_default')->latest('id')->get();
        $feedbacks = $customer->feedbacks()->with(['parcel:id,tracking_number', 'responder:id,name'])->get();
        $returns = ReturnRequest::query()->accessibleBy($user)->with('parcel:id,tracking_number')->latest('id')->get();
        $exchanges = ExchangeOrder::query()->accessibleBy($user)->with(['originalParcel:id,tracking_number', 'replacementParcel:id,tracking_number'])->latest('id')->get();

        $allCustomerParcels = Parcel::query()
            ->where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'tracking_number', 'current_status', 'product_description']);

        return view('modules.customer.portal', compact(
            'customer',
            'parcels',
            'addresses',
            'feedbacks',
            'returns',
            'exchanges',
            'allCustomerParcels',
        ));
    }

    public function storeAddress(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasRole('Customer')) {
            abort(403);
        }

        $customer = $this->resolveCustomer($user);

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

        return back()->with('status', 'Address added to your saved address book.');
    }

    public function destroyAddress(Request $request, CustomerAddress $address): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasRole('Customer')) {
            abort(403);
        }

        $customer = $this->resolveCustomer($user);
        if ((int) $address->customer_id !== (int) $customer->id) {
            abort(403, 'Unauthorized address action.');
        }

        $address->delete();

        return back()->with('status', 'Address removed.');
    }

    public function storeFeedback(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasRole('Customer')) {
            abort(403);
        }

        $customer = $this->resolveCustomer($user);

        $validated = $request->validate([
            'parcel_id' => ['nullable', 'integer', 'exists:parcels,id'],
            'feedback_type' => ['required', 'in:feedback,complaint'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'subject' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $parcelId = null;
        if (! empty($validated['parcel_id'])) {
            $parcel = Parcel::query()->findOrFail((int) $validated['parcel_id']);
            if ((int) $parcel->customer_id !== (int) $customer->id) {
                abort(403, 'You may only reference your own parcels.');
            }
            $parcelId = $parcel->id;
        }

        CustomerFeedback::create([
            'company_id' => $customer->company_id,
            'customer_id' => $customer->id,
            'parcel_id' => $parcelId,
            'user_id' => $user->id,
            'feedback_type' => $validated['feedback_type'],
            'rating' => $validated['rating'] ?? null,
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'status' => 'submitted',
        ]);

        return back()->with('status', 'Thank you! Your '.($validated['feedback_type'] === 'complaint' ? 'complaint' : 'feedback').' has been submitted.');
    }

    public function respondFeedback(Request $request, CustomerFeedback $feedback): RedirectResponse
    {
        $user = $request->user();
        if (! ($user->can('customers.edit') || $user->can('support.edit'))) {
            abort(403);
        }

        if (! $user->isSuperAdmin() && ! $user->canAccessCompany($feedback->company_id)) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:acknowledged,resolved'],
            'admin_response' => ['required', 'string', 'max:2000'],
        ]);

        $feedback->update([
            'status' => $validated['status'],
            'admin_response' => $validated['admin_response'],
            'responded_by' => $user->id,
            'responded_at' => now(),
        ]);

        return back()->with('status', "Updated feedback status to {$validated['status']}.");
    }

    private function resolveCustomer(User $user): Customer
    {
        if ($user->customer) {
            return $user->customer;
        }

        $companyId = $user->company_id ?: (int) Company::query()->value('id');
        if (! $companyId) {
            abort(403, 'No company context configured for this customer account.');
        }

        if ($user->phone) {
            $existingByPhone = Customer::query()
                ->where('company_id', $companyId)
                ->where('phone', $user->phone)
                ->first();
            if ($existingByPhone) {
                $existingByPhone->update(['user_id' => $user->id]);

                return $existingByPhone;
            }
        }

        $seq = (int) Customer::withTrashed()->where('company_id', $companyId)->count() + 1;
        $code = sprintf('CUS-%05d', $seq);
        while (Customer::withTrashed()->where('company_id', $companyId)->where('customer_code', $code)->exists()) {
            $seq++;
            $code = sprintf('CUS-%05d', $seq);
        }

        return Customer::create([
            'company_id' => $companyId,
            'branch_id' => $user->primary_branch_id,
            'user_id' => $user->id,
            'customer_code' => $code,
            'name' => $user->name,
            'phone' => $user->phone ?: '01700000999',
            'email' => $user->email,
            'status' => 'active',
        ]);
    }
}
