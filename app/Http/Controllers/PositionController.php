<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Pengaturan > Jabatan & unit: the positions HR picks from, their rank, unit and usual superior, and the units themselves. */
class PositionController extends Controller
{
    public function index(Request $request): View
    {
        return view('hris::positions', [
            'tab' => $request->query('tab') === 'units' ? 'units' : 'positions',
            'units' => OrganizationalUnit::with('parent')->withCount(['positions', 'employees' => fn ($query) => $query->where('employment_status', 'active')])->orderBy('name')->get(),
            'positions' => Position::with(['parent', 'unit'])->withCount(['employees' => fn ($query) => $query->where('employment_status', 'active')])->ranked()->get(),
            'unassigned' => Employee::where('employment_status', 'active')->whereNull('position_id')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, new Position);
        $base = Str::upper(Str::substr(Str::slug($data['name']), 0, 24)) ?: 'JABATAN';
        $code = $base;
        for ($number = 2; Position::where('code', $code)->exists(); $number++) {
            $code = "{$base}-{$number}";
        }
        Position::create($data + ['code' => $code]);

        return redirect()->route('hris.positions.index')->with('status', "{$data['name']} ditambahkan.");
    }

    public function update(Request $request, Position $position): RedirectResponse
    {
        $data = $this->validated($request, $position);
        DB::transaction(function () use ($position, $data) {
            $position->update($data);
            Employee::withTrashed()->where('position_id', $position->id)->update(['job_title' => $position->name]);
        });

        return redirect()->route('hris.positions.index')->with('status', "{$position->name} disimpan.");
    }

    /** Super Admin only. A position someone active still holds stays; positions under it move up one level. */
    public function destroy(Position $position): RedirectResponse
    {
        Gate::authorize('hris.settings.delete');
        $holders = $position->employees()->where('employment_status', 'active')->count();
        if ($holders > 0) {
            return back()->withErrors(['delete' => "{$position->name} masih dipegang {$holders} karyawan aktif. Pindahkan mereka ke jabatan lain dulu, atau matikan \"Dipakai\" pada jabatan ini."]);
        }
        DB::transaction(function () use ($position) {
            Position::where('parent_id', $position->id)->update(['parent_id' => $position->parent_id]);
            $position->delete();
        });

        return redirect()->route('hris.positions.index')->with('status', "{$position->name} dihapus.");
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $unit = OrganizationalUnit::create($this->validatedUnit($request, new OrganizationalUnit) + ['is_active' => true]);

        return redirect()->route('hris.positions.index', ['tab' => 'units'])->with('status', "{$unit->name} ditambahkan.");
    }

    public function updateUnit(Request $request, OrganizationalUnit $unit): RedirectResponse
    {
        $unit->update($this->validatedUnit($request, $unit) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('hris.positions.index', ['tab' => 'units'])->with('status', "{$unit->name} disimpan.");
    }

    /**
     * Super Admin only. A unit with active employees stays; its positions lose the unit and the units under it move up.
     * Former employees keep pointing at it until it is gone, then lose the unit.
     */
    public function destroyUnit(OrganizationalUnit $unit): RedirectResponse
    {
        Gate::authorize('hris.settings.delete');
        $members = $unit->employees()->where('employment_status', 'active')->count();
        if ($members > 0) {
            return back()->withErrors(['delete' => "{$unit->name} masih berisi {$members} karyawan aktif. Pindahkan mereka ke unit lain dulu, atau matikan \"Bisa dipilih\" pada unit ini."]);
        }
        DB::transaction(function () use ($unit) {
            OrganizationalUnit::where('parent_id', $unit->id)->update(['parent_id' => $unit->parent_id]);
            Position::where('organizational_unit_id', $unit->id)->update(['organizational_unit_id' => null]);
            Employee::withTrashed()->where('organizational_unit_id', $unit->id)->update(['organizational_unit_id' => null]);
            $unit->delete();
        });

        return redirect()->route('hris.positions.index', ['tab' => 'units'])->with('status', "{$unit->name} dihapus.");
    }

    /** @return array<string, mixed> */
    private function validatedUnit(Request $request, OrganizationalUnit $unit): array
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9\-_]+$/', Rule::unique('organizational_units', 'code')->ignore($unit)],
            'name' => ['required', 'string', 'max:255'],
            'unit_type' => ['required', Rule::in(array_keys(OrganizationalUnit::TYPES))],
            'parent_id' => ['nullable', 'integer', 'exists:organizational_units,id', Rule::notIn(array_filter([$unit->id]))],
        ], [
            'code.unique' => 'Kode unit ini sudah dipakai.', 'code.regex' => 'Kode unit hanya huruf besar, angka, - dan _.',
            'parent_id.not_in' => 'Unit tidak boleh berada di bawah dirinya sendiri.',
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Position $position): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('positions', 'name')->ignore($position)],
            'rank' => ['required', 'integer', 'min:1', 'max:'.Position::LOWEST_RANK],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'parent_id' => ['nullable', 'integer', 'exists:positions,id', Rule::notIn($position->exists ? $position->lineIds() : [])],
            'organizational_unit_id' => ['nullable', 'integer', 'exists:organizational_units,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], [
            'name.unique' => 'Nama jabatan ini sudah ada.',
            'parent_id.not_in' => 'Atasan tidak boleh jabatan itu sendiri atau jabatan di bawahnya.',
        ]);
        $entersLevel = ! $position->exists || (int) $position->rank !== (int) $data['rank'];
        if ($entersLevel && Position::levelCFilled((int) $data['rank']) && ! $request->user()->hasRole('Super Admin')) {
            throw ValidationException::withMessages(['rank' => 'Jabatan level C (rank '.$data['rank'].') sudah terisi. Hanya Super Admin yang bisa menambah jabatan di level ini.']);
        }

        return [
            'name' => $data['name'], 'rank' => (int) $data['rank'], 'sort_order' => (int) ($data['sort_order'] ?? 0),
            'parent_id' => $data['parent_id'] ?? null, 'organizational_unit_id' => $data['organizational_unit_id'] ?? null, 'description' => $data['description'] ?? null, 'is_active' => $request->boolean('is_active'),
        ];
    }
}
