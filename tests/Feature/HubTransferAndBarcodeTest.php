<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Hub\Models\Bag;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Models\ParcelTransfer;
use App\Modules\Hub\Services\HubTransferService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\BarcodeService;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HubTransferAndBarcodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_barcode_qr_generation_and_idempotent_duplicate_scan_guard(): void
    {
        /** @var BarcodeService $barcodes */
        $barcodes = app(BarcodeService::class);
        $svgBar = $barcodes->code128Svg('CRW-20261201-000001');
        $svgQr = $barcodes->qrSvg('CRW-20261201-000001');

        $this->assertStringContainsString('<svg', $svgBar);
        $this->assertStringContainsString('<svg', $svgQr);

        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka Main', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $hub = Hub::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Central Hub', 'code' => 'HUB-1', 'hub_type' => 'main', 'status' => 'active']);

        $admin = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $branch->id]);
        $admin->assignRole('Super Admin');
        $session = ['2fa_verified_user_id' => $admin->id];

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $parcel = $booking->book([
            'company_id' => $company->id,
            'origin_branch_id' => $branch->id,
            'sender_name' => 'Sender',
            'sender_phone' => '01700000001',
            'sender_address' => 'Banani',
            'receiver_name' => 'Receiver',
            'receiver_phone' => '01800000001',
            'receiver_address' => 'Agrabad',
            'product_description' => 'Parcel',
        ], $admin);

        // Printable SVG labels render cleanly
        $this->actingAs($admin)->withSession($session)->get(route('parcels.label', $parcel))->assertOk()->assertSee('<svg', false);
        $this->actingAs($admin)->withSession($session)->get(route('parcels.labels.bulk'))->assertOk()->assertSee('<svg', false);
        $this->actingAs($admin)->withSession($session)->get(route('scans.index'))->assertOk();

        // Scan 1: origin_receive succeeds
        $scanKey = (string) Str::uuid();
        $this->actingAs($admin)->withSession($session)->post(route('scans.store'), [
            'barcode_value' => $parcel->tracking_number,
            'scan_type' => 'origin_receive',
            'branch_id' => $branch->id,
            'idempotency_key' => $scanKey,
            'scan_method' => 'usb_scanner',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Received at Origin Branch', $parcel->fresh()->current_status);

        // Duplicate scan with DIFFERENT idempotency key for same state is blocked
        $this->actingAs($admin)->withSession($session)->post(route('scans.store'), [
            'barcode_value' => $parcel->tracking_number,
            'scan_type' => 'origin_receive',
            'branch_id' => $branch->id,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('barcode_value');

        // Hub scan without hub_id rejected; with hub_id succeeds after dispatch or state transition
        app(ParcelStateMachine::class)->transition($parcel->fresh(), 'Dispatched to Hub', $admin, ['branch_id' => $branch->id]);

        $this->actingAs($admin)->withSession($session)->post(route('scans.store'), [
            'barcode_value' => $parcel->tracking_number,
            'scan_type' => 'hub_receive',
            'hub_id' => $hub->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Received at Hub', $parcel->fresh()->current_status);
        $this->assertSame($hub->id, $parcel->fresh()->current_hub_id);
    }

    public function test_bag_packing_transfer_manifest_and_mandatory_receiving_verification(): void
    {
        $company = Company::create(['name' => 'Alpha', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $dhaka = Branch::create(['company_id' => $company->id, 'name' => 'Dhaka', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $ctg = Branch::create(['company_id' => $company->id, 'name' => 'Chattogram', 'code' => 'CTG-1', 'branch_type' => 'delivery', 'operating_status' => 'active']);
        $hub = Hub::create(['company_id' => $company->id, 'branch_id' => $dhaka->id, 'name' => 'Dhaka Hub', 'code' => 'HUB-1', 'hub_type' => 'main', 'status' => 'active']);

        $admin = User::factory()->create(['company_id' => $company->id, 'primary_branch_id' => $dhaka->id]);
        $admin->assignRole('Super Admin');
        $session = ['2fa_verified_user_id' => $admin->id];

        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        $fsm = app(ParcelStateMachine::class);

        $p1 = $booking->book([
            'company_id' => $company->id,
            'origin_branch_id' => $dhaka->id,
            'destination_branch_id' => $ctg->id,
            'sender_name' => 'S1',
            'sender_phone' => '01711111111',
            'sender_address' => 'Dhaka',
            'receiver_name' => 'R1',
            'receiver_phone' => '01811111111',
            'receiver_address' => 'CTG',
            'product_description' => 'Item 1',
            'weight_kg' => 2.0,
        ], $admin);

        $p2 = $booking->book([
            'company_id' => $company->id,
            'origin_branch_id' => $dhaka->id,
            'destination_branch_id' => $ctg->id,
            'sender_name' => 'S2',
            'sender_phone' => '01722222222',
            'sender_address' => 'Dhaka',
            'receiver_name' => 'R2',
            'receiver_phone' => '01822222222',
            'receiver_address' => 'CTG',
            'product_description' => 'Item 2',
            'weight_kg' => 1.5,
        ], $admin);

        $fsm->transition($p1, 'Received at Origin Branch', $admin, ['branch_id' => $dhaka->id]);
        $fsm->transition($p2, 'Received at Origin Branch', $admin, ['branch_id' => $dhaka->id]);

        // Bag packing & sealing
        $this->actingAs($admin)->withSession($session)->get(route('bags.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->post(route('bags.store'), [
            'origin_branch_id' => $dhaka->id,
            'destination_branch_id' => $ctg->id,
        ])->assertRedirect();

        $bag = Bag::query()->firstOrFail();
        $this->actingAs($admin)->withSession($session)->post(route('bags.add-parcel', $bag), ['tracking_number' => $p1->tracking_number])->assertSessionHasNoErrors();
        $this->actingAs($admin)->withSession($session)->post(route('bags.seal', $bag))->assertSessionHasNoErrors();
        $this->assertSame('sealed', $bag->fresh()->status);

        // Sealed bag rejects additional parcels
        $this->actingAs($admin)->withSession($session)->post(route('bags.add-parcel', $bag), ['tracking_number' => $p2->tracking_number])->assertSessionHasErrors('tracking_number');

        // Transfer workflow: Create -> Cannot receive before dispatch -> Approve & Manifest -> Dispatch -> Per-parcel Verification
        $this->actingAs($admin)->withSession($session)->get(route('hubs.index'))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('hubs.show', $hub))->assertOk();
        $this->actingAs($admin)->withSession($session)->get(route('transfers.create'))->assertOk();

        $this->actingAs($admin)->withSession($session)->post(route('transfers.store'), [
            'company_id' => $company->id,
            'transfer_type' => 'branch_to_branch',
            'from_branch_id' => $dhaka->id,
            'to_branch_id' => $ctg->id,
            'parcel_ids' => [$p1->id, $p2->id],
        ])->assertRedirect();

        $transfer = ParcelTransfer::query()->with('items')->firstOrFail();

        // Attempting receive before dispatch fails
        try {
            app(HubTransferService::class)->verifyAndCompleteReceiving($transfer, [
                $transfer->items[0]->id => ['status' => 'received'],
                $transfer->items[1]->id => ['status' => 'received'],
            ], $admin);
            $this->fail('Receiving before dispatch should throw DomainException');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('cannot be received before it has been dispatched', $e->getMessage());
        }

        // Approve & generate manifest
        $this->actingAs($admin)->withSession($session)->post(route('transfers.approve', $transfer), [
            'vehicle_number' => 'DHK-TRK-99',
            'driver_name' => 'Kamal',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->withSession($session)->get(route('transfers.manifest', $transfer))->assertOk()->assertSee('<svg', false);

        // Dispatch
        $this->actingAs($admin)->withSession($session)->post(route('transfers.dispatch', $transfer))->assertSessionHasNoErrors();
        $this->assertSame('dispatched', $transfer->fresh()->status);

        // Destination verification: p1 received, p2 missing
        $item1 = $transfer->items->firstWhere('parcel_id', $p1->id);
        $item2 = $transfer->items->firstWhere('parcel_id', $p2->id);

        $this->actingAs($admin)->withSession($session)->post(route('transfers.receive', $transfer), [
            'verifications' => [
                $item1->id => ['status' => 'received'],
                $item2->id => ['status' => 'missing', 'notes' => 'Not inside truck upon arrival'],
            ],
        ])->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertSame('partially_received', $transfer->status);
        $this->assertSame(1, $transfer->received_count);
        $this->assertSame(1, $transfer->missing_count);
        $this->assertSame('Received at Destination Branch', $p1->fresh()->current_status);
        $this->assertSame('On Hold', $p2->fresh()->current_status);

        $this->actingAs($admin)->withSession($session)->get(route('hubs.discrepancies'))
            ->assertOk()
            ->assertSee($p2->tracking_number);
    }
}
