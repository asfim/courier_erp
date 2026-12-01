<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\DeliveryZone;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelStatusHistory;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParcelBookingAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch1;

    private Branch $branch2;

    private User $admin;

    private Merchant $merchant1;

    private Merchant $merchant2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $this->branch1 = Branch::create(['company_id' => $this->company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $this->branch2 = Branch::create(['company_id' => $this->company->id, 'name' => 'Chattogram', 'code' => 'CTG-1', 'branch_type' => 'delivery', 'operating_status' => 'active']);

        $this->admin = User::factory()->create(['company_id' => $this->company->id, 'primary_branch_id' => $this->branch1->id]);
        $this->admin->assignRole('Super Admin');

        $mUser1 = User::factory()->create(['company_id' => $this->company->id, 'user_type' => 'merchant']);
        $mUser1->assignRole('Merchant');
        $this->merchant1 = Merchant::create([
            'company_id' => $this->company->id,
            'assigned_branch_id' => $this->branch1->id,
            'user_id' => $mUser1->id,
            'merchant_code' => 'MRC-00001',
            'business_name' => 'Merchant One',
            'owner_name' => 'Owner One',
            'phone' => '01711111111',
            'address' => 'Banani Dhaka',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);

        $mUser2 = User::factory()->create(['company_id' => $this->company->id, 'user_type' => 'merchant']);
        $mUser2->assignRole('Merchant');
        $this->merchant2 = Merchant::create([
            'company_id' => $this->company->id,
            'assigned_branch_id' => $this->branch2->id,
            'user_id' => $mUser2->id,
            'merchant_code' => 'MRC-00002',
            'business_name' => 'Merchant Two',
            'owner_name' => 'Owner Two',
            'phone' => '01822222222',
            'address' => 'Agrabad CTG',
            'cod_charge_percent' => '1.00',
            'status' => 'active',
        ]);
    }

    public function test_unique_tracking_number_idempotency_and_never_reused_after_delete(): void
    {
        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $key = (string) Str::uuid();

        $p1 = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'merchant_id' => $this->merchant1->id,
            'sender_name' => 'Merchant One',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Rahim',
            'receiver_phone' => '01911111111',
            'receiver_address' => 'Dhanmondi 27',
            'product_description' => 'Shoes',
            'weight_kg' => 1.0,
            'cod_amount' => 1000,
            'payment_type' => 'cod',
            'idempotency_key' => $key,
        ], $this->admin);

        // Same idempotency key returns identical parcel without creating duplicate
        $p1Duplicate = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'sender_name' => 'Merchant One',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Rahim',
            'receiver_phone' => '01911111111',
            'receiver_address' => 'Dhanmondi 27',
            'product_description' => 'Shoes',
            'idempotency_key' => $key,
        ], $this->admin);

        $this->assertSame($p1->id, $p1Duplicate->id);
        $this->assertMatchesRegularExpression('/^CRW-\d{8}-\d{6}$/', $p1->tracking_number);

        $firstTracking = $p1->tracking_number;
        $p1->delete();

        $p2 = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'sender_name' => 'Merchant One',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Karim',
            'receiver_phone' => '01922222222',
            'receiver_address' => 'Mirpur',
            'product_description' => 'Shirt',
        ], $this->admin);

        $this->assertNotSame($firstTracking, $p2->tracking_number);
    }

    public function test_booking_time_pricing_snapshot_is_unaffected_by_future_rate_changes(): void
    {
        $div = Division::create(['name' => 'Dhaka', 'code' => 'D1', 'status' => 'active']);
        $dist = District::create(['division_id' => $div->id, 'name' => 'Dhaka', 'code' => 'DT1', 'status' => 'active']);
        $upz = Upazila::create(['district_id' => $dist->id, 'name' => 'Gulshan', 'code' => 'U1', 'status' => 'active']);
        $zone = DeliveryZone::create([
            'company_id' => $this->company->id,
            'name' => 'Metro',
            'code' => 'Z1',
            'zone_type' => 'inside_city',
            'base_charge_1kg' => '60.00',
            'extra_kg_charge' => '15.00',
            'status' => 'active',
        ]);
        $area = Area::create(['upazila_id' => $upz->id, 'delivery_zone_id' => $zone->id, 'branch_id' => $this->branch1->id, 'name' => 'Banani', 'status' => 'active']);

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $parcel = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'merchant_id' => $this->merchant1->id,
            'sender_name' => 'Merchant One',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Ayesha',
            'receiver_phone' => '01933333333',
            'receiver_address' => 'Road 11, Banani',
            'receiver_area_id' => $area->id,
            'product_description' => 'Dress',
            'weight_kg' => 2.0,
            'cod_amount' => 2000,
            'payment_type' => 'cod',
        ], $this->admin);

        // 60 + 15 (extra 1kg) + 20 (1% of 2000 COD) = 95.00; net payable = 1905.00
        $this->assertSame('95.00', $parcel->charge->total_charge);
        $this->assertSame('1905.00', $parcel->charge->merchant_net_payable);

        // Now change zone rates and merchant COD percentage
        $zone->update(['base_charge_1kg' => '150.00', 'extra_kg_charge' => '50.00']);
        $this->merchant1->update(['cod_charge_percent' => '3.00']);

        $parcel->refresh()->load('charge');
        $this->assertSame('95.00', $parcel->charge->total_charge);
        $this->assertSame('1905.00', $parcel->charge->merchant_net_payable);
    }

    public function test_parcel_state_machine_enforces_23_statuses_and_immutable_history(): void
    {
        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);

        $this->assertCount(23, ParcelStateMachine::STATUSES);

        $parcel = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'sender_name' => 'Walk-in',
            'sender_phone' => '01700000000',
            'sender_address' => 'Counter',
            'receiver_name' => 'Receiver',
            'receiver_phone' => '01800000000',
            'receiver_address' => 'Uttara',
            'product_description' => 'Book',
        ], $this->admin);

        // Invalid jump directly to Delivered must be rejected
        $this->expectException(\DomainException::class);
        $fsm->transition($parcel, 'Delivered', $this->admin);
    }

    public function test_valid_lifecycle_prevents_redelivery_and_history_modification(): void
    {
        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);

        $parcel = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'destination_branch_id' => $this->branch1->id,
            'sender_name' => 'Merchant One',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Receiver',
            'receiver_phone' => '01800000000',
            'receiver_address' => 'Tejgaon',
            'product_description' => 'Watch',
        ], $this->admin);

        $fsm->transition($parcel, 'Received at Origin Branch', $this->admin, ['branch_id' => $this->branch1->id]);
        $fsm->transition($parcel, 'Delivery Assigned', $this->admin, ['branch_id' => $this->branch1->id]);
        $fsm->transition($parcel, 'Out for Delivery', $this->admin, ['branch_id' => $this->branch1->id]);
        $fsm->transition($parcel, 'Delivered', $this->admin, ['branch_id' => $this->branch1->id, 'remarks' => 'Signed by receiver']);

        $this->assertSame('Delivered', $parcel->fresh()->current_status);
        $this->assertFalse($fsm->canTransition('Delivered', 'Delivered'));
        $this->assertFalse($fsm->canTransition('Delivered', 'Cancelled'));

        $history = ParcelStatusHistory::query()->where('parcel_id', $parcel->id)->firstOrFail();
        $this->expectException(\LogicException::class);
        $history->update(['remarks' => 'Tampered']);
    }

    public function test_merchant_isolation_and_public_tracking_pii_masking(): void
    {
        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);

        $parcel = $booking->book([
            'company_id' => $this->company->id,
            'origin_branch_id' => $this->branch1->id,
            'merchant_id' => $this->merchant1->id,
            'sender_name' => 'Secret Merchant Name',
            'sender_phone' => '01799887766',
            'sender_address' => 'Secret Warehouse 99',
            'receiver_name' => 'Private Receiver Name',
            'receiver_phone' => '01955443322',
            'receiver_address' => 'Flat 4B, Secret Street',
            'product_description' => 'Laptop',
            'cod_amount' => 45000,
            'payment_type' => 'cod',
        ], $this->admin);

        // Merchant 2 cannot view, edit, print, or cancel Merchant 1's parcel
        $m2Session = ['2fa_verified_user_id' => $this->merchant2->user_id];
        $this->actingAs($this->merchant2->user)->withSession($m2Session)->get(route('parcels.show', $parcel))->assertForbidden();
        $this->actingAs($this->merchant2->user)->withSession($m2Session)->get(route('parcels.label', $parcel))->assertForbidden();
        $this->actingAs($this->merchant2->user)->withSession($m2Session)->post(route('parcels.cancel', $parcel), ['cancellation_reason' => 'Test'])->assertForbidden();

        // Merchant 1 CAN view their own parcel
        $m1Session = ['2fa_verified_user_id' => $this->merchant1->user_id];
        $this->actingAs($this->merchant1->user)->withSession($m1Session)->get(route('parcels.show', $parcel))->assertOk();

        // Public tracking accessible WITHOUT login and hides all PII & financial amounts
        $publicResp = $this->get(route('public.track.show', $parcel->tracking_number));
        $publicResp->assertOk();
        $publicResp->assertSee($parcel->tracking_number);
        $publicResp->assertSee('Booking Created');
        $publicResp->assertDontSee('01799887766');
        $publicResp->assertDontSee('01955443322');
        $publicResp->assertDontSee('Private Receiver Name');
        $publicResp->assertDontSee('Flat 4B, Secret Street');
        $publicResp->assertDontSee('Secret Merchant Name');
        $publicResp->assertDontSee('45000');
    }

    public function test_bulk_booking_csv_import_and_export_work(): void
    {
        $session = ['2fa_verified_user_id' => $this->admin->id];

        $this->actingAs($this->admin)->withSession($session)
            ->post(route('parcels.bulk.store'), [
                'company_id' => $this->company->id,
                'origin_branch_id' => $this->branch1->id,
                'merchant_id' => $this->merchant1->id,
                'rows' => [
                    [
                        'receiver_name' => 'Bulk One',
                        'receiver_phone' => '01710000001',
                        'receiver_address' => 'Mirpur 1',
                        'product_description' => 'Bag',
                        'weight_kg' => 1.5,
                        'cod_amount' => 1200,
                        'payment_type' => 'cod',
                        'booking_type' => 'regular',
                    ],
                    [
                        'receiver_name' => 'Bulk Two',
                        'receiver_phone' => '01710000002',
                        'receiver_address' => 'Uttara 3',
                        'product_description' => 'Cap',
                        'weight_kg' => 0.5,
                        'cod_amount' => 500,
                        'payment_type' => 'cod',
                        'booking_type' => 'express',
                    ],
                ],
            ])->assertRedirect(route('parcels.index'));

        $this->assertSame(2, Parcel::query()->count());

        $csvContent = "invoice_number,receiver_name,receiver_phone,receiver_address,product_description,quantity,weight_kg,cod_amount,payment_type,booking_type\nINV-CSV-1,CSV User,01730000003,Mohakhali Dhaka,Watch,1,1.0,1500,cod,regular\n";
        $file = UploadedFile::fake()->createWithContent('import.csv', $csvContent);

        $this->actingAs($this->admin)->withSession($session)
            ->post(route('parcels.import'), [
                'csv_file' => $file,
                'origin_branch_id' => $this->branch1->id,
                'merchant_id' => $this->merchant1->id,
            ])->assertRedirect(route('parcels.index'));

        $this->assertSame(3, Parcel::query()->count());

        $this->actingAs($this->admin)->withSession($session)
            ->get(route('parcels.export'))
            ->assertOk();
    }
}
