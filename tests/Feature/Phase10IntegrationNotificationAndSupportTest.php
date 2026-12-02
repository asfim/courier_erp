<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Integration\Models\MerchantApiKey;
use App\Modules\Integration\Models\NotificationLog;
use App\Modules\Integration\Models\NotificationTemplate;
use App\Modules\Integration\Models\WebhookDelivery;
use App\Modules\Integration\Models\WebhookEndpoint;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\System\Services\SettingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase10IntegrationNotificationAndSupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function seedEnvironment(): array
    {
        $companyA = Company::create(['name' => 'Alpha Express', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Express', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka Hub', 'code' => 'DHK-A', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta Hub', 'code' => 'BET-B', 'branch_type' => 'main', 'operating_status' => 'active']);

        $adminA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $adminA->assignRole('Company Admin');

        $adminB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchB->id]);
        $adminB->assignRole('Company Admin');

        $supportAgent = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'staff']);
        $supportAgent->assignRole('Support Agent');

        $rider = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'staff']);
        $rider->assignRole('Delivery Man');

        $merchantUserA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserA->assignRole('Merchant');

        $merchantA = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserA->id,
            'merchant_code' => 'MRC-API01',
            'business_name' => 'TechKart BD',
            'owner_name' => 'Tariq Hasan',
            'business_type' => 'electronics',
            'phone' => '01711000001',
            'email' => 'techkart@test.local',
            'address' => 'Banani, Dhaka',
            'default_inside_city_charge' => '80.00',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        $merchantUserOther = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserOther->assignRole('Merchant');

        $merchantOther = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserOther->id,
            'merchant_code' => 'MRC-API02',
            'business_name' => 'Other Vendor',
            'owner_name' => 'Rashed Mia',
            'business_type' => 'retail',
            'phone' => '01711000002',
            'email' => 'other@test.local',
            'address' => 'Mirpur, Dhaka',
            'status' => 'active',
        ]);

        $customerUser = User::factory()->create([
            'company_id' => $companyA->id,
            'primary_branch_id' => $branchA->id,
            'user_type' => 'customer',
            'phone' => '01855000011',
            'email' => 'sadia@test.local',
        ]);
        $customerUser->assignRole('Customer');

        $customer = Customer::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'user_id' => $customerUser->id,
            'customer_code' => 'CUS-1001',
            'name' => 'Sadia Islam',
            'phone' => '01855000011',
            'email' => 'sadia@test.local',
            'status' => 'active',
        ]);

        return compact(
            'companyA',
            'companyB',
            'branchA',
            'branchB',
            'adminA',
            'adminB',
            'supportAgent',
            'rider',
            'merchantUserA',
            'merchantA',
            'merchantUserOther',
            'merchantOther',
            'customerUser',
            'customer',
        );
    }

    public function test_merchant_api_key_authentication_rest_lifecycle_and_tenant_isolation(): void
    {
        $env = $this->seedEnvironment();

        // 1. Merchant generates an API Key + Secret via web console
        $this->actingAs($env['merchantUserA'])
            ->post(route('integrations.api-keys.store'), [
                'name' => 'Storefront Integration',
                'rate_limit_per_minute' => 120,
            ])
            ->assertRedirect();

        $once = session('api_secret_once');
        $this->assertNotEmpty($once['api_key']);
        $this->assertNotEmpty($once['api_secret']);

        // Clear web session/guard before testing API-key & unauthenticated flows
        auth()->guard('web')->logout();
        session()->flush();
        app('auth')->forgetGuards();

        // 2. Unauthenticated or invalid secret requests rejected
        $this->getJson('/api/v1/parcels')->assertStatus(401);
        $this->getJson('/api/v1/parcels', [
            'X-API-Key' => $once['api_key'],
            'X-API-Secret' => 'wrong-secret',
        ])->assertStatus(401);

        $headers = [
            'X-API-Key' => $once['api_key'],
            'X-API-Secret' => $once['api_secret'],
        ];

        // 3. Pricing estimate endpoint
        $this->postJson('/api/v1/pricing/estimate', [
            'weight_kg' => 2.0,
            'payment_type' => 'cod',
            'cod_amount' => 1000,
        ], $headers)->assertOk()->assertJsonStructure(['data' => ['total_charge']]);

        // 4. Book parcel over REST API v1
        $bookResp = $this->postJson('/api/v1/parcels', [
            'invoice_number' => 'INV-REST-100',
            'payment_type' => 'cod',
            'receiver_name' => 'Sadia Islam',
            'receiver_phone' => '01855000011',
            'receiver_address' => 'Road 12, Gulshan, Dhaka',
            'product_description' => 'Wireless Keyboard',
            'weight_kg' => 1.5,
            'cod_amount' => 2500,
        ], $headers)->assertCreated();

        $trackingNumber = $bookResp->json('data.tracking_number');
        $this->assertNotEmpty($trackingNumber);
        $this->assertSame('api', $bookResp->json('data.booking_source'));

        // 5. Query own parcel + wallet + settlements
        $this->getJson("/api/v1/parcels/{$trackingNumber}", $headers)
            ->assertOk()
            ->assertJsonPath('data.tracking_number', $trackingNumber);

        $this->getJson('/api/v1/wallet', $headers)
            ->assertOk()
            ->assertJsonPath('data.merchant_code', 'MRC-API01');

        $this->getJson('/api/v1/settlements', $headers)->assertOk();

        // 6. Cross-merchant isolation: cannot view another merchant's parcel
        /** @var ParcelBookingService $bookingService */
        $bookingService = app(ParcelBookingService::class);
        $otherParcel = $bookingService->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantOther']->id,
            'sender_name' => $env['merchantOther']->business_name,
            'sender_phone' => $env['merchantOther']->phone,
            'sender_address' => $env['merchantOther']->address,
            'receiver_name' => 'Karim',
            'receiver_phone' => '01900000099',
            'receiver_address' => 'Mirpur',
            'product_description' => 'Shoes',
            'weight_kg' => 1.0,
            'payment_type' => 'prepaid',
            'cod_amount' => 0,
        ], $env['merchantUserOther']);

        $this->getJson("/api/v1/parcels/{$otherParcel->tracking_number}", $headers)->assertStatus(404);

        // 7. Cancel own parcel via API
        $this->postJson("/api/v1/parcels/{$trackingNumber}/cancel", [
            'reason' => 'Customer requested cancellation',
        ], $headers)->assertOk()->assertJsonPath('data.current_status', 'Cancelled');

        // 8. Sanctum Bearer token works cleanly on same endpoint
        $token = $env['merchantUserA']->createToken('erp-test')->plainTextToken;
        $this->getJson('/api/v1/parcels', [
            'Authorization' => "Bearer {$token}",
        ])->assertOk();

        // 9. Revoke key rejects subsequent API calls
        $apiKeyModel = MerchantApiKey::query()->where('api_key', $once['api_key'])->firstOrFail();
        $this->assertNotNull($apiKeyModel->last_used_at);
        $this->actingAs($env['merchantUserA'])
            ->delete(route('integrations.api-keys.destroy', $apiKeyModel))
            ->assertRedirect();

        auth()->guard('web')->logout();
        session()->flush();
        app('auth')->forgetGuards();

        $this->getJson('/api/v1/parcels', $headers)->assertStatus(401);
    }

    public function test_inbound_woocommerce_and_shopify_signed_webhooks_sync_parcels_and_reject_tampering(): void
    {
        $env = $this->seedEnvironment();

        $secret = 'whsec_ecommerce_shared_secret';
        WebhookEndpoint::create([
            'company_id' => $env['companyA']->id,
            'merchant_id' => $env['merchantA']->id,
            'name' => 'Storefront Signing Key',
            'url' => 'https://store.example.test/webhook',
            'signing_secret' => $secret,
            'subscribed_events' => ['parcel.booked'],
            'is_active' => true,
            'created_by' => $env['merchantUserA']->id,
        ]);

        Http::fake(['https://store.example.test/*' => Http::response('OK', 200)]);

        $wooPayload = json_encode([
            'id' => 5001,
            'payment_method' => 'cod',
            'total' => '1450.00',
            'shipping' => [
                'first_name' => 'Ahsan',
                'last_name' => 'Kabir',
                'address_1' => 'House 7, Uttara',
                'city' => 'Dhaka',
                'phone' => '01788112233',
            ],
            'line_items' => [['name' => 'Smart Watch']],
        ], JSON_THROW_ON_ERROR);

        // Missing or tampered signature -> 401
        $this->call('POST', "/api/v1/webhooks/woocommerce/{$env['merchantA']->merchant_code}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $wooPayload)->assertStatus(401);

        $this->call('POST', "/api/v1/webhooks/woocommerce/{$env['merchantA']->merchant_code}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WC_WEBHOOK_SIGNATURE' => 'tampered-hmac',
        ], $wooPayload)->assertStatus(401);

        // Valid WooCommerce signature -> 201 parcel created
        $wooSig = base64_encode(hash_hmac('sha256', $wooPayload, $secret, true));
        $wooResp = $this->call('POST', "/api/v1/webhooks/woocommerce/{$env['merchantA']->merchant_code}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WC_WEBHOOK_SIGNATURE' => $wooSig,
        ], $wooPayload);
        $wooResp->assertCreated();
        $this->assertSame('woocommerce', $wooResp->json('data.booking_source'));
        $this->assertSame('WOO-5001', $wooResp->json('data.invoice_number'));

        // Valid Shopify signature -> 201 parcel created
        $shopifyPayload = json_encode([
            'id' => 9002,
            'gateway' => 'stripe',
            'total_price' => '2200.00',
            'shipping_address' => [
                'name' => 'Farhana Rahman',
                'phone' => '01899112233',
                'address1' => 'House 19, Bashundhara',
                'city' => 'Dhaka',
            ],
            'line_items' => [['title' => 'Bluetooth Earbuds']],
        ], JSON_THROW_ON_ERROR);

        $shopifySig = base64_encode(hash_hmac('sha256', $shopifyPayload, $secret, true));
        $shopifyResp = $this->call('POST', "/api/v1/webhooks/shopify/{$env['merchantA']->merchant_code}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $shopifySig,
        ], $shopifyPayload);
        $shopifyResp->assertCreated();
        $this->assertSame('shopify', $shopifyResp->json('data.booking_source'));
        $this->assertSame('SHO-9002', $shopifyResp->json('data.invoice_number'));
    }

    public function test_outbound_signed_webhook_dispatch_hmac_verification_and_manual_retry(): void
    {
        $env = $this->seedEnvironment();

        $this->actingAs($env['merchantUserA'])
            ->post(route('integrations.webhooks.store'), [
                'name' => 'Merchant ERP Listener',
                'url' => 'https://merchant-hook.test/events',
                'subscribed_events' => ['parcel.booked', 'parcel.status_changed', 'parcel.delivered'],
            ])
            ->assertRedirect();

        $secret = (string) session('webhook_secret_once');
        $this->assertNotEmpty($secret);

        Http::fake([
            'https://merchant-hook.test/*' => Http::sequence()
                ->push('Upstream Timeout', 500)
                ->push('Accepted', 200)
                ->push('Accepted', 200),
        ]);

        /** @var ParcelBookingService $bookingService */
        $bookingService = app(ParcelBookingService::class);
        $parcel = $bookingService->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Rafi Ahmed',
            'receiver_phone' => '01755000012',
            'receiver_address' => 'Dhanmondi, Dhaka',
            'product_description' => 'Camera Lens',
            'weight_kg' => 0.8,
            'payment_type' => 'cod',
            'cod_amount' => 1500,
        ], $env['merchantUserA']);

        $delivery = WebhookDelivery::query()->where('event_name', 'parcel.booked')->firstOrFail();
        $this->assertSame('retrying', $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);
        $this->assertSame(500, $delivery->http_status);

        Http::assertSent(function ($request) use ($secret): bool {
            $sig = $request->header('X-CourierERP-Signature')[0] ?? '';

            return $request->url() === 'https://merchant-hook.test/events'
                && hash_equals(hash_hmac('sha256', $request->body(), $secret), $sig);
        });

        // Merchant opens Integrations page and manually retries failed delivery -> 200 delivered
        $this->actingAs($env['merchantUserA'])
            ->get(route('integrations.index'))
            ->assertOk()
            ->assertSee($delivery->event_id);

        $this->actingAs($env['merchantUserA'])
            ->post(route('integrations.webhooks.retry', $delivery))
            ->assertRedirect();

        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(2, $delivery->attempt_count);

        // Status transition dispatches parcel.status_changed
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);
        $fsm->transition($parcel, 'Received at Origin Branch', $env['adminA'], ['branch_id' => $env['branchA']->id]);

        $statusDelivery = WebhookDelivery::query()->where('event_name', 'parcel.status_changed')->firstOrFail();
        $this->assertSame('delivered', $statusDelivery->status);
    }

    public function test_multi_channel_notifications_templates_and_inbox_read_flow(): void
    {
        $env = $this->seedEnvironment();

        /** @var SettingService $settings */
        $settings = app(SettingService::class);
        $settings->set('notifications', 'sms_gateway_url', 'https://sms.test/send', 'string', false, $env['companyA']->id, $env['adminA']->id);
        $settings->set('notifications', 'whatsapp_gateway_url', 'https://wa.test/send', 'string', false, $env['companyA']->id, $env['adminA']->id);

        $this->actingAs($env['adminA'])
            ->post(route('integrations.templates.store'), [
                'event_key' => 'parcel.booked',
                'channel' => 'sms',
                'subject' => 'Booked',
                'body_template' => 'SMS: {tracking_number} booked for {receiver_name}. COD {cod_amount}.',
            ])
            ->assertRedirect();

        $this->actingAs($env['adminA'])
            ->post(route('integrations.templates.store'), [
                'event_key' => 'parcel.booked',
                'channel' => 'whatsapp',
                'subject' => 'WhatsApp',
                'body_template' => 'WA: Tracking {tracking_number} created!',
            ])
            ->assertRedirect();

        Http::fake([
            'https://sms.test/*' => Http::response('QUEUED', 200),
            'https://wa.test/*' => Http::response('SENT', 200),
        ]);

        /** @var ParcelBookingService $bookingService */
        $bookingService = app(ParcelBookingService::class);
        $parcel = $bookingService->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'customer_id' => $env['customer']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Sadia Islam',
            'receiver_phone' => '01855000011',
            'receiver_address' => 'Banani, Dhaka',
            'product_description' => 'Books',
            'weight_kg' => 1.0,
            'payment_type' => 'cod',
            'cod_amount' => 950,
        ], $env['adminA']);

        $merchantDbLog = NotificationLog::query()
            ->where('user_id', $env['merchantUserA']->id)
            ->where('channel', 'database')
            ->firstOrFail();

        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $env['customerUser']->id,
            'channel' => 'database',
            'parcel_id' => $parcel->id,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'parcel_id' => $parcel->id,
            'channel' => 'sms',
            'status' => 'sent',
            'recipient' => '01855000011',
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'parcel_id' => $parcel->id,
            'channel' => 'whatsapp',
            'status' => 'sent',
            'recipient' => '01855000011',
        ]);

        // Cross-user isolation on mark-as-read
        $this->actingAs($env['merchantUserOther'])
            ->post(route('notifications.read', $merchantDbLog))
            ->assertStatus(403);

        // Recipient opens notifications inbox and marks notification read
        $this->actingAs($env['merchantUserA'])
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee($parcel->tracking_number);

        $this->actingAs($env['merchantUserA'])
            ->post(route('notifications.read', $merchantDbLog))
            ->assertRedirect();

        $this->assertNotNull($merchantDbLog->fresh()->read_at);
    }

    public function test_support_ticket_sla_internal_note_privacy_and_tenant_isolation(): void
    {
        $env = $this->seedEnvironment();

        /** @var ParcelBookingService $bookingService */
        $bookingService = app(ParcelBookingService::class);
        $parcel = $bookingService->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'customer_id' => $env['customer']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Sadia Islam',
            'receiver_phone' => '01855000011',
            'receiver_address' => 'Banani, Dhaka',
            'product_description' => 'Laptop Bag',
            'weight_kg' => 1.0,
            'payment_type' => 'cod',
            'cod_amount' => 1800,
        ], $env['merchantUserA']);

        // Delivery Man without support.view/api_webhooks.view cannot access either portal
        $this->actingAs($env['rider'])->get(route('support.index'))->assertStatus(403);
        $this->actingAs($env['rider'])->get(route('integrations.index'))->assertStatus(403);

        // Merchant opens Urgent support ticket -> 4h SLA
        $this->actingAs($env['merchantUserA'])
            ->post(route('support.store'), [
                'parcel_id' => $parcel->id,
                'category' => 'parcel_delay',
                'priority' => 'urgent',
                'subject' => 'Urgent hub hold check',
                'description' => 'Customer waiting since morning.',
            ])
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();
        $this->assertSame('open', $ticket->status);
        $this->assertSame(4, (int) round($ticket->created_at->diffInHours($ticket->sla_due_at)));

        // Cross-tenant & cross-company access blocked
        $this->actingAs($env['merchantUserOther'])->get(route('support.show', $ticket))->assertStatus(403);
        $this->actingAs($env['adminB'])->get(route('support.show', $ticket))->assertStatus(403);

        // Merchant cannot post internal notes (403)
        $this->actingAs($env['merchantUserA'])
            ->post(route('support.reply', $ticket), [
                'message' => 'Trying internal flag',
                'is_internal_note' => '1',
            ])
            ->assertStatus(403);

        // Support agent posts internal note (must NOT set first_responded_at or leak to merchant)
        $this->actingAs($env['supportAgent'])
            ->post(route('support.reply', $ticket), [
                'message' => 'Internal security escalation note',
                'is_internal_note' => '1',
            ])
            ->assertRedirect();

        $this->assertNull($ticket->fresh()->first_responded_at);

        // Support agent posts public reply -> sets first_responded_at and in_progress
        $this->actingAs($env['supportAgent'])
            ->post(route('support.reply', $ticket), [
                'message' => 'We have prioritized dispatch for this parcel.',
            ])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertNotNull($ticket->first_responded_at);
        $this->assertSame('in_progress', $ticket->status);

        // Merchant sees public reply, NEVER sees internal note
        $this->actingAs($env['merchantUserA'])
            ->get(route('support.show', $ticket))
            ->assertOk()
            ->assertSee('We have prioritized dispatch for this parcel.')
            ->assertDontSee('Internal security escalation note');

        // Support agent assigns and resolves ticket -> sets resolved_at
        $this->actingAs($env['supportAgent'])
            ->post(route('support.assign', $ticket), [
                'assigned_to' => $env['supportAgent']->id,
                'status' => 'resolved',
            ])
            ->assertRedirect();

        $ticket->refresh();
        $this->assertSame($env['supportAgent']->id, $ticket->assigned_to);
        $this->assertSame('resolved', $ticket->status);
        $this->assertNotNull($ticket->resolved_at);

        // SLA breach badge check on index for past-due open ticket
        $breachedTicket = SupportTicket::create([
            'company_id' => $env['companyA']->id,
            'branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'created_by' => $env['merchantUserA']->id,
            'ticket_number' => 'TKT-BREACHED-001',
            'category' => 'general',
            'priority' => 'high',
            'subject' => 'Past due inquiry',
            'description' => 'Overdue SLA check',
            'status' => 'open',
            'sla_due_at' => now()->subHour(),
        ]);

        $this->actingAs($env['supportAgent'])
            ->get(route('support.index'))
            ->assertOk()
            ->assertSee($breachedTicket->ticket_number)
            ->assertSee('SLA Breached');

        NotificationTemplate::query()->count(); // verify model loaded cleanly
    }
}
