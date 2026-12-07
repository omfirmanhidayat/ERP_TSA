<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\WorkShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkShiftController extends Controller
{
    public function index(Request $request): View
    {
        return view('hris::work-shifts', [
            'shifts' => WorkShift::withCount(['employees' => fn ($query) => $query->where('employment_status', 'active')])->orderByDesc('is_default')->orderBy('start_time')->get(),
            'holidays' => Holiday::whereDate('holiday_date', '>=', today()->startOfYear()->toDateString())->orderBy('holiday_date')->get(),
            'unassigned' => Employee::withoutShift()->with(['position', 'unit'])->orderBy('full_name')->get(),
        ]);
    }

    /** Give employees without a work shift the chosen one. */
    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'work_shift_id' => ['required', 'integer', Rule::exists('work_shifts', 'id')->where('is_active', true)],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
        ], ['work_shift_id.required' => 'Pilih jam kerja.', 'employee_ids.required' => 'Pilih minimal satu karyawan.']);
        $shift = WorkShift::findOrFail($data['work_shift_id']);
        $count = Employee::whereIn('id', array_map('intval', $data['employee_ids']))->update(['work_shift_id' => $shift->id]);

        return back()->with('status', "{$count} karyawan memakai jam kerja {$shift->name}.");
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new WorkShift(['is_active' => true]));

        return back()->with('status', 'Jam kerja ditambahkan.');
    }

    public function update(Request $request, WorkShift $shift): RedirectResponse
    {
        $this->save($request, $shift);

        return back()->with('status', 'Jam kerja disimpan. Absensi yang sudah tercatat tidak berubah.');
    }

    /** Super Admin only. The main shift and shifts someone uses stay. */
    public function destroy(WorkShift $shift): RedirectResponse
    {
        Gate::authorize('hris.settings.delete');
        if ($shift->is_default) {
            return back()->withErrors(['delete' => "{$shift->name} adalah jam kerja utama. Jadikan jam kerja lain sebagai utama dulu."]);
        }
        $users = $shift->employees()->count();
        if ($users > 0) {
            return back()->withErrors(['delete' => "{$shift->name} masih dipakai {$users} karyawan. Pindahkan mereka ke jam kerja lain dulu."]);
        }
        $shift->delete();

        return back()->with('status', "{$shift->name} dihapus.");
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'holiday_name' => ['required', 'string', 'max:255'],
        ]);
        if (Holiday::whereDate('holiday_date', $data['holiday_date'])->exists()) {
            return back()->withInput()->withErrors(['holiday_date' => 'Tanggal ini sudah terdaftar sebagai hari libur.']);
        }
        Holiday::create(['holiday_date' => $data['holiday_date'], 'name' => $data['holiday_name']]);

        return back()->with('status', 'Hari libur ditambahkan.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('status', "{$holiday->name} dihapus dari hari libur.");
    }

    private function save(Request $request, WorkShift $shift): void
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('work_shifts')->ignore($shift)],
            'name' => ['required', 'string', 'max:255'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'check_in_opens_minutes' => ['nullable', 'integer', 'min:0', 'max:720'],
            'check_in_closes_hours' => ['nullable', 'numeric', 'min:0.5', 'max:12'],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7'],
            'is_default' => ['nullable', 'boolean'],
        ], ['work_days.required' => 'Pilih minimal satu hari kerja.', 'end_time.after' => 'Jam pulang harus setelah jam masuk di hari yang sama.']);
        $closesHours = $data['check_in_closes_hours'] ?? null;
        unset($data['check_in_closes_hours']);
        $data['check_in_closes_minutes'] = $closesHours !== null ? (int) round($closesHours * 60) : null;
        if ($data['check_in_closes_minutes'] !== null && $data['check_in_closes_minutes'] < (int) $data['late_tolerance_minutes']) {
            throw ValidationException::withMessages(['check_in_closes_hours' => 'Batas absen masuk tidak boleh lebih pendek dari toleransi terlambat.']);
        }
        $data['work_days'] = array_values(array_unique(array_map('intval', $data['work_days'])));
        $data['is_default'] = $shift->is_default || $request->boolean('is_default');

        DB::transaction(function () use ($shift, $data) {
            if ($data['is_default']) {
                WorkShift::where('is_default', true)->update(['is_default' => false]);
            }
            $shift->fill($data)->save();
        });
    }
}
