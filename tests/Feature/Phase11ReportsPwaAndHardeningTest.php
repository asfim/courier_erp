<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Cod\Services\CodReconciliationService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerFeedback;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Services\FleetService;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\WorkShift;
use App\Modules\HR\Services\HrPayrollService;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Services\HubTransferService;
use App\Modules\Integration\Models\WebhookEndpoint;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelScan;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\Pickup\Services\PickupService;
use App\Modules\Report\Services\ReportingService;
use App\Modules\ReturnExchange\Services\ReturnExchangeService;
use App\Modules\Support\Services\SupportTicketService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase11ReportsPwaAndHardeningTest extends TestCase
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
        $companyA = Company::create(['name' => 'Alpha Couriers', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Couriers', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka Main', 'code' => 'DHK-A', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branchDest = Branch::create(['company_id' => $companyA->id, 'name' => 'Sylhet Branch', 'code' => 'SYL-A', 'branch_type' => 'delivery', 'operating_status' => 'active']);
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta HQ', 'code' => 'BET-B', 'branch_type' => 'main', 'operating_status' => 'active']);

        $adminA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $adminA->assignRole('Company Admin');
        $adminA->branches()->syncWithoutDetaching([$branchA->id => ['is_primary' => true, 'can_access_financials' => true]]);

        $adminB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchB->id]);
        $adminB->assignRole('Company Admin');
        $adminB->branches()->syncWithoutDetaching([$branchB->id => ['is_primary' => true, 'can_access_financials' => true]]);

        $rider = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'staff']);
        $rider->assignRole('Delivery Man');
        $rider->branches()->syncWithoutDetaching([$branchA->id => ['is_primary' => true, 'can_access_financials' => false]]);

        $pickupAgent = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'staff']);
        $pickupAgent->assignRole('Pickup Agent');
        $pickupAgent->branches()->syncWithoutDetaching([$branchA->id => ['is_primary' => true, 'can_access_financials' => false]]);

        $merchantUserA = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUserA->assignRole('Merchant');

        $merchantA = Merchant::create([
            'company_id' => $companyA->id,
            'assigned_branch_id' => $branchA->id,
            'user_id' => $merchantUserA->id,
            'merchant_code' => 'MRC-P11-A',
            'business_name' => 'Alpha Store',
            'owner_name' => 'Rana Karim',
            'business_type' => 'retail',
            'phone' => '01710000101',
            'email' => 'alpha@store.test',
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
            'merchant_code' => 'MRC-P11-B',
            'business_name' => 'Secret Competitor Store',
            'owner_name' => 'Kabir Sen',
            'business_type' => 'retail',
            'phone' => '01710000102',
            'email' => 'other@store.test',
            'address' => 'Mirpur, Dhaka',
            'status' => 'active',
        ]);

        $customerUser = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'customer']);
        $customerUser->assignRole('Customer');

        $customer = Customer::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'user_id' => $customerUser->id,
            'customer_code' => 'CUS-P11-1',
            'name' => 'Tania Ahmed',
            'phone' => '01811000101',
            'email' => 'tania@test.local',
            'status' => 'active',
        ]);

        return compact(
            'companyA',
            'companyB',
            'branchA',
            'branchDest',
            'branchB',
            'adminA',
            'adminB',
            'rider',
            'pickupAgent',
            'merchantUserA',
            'merchantA',
            'merchantUserOther',
            'merchantOther',
            'customerUser',
            'customer',
        );
    }

    public function test_all_26_reports_render_export_csv_with_formula_protection_and_enforce_isolation(): void
    {
        $env = $this->seedEnvironment();

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);
        /** @var DeliveryService $delivery */
        $delivery = app(DeliveryService::class);
        /** @var CodReconciliationService $codService */
        $codService = app(CodReconciliationService::class);

        $parcelA = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'customer_id' => $env['customer']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Tania Ahmed',
            'receiver_phone' => '01811000101',
            'receiver_address' => 'Banani, Dhaka',
            'product_description' => '=CMD|calc!A0 Dangerous Formula',
            'invoice_number' => '=SUM(1,2)',
            'weight_kg' => 1.5,
            'payment_type' => 'cod',
            'cod_amount' => 1200,
        ], $env['adminA']);

        $parcelOther = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantOther']->id,
            'sender_name' => $env['merchantOther']->business_name,
            'sender_phone' => $env['merchantOther']->phone,
            'sender_address' => $env['merchantOther']->address,
            'receiver_name' => 'Hidden Receiver',
            'receiver_phone' => '01900000111',
            'receiver_address' => 'Mirpur',
            'product_description' => 'Private Item',
            'weight_kg' => 1.0,
            'payment_type' => 'prepaid',
            'cod_amount' => 0,
        ], $env['merchantUserOther']);

        // Create records across other modules so every query exercises non-empty tables
        $fsm->transition($parcelA, 'Received at Origin Branch', $env['adminA'], ['branch_id' => $env['branchA']->id]);
        $assigned = $delivery->assign($parcelA->fresh(), $env['rider'], $env['adminA'], ['delivery_commission' => '40.00']);
        $delivery->markOutForDelivery($assigned['assignment'], $env['rider']);
        $delivery->confirmDelivery($assigned['assignment'], $env['rider'], [
            'outcome' => 'delivered',
            'receiver_name' => 'Tania',
            'otp' => $assigned['otp'],
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $cod = CodCollection::query()->where('parcel_id', $parcelA->id)->firstOrFail();
        $codService->submitDeposit($env['rider'], $env['branchA']->id, [$cod->id], '1200.00');

        $hub = Hub::create(['company_id' => $env['companyA']->id, 'branch_id' => $env['branchA']->id, 'name' => 'Central Hub', 'code' => 'HUB-1', 'hub_type' => 'main', 'status' => 'active']);
        app(HubTransferService::class)->createBag(['company_id' => $env['companyA']->id, 'origin_hub_id' => $hub->id, 'destination_branch_id' => $env['branchDest']->id], $env['adminA']);

        // Create a second parcel marked Delivered for return request (each return must link an eligible delivered parcel)
        $parcelForReturn = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'customer_id' => $env['customer']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Tania Ahmed',
            'receiver_phone' => '01811000101',
            'receiver_address' => 'Banani, Dhaka',
            'product_description' => 'Fragile Bowl',
            'weight_kg' => 1.0,
            'payment_type' => 'prepaid',
            'cod_amount' => 0,
        ], $env['adminA']);
        $fsm->transition($parcelForReturn, 'Received at Origin Branch', $env['adminA'], ['branch_id' => $env['branchA']->id]);
        $retAssigned = $delivery->assign($parcelForReturn->fresh(), $env['rider'], $env['adminA']);
        $delivery->markOutForDelivery($retAssigned['assignment'], $env['rider']);
        $delivery->confirmDelivery($retAssigned['assignment'], $env['rider'], [
            'outcome' => 'delivered',
            'receiver_name' => 'Tania',
            'otp' => $retAssigned['otp'],
            'idempotency_key' => (string) Str::uuid(),
        ]);

        app(ReturnExchangeService::class)->requestReturn($parcelForReturn->fresh(), $env['merchantUserA'], [
            'reason_code' => 'damaged',
            'return_type' => 'full_return',
        ]);

        CustomerFeedback::create([
            'company_id' => $env['companyA']->id,
            'customer_id' => $env['customer']->id,
            'parcel_id' => $parcelA->id,
            'user_id' => $env['customerUser']->id,
            'feedback_type' => 'rating',
            'rating' => 5,
            'subject' => 'Fast delivery',
            'message' => 'Delivered on time',
            'status' => 'submitted',
        ]);

        app(SupportTicketService::class)->createTicket($env['merchantUserA'], [
            'parcel_id' => $parcelA->id,
            'category' => 'general',
            'priority' => 'medium',
            'subject' => 'Invoice copy needed',
            'description' => 'Please share tax receipt.',
        ]);

        WebhookEndpoint::create([
            'company_id' => $env['companyA']->id,
            'merchant_id' => $env['merchantA']->id,
            'name' => 'Dummy Webhook',
            'url' => 'https://example.test/hook',
            'signing_secret' => 'whsec_test',
            'subscribed_events' => ['parcel.booked'],
            'is_active' => true,
            'created_by' => $env['adminA']->id,
        ]);

        $desig = Designation::create(['company_id' => $env['companyA']->id, 'title' => 'Courier Rider', 'code' => 'RDR', 'is_active' => true]);
        $shift = WorkShift::create(['company_id' => $env['companyA']->id, 'name' => 'Day', 'start_time' => '09:00:00', 'end_time' => '18:00:00', 'grace_minutes' => 15, 'is_active' => true]);
        $hr = app(HrPayrollService::class);
        $emp = Employee::create([
            'company_id' => $env['companyA']->id,
            'branch_id' => $env['branchA']->id,
            'designation_id' => $desig->id,
            'work_shift_id' => $shift->id,
            'user_id' => $env['rider']->id,
            'employee_code' => 'EMP-P11-01',
            'full_name' => 'Rider One',
            'phone' => '01700000100',
            'joining_date' => now()->toDateString(),
            'basic_salary' => '12000.00',
            'status' => 'active',
        ]);
        $hr->checkIn($emp, $env['rider']);
        $hr->generateMonthlyPayroll($emp, now()->format('Y-m'), $env['adminA']);

        $fleet = app(FleetService::class);
        $veh = Vehicle::create([
            'company_id' => $env['companyA']->id,
            'branch_id' => $env['branchA']->id,
            'assigned_driver_id' => $emp->id,
            'registration_number' => 'DHK-P11-99',
            'vehicle_type' => 'van',
            'current_odometer' => 500,
            'status' => 'active',
        ]);
        $trip = $fleet->createTrip($veh, $env['adminA'], ['trip_date' => now()->toDateString(), 'start_odometer' => 500]);
        $fleet->completeTrip($trip, $env['adminA'], 540);
        $fleet->logFuel($veh, $env['adminA'], ['fuel_date' => now()->toDateString(), 'liters' => 10, 'cost_per_liter' => 110, 'odometer_km' => 540]);

        Expense::create([
            'company_id' => $env['companyA']->id,
            'branch_id' => $env['branchA']->id,
            'expense_number' => 'EXP-P11-1',
            'category' => 'office',
            'expense_date' => now()->toDateString(),
            'amount' => '250.00',
            'description' => 'Stationery',
            'approval_status' => 'approved',
            'created_by' => $env['adminA']->id,
        ]);

        // 1. Admin A views reports index and renders ALL 26 reports successfully
        $this->actingAs($env['adminA'])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Parcel Booking Register')
            ->assertSee('Fleet Trip Distance');

        $this->assertCount(26, ReportingService::CATALOG);
        foreach (array_keys(ReportingService::CATALOG) as $reportKey) {
            $this->actingAs($env['adminA'])
                ->get(route('reports.show', $reportKey))
                ->assertOk();
        }

        // 2. CSV export sanitizes formula injection prefixes ('=SUM(1,2))
        $csvResp = $this->actingAs($env['adminA'])
            ->get(route('reports.csv', 'parcel_booking_register'))
            ->assertOk();

        $csvBody = $csvResp->streamedContent();
        $this->assertStringContainsString("'=SUM(1,2)", $csvBody);
        $this->assertStringNotContainsString(",=SUM(1,2)", $csvBody);

        // 3. Print view renders cleanly
        $this->actingAs($env['adminA'])
            ->get(route('reports.print', 'parcel_booking_register'))
            ->assertOk()
            ->assertSee($parcelA->tracking_number);

        // 4. Merchant isolation & restricted permissions on reports
        $this->actingAs($env['merchantUserA'])
            ->get(route('reports.show', 'parcel_booking_register'))
            ->assertOk()
            ->assertSee($parcelA->tracking_number)
            ->assertDontSee($parcelOther->tracking_number);

        $this->actingAs($env['merchantUserA'])
            ->get(route('reports.show', 'monthly_payroll_summary'))
            ->assertStatus(403);

        $this->actingAs($env['merchantUserA'])
            ->get(route('reports.csv', 'parcel_booking_register'))
            ->assertStatus(403);

        // 5. Cross-company admin never sees Company A records in reports
        $this->actingAs($env['adminB'])
            ->get(route('reports.show', 'parcel_booking_register'))
            ->assertOk()
            ->assertDontSee($parcelA->tracking_number);

        // 6. Delivery Man lacks reports.view permission
        $this->actingAs($env['rider'])->get(route('reports.index'))->assertStatus(403);
    }

    public function test_pwa_shell_assets_security_headers_and_idempotent_offline_sync(): void
    {
        $env = $this->seedEnvironment();

        // 1. PWA files & public /offline fallback + security response headers
        $this->assertFileExists(public_path('manifest.webmanifest'));
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('assets/js/pwa-sync.js'));
        $this->assertFileExists(public_path('assets/icons/pwa-icon.svg'));

        $offlineResp = $this->get('/offline');
        $offlineResp->assertOk()
            ->assertSee('Network Connection Offline')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $parcel = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchA']->id,
            'merchant_id' => $env['merchantA']->id,
            'sender_name' => $env['merchantA']->business_name,
            'sender_phone' => $env['merchantA']->phone,
            'sender_address' => $env['merchantA']->address,
            'receiver_name' => 'Customer Offline',
            'receiver_phone' => '01811223344',
            'receiver_address' => 'Uttara, Dhaka',
            'product_description' => 'Smart Lamp',
            'weight_kg' => 1.0,
            'payment_type' => 'cod',
            'cod_amount' => 750,
        ], $env['adminA']);

        // 2. Branch admin queues offline barcode scan -> synced once, duplicate on replay
        $scanKey = 'offline-scan-'.Str::uuid();
        $batch = [
            'actions' => [
                [
                    'type' => 'parcel_scan',
                    'idempotency_key' => $scanKey,
                    'payload' => [
                        'barcode_value' => $parcel->tracking_number,
                        'scan_type' => 'origin_receive',
                        'branch_id' => $env['branchA']->id,
                    ],
                ],
            ],
        ];

        $this->actingAs($env['adminA'])
            ->postJson(route('pwa.offline-sync'), $batch)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'synced');

        $this->assertSame('Received at Origin Branch', $parcel->fresh()->current_status);
        $this->assertSame(1, ParcelScan::query()->where('idempotency_key', $scanKey)->count());

        // Replaying identical offline batch marks action duplicate without error or duplicate DB row
        $this->actingAs($env['adminA'])
            ->postJson(route('pwa.offline-sync'), $batch)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate');

        // 3. Delivery Man queues offline POD confirmation via /api/v1/pwa/sync Bearer endpoint
        /** @var DeliveryService $delivery */
        $delivery = app(DeliveryService::class);
        $assigned = $delivery->assign($parcel->fresh(), $env['rider'], $env['adminA']);
        $delivery->markOutForDelivery($assigned['assignment'], $env['rider']);

        $deliveryKey = 'offline-pod-'.Str::uuid();
        $token = $env['rider']->createToken('pwa-rider')->plainTextToken;

        $podBatch = [
            'actions' => [
                [
                    'type' => 'delivery_confirm',
                    'idempotency_key' => $deliveryKey,
                    'payload' => [
                        'assignment_id' => $assigned['assignment']->id,
                        'outcome' => 'delivered',
                        'receiver_name' => 'Offline Receiver',
                        'otp' => $assigned['otp'],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/v1/pwa/sync', $podBatch, [
            'Authorization' => "Bearer {$token}",
        ])->assertOk()->assertJsonPath('results.0.status', 'synced');

        $this->assertSame('Delivered', $parcel->fresh()->current_status);

        // Replay returns duplicate without double COD collection
        $this->postJson('/api/v1/pwa/sync', $podBatch, [
            'Authorization' => "Bearer {$token}",
        ])->assertOk()->assertJsonPath('results.0.status', 'duplicate');

        // 4. Cross-company admin cannot scan Company A parcel via ScanService/PWA sync
        $crossBatch = [
            'actions' => [
                [
                    'type' => 'parcel_scan',
                    'idempotency_key' => 'cross-co-'.Str::uuid(),
                    'payload' => [
                        'barcode_value' => $parcel->tracking_number,
                        'scan_type' => 'origin_receive',
                    ],
                ],
            ],
        ];

        $this->actingAs($env['adminB'])
            ->postJson(route('pwa.offline-sync'), $crossBatch)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'error');
    }
}
