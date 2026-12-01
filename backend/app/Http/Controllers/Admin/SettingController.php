<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'density' => AppSetting::ucoDensity(),
            'gpsThreshold' => AppSetting::gpsThresholdMeters(),
            'updatedAt' => AppSetting::query()->max('updated_at'),
        ]);
    }

    public function update(Request $request, AuditService $audit): RedirectResponse
    {
        $rawDensity = str_replace(',', '.', (string) $request->input('uco_density_kg_per_liter', ''));
        $request->merge(['uco_density_kg_per_liter' => $rawDensity]);

        $validated = $request->validate([
            'uco_density_kg_per_liter' => ['required', 'numeric', 'min:0.75', 'max:1.10'],
            'gps_mismatch_threshold_meters' => ['required', 'integer', 'min:10', 'max:5000'],
        ]);

        $before = [
            'uco_density_kg_per_liter' => AppSetting::ucoDensity(),
            'gps_mismatch_threshold_meters' => (int) AppSetting::gpsThresholdMeters(),
        ];

        $newDensity = round((float) $validated['uco_density_kg_per_liter'], 4);
        $newThreshold = (int) $validated['gps_mismatch_threshold_meters'];

        AppSetting::setValue(
            'uco_density_kg_per_liter',
            (string) $newDensity,
            'UCO Density Conversion (kg per Liter)'
        );
        AppSetting::setValue(
            'gps_mismatch_threshold_meters',
            (string) $newThreshold,
            'GPS Verification Threshold (meters)'
        );

        $changes = $audit->computeDiff($before, [
            'uco_density_kg_per_liter' => $newDensity,
            'gps_mismatch_threshold_meters' => $newThreshold,
        ]);

        if (! empty($changes)) {
            $audit->log(
                $request->user()->id,
                'settings_updated',
                'app_setting',
                null,
                ['changes' => $changes],
                $request->ip()
            );
        }

        return redirect()
            ->route('admin.settings.index')
            ->with('status', 'System settings updated. Historical collection events keep the density snapshot recorded at pickup time.');
    }
}
