<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectWorkOrderController extends Controller
{
    public static function maxKilobytes(): int
    {
        return min(15 * 1024, (int) floor(UploadedFile::getMaxFilesize() / 1024));
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $amount = $request->input('amount');
        if (is_string($amount) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $amount)) {
            $request->merge(['amount' => str_replace('.', '', $amount)]);
        }

        $data = $request->validate([
            'kind' => ['nullable', Rule::in(['spk', 'po'])],
            'number' => ['required', 'string', 'max:100', Rule::unique('project_work_orders')->where('project_id', $project->id)],
            'title' => ['required', 'string', 'max:150'],
            'party' => ['nullable', 'string', 'max:150'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'spk_file' => ['required', 'file', 'mimes:pdf,docx,xlsx', 'extensions:pdf,docx,xlsx', 'max:'.self::maxKilobytes()],
        ], [
            'number.unique' => 'Nomor ini sudah terdaftar sebagai PO atau SPK pada project ini.',
            'spk_file.mimes' => 'Pilih berkas PDF, DOCX, atau XLSX.',
            'spk_file.max' => 'Ukuran berkas melebihi batas unggahan server.',
            'spk_file.uploaded' => 'Berkas gagal diunggah. Periksa batas ukuran berkas.',
        ]);

        $data['kind'] ??= 'spk';
        $noun = $data['kind'] === 'po' ? 'PO' : 'SPK';
        $file = $data['spk_file'];
        unset($data['spk_file']);
        $disk = Storage::disk('local');
        $path = $disk->putFile('project-work-orders/'.$project->id, $file);
        if (! $path) {
            throw ValidationException::withMessages(['spk_file' => 'Berkas gagal disimpan. Silakan coba lagi.']);
        }

        try {
            DB::table('project_work_orders')->insert($data + [
                'project_id' => $project->id,
                'file_path' => $path,
                'file_name' => mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $file->getClientOriginalName()) ?: basename($path), 0, 255),
                'uploaded_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $error) {
            $disk->delete($path);
            if ($error instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['number' => 'Nomor ini sudah terdaftar sebagai PO atau SPK pada project ini.']);
            }
            throw $error;
        }

        return redirect()->route('project.show', [$project, 'tab' => 'contract', 'section' => $data['kind']])->with('status', $noun.' disimpan.');
    }

    public function download(Project $project, int $order): StreamedResponse
    {
        $record = DB::table('project_work_orders')->where('project_id', $project->id)->where('id', $order)->first();
        $disk = Storage::disk('local');
        abort_unless($record && $disk->exists($record->file_path), 404);

        return $disk->download($record->file_path, $record->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
