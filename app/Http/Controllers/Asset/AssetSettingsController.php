<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\Employee;
use App\Services\AssetAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The lists the rest of the module chooses from: categories, items and branches. */
class AssetSettingsController extends Controller
{
    public function categories(): View
    {
        abort_unless(AssetAccess::master(auth()->user(), 'categories'), 403);

        return view('asset::settings.categories', ['categories' => AssetCategory::withCount('items')->orderBy('code')->get()]);
    }

    public function saveCategory(Request $request, ?AssetCategory $category = null): RedirectResponse
    {
        Gate::authorize('asset.categories.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('asset_categories', 'code')->ignore($category?->id)],
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:255'],
            'depreciation_method' => ['required', Rule::in(array_keys(AssetCategory::METHODS))],
            'fiscal_group' => ['nullable', Rule::in(array_keys(AssetCategory::FISCAL_GROUPS))],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'], 'residual_percent' => ['required', 'numeric', 'min:0', 'max:90'],
        ]);
        $data['code'] = mb_strtoupper($data['code']);
        $category ? $category->update($data + ['is_active' => $request->boolean('is_active')]) : AssetCategory::create($data + ['is_active' => true]);

        return redirect()->route('asset.categories')->with('status', 'Kategori '.$data['name'].' disimpan. Aset baru mengikuti cara penyusutan ini.');
    }

    public function items(Request $request): View
    {
        abort_unless(AssetAccess::master($request->user(), 'items'), 403);
        $counts = Asset::selectRaw('asset_item_id, status, COUNT(*) as total')->groupBy('asset_item_id', 'status')->get()->groupBy('asset_item_id');

        return view('asset::settings.items', [
            'items' => AssetItem::with('category')->when($request->filled('category'), fn ($query) => $query->where('asset_category_id', $request->integer('category')))
                ->orderBy('name')->get()->each(function (AssetItem $item) use ($counts): void {
                    $rows = $counts->get($item->id, collect());
                    $item->available_count = (int) $rows->where('status', 'available')->sum('total');
                    $item->held_count = (int) $rows->whereIn('status', Asset::HELD)->sum('total');
                }),
            'categories' => AssetCategory::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function saveItem(Request $request, ?AssetItem $item = null): RedirectResponse
    {
        Gate::authorize('asset.items.manage');
        $data = $request->validate([
            'asset_category_id' => ['required', 'integer', Rule::exists('asset_categories', 'id')],
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('asset_items', 'code')->ignore($item?->id)],
            'name' => ['required', 'string', 'max:255'], 'brand' => ['nullable', 'string', 'max:255'], 'model' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:20'], 'specification' => ['nullable', 'string', 'max:2000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000'], 'default_cost' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
        ]);
        $data['code'] = mb_strtoupper($data['code']);
        $flags = ['is_requestable' => $request->boolean('is_requestable'), 'is_active' => $item ? $request->boolean('is_active') : true];
        $item ? $item->update($data + $flags) : AssetItem::create($data + $flags);

        return redirect()->route('asset.items')->with('status', 'Item '.$data['name'].' disimpan.');
    }

    public function branches(): View
    {
        abort_unless(AssetAccess::master(auth()->user(), 'branches'), 403);

        return view('asset::settings.branches', [
            'branches' => AssetBranch::with('pic')->withCount(['assets as held_count' => fn ($query) => $query->whereIn('status', Asset::HELD)])->orderByDesc('is_warehouse')->orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(['id', 'full_name', 'employee_number']),
        ]);
    }

    public function saveBranch(Request $request, ?AssetBranch $branch = null): RedirectResponse
    {
        Gate::authorize('asset.branches.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('asset_branches', 'code')->ignore($branch?->id)],
            'name' => ['required', 'string', 'max:255'], 'city' => ['nullable', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:255'],
            'pic_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')], 'phone' => ['nullable', 'string', 'max:30'],
        ]);
        $data['code'] = mb_strtoupper($data['code']);
        $flags = ['is_warehouse' => $request->boolean('is_warehouse'), 'is_active' => $branch ? $request->boolean('is_active') : true];
        if ($branch && ! $flags['is_active'] && $branch->assets()->whereIn('status', Asset::HELD)->exists()) {
            return back()->withErrors(['is_active' => 'Masih ada aset di '.$branch->name.'. Pindahkan dulu sebelum menutup cabang ini.'])->withInput();
        }
        $branch ? $branch->update($data + $flags) : AssetBranch::create($data + $flags);

        return redirect()->route('asset.branches')->with('status', 'Cabang '.$data['name'].' disimpan.');
    }
}
