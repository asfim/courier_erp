<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /**
     * Fields masked before persisting audit snapshots.
     *
     * @var list<string>
     */
    private const MASKED_FIELDS = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'token_hash',
        'api_secret',
    ];

    public static function log(
        string $event,
        ?string $module = null,
        ?Model $model = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?int $userId = null,
        ?int $companyId = null,
        ?int $branchId = null,
    ): AuditLog {
        $user = Auth::user();
        $resolvedUserId = $userId ?? $user?->id;
        $resolvedCompanyId = $companyId
            ?? ($model && isset($model->company_id) ? $model->company_id : null)
            ?? $user?->company_id;
        $resolvedBranchId = $branchId
            ?? ($model && isset($model->branch_id) ? $model->branch_id : null)
            ?? ($model && isset($model->primary_branch_id) ? $model->primary_branch_id : null)
            ?? session('active_branch_id')
            ?? $user?->primary_branch_id;

        return AuditLog::create([
            'company_id' => $resolvedCompanyId,
            'branch_id' => $resolvedBranchId,
            'user_id' => $resolvedUserId,
            'event' => $event,
            'module' => $module ?? self::inferModule($model),
            'auditable_type' => $model ? $model::class : null,
            'auditable_id' => $model?->getKey(),
            'description' => $description,
            'old_values' => $oldValues ? self::sanitize($oldValues) : null,
            'new_values' => $newValues ? self::sanitize($newValues) : null,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 500),
            'url' => substr((string) Request::fullUrl(), 0, 500),
            'created_at' => now(),
        ]);
    }

    private static function sanitize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array((string) $key, self::MASKED_FIELDS, true)) {
                $values[$key] = '[REDACTED]';
            }
        }

        return $values;
    }

    private static function inferModule(?Model $model): ?string
    {
        if (! $model) {
            return null;
        }

        return strtolower(class_basename($model));
    }
}
