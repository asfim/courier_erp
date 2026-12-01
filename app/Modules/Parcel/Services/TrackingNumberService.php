<?php

namespace App\Modules\Parcel\Services;

use App\Modules\Parcel\Models\Parcel;
use App\Modules\System\Services\SettingService;
use Illuminate\Support\Facades\DB;

class TrackingNumberService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    public function generate(?int $companyId = null): string
    {
        $prefix = strtoupper((string) $this->settings->get('parcel', 'tracking_prefix', config('erp.tracking_prefix', 'CRW'), $companyId));
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'CRW';
        $date = now()->format('Ymd');

        return DB::transaction(function () use ($prefix, $date): string {
            DB::table('tracking_sequences')->insertOrIgnore([
                'prefix' => $prefix,
                'sequence_date' => $date,
                'last_sequence' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $seq = DB::table('tracking_sequences')
                ->where('prefix', $prefix)
                ->where('sequence_date', $date)
                ->lockForUpdate()
                ->first();

            $next = (int) ($seq->last_sequence ?? 0) + 1;

            do {
                $candidate = sprintf('%s-%s-%06d', $prefix, $date, $next);
                $exists = Parcel::withTrashed()->where('tracking_number', $candidate)->exists();
                if ($exists) {
                    $next++;
                }
            } while ($exists);

            DB::table('tracking_sequences')
                ->where('id', $seq->id)
                ->update([
                    'last_sequence' => $next,
                    'updated_at' => now(),
                ]);

            return $candidate;
        });
    }
}
