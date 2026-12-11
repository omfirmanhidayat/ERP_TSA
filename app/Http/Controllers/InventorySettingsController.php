<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\InventorySettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class InventorySettingsController extends Controller
{
    public function __construct(private InventorySettingsService $settings) {}

    public function index(): View
    {
        return view('inventory::settings.index', [
            'settings' => $this->settings->all(),
            'roles' => Role::orderBy('name')->pluck('name')->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $roles = Role::pluck('name')->all();
        $data = $request->validate([
            'valuation_method' => ['required', Rule::in(['average', 'fifo'])],
            'period_lock_date' => ['nullable', 'date'],
            'number_reset' => ['required', Rule::in(['monthly', 'yearly'])],
            'prefix_grn' => ['required', 'string', 'max:12'],
            'prefix_out' => ['required', 'string', 'max:12'],
            'prefix_trf' => ['required', 'string', 'max:12'],
            'prefix_ret' => ['required', 'string', 'max:12'],
            'prefix_adj' => ['required', 'string', 'max:12'],
            'prefix_opn' => ['required', 'string', 'max:12'],
            'prefix_mr' => ['required', 'string', 'max:12'],
            'prefix_pr' => ['required', 'string', 'max:12'],
            'prefix_po' => ['required', 'string', 'max:12'],
            'mr_approval_l1_role' => ['required', Rule::in($roles)],
            'mr_approval_l2_role' => ['required', Rule::in($roles)],
            'pr_approval_l1_role' => ['required', Rule::in($roles)],
            'pr_approval_l2_role' => ['required', Rule::in($roles)],
        ]);

        foreach (['grn', 'out', 'trf', 'ret', 'adj', 'opn', 'mr', 'pr', 'po'] as $key) {
            $data['prefix_'.$key] = strtoupper(trim($data['prefix_'.$key]));
        }

        $this->settings->save($data);

        return back()->with('status', 'Pengaturan Inventory disimpan.');
    }

    public function activity(): View
    {
        return view('inventory::settings.activity', [
            'logs' => ActivityLog::with('user')->where('module', 'inventory')->latest('id')->paginate(30),
        ]);
    }
}
