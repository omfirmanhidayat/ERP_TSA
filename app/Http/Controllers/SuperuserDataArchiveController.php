<?php

namespace App\Http\Controllers;

use App\Services\DataArchiver;
use App\Services\DatabaseBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SuperuserDataArchiveController extends Controller
{
    public function index(Request $request, DataArchiver $archiver): View
    {
        $months = $request->integer('months') ?: 3;
        $months = max(1, min(DataArchiver::MAX_MONTHS, $months));

        return view('superuser.data-archive', [
            'months' => $months,
            'cutoff' => $archiver->cutoff($months),
            'counts' => $archiver->preview($months),
            'archives' => $archiver->archives(),
        ]);
    }

    public function store(Request $request, DataArchiver $archiver): RedirectResponse
    {
        $data = $request->validate([
            'months' => ['required', 'integer', 'between:1,'.DataArchiver::MAX_MONTHS],
            'datasets' => ['required', 'array', 'min:1'],
            'datasets.*' => ['string', Rule::in(array_keys(DataArchiver::DATASETS))],
        ], [
            'datasets.required' => 'Pilih minimal satu jenis data yang diarsipkan.',
        ]);
        $months = (int) $data['months'];
        $result = $archiver->archive($months, array_values(array_unique($data['datasets'])));
        $back = redirect()->route('superuser.data-archive', ['months' => $months]);
        if ($result === null) {
            return $back->with('status', 'Tidak ada data yang lebih dari '.$months.' bulan. Tidak ada arsip yang dibuat.');
        }

        $parts = [];
        foreach ($result['rows'] as $key => $count) {
            if ($count > 0) {
                $parts[] = number_format($count, 0, ',', '.').' '.mb_strtolower(DataArchiver::DATASETS[$key]['label']);
            }
        }
        $photos = $result['photos'] > 0 ? ', '.number_format($result['photos'], 0, ',', '.').' foto ('.DatabaseBrowser::size($result['bytes']).')' : '';

        return $back->with('status', 'Arsip '.$result['file'].' dibuat: '.implode(', ', $parts).$photos.' dipindahkan dari database.');
    }

    public function download(string $file, DataArchiver $archiver): BinaryFileResponse
    {
        $path = $archiver->path($file);
        abort_if($path === null, 404);

        return response()->download($path, $file, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(string $file, DataArchiver $archiver): RedirectResponse
    {
        abort_unless($archiver->delete($file), 404);

        return back()->with('status', 'File arsip '.$file.' dihapus.');
    }
}
