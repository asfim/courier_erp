<?php

namespace Database\Seeders;

use App\Modules\Location\Models\Area;
use App\Modules\Location\Models\DeliveryZone;
use App\Modules\Location\Models\District;
use App\Modules\Location\Models\Division;
use App\Modules\Location\Models\Upazila;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $divisions = [
            ['code' => 'DIV-DHK', 'name' => 'Dhaka'],
            ['code' => 'DIV-CTG', 'name' => 'Chattogram'],
            ['code' => 'DIV-SYL', 'name' => 'Sylhet'],
            ['code' => 'DIV-RAJ', 'name' => 'Rajshahi'],
            ['code' => 'DIV-KHL', 'name' => 'Khulna'],
            ['code' => 'DIV-BAR', 'name' => 'Barishal'],
            ['code' => 'DIV-RNG', 'name' => 'Rangpur'],
            ['code' => 'DIV-MYM', 'name' => 'Mymensingh'],
        ];

        $divMap = [];
        foreach ($divisions as $d) {
            $divMap[$d['code']] = Division::query()->firstOrCreate(
                ['code' => $d['code']],
                ['name' => $d['name'], 'status' => 'active'],
            );
        }

        $districts = [
            ['code' => 'DIST-DHK', 'div' => 'DIV-DHK', 'name' => 'Dhaka'],
            ['code' => 'DIST-GAZ', 'div' => 'DIV-DHK', 'name' => 'Gazipur'],
            ['code' => 'DIST-NAR', 'div' => 'DIV-DHK', 'name' => 'Narayanganj'],
            ['code' => 'DIST-CTG', 'div' => 'DIV-CTG', 'name' => 'Chattogram'],
            ['code' => 'DIST-COX', 'div' => 'DIV-CTG', 'name' => "Cox's Bazar"],
            ['code' => 'DIST-SYL', 'div' => 'DIV-SYL', 'name' => 'Sylhet'],
            ['code' => 'DIST-RAJ', 'div' => 'DIV-RAJ', 'name' => 'Rajshahi'],
            ['code' => 'DIST-KHL', 'div' => 'DIV-KHL', 'name' => 'Khulna'],
            ['code' => 'DIST-BAR', 'div' => 'DIV-BAR', 'name' => 'Barishal'],
            ['code' => 'DIST-RNG', 'div' => 'DIV-RNG', 'name' => 'Rangpur'],
            ['code' => 'DIST-MYM', 'div' => 'DIV-MYM', 'name' => 'Mymensingh'],
        ];

        $distMap = [];
        foreach ($districts as $dist) {
            $distMap[$dist['code']] = District::query()->firstOrCreate(
                ['code' => $dist['code']],
                ['division_id' => $divMap[$dist['div']]->id, 'name' => $dist['name'], 'status' => 'active'],
            );
        }

        $upazilas = [
            ['code' => 'UPZ-TEJ', 'dist' => 'DIST-DHK', 'name' => 'Tejgaon'],
            ['code' => 'UPZ-GUL', 'dist' => 'DIV' === '' ? '' : 'DIST-DHK', 'name' => 'Gulshan'],
            ['code' => 'UPZ-DHN', 'dist' => 'DIST-DHK', 'name' => 'Dhanmondi'],
            ['code' => 'UPZ-MIR', 'dist' => 'DIST-DHK', 'name' => 'Mirpur'],
            ['code' => 'UPZ-UTT', 'dist' => 'DIST-DHK', 'name' => 'Uttara'],
            ['code' => 'UPZ-SAV', 'dist' => 'DIST-DHK', 'name' => 'Savar'],
            ['code' => 'UPZ-DBL', 'dist' => 'DIST-CTG', 'name' => 'Double Mooring'],
            ['code' => 'UPZ-PANCH', 'dist' => 'DIST-CTG', 'name' => 'Panchlaish'],
            ['code' => 'UPZ-SYLS', 'dist' => 'DIST-SYL', 'name' => 'Sylhet Sadar'],
        ];

        $upzMap = [];
        foreach ($upazilas as $u) {
            $upzMap[$u['code']] = Upazila::query()->firstOrCreate(
                ['code' => $u['code']],
                ['district_id' => $distMap[$u['dist']]->id, 'name' => $u['name'], 'status' => 'active'],
            );
        }

        $company = Company::query()->where('code', 'CRW')->first();
        $dhakaMain = Branch::query()->where('code', 'DHK-MAIN')->first();
        $ctgBranch = Branch::query()->where('code', 'CTG-DEL')->first();

        $zoneInside = DeliveryZone::query()->firstOrCreate(
            ['company_id' => $company?->id, 'code' => 'ZONE-IN'],
            [
                'name' => 'Inside City (Dhaka Metro)',
                'zone_type' => 'inside_city',
                'default_branch_id' => $dhakaMain?->id,
                'base_charge_1kg' => '60.00',
                'extra_kg_charge' => '15.00',
                'status' => 'active',
            ],
        );

        $zoneSub = DeliveryZone::query()->firstOrCreate(
            ['company_id' => $company?->id, 'code' => 'ZONE-SUB'],
            [
                'name' => 'Sub-Urban (Savar / Gazipur)',
                'zone_type' => 'sub_urban',
                'default_branch_id' => $dhakaMain?->id,
                'base_charge_1kg' => '90.00',
                'extra_kg_charge' => '20.00',
                'status' => 'active',
            ],
        );

        $zoneOut = DeliveryZone::query()->firstOrCreate(
            ['company_id' => $company?->id, 'code' => 'ZONE-OUT'],
            [
                'name' => 'Outside City (Nationwide)',
                'zone_type' => 'outside_city',
                'default_branch_id' => $ctgBranch?->id,
                'base_charge_1kg' => '120.00',
                'extra_kg_charge' => '25.00',
                'status' => 'active',
            ],
        );

        DeliveryZone::query()->firstOrCreate(
            ['company_id' => $company?->id, 'code' => 'ZONE-REM'],
            [
                'name' => 'Remote Area Coverage',
                'zone_type' => 'remote',
                'default_branch_id' => $ctgBranch?->id,
                'base_charge_1kg' => '150.00',
                'extra_kg_charge' => '35.00',
                'status' => 'active',
            ],
        );

        $areas = [
            ['upz' => 'UPZ-TEJ', 'zone' => $zoneInside->id, 'branch' => $dhakaMain?->id, 'name' => 'Tejgaon I/A', 'post' => '1208', 'remote' => false],
            ['upz' => 'UPZ-GUL', 'zone' => $zoneInside->id, 'branch' => $dhakaMain?->id, 'name' => 'Banani', 'post' => '1213', 'remote' => false],
            ['upz' => 'UPZ-GUL', 'zone' => $zoneInside->id, 'branch' => $dhakaMain?->id, 'name' => 'Gulshan 1 & 2', 'post' => '1212', 'remote' => false],
            ['upz' => 'UPZ-DHN', 'zone' => $zoneInside->id, 'branch' => $dhakaMain?->id, 'name' => 'Dhanmondi', 'post' => '1209', 'remote' => false],
            ['upz' => 'UPZ-MIR', 'zone' => $zoneInside->id, 'branch' => $dhakaMain?->id, 'name' => 'Mirpur 10', 'post' => '1216', 'remote' => false],
            ['upz' => 'UPZ-UTT', 'zone' => $zoneInside->id, 'branch' => $dhakaMain?->id, 'name' => 'Uttara Sector 7', 'post' => '1230', 'remote' => false],
            ['upz' => 'UPZ-SAV', 'zone' => $zoneSub->id, 'branch' => $dhakaMain?->id, 'name' => 'Savar Bazar', 'post' => '1340', 'remote' => false],
            ['upz' => 'UPZ-DBL', 'zone' => $zoneOut->id, 'branch' => $ctgBranch?->id, 'name' => 'Agrabad C/A', 'post' => '4100', 'remote' => false],
            ['upz' => 'UPZ-PANCH', 'zone' => $zoneOut->id, 'branch' => $ctgBranch?->id, 'name' => 'Nasirabad', 'post' => '4212', 'remote' => false],
        ];

        foreach ($areas as $a) {
            Area::query()->firstOrCreate(
                ['upazila_id' => $upzMap[$a['upz']]->id, 'name' => $a['name']],
                [
                    'delivery_zone_id' => $a['zone'],
                    'branch_id' => $a['branch'],
                    'postal_code' => $a['post'],
                    'is_remote' => $a['remote'],
                    'status' => 'active',
                ],
            );
        }
    }
}
