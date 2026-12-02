<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleTrip;
use App\Modules\HR\Models\Attendance;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeAdvance;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\Payroll;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HrAndFleetTest extends TestCase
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
        $companyA = Company::create(['name' => 'Alpha Logistics', 'code' => 'ALP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);
        $companyB = Company::create(['name' => 'Beta Logistics', 'code' => 'BET', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active']);

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'Dhaka HQ', 'code' => 'DHK-1', 'branch_type' => 'main', 'operating_status' => 'active']);
        $branchB = Branch::create(['company_id' => $companyA->id, 'name' => 'CTG Branch', 'code' => 'CTG-1', 'branch_type' => 'delivery', 'operating_status' => 'active']);
        $branchOtherCo = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta HQ', 'code' => 'BET-1', 'branch_type' => 'main', 'operating_status' => 'active']);

        $hrMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $hrMgr->assignRole('HR Manager');

        $opsMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $opsMgr->assignRole('Operations Manager');

        $branchMgr = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id]);
        $branchMgr->assignRole('Branch Manager');

        $adminB = User::factory()->create(['company_id' => $companyB->id, 'primary_branch_id' => $branchOtherCo->id]);
        $adminB->assignRole('Company Admin');

        $rider = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'staff']);
        $rider->assignRole('Delivery Man');

        $merchantUser = User::factory()->create(['company_id' => $companyA->id, 'primary_branch_id' => $branchA->id, 'user_type' => 'merchant']);
        $merchantUser->assignRole('Merchant');

        return compact('companyA', 'companyB', 'branchA', 'branchB', 'branchOtherCo', 'hrMgr', 'opsMgr', 'branchMgr', 'adminB', 'rider', 'merchantUser');
    }

    public function test_employee_onboarding_advance_commission_aggregation_payroll_disbursement_and_gl_expense(): void
    {
        $env = $this->seedEnvironment();

        // Deliver a parcel via rider with 75.00 delivery commission
        /** @var ParcelBookingService $booking */
        $booking = app(ParcelBookingService::class);
        /** @var ParcelStateMachine $fsm */
        $fsm = app(ParcelStateMachine::class);
        /** @var DeliveryService $delivery */
        $delivery = app(DeliveryService::class);

        $parcel = $booking->book([
            'company_id' => $env['companyA']->id,
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchA']->id,
            'sender_name' => 'Walk-in',
            'sender_phone' => '01711111111',
            'sender_address' => 'Banani',
            'receiver_name' => 'Receiver',
            'receiver_phone' => '01811111111',
            'receiver_address' => 'Uttara',
            'product_description' => 'Parcel',
            'payment_type' => 'prepaid',
        ], $env['opsMgr']);

        $fsm->transition($parcel, 'Received at Origin Branch', $env['opsMgr'], ['branch_id' => $env['branchA']->id]);
        $assigned = $delivery->assign($parcel->fresh(), $env['rider'], $env['opsMgr'], ['delivery_commission' => '75.00']);
        $delivery->markOutForDelivery($assigned['assignment'], $env['rider']);
        $delivery->confirmDelivery($assigned['assignment'], $env['rider'], [
            'outcome' => 'delivered',
            'receiver_name' => 'Receiver',
            'otp' => $assigned['otp'],
            'delivery_commission' => '75.00',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $hrSess = ['2fa_verified_user_id' => $env['hrMgr']->id];

        // Onboard employee linked to rider
        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.employees.store'), [
            'branch_id' => $env['branchA']->id,
            'user_id' => $env['rider']->id,
            'employee_code' => 'EMP-R01',
            'full_name' => $env['rider']->name,
            'phone' => '01755000001',
            'joining_date' => now()->subMonths(6)->toDateString(),
            'basic_salary' => '12000.00',
            'house_allowance' => '2000.00',
            'transport_allowance' => '1000.00',
            'employment_type' => 'full_time',
        ])->assertRedirect();

        $employee = Employee::query()->where('employee_code', 'EMP-R01')->firstOrFail();

        // Issue Salary Advance 4000 with 1500 monthly installment
        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.advances.store'), [
            'employee_id' => $employee->id,
            'amount' => '4000.00',
            'monthly_installment' => '1500.00',
            'issued_date' => now()->toDateString(),
            'reason' => 'Emergency family advance',
        ])->assertRedirect();

        $month = now()->format('Y-m');

        // Generate Payroll: 12000 basic + 3000 allow + 75 comm + 500 bonus - 1500 advance = 14075.00
        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.payrolls.store'), [
            'employee_id' => $employee->id,
            'payroll_month' => $month,
            'bonus' => '500.00',
        ])->assertRedirect();

        $payroll = Payroll::query()->firstOrFail();
        $this->assertSame('12000.00', $payroll->basic_salary);
        $this->assertSame('3000.00', $payroll->allowances);
        $this->assertSame('75.00', $payroll->delivery_commission);
        $this->assertSame('1500.00', $payroll->advance_deduction);
        $this->assertSame('14075.00', $payroll->net_salary);

        // Duplicate payroll for same employee/month rejected cleanly
        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.payrolls.store'), [
            'employee_id' => $employee->id,
            'payroll_month' => $month,
        ])->assertSessionHasErrors('hr');

        // Approve & Pay -> deducts advance balance & records GL salary expense
        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.payrolls.approve', $payroll))->assertRedirect();
        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.payrolls.pay', $payroll), [
            'payment_method' => 'bank_transfer',
            'payment_reference' => 'SAL-TX-901',
        ])->assertRedirect();

        $payroll->refresh();
        $this->assertSame('paid', $payroll->status);
        $this->assertNotNull($payroll->expense_id);

        $adv = EmployeeAdvance::query()->firstOrFail();
        $this->assertSame('1500.00', $adv->deducted_amount);
        $this->assertSame('2500.00', $adv->remaining_amount);

        $exp = Expense::query()->findOrFail($payroll->expense_id);
        $this->assertSame('14075.00', $exp->amount);
        $this->assertSame('salary', $exp->category);

        // Rider can print own payslip
        $this->actingAs($env['rider'])->withSession(['2fa_verified_user_id' => $env['rider']->id])
            ->get(route('hr.payrolls.payslip', $payroll))
            ->assertOk()
            ->assertSee($payroll->payroll_number);
    }

    public function test_staff_self_service_attendance_and_leave_approval_workflow(): void
    {
        $env = $this->seedEnvironment();
        $riderSess = ['2fa_verified_user_id' => $env['rider']->id];
        $hrSess = ['2fa_verified_user_id' => $env['hrMgr']->id];

        $this->actingAs($env['rider'])->withSession($riderSess)->get(route('hr.my-attendance'))->assertOk();
        $this->actingAs($env['rider'])->withSession($riderSess)->post(route('hr.my-attendance.check-in'))->assertRedirect();
        $this->actingAs($env['rider'])->withSession($riderSess)->post(route('hr.my-attendance.check-out'))->assertRedirect();

        $att = Attendance::query()->firstOrFail();
        $this->assertNotNull($att->check_in_at);
        $this->assertNotNull($att->check_out_at);

        // Request leave and HR approves
        $this->actingAs($env['rider'])->withSession($riderSess)->post(route('hr.my-attendance.leave'), [
            'leave_type' => 'casual',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Personal travel',
        ])->assertRedirect();

        $leave = LeaveRequest::query()->firstOrFail();
        $this->assertSame(2, $leave->total_days);

        $this->actingAs($env['hrMgr'])->withSession($hrSess)->post(route('hr.leaves.review', $leave), [
            'decision' => 'approve',
        ])->assertRedirect();

        $this->assertSame('approved', $leave->fresh()->status);

        // Merchant cannot use staff attendance endpoint
        $this->actingAs($env['merchantUser'])->withSession(['2fa_verified_user_id' => $env['merchantUser']->id])
            ->get(route('hr.my-attendance'))
            ->assertForbidden();
    }

    public function test_fleet_vehicle_trip_odometer_fuel_gl_expense_maintenance_and_expiry_alerts(): void
    {
        $env = $this->seedEnvironment();
        $opsSess = ['2fa_verified_user_id' => $env['opsMgr']->id];

        $this->actingAs($env['opsMgr'])->withSession($opsSess)->post(route('fleet.vehicles.store'), [
            'branch_id' => $env['branchA']->id,
            'registration_number' => 'dhk-metro-9911',
            'vehicle_type' => 'covered_van',
            'brand_model' => 'Isuzu NPR',
            'capacity_kg' => 2500,
            'current_odometer' => 10000,
            'insurance_expiry_date' => now()->addDays(10)->toDateString(),
        ])->assertRedirect();

        $vehicle = Vehicle::query()->firstOrFail();
        $this->assertSame('DHK-METRO-9911', $vehicle->registration_number);
        $this->assertTrue($vehicle->isDocumentExpiringSoon(30));

        // Dispatch trip & complete with odometer validation
        $this->actingAs($env['opsMgr'])->withSession($opsSess)->post(route('fleet.trips.store', $vehicle), [
            'origin_branch_id' => $env['branchA']->id,
            'destination_branch_id' => $env['branchB']->id,
            'trip_date' => now()->toDateString(),
            'start_odometer' => 10000,
        ])->assertRedirect();

        $trip = VehicleTrip::query()->firstOrFail();
        $this->actingAs($env['opsMgr'])->withSession($opsSess)->post(route('fleet.trips.complete', $trip), [
            'end_odometer' => 9800,
        ])->assertSessionHasErrors('fleet');

        $this->actingAs($env['opsMgr'])->withSession($opsSess)->post(route('fleet.trips.complete', $trip), [
            'end_odometer' => 10180,
        ])->assertRedirect();

        $this->assertSame(180, $trip->fresh()->distance_km);
        $this->assertSame(10180, $vehicle->fresh()->current_odometer);

        // Log Fuel -> automatically creates balanced GL Expense (5000.00)
        $this->actingAs($env['opsMgr'])->withSession($opsSess)->post(route('fleet.fuel.store', $vehicle), [
            'fuel_date' => now()->toDateString(),
            'liters' => '40.00',
            'cost_per_liter' => '125.00',
            'odometer_km' => 10195,
        ])->assertRedirect();

        // Log Maintenance -> automatically creates Expense (1200.00)
        $this->actingAs($env['opsMgr'])->withSession($opsSess)->post(route('fleet.maintenance.store', $vehicle), [
            'record_type' => 'maintenance',
            'service_date' => now()->toDateString(),
            'title' => 'Engine Oil & Brake Service',
            'cost' => '1200.00',
            'status' => 'completed',
        ])->assertRedirect();

        $pnl = app(AccountingService::class)->profitAndLoss($env['companyA']->id, now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertSame('6200.00', $pnl['total_expense']);
    }

    public function test_hr_and_fleet_rbac_and_cross_company_isolation(): void
    {
        $env = $this->seedEnvironment();

        $empA = Employee::create([
            'company_id' => $env['companyA']->id,
            'branch_id' => $env['branchA']->id,
            'employee_code' => 'EMP-A09',
            'full_name' => 'Alpha Staff',
            'phone' => '01710000001',
            'joining_date' => now()->toDateString(),
            'basic_salary' => '10000.00',
        ]);
        $leaveA = LeaveRequest::create([
            'company_id' => $env['companyA']->id,
            'employee_id' => $empA->id,
            'leave_type' => 'casual',
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'total_days' => 1,
            'reason' => 'Sick',
        ]);
        $vehA = Vehicle::create([
            'company_id' => $env['companyA']->id,
            'branch_id' => $env['branchA']->id,
            'registration_number' => 'DHK-A1',
            'vehicle_type' => 'van',
        ]);

        // Role separation: HR Manager cannot see Fleet; Ops Manager cannot see HR; Rider/Branch Mgr blocked from both
        $this->actingAs($env['hrMgr'])->withSession(['2fa_verified_user_id' => $env['hrMgr']->id])->get(route('fleet.index'))->assertForbidden();
        $this->actingAs($env['opsMgr'])->withSession(['2fa_verified_user_id' => $env['opsMgr']->id])->get(route('hr.index'))->assertForbidden();
        $this->actingAs($env['rider'])->withSession(['2fa_verified_user_id' => $env['rider']->id])->get(route('hr.index'))->assertForbidden();
        $this->actingAs($env['branchMgr'])->withSession(['2fa_verified_user_id' => $env['branchMgr']->id])->get(route('fleet.index'))->assertForbidden();

        // Cross-company isolation for Company B Admin
        $bSess = ['2fa_verified_user_id' => $env['adminB']->id];
        $this->actingAs($env['adminB'])->withSession($bSess)->post(route('hr.leaves.review', $leaveA), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($env['adminB'])->withSession($bSess)->get(route('fleet.show', $vehA))->assertForbidden();
    }
}
