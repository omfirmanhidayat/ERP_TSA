<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\WorkSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkSiteController extends Controller
{
    public function index(): View
    {
        return view('hris::work-sites', [
            'sites' => WorkSite::with(['currentEmployees' => fn ($query) => $query->orderBy('full_name')])->orderByDesc('is_active')->orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
            'unplaced' => Employee::withoutSite()->with(['position', 'unit'])->orderBy('full_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        WorkSite::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('hris.work-sites.index')->with('status', 'Lokasi kerja ditambahkan.');
    }

    public function update(Request $request, WorkSite $site): RedirectResponse
    {
        $site->update($this->validated($request, $site) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('hris.work-sites.index')->with('status', 'Lokasi kerja disimpan.');
    }

    public function assign(Request $request, int $siteId): RedirectResponse
    {
        return $this->place($request, WorkSite::findOrFail($siteId));
    }

    /** From the list of employees without a site: the site is picked in the form. */
    public function assignUnplaced(Request $request): RedirectResponse
    {
        $siteId = $request->validate(['work_site_id' => ['required', 'integer', Rule::exists('work_sites', 'id')->where('is_active', true)]], ['work_site_id.required' => 'Pilih lokasi kerja.'])['work_site_id'];

        return $this->place($request, WorkSite::findOrFail($siteId));
    }

    /** Super Admin only. A site with attendance recorded at it stays, so the history keeps its place names. */
    public function destroy(WorkSite $site): RedirectResponse
    {
        Gate::authorize('hris.settings.delete');
        if (DB::table('attendance_records')->where('work_site_id', $site->id)->exists()) {
            return back()->withErrors(['delete' => "{$site->name} sudah dipakai untuk absen, jadi tidak bisa dihapus. Matikan \"Aktif\" pada lokasi ini agar tidak dipakai lagi."]);
        }
        $placed = $site->currentEmployees()->count();
        $site->delete();

        return redirect()->route('hris.work-sites.index')->with('status', "{$site->name} dihapus.".($placed ? " {$placed} karyawan dilepas dari lokasi ini." : ''));
    }

    private function place(Request $request, WorkSite $site): RedirectResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
        ], ['employee_ids.required' => 'Pilih minimal satu karyawan.']);
        $new = array_diff(array_map('intval', $data['employee_ids']), $site->currentEmployees()->pluck('employees.id')->all());

        DB::transaction(function () use ($new, $site) {
            foreach ($new as $employeeId) {
                DB::table('employee_work_sites')->updateOrInsert(
                    ['employee_id' => $employeeId, 'work_site_id' => $site->id, 'effective_from' => today()->toDateString()],
                    ['effective_until' => null, 'updated_at' => now(), 'created_at' => now()],
                );
            }
        });

        return redirect()->route('hris.work-sites.index')->with('status', count($new)." karyawan ditugaskan ke {$site->name}.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?WorkSite $site = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('work_sites')->ignore($site)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius_meters' => ['required', 'integer', 'min:20', 'max:5000'],
        ]);
    }
}
