<?php

namespace App\Modules\System\Services;

use App\Modules\Identity\Services\AuditLogger;
use App\Modules\System\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SettingService
{
    public function get(string $group, string $key, mixed $default = null, ?int $companyId = null): mixed
    {
        $scopeKey = $companyId ? "company:{$companyId}" : 'global';
        $cacheKey = "erp_setting:{$scopeKey}:{$group}:{$key}";

        return Cache::remember($cacheKey, 600, function () use ($companyId, $scopeKey, $group, $key, $default) {
            $setting = Setting::query()
                ->where('scope_key', $scopeKey)
                ->where('group', $group)
                ->where('key', $key)
                ->first();

            if (! $setting && $companyId !== null) {
                $setting = Setting::query()
                    ->where('scope_key', 'global')
                    ->where('group', $group)
                    ->where('key', $key)
                    ->first();
            }

            if (! $setting) {
                return $default;
            }

            $raw = $setting->is_encrypted && $setting->value !== null && $setting->value !== ''
                ? Crypt::decryptString($setting->value)
                : $setting->value;

            return match ($setting->type) {
                'integer' => (int) $raw,
                'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
                'decimal' => (string) $raw,
                'json' => json_decode((string) $raw, true),
                default => $raw,
            };
        });
    }

    public function set(
        string $group,
        string $key,
        mixed $value,
        string $type = 'string',
        bool $encrypt = false,
        ?int $companyId = null,
        ?int $updatedBy = null,
    ): Setting {
        $scopeKey = $companyId ? "company:{$companyId}" : 'global';

        $stored = match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value),
            default => (string) ($value ?? ''),
        };

        if ($encrypt && $stored !== '') {
            $stored = Crypt::encryptString($stored);
        }

        $existing = Setting::query()
            ->where('scope_key', $scopeKey)
            ->where('group', $group)
            ->where('key', $key)
            ->first();

        $oldValue = $existing ? ($existing->is_encrypted ? '[REDACTED]' : $existing->value) : null;

        $setting = Setting::query()->updateOrCreate(
            ['scope_key' => $scopeKey, 'group' => $group, 'key' => $key],
            [
                'company_id' => $companyId,
                'value' => $stored,
                'type' => $type,
                'is_encrypted' => $encrypt,
                'updated_by' => $updatedBy,
            ],
        );

        Cache::forget("erp_setting:{$scopeKey}:{$group}:{$key}");

        AuditLogger::log(
            event: 'settings_updated',
            module: 'settings',
            model: $setting,
            oldValues: [$key => $oldValue],
            newValues: [$key => $encrypt ? '[REDACTED]' : $stored],
            description: "Setting {$group}.{$key} updated ({$scopeKey})",
            userId: $updatedBy,
            companyId: $companyId,
        );

        return $setting;
    }
}
