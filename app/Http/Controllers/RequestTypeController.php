<?php

namespace App\Http\Controllers;

use App\Services\PaidPermits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Which kinds of leave and permit exist, whether they are paid, and up to how many days. */
class RequestTypeController extends Controller
{
    public function index(PaidPermits $permits): View
    {
        return view('hris::request-types', [
            'permits' => DB::table('permit_types')->orderByDesc('is_active')->orderBy('id')->get()->each(fn (object $type) => $type->rule = $permits->rule($type)),
            'leaves' => DB::table('leave_types')->orderByDesc('is_active')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $data = $this->validated($request, $kind);
        $base = Str::upper(Str::substr(Str::slug($data['name'], '_'), 0, 24)) ?: 'JENIS';
        $code = $base;
        for ($number = 2; DB::table("{$kind}_types")->where('code', $code)->exists(); $number++) {
            $code = "{$base}_{$number}";
        }
        DB::table("{$kind}_types")->insert($data + ['code' => $code, 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('hris.request-types.index')->with('status', "{$data['name']} ditambahkan.");
    }

    public function update(Request $request, string $kind, int $id): RedirectResponse
    {
        abort_unless(DB::table("{$kind}_types")->where('id', $id)->exists(), 404);
        $data = $this->validated($request, $kind, $id);
        DB::table("{$kind}_types")->where('id', $id)->update($data + ['updated_at' => now()]);

        return redirect()->route('hris.request-types.index')->with('status', "{$data['name']} disimpan.");
    }

    /** Super Admin only. A type with requests filed under it stays, so past requests keep their type. */
    public function destroy(string $kind, int $id): RedirectResponse
    {
        Gate::authorize('hris.settings.delete');
        $type = DB::table("{$kind}_types")->where('id', $id)->first() ?? abort(404);
        $used = DB::table("{$kind}_requests")->where("{$kind}_type_id", $id)->count();
        if ($used > 0) {
            return back()->withErrors(['delete' => "{$type->name} sudah dipakai di {$used} pengajuan. Matikan \"Dipakai\" agar tidak bisa dipilih lagi."]);
        }
        DB::table("{$kind}_types")->where('id', $id)->delete();

        return redirect()->route('hris.request-types.index')->with('status', "{$type->name} dihapus.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $kind, ?int $id = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique("{$kind}_types", 'name')->ignore($id)],
            'requires_attachment' => ['boolean'], 'is_active' => ['boolean'],
            ...($kind === 'permit' ? [
                'pay' => ['required', Rule::in(['unpaid', 'limited', 'unlimited'])],
                'max_paid_days' => ['nullable', 'required_if:pay,limited', 'integer', 'min:1', 'max:366'],
                'paid_period' => ['nullable', 'required_if:pay,limited', Rule::in(array_keys(PaidPermits::PERIODS))],
            ] : ['is_paid' => ['boolean'], 'annual_quota_days' => ['nullable', 'numeric', 'min:1', 'max:366']]),
        ], ['name.unique' => 'Nama ini sudah dipakai.', 'max_paid_days.required_if' => 'Isi jumlah hari yang dibayar.']);
        $common = ['name' => $data['name'], 'requires_attachment' => $request->boolean('requires_attachment'), 'is_active' => $request->boolean('is_active')];

        return $common + ($kind === 'permit' ? [
            'is_paid' => $data['pay'] !== 'unpaid', 'max_paid_days' => $data['pay'] === 'limited' ? $data['max_paid_days'] : null,
            'paid_period' => $data['pay'] === 'limited' ? $data['paid_period'] : 'request',
        ] : ['is_paid' => $request->boolean('is_paid'), 'annual_quota_days' => $data['annual_quota_days'] ?? null]);
    }
}
