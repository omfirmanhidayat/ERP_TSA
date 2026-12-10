<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\AssetTransaction;
use App\Services\AssetAccess;
use App\Services\AssetLedger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Monthly depreciation: what the next month would write down, and the months already posted. */
class AssetDepreciationController extends Controller
{
    public function __construct(private readonly AssetLedger $ledger) {}

    public function index(Request $request): View
    {
        abort_unless(AssetAccess::depreciation($request->user()), 403);
        $latest = AssetTransaction::where('type', 'depreciation')->orderByDesc('period_code')->first();
        $next = $latest ? CarbonImmutable::createFromFormat('!Y-m', $latest->period_code)->addMonth() : CarbonImmutable::today()->startOfMonth();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : $next;

        return view('asset::depreciation', [
            'month' => $month, 'next' => $next, 'latest' => $latest,
            'canPost' => $month->gte($next) && $month->lte(CarbonImmutable::today()->startOfMonth()),
            'preview' => $this->ledger->depreciationPreview($month),
            'runs' => AssetTransaction::where('type', 'depreciation')->withCount('lines')->with('author')->orderByDesc('period_code')->limit(24)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('asset.depreciation.post');
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $transaction = $this->ledger->depreciate(CarbonImmutable::createFromFormat('!Y-m', $data['month']), $request->user());

        return redirect()->route('asset.depreciation')->with('status', 'Depresiasi '.$transaction->transacted_on->translatedFormat('F Y').' dicatat untuk '.$transaction->lines()->count().' aset.');
    }

    public function destroy(AssetTransaction $transaction): RedirectResponse
    {
        Gate::authorize('asset.depreciation.reverse');
        $this->ledger->reverseDepreciation($transaction);

        return redirect()->route('asset.depreciation')->with('status', 'Depresiasi '.$transaction->transacted_on->translatedFormat('F Y').' dibatalkan.');
    }
}
