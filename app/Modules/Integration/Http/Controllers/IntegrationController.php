<?php

namespace App\Modules\Integration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Integration\Models\MerchantApiKey;
use App\Modules\Integration\Models\NotificationLog;
use App\Modules\Integration\Models\NotificationTemplate;
use App\Modules\Integration\Models\WebhookDelivery;
use App\Modules\Integration\Models\WebhookEndpoint;
use App\Modules\Integration\Services\WebhookService;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function __construct(
        private readonly WebhookService $webhookService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', MerchantApiKey::class);
        $user = $request->user();

        $apiKeys = MerchantApiKey::query()
            ->accessibleBy($user)
            ->with(['merchant:id,business_name,merchant_code'])
            ->latest('id')
            ->get();

        $webhooks = WebhookEndpoint::query()
            ->accessibleBy($user)
            ->with(['merchant:id,business_name,merchant_code'])
            ->latest('id')
            ->get();

        $deliveries = WebhookDelivery::query()
            ->when($user->hasRole('Merchant'), fn ($q) => $q->where('merchant_id', $user->merchant?->id ?? -1))
            ->when(! $user->isSuperAdmin() && ! $user->hasRole('Merchant'), fn ($q) => $q->where('company_id', $user->company_id ?? -1))
            ->with(['endpoint:id,name,url'])
            ->latest('id')
            ->limit(25)
            ->get();

        $merchants = $user->hasRole('Merchant')
            ? collect([$user->merchant])->filter()
            : Merchant::query()->accessibleBy($user)->where('status', 'active')->orderBy('business_name')->get();

        $companyId = $user->company_id ?: (int) Company::query()->value('id');
        $templates = $user->can('api_webhooks.manage_settings')
            ? NotificationTemplate::query()->where('company_id', $companyId)->orderBy('event_key')->get()
            : collect();

        return view('modules.integration.index', compact(
            'apiKeys',
            'webhooks',
            'deliveries',
            'merchants',
            'templates',
        ));
    }

    public function storeApiKey(Request $request): RedirectResponse
    {
        $this->authorize('create', MerchantApiKey::class);
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:10', 'max:600'],
        ]);

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
            if (! $merchant) {
                abort(403);
            }
        } else {
            $merchant = Merchant::query()->findOrFail((int) $validated['merchant_id']);
            if (! $user->isSuperAdmin() && ! $user->canAccessCompany($merchant->company_id)) {
                abort(403);
            }
        }

        $apiKey = 'ck_'.Str::random(32);
        $plainSecret = 'cs_'.Str::random(40);

        MerchantApiKey::create([
            'company_id' => $merchant->company_id,
            'merchant_id' => $merchant->id,
            'name' => $validated['name'],
            'api_key' => $apiKey,
            'secret_hash' => Hash::make($plainSecret),
            'secret_prefix' => substr($plainSecret, 0, 8),
            'rate_limit_per_minute' => $validated['rate_limit_per_minute'] ?? 60,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        return back()
            ->with('status', 'Generated new Merchant API credentials. Copy the API Secret now; it is shown only once.')
            ->with('api_secret_once', ['api_key' => $apiKey, 'api_secret' => $plainSecret]);
    }

    public function destroyApiKey(MerchantApiKey $apiKey): RedirectResponse
    {
        $this->authorize('delete', $apiKey);
        $apiKey->update(['is_active' => false]);

        return back()->with('status', "Revoked API key {$apiKey->name}.");
    }

    public function storeWebhook(Request $request): RedirectResponse
    {
        $this->authorize('create', WebhookEndpoint::class);
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'url' => ['required', 'url', 'max:500'],
            'subscribed_events' => ['required', 'array', 'min:1'],
            'subscribed_events.*' => ['string'],
        ]);

        if ($user->hasRole('Merchant')) {
            $merchant = $user->merchant;
            if (! $merchant) {
                abort(403);
            }
        } else {
            $merchant = Merchant::query()->findOrFail((int) $validated['merchant_id']);
            if (! $user->isSuperAdmin() && ! $user->canAccessCompany($merchant->company_id)) {
                abort(403);
            }
        }

        $secret = 'whsec_'.Str::random(36);
        WebhookEndpoint::create([
            'company_id' => $merchant->company_id,
            'merchant_id' => $merchant->id,
            'name' => $validated['name'],
            'url' => $validated['url'],
            'signing_secret' => $secret,
            'subscribed_events' => array_values($validated['subscribed_events']),
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        return back()
            ->with('status', "Registered webhook [{$validated['name']}]. Store its signing secret safely.")
            ->with('webhook_secret_once', $secret);
    }

    public function retryWebhook(WebhookDelivery $delivery): RedirectResponse
    {
        $endpoint = WebhookEndpoint::query()->findOrFail($delivery->webhook_endpoint_id);
        $this->authorize('update', $endpoint);

        $updated = $this->webhookService->attemptDelivery($delivery);

        return back()->with('status', "Retried delivery {$updated->event_id}: status is now {$updated->status}.");
    }

    public function destroyWebhook(WebhookEndpoint $webhook): RedirectResponse
    {
        $this->authorize('delete', $webhook);
        $webhook->delete();

        return back()->with('status', 'Deleted webhook endpoint.');
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('api_webhooks.manage_settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'event_key' => ['required', 'string', 'max:60'],
            'channel' => ['required', 'in:database,email,sms,whatsapp'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body_template' => ['required', 'string', 'max:2000'],
        ]);

        $companyId = $user->company_id ?: (int) Company::query()->value('id');
        NotificationTemplate::query()->updateOrCreate(
            ['company_id' => $companyId, 'event_key' => $validated['event_key'], 'channel' => $validated['channel']],
            ['subject' => $validated['subject'] ?? null, 'body_template' => $validated['body_template'], 'is_active' => true],
        );

        return back()->with('status', "Saved {$validated['channel']} notification template for {$validated['event_key']}.");
    }

    public function notifications(Request $request): View
    {
        $user = $request->user();
        $logs = NotificationLog::query()
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id);
                if ($user->can('api_webhooks.manage_settings') && $user->company_id) {
                    $q->orWhere('company_id', $user->company_id);
                }
            })
            ->with('parcel:id,tracking_number')
            ->latest('id')
            ->paginate(25);

        return view('modules.integration.notifications', compact('logs'));
    }

    public function markNotificationRead(Request $request, NotificationLog $notificationLog): RedirectResponse
    {
        $user = $request->user();
        if ((int) $notificationLog->user_id !== (int) $user->id && ! $user->isSuperAdmin()) {
            abort(403);
        }

        $notificationLog->update(['read_at' => now()]);

        return back()->with('status', 'Notification marked as read.');
    }
}
