<?php

namespace App\Modules\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\System\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('settings.view');

        $values = [
            'app_title' => $this->settings->get('general', 'app_title', config('app.name')),
            'currency' => $this->settings->get('general', 'currency', config('erp.currency')),
            'currency_symbol' => $this->settings->get('general', 'currency_symbol', config('erp.currency_symbol')),
            'timezone' => $this->settings->get('general', 'timezone', config('erp.timezone')),
            'date_format' => $this->settings->get('general', 'date_format', config('erp.date_format')),
            'tracking_prefix' => $this->settings->get('parcel', 'tracking_prefix', config('erp.tracking_prefix')),
            'default_weight_kg' => $this->settings->get('parcel', 'default_weight_kg', '1.000'),
            'max_weight_kg' => $this->settings->get('parcel', 'max_weight_kg', '100.000'),
            'max_failed_login_attempts' => $this->settings->get('security', 'max_failed_login_attempts', 5),
            'lockout_minutes' => $this->settings->get('security', 'lockout_minutes', 15),
            'enforce_2fa_for_admins' => $this->settings->get('security', 'enforce_2fa_for_admins', false),
        ];

        return view('modules.system.settings.index', compact('values'));
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('settings.manage_settings');

        $validated = $request->validate([
            'app_title' => ['required', 'string', 'max:120'],
            'currency' => ['required', 'string', 'max:10'],
            'currency_symbol' => ['required', 'string', 'max:8'],
            'timezone' => ['required', 'string', 'timezone'],
            'date_format' => ['required', 'string', 'max:20'],
            'tracking_prefix' => ['required', 'string', 'alpha', 'min:2', 'max:6'],
            'default_weight_kg' => ['required', 'numeric', 'min:0.1', 'max:100'],
            'max_weight_kg' => ['required', 'numeric', 'min:1', 'max:5000'],
            'max_failed_login_attempts' => ['required', 'integer', 'min:3', 'max:20'],
            'lockout_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'enforce_2fa_for_admins' => ['nullable', 'boolean'],
        ]);

        $actorId = $request->user()->id;

        $this->settings->set('general', 'app_title', $validated['app_title'], 'string', false, null, $actorId);
        $this->settings->set('general', 'currency', strtoupper($validated['currency']), 'string', false, null, $actorId);
        $this->settings->set('general', 'currency_symbol', $validated['currency_symbol'], 'string', false, null, $actorId);
        $this->settings->set('general', 'timezone', $validated['timezone'], 'string', false, null, $actorId);
        $this->settings->set('general', 'date_format', $validated['date_format'], 'string', false, null, $actorId);
        $this->settings->set('parcel', 'tracking_prefix', strtoupper($validated['tracking_prefix']), 'string', false, null, $actorId);
        $this->settings->set('parcel', 'default_weight_kg', $validated['default_weight_kg'], 'decimal', false, null, $actorId);
        $this->settings->set('parcel', 'max_weight_kg', $validated['max_weight_kg'], 'decimal', false, null, $actorId);
        $this->settings->set('security', 'max_failed_login_attempts', $validated['max_failed_login_attempts'], 'integer', false, null, $actorId);
        $this->settings->set('security', 'lockout_minutes', $validated['lockout_minutes'], 'integer', false, null, $actorId);
        $this->settings->set('security', 'enforce_2fa_for_admins', $request->boolean('enforce_2fa_for_admins'), 'boolean', false, null, $actorId);

        return back()->with('success', 'System settings saved successfully.');
    }
}
