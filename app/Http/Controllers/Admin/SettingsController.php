<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OperationalModule;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'settings' => collect(config('ksg.settings'))->mapWithKeys(fn ($default, $key) => [$key => Setting::get($key, $default)]),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'deadline_days_after' => ['required', 'integer', 'between:0,7'],
            'deadline_time' => ['required', 'date_format:H:i'],
            'catering_time' => ['required', 'date_format:H:i'],
            'max_delivery_attempts' => ['required', 'integer', 'between:1,10'],
        ]);

        $values = [
            'records.deadline_days_after' => (int) $data['deadline_days_after'],
            'records.deadline_time' => $data['deadline_time'],
            'reminders.catering_time' => $data['catering_time'],
            'reminders.escalate_missing' => $request->boolean('escalate_missing'),
            'pricing.require_for_submission' => $request->boolean('require_prices'),
            'reports.max_delivery_attempts' => (int) $data['max_delivery_attempts'],
        ];
        foreach (OperationalModule::cases() as $module) {
            $values['approval.'.$module->value] = $request->boolean('approval_'.$module->value);
        }

        $old = [];
        $new = [];
        foreach ($values as $key => $value) {
            $current = Setting::get($key);
            if ($current !== $value) {
                $old[$key] = $current;
                $new[$key] = $value;
                Setting::put($key, $value, $request->user()->id);
            }
        }
        if ($new) {
            $audit->log('settings_updated', 'settings', null, 'Updated system settings', $old, $new);
        }

        return back()->with('status', 'Settings saved.');
    }
}
