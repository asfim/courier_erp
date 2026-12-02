@extends('layouts.app')

@section('title', 'Merchant API & Webhooks')
@section('page_title', 'Merchant API, Webhooks & Integrations')
@section('page_subtitle', 'Manage REST v1 API keys, signed webhook subscriptions, WooCommerce/Shopify sync endpoints, and notification templates.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">API &amp; Webhooks</li>
@endsection

@section('content')
    @if (session('api_secret_once'))
        @php($once = session('api_secret_once'))
        <div class="alert alert-warning border-warning shadow-sm mb-4">
            <h6 class="fw-bold mb-1"><i class="bi bi-key-fill me-1"></i>Copy Your Merchant API Credentials Now</h6>
            <p class="small mb-2">The API Secret is stored as a one-way hash and will not be displayed again.</p>
            <div class="bg-white border rounded p-2 font-monospace small">
                <div><strong>X-API-Key:</strong> {{ $once['api_key'] }}</div>
                <div><strong>X-API-Secret:</strong> {{ $once['api_secret'] }}</div>
            </div>
        </div>
    @endif

    @if (session('webhook_secret_once'))
        <div class="alert alert-warning border-warning shadow-sm mb-4">
            <h6 class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-1"></i>Webhook Signing Secret</h6>
            <p class="small mb-2">Verify outbound <code>X-CourierERP-Signature</code> HMAC-SHA256 headers using this secret:</p>
            <div class="bg-white border rounded p-2 font-monospace small">{{ session('webhook_secret_once') }}</div>
        </div>
    @endif

    @php($activeTab = session('webhook_secret_once') ? 'webhooks' : 'apikeys')

    <ul class="nav nav-tabs mb-4" id="integrationTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'apikeys' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-apikeys" type="button" role="tab">
                API Keys ({{ $apiKeys->count() }})
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'webhooks' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-webhooks" type="button" role="tab">
                Webhooks &amp; Deliveries ({{ $webhooks->count() }})
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-ecommerce" type="button" role="tab">
                WooCommerce / Shopify &amp; REST Docs
            </button>
        </li>
        @if (auth()->user()->can('api_webhooks.manage_settings'))
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-templates" type="button" role="tab">
                    Notification Templates ({{ $templates->count() }})
                </button>
            </li>
        @endif
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade {{ $activeTab === 'apikeys' ? 'show active' : '' }}" id="tab-apikeys" role="tabpanel">
            @can('create', \App\Modules\Integration\Models\MerchantApiKey::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Generate Merchant API Key</h6>
                    <form method="POST" action="{{ route('integrations.api-keys.store') }}" class="row g-3 align-items-end">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Key Label *</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="Production Storefront" required>
                        </div>
                        @if (! auth()->user()->hasRole('Merchant'))
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Merchant *</label>
                                <select name="merchant_id" class="form-select form-select-sm" required>
                                    <option value="">Select Merchant...</option>
                                    @foreach ($merchants as $m)
                                        <option value="{{ $m->id }}">{{ $m->business_name }} ({{ $m->merchant_code }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Rate Limit / min</label>
                            <input type="number" name="rate_limit_per_minute" class="form-control form-control-sm" value="60" min="10" max="600">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Create Key</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Merchant</th>
                                <th>API Key</th>
                                <th>Secret Prefix</th>
                                <th>Rate Limit</th>
                                <th>Last Used</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($apiKeys as $key)
                                <tr>
                                    <td class="fw-semibold">{{ $key->name }}</td>
                                    <td>{{ $key->merchant?->business_name ?? 'N/A' }}</td>
                                    <td class="font-monospace">{{ $key->api_key }}</td>
                                    <td class="font-monospace text-muted">{{ $key->secret_prefix }}••••</td>
                                    <td>{{ $key->rate_limit_per_minute }}/min</td>
                                    <td class="text-muted">{{ $key->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                                    <td>
                                        <span class="badge {{ $key->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                                            {{ $key->is_active ? 'Active' : 'Revoked' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        @if ($key->is_active)
                                            @can('delete', $key)
                                                <form method="POST" action="{{ route('integrations.api-keys.destroy', $key) }}" class="d-inline" onsubmit="return confirm('Revoke this API key?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Revoke</button>
                                                </form>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-4 text-muted">No API keys created yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade {{ $activeTab === 'webhooks' ? 'show active' : '' }}" id="tab-webhooks" role="tabpanel">
            @can('create', \App\Modules\Integration\Models\WebhookEndpoint::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Subscribe Outbound Webhook</h6>
                    <form method="POST" action="{{ route('integrations.webhooks.store') }}" class="row g-3">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Endpoint Name *</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="ERP Order Sync" required>
                        </div>
                        @if (! auth()->user()->hasRole('Merchant'))
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold mb-1">Merchant *</label>
                                <select name="merchant_id" class="form-select form-select-sm" required>
                                    <option value="">Select Merchant...</option>
                                    @foreach ($merchants as $m)
                                        <option value="{{ $m->id }}">{{ $m->business_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Target HTTPS URL *</label>
                            <input type="url" name="url" class="form-control form-control-sm" placeholder="https://shop.example.com/webhooks/courier" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold d-block mb-1">Subscribed Events *</label>
                            <div class="d-flex flex-wrap gap-3">
                                @foreach (\App\Modules\Integration\Models\WebhookEndpoint::EVENTS as $evKey => $evLabel)
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" name="subscribed_events[]" value="{{ $evKey }}" id="ev_{{ str_replace('.', '_', $evKey) }}" checked>
                                        <label class="form-check-label small" for="ev_{{ str_replace('.', '_', $evKey) }}">{{ $evLabel }} (<code>{{ $evKey }}</code>)</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary">Register Webhook</button>
                        </div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden mb-4">
                <div class="card-header bg-white fw-semibold small py-2">Registered Webhook Endpoints</div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Merchant</th>
                                <th>URL</th>
                                <th>Events</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($webhooks as $hook)
                                <tr>
                                    <td class="fw-semibold">{{ $hook->name }}</td>
                                    <td>{{ $hook->merchant?->business_name ?? 'N/A' }}</td>
                                    <td class="font-monospace text-break">{{ $hook->url }}</td>
                                    <td>
                                        @foreach (($hook->subscribed_events ?? []) as $ev)
                                            <span class="badge text-bg-light border font-monospace">{{ $ev }}</span>
                                        @endforeach
                                    </td>
                                    <td><span class="badge {{ $hook->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $hook->is_active ? 'Active' : 'Inactive' }}</span></td>
                                    <td class="text-end">
                                        @can('delete', $hook)
                                            <form method="POST" action="{{ route('integrations.webhooks.destroy', $hook) }}" class="d-inline" onsubmit="return confirm('Delete this webhook endpoint?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center py-4 text-muted">No webhook endpoints registered.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="card-header bg-white fw-semibold small py-2">Recent Webhook Deliveries (Latest 25)</div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Event ID</th>
                                <th>Event</th>
                                <th>Endpoint</th>
                                <th>Attempts</th>
                                <th>HTTP</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($deliveries as $delivery)
                                <tr>
                                    <td class="font-monospace">{{ $delivery->event_id }}</td>
                                    <td class="font-monospace">{{ $delivery->event_name }}</td>
                                    <td>{{ $delivery->endpoint?->name ?? 'Deleted Endpoint' }}</td>
                                    <td>{{ $delivery->attempt_count }} / {{ $delivery->max_attempts }}</td>
                                    <td>{{ $delivery->http_status ?? '—' }}</td>
                                    <td>
                                        @php($badge = match ($delivery->status) { 'delivered' => 'text-bg-success', 'failed' => 'text-bg-danger', 'retrying' => 'text-bg-warning', default => 'text-bg-secondary' })
                                        <span class="badge {{ $badge }}">{{ ucfirst($delivery->status) }}</span>
                                    </td>
                                    <td class="text-end">
                                        @if ($delivery->status !== 'delivered' && $delivery->endpoint)
                                            @can('update', $delivery->endpoint)
                                                <form method="POST" action="{{ route('integrations.webhooks.retry', $delivery) }}" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">Retry</button>
                                                </form>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center py-4 text-muted">No webhook delivery attempts yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-ecommerce" role="tabpanel">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="erp-card p-4 h-100">
                        <h6 class="fw-bold mb-2">Merchant REST API v1 Endpoints</h6>
                        <p class="small text-muted">Authenticate with <code>X-API-Key</code> &amp; <code>X-API-Secret</code> headers (or Sanctum Bearer token).</p>
                        <ul class="list-group list-group-flush small font-monospace">
                            <li class="list-group-item px-0">GET /api/v1/parcels</li>
                            <li class="list-group-item px-0">POST /api/v1/parcels</li>
                            <li class="list-group-item px-0">GET /api/v1/parcels/{trackingNumber}</li>
                            <li class="list-group-item px-0">POST /api/v1/parcels/{trackingNumber}/cancel</li>
                            <li class="list-group-item px-0">POST /api/v1/pricing/estimate</li>
                            <li class="list-group-item px-0">GET /api/v1/wallet</li>
                            <li class="list-group-item px-0">GET /api/v1/settlements</li>
                        </ul>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="erp-card p-4 h-100">
                        <h6 class="fw-bold mb-2">WooCommerce &amp; Shopify Signed Sync</h6>
                        <p class="small text-muted">Configure order creation webhooks from your storefront using your merchant code:</p>
                        <div class="mb-3">
                            <div class="small fw-semibold">WooCommerce (<code>X-WC-Webhook-Signature</code>)</div>
                            <code class="d-block bg-light border rounded p-2 small mt-1">{{ url('/api/v1/webhooks/woocommerce/{merchantCode}') }}</code>
                        </div>
                        <div>
                            <div class="small fw-semibold">Shopify (<code>X-Shopify-Hmac-Sha256</code>)</div>
                            <code class="d-block bg-light border rounded p-2 small mt-1">{{ url('/api/v1/webhooks/shopify/{merchantCode}') }}</code>
                        </div>
                        @if ($merchants->isNotEmpty())
                            <div class="mt-3 small text-muted">
                                Available merchant codes:
                                @foreach ($merchants->take(5) as $m)
                                    <span class="badge text-bg-light border font-monospace">{{ $m->merchant_code }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if (auth()->user()->can('api_webhooks.manage_settings'))
            <div class="tab-pane fade" id="tab-templates" role="tabpanel">
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Create / Update Notification Template</h6>
                    <form method="POST" action="{{ route('integrations.templates.store') }}" class="row g-3">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Event Key *</label>
                            <input type="text" name="event_key" class="form-control form-control-sm font-monospace" placeholder="parcel.delivered" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Channel *</label>
                            <select name="channel" class="form-select form-select-sm" required>
                                <option value="database">In-App (database)</option>
                                <option value="email">Email</option>
                                <option value="sms">SMS Gateway</option>
                                <option value="whatsapp">WhatsApp</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold mb-1">Subject (Optional)</label>
                            <input type="text" name="subject" class="form-control form-control-sm" placeholder="Parcel {tracking_number} delivered">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Body Template *</label>
                            <textarea name="body_template" rows="2" class="form-control form-control-sm" placeholder="Dear {recipient_name}, parcel {tracking_number} status is now {status}. COD: {cod_amount}." required></textarea>
                            <div class="form-text small">Placeholders: <code>{tracking_number}</code>, <code>{status}</code>, <code>{recipient_name}</code>, <code>{cod_amount}</code></div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary">Save Template</button>
                        </div>
                    </form>
                </div>

                <div class="erp-card overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Event Key</th><th>Channel</th><th>Subject</th><th>Template Body</th><th>Active</th></tr></thead>
                            <tbody>
                                @forelse ($templates as $tpl)
                                    <tr>
                                        <td class="font-monospace fw-semibold">{{ $tpl->event_key }}</td>
                                        <td><span class="badge text-bg-light border">{{ strtoupper($tpl->channel) }}</span></td>
                                        <td>{{ $tpl->subject ?? '—' }}</td>
                                        <td class="text-break">{{ $tpl->body_template }}</td>
                                        <td><span class="badge {{ $tpl->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $tpl->is_active ? 'Yes' : 'No' }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center py-4 text-muted">No custom templates configured; built-in defaults apply.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
