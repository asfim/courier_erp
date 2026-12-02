@extends('layouts.app')

@section('title', 'Customer Portal')
@section('page_title', 'My Customer Portal')
@section('page_subtitle', $customer->customer_code.' • Manage deliveries, saved addresses, return/exchange requests, and feedback.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Customer Portal</li>
@endsection

@section('page_actions')
    @can('create', \App\Modules\ReturnExchange\Models\ReturnRequest::class)
        <a href="{{ route('returns.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-return-left me-1"></i>Request Return / Exchange
        </a>
    @endcan
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">My Parcels</div><div class="kpi-value mt-1">{{ $parcels->total() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Saved Addresses</div><div class="kpi-value mt-1 text-primary">{{ $addresses->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Return Requests</div><div class="kpi-value mt-1 text-warning">{{ $returns->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Feedback / Tickets</div><div class="kpi-value mt-1 text-success">{{ $feedbacks->count() }}</div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="erp-card overflow-hidden mb-4">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">My Delivery History</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr><th>Tracking #</th><th>Item</th><th>COD</th><th>Status</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($parcels as $p)
                                <tr>
                                    <td class="font-monospace fw-semibold">
                                        <a href="{{ route('parcels.show', $p) }}" class="text-decoration-none">{{ $p->tracking_number }}</a>
                                    </td>
                                    <td>{{ $p->product_description }}</td>
                                    <td>{{ $sym }} {{ number_format((float) $p->cod_amount, 2) }}</td>
                                    <td><span class="badge text-bg-light border text-dark">{{ $p->current_status }}</span></td>
                                    <td class="text-end">
                                        @if (in_array($p->current_status, \App\Modules\ReturnExchange\Services\ReturnExchangeService::RETURNABLE_PARCEL_STATUSES, true))
                                            <a href="{{ route('returns.create', ['parcel_id' => $p->id]) }}" class="btn btn-sm btn-outline-warning">Return / Exchange</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-4 text-muted">No parcels associated with your account yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($parcels->hasPages())
                    <div class="p-3 border-top">{{ $parcels->links() }}</div>
                @endif
            </div>

            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Delivery Feedback &amp; Complaints</h6>
                <form method="POST" action="{{ route('customer.portal.feedback.store') }}" class="row g-2 mb-4 pb-3 border-bottom">
                    @csrf
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Type</label>
                        <select name="feedback_type" class="form-select form-select-sm" required>
                            <option value="feedback">Delivery Feedback</option>
                            <option value="complaint">Complaint / Issue</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold mb-1">Parcel (Optional)</label>
                        <select name="parcel_id" class="form-select form-select-sm">
                            <option value="">General</option>
                            @foreach ($allCustomerParcels as $cp)
                                <option value="{{ $cp->id }}">{{ $cp->tracking_number }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Rating (1-5)</label>
                        <select name="rating" class="form-select form-select-sm">
                            <option value="5">5 - Excellent</option>
                            <option value="4">4 - Good</option>
                            <option value="3">3 - Average</option>
                            <option value="2">2 - Poor</option>
                            <option value="1">1 - Very Poor</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <input type="text" name="subject" class="form-control form-control-sm" placeholder="Subject" required>
                    </div>
                    <div class="col-12">
                        <textarea name="message" rows="2" class="form-control form-control-sm" placeholder="Share your delivery experience or describe an issue" required></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-sm btn-primary">Submit Feedback</button>
                    </div>
                </form>

                @forelse ($feedbacks as $fb)
                    <div class="border rounded p-2 mb-2 small">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $fb->subject }} <span class="badge text-bg-secondary">{{ ucfirst($fb->feedback_type) }}</span></strong>
                            <span class="badge {{ $fb->status === 'resolved' ? 'text-bg-success' : 'text-bg-warning' }}">{{ ucfirst($fb->status) }}</span>
                        </div>
                        <div class="text-muted mt-1">{{ $fb->message }}</div>
                        @if ($fb->admin_response)
                            <div class="mt-2 p-2 bg-light rounded">
                                <strong>Staff Response ({{ $fb->responder?->name }}):</strong> {{ $fb->admin_response }}
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="small text-muted mb-0">No feedback or complaints submitted yet.</p>
                @endforelse
            </div>
        </div>

        <div class="col-lg-5">
            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">My Saved Address Book</h6>
                @forelse ($addresses as $addr)
                    <div class="border rounded p-2 mb-2 small d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <div class="fw-semibold">{{ $addr->label }} @if($addr->is_default)<span class="badge text-bg-primary">Default</span>@endif</div>
                            <div>{{ $addr->recipient_name }} &bull; {{ $addr->phone }}</div>
                            <div class="text-muted">{{ $addr->address }}</div>
                        </div>
                        <form method="POST" action="{{ route('customer.portal.addresses.destroy', $addr) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Remove</button>
                        </form>
                    </div>
                @empty
                    <p class="small text-muted">No saved addresses yet.</p>
                @endforelse

                <hr>
                <h6 class="fw-semibold small mb-2">Add New Address</h6>
                <form method="POST" action="{{ route('customer.portal.addresses.store') }}" class="row g-2">
                    @csrf
                    <div class="col-6"><input type="text" name="label" class="form-control form-control-sm" placeholder="Label (Home/Work)" required></div>
                    <div class="col-6"><input type="text" name="recipient_name" class="form-control form-control-sm" value="{{ $customer->name }}" required></div>
                    <div class="col-6"><input type="text" name="phone" class="form-control form-control-sm" value="{{ $customer->phone }}" required></div>
                    <div class="col-6"><input type="text" name="landmark" class="form-control form-control-sm" placeholder="Landmark"></div>
                    <div class="col-12"><input type="text" name="address" class="form-control form-control-sm" placeholder="Full Address" required></div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_default" id="addrDefault" value="1">
                            <label class="form-check-label small" for="addrDefault">Set as default delivery address</label>
                        </div>
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Save Address</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
