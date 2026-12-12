<?php

namespace App\Http\Controllers;

use App\Models\RecruitmentCandidate;
use App\Services\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** HRIS "Calon karyawan": applicants accepted in the recruitment web app, waiting to become employees. */
class HrisRecruitmentController extends Controller
{
    public function index(Request $request, Branding $brand): View
    {
        Gate::authorize('hris.employee.manage');
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(RecruitmentCandidate::STATUSES))]])['status'] ?? 'new';

        return view('hris::recruitment.index', [
            'status' => $status,
            'candidates' => RecruitmentCandidate::with('employee')->where('status', $status)->latest('received_at')->paginate(20)->withQueryString(),
            'counts' => RecruitmentCandidate::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'connected' => filled($brand->get('recruitment_token_hash')),
            'endpoint' => route('api.recruitment.candidates'),
            'canManageKey' => $request->user()->can('hris.settings.manage'),
        ]);
    }

    public function show(RecruitmentCandidate $candidate): View
    {
        Gate::authorize('hris.employee.manage');

        return view('hris::recruitment.show', ['candidate' => $candidate->load('employee')]);
    }

    public function dismiss(RecruitmentCandidate $candidate): RedirectResponse
    {
        Gate::authorize('hris.employee.manage');
        abort_unless($candidate->status === 'new', 404);
        $candidate->update(['status' => 'dismissed']);

        return redirect()->route('hris.recruitment.index')->with('status', "{$candidate->full_name} ditandai tidak dilanjutkan.");
    }

    public function restore(RecruitmentCandidate $candidate): RedirectResponse
    {
        Gate::authorize('hris.employee.manage');
        abort_unless($candidate->status === 'dismissed', 404);
        $candidate->update(['status' => 'new']);

        return redirect()->route('hris.recruitment.index')->with('status', "{$candidate->full_name} dikembalikan ke daftar tunggu.");
    }

    /** A new key replaces the old one at once; it is shown only this one time. */
    public function generateKey(Branding $brand): RedirectResponse
    {
        Gate::authorize('hris.settings.manage');
        $key = 'rkt_'.Str::random(48);
        $brand->save(['recruitment_token_hash' => hash('sha256', $key)]);

        return redirect()->route('hris.recruitment.index')->with('recruitmentKey', $key)
            ->with('status', 'Kunci integrasi baru dibuat. Kunci lama tidak berlaku lagi.');
    }
}
