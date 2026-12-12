<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectQuality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Project files such as as-built drawings, reports, signed minutes, and permits, kept on the private disk. */
class ProjectDocumentController extends Controller
{
    public const MAX_DOCUMENTS = 200;

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(ProjectQuality::DOCUMENT_CATEGORIES))],
            'title' => ['required', 'string', 'max:160'],
            'document' => ['required', 'file', 'mimes:pdf,docx,xlsx,jpg,jpeg,png,kml,kmz,dwg,zip', 'extensions:pdf,docx,xlsx,jpg,jpeg,png,kml,kmz,dwg,zip', 'max:'.ProjectWorkOrderController::maxKilobytes()],
        ], [
            'document.mimes' => 'Pilih berkas PDF, DOCX, XLSX, JPG, PNG, KML/KMZ, DWG, atau ZIP.',
            'document.extensions' => 'Pilih berkas PDF, DOCX, XLSX, JPG, PNG, KML/KMZ, DWG, atau ZIP.',
            'document.max' => 'Ukuran berkas melebihi batas unggahan server.',
        ], ['category' => 'Kategori', 'title' => 'Judul', 'document' => 'Berkas']);
        if (DB::table('project_documents')->where('project_id', $project->id)->count() >= self::MAX_DOCUMENTS) {
            throw ValidationException::withMessages(['document' => 'Project ini sudah memiliki '.self::MAX_DOCUMENTS.' dokumen. Hapus dokumen lama terlebih dahulu.']);
        }

        $file = $data['document'];
        $path = Storage::disk('local')->putFile('project-documents/'.$project->id, $file);
        if (! $path) {
            throw ValidationException::withMessages(['document' => 'Berkas gagal disimpan. Silakan coba lagi.']);
        }
        DB::table('project_documents')->insert([
            'project_id' => $project->id, 'category' => $data['category'], 'title' => $data['title'], 'file_path' => $path,
            'file_name' => mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $file->getClientOriginalName()) ?: basename($path), 0, 255),
            'uploaded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->back($project, 'Dokumen diunggah.');
    }

    public function download(Project $project, int $document): StreamedResponse
    {
        $record = DB::table('project_documents')->where('project_id', $project->id)->where('id', $document)->first();
        $disk = Storage::disk('local');
        abort_unless($record && $disk->exists($record->file_path), 404);

        return $disk->download($record->file_path, $record->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Project $project, int $document): RedirectResponse
    {
        $record = DB::table('project_documents')->where('project_id', $project->id)->where('id', $document)->first();
        abort_unless($record, 404);
        DB::table('project_documents')->where('id', $record->id)->delete();
        Storage::disk('local')->delete($record->file_path);

        return $this->back($project, 'Dokumen dihapus.');
    }

    private function back(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'contract', 'section' => 'documents'])->with('status', $status);
    }
}
