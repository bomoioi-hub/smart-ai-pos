<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Pengaturan identitas swalayan & konfigurasi aplikasi (khusus Super Admin). */
class SettingController extends Controller
{
    public function edit(Request $request)
    {
        // Pemegang ai.config tanpa settings.manage hanya boleh membuka tab Parameter AI.
        if (! $request->user()->hasPermission('settings.manage') && $request->get('tab') !== 'ai') {
            return redirect()->route('settings.edit', ['tab' => 'ai']);
        }

        return view('settings.edit', ['s' => app(SettingService::class)->all(), 'aiOnly' => ! $request->user()->hasPermission('settings.manage')]);
    }

    public function update(Request $request, SettingService $settings)
    {
        $tab = $request->input('tab', 'identity');
        abort_if(! $request->user()->hasPermission('settings.manage') && $tab !== 'ai', 403);
        $rules = match ($tab) {
            'identity' => [
                'app_name' => 'required|string|max:60', 'store_name' => 'required|string|max:100', 'branch_name' => 'nullable|string|max:60',
                'store_address' => 'nullable|string|max:255', 'store_phone' => 'nullable|string|max:40', 'store_email' => 'nullable|email|max:120',
                'store_npwp' => 'nullable|string|max:40',
                'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024', 'favicon' => 'nullable|image|mimes:png,jpg,jpeg,webp,ico|max:512',
                'remove_logo' => 'nullable|boolean',
            ],
            'receipt' => ['receipt_width' => 'required|in:58,80', 'receipt_footer' => 'nullable|string|max:500', 'receipt_show_logo' => 'nullable|boolean'],
            'tax' => [
                'tax_enabled' => 'nullable|boolean', 'tax_name' => 'required|string|max:20', 'tax_rate' => 'required|numeric|min:0|max:100',
                'tax_inclusive' => 'nullable|boolean', 'date_format' => 'required|in:d/m/Y,d-m-Y,Y-m-d,d M Y', 'time_format' => 'required|in:H:i,H:i:s',
            ],
            'pos' => [
                'points_per_amount' => 'required|integer|min:1000', 'point_value' => 'required|integer|min:1', 'discount_limit_cashier' => 'required|numeric|min:0|max:100',
                'void_requires_authorization' => 'nullable|boolean', 'max_login_attempts' => 'required|integer|min:3|max:20',
            ],
            'ai' => [
                'ai_lead_time_default' => 'required|integer|min:1|max:90', 'ai_review_period' => 'required|integer|min:1|max:60',
                'ai_service_level' => 'required|in:0.90,0.95,0.975,0.99', 'ai_min_history_days' => 'required|integer|min:14|max:365',
                'ai_lstm_min_days' => 'required|integer|min:60|max:1000', 'ai_test_days' => 'required|integer|min:7|max:60',
            ],
            'backup' => ['backup_schedule' => 'required|in:off,daily,twice_daily', 'backup_time' => 'required|date_format:H:i', 'backup_keep' => 'required|integer|min:1|max:365'],
            default => abort(400),
        };
        $data = $request->validate($rules);
        $old = array_intersect_key($settings->all(), $data);

        foreach (['tax_enabled', 'tax_inclusive', 'receipt_show_logo', 'void_requires_authorization'] as $bool) {
            if (array_key_exists($bool, $rules)) {
                $data[$bool] = $request->boolean($bool) ? '1' : '0';
            }
        }
        if ($tab === 'identity') {
            foreach (['logo' => 'store_logo', 'favicon' => 'store_favicon'] as $field => $key) {
                if ($request->hasFile($field)) {
                    $this->deleteUpload(setting($key));
                    $file = $request->file($field);
                    $name = $field.'-'.Str::random(8).'.'.$file->extension();
                    $file->move(public_path('uploads/branding'), $name);
                    $data[$key] = 'uploads/branding/'.$name;
                }
                unset($data[$field]);
            }
            if ($request->boolean('remove_logo')) {
                $this->deleteUpload(setting('store_logo'));
                $data['store_logo'] = null;
            }
            unset($data['remove_logo']);
        }
        $settings->set($data, $tab);
        AuditLogger::log('update', 'settings', "Mengubah pengaturan bagian '{$tab}'", null, $old, $data);

        return redirect()->route('settings.edit', ['tab' => $tab])->with('success', 'Pengaturan disimpan.');
    }

    protected function deleteUpload(?string $path): void
    {
        if ($path && str_starts_with($path, 'uploads/branding/') && File::exists(public_path($path))) {
            File::delete(public_path($path));
        }
    }
}
