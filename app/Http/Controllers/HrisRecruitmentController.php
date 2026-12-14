<?php

namespace App\Http\Controllers;

use App\Models\RecruitmentCandidate;
use App\Services\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'hasPin' => filled($brand->get('recruitment_pin_hash')),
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

    /** One of the applicant's files, shown inside the page; ?download=1 saves it instead. */
    public function document(Request $request, RecruitmentCandidate $candidate, string $kind): StreamedResponse
    {
        Gate::authorize('hris.employee.manage');
        $document = $candidate->document($kind) ?? abort(404);
        $name = Str::slug($candidate->full_name).'-'.$document['name'];

        return Storage::disk('local')->response($document['path'], $name, [
            'Content-Type' => $document['mime'],
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    /** Removes the applicant and their files from HRIS only; the recruitment sheet and any employee made from it stay. */
    public function destroy(RecruitmentCandidate $candidate): RedirectResponse
    {
        Gate::authorize('hris.employee.manage');
        $status = $candidate->status;
        $candidate->delete();

        return redirect()->route('hris.recruitment.index', ['status' => $status])->with('status', "{$candidate->full_name} dihapus dari daftar calon karyawan.");
    }

    /** The PIN the recruitment HRD dashboard asks for before it opens. Dashboards already open keep working until their 6-hour session ends. */
    public function savePin(Request $request, Branding $brand): RedirectResponse
    {
        Gate::authorize('hris.settings.manage');
        $data = $request->validate([
            'pin' => ['required', 'digits_between:6,12', 'confirmed'],
        ], [
            'pin.digits_between' => 'PIN harus 6 sampai 12 angka.',
            'pin.confirmed' => 'Ulangi PIN tidak sama.',
        ]);
        $brand->save(['recruitment_pin_hash' => Hash::make($data['pin'])]);

        return redirect()->route('hris.recruitment.index')->with('status', 'PIN dashboard rekrutmen disimpan.');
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
