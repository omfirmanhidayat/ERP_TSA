@php
    use App\Http\Controllers\ProjectDocumentController;
    use App\Services\ProjectQuality;

    $canUpload = auth()->user()->can('project.manage');
    $documentErrors = $errors->hasAny(['category', 'title', 'document']) && old('_form') === 'document';
@endphp
<section id="dokumen" class="panel mt-4 scroll-mt-16">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Dokumen project</h2>
            <p class="text-xs text-muted">As-built drawing, laporan, berita acara bertanda tangan, perizinan, dan berkas lain. Kontrak dan SPK disimpan di bagian atas.</p>
        </div>
        @if ($canUpload)
            <button type="button" class="btn btn-primary" data-open="document-dialog"><x-icon name="plus" class="size-4" />Unggah dokumen</button>
        @endif
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Dokumen</th><th>Kategori</th><th>Diunggah</th><th><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
            @forelse ($documents as $document)
                <tr>
                    <td class="min-w-52"><a class="link font-semibold" href="{{ route('project.documents.download', [$project, $document->id]) }}">{{ $document->title }}</a><span class="block text-xs text-muted">{{ $document->file_name }}</span></td>
                    <td>{{ ProjectQuality::DOCUMENT_CATEGORIES[$document->category] ?? $document->category }}</td>
                    <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($document->created_at)->translatedFormat('j M Y') }}<span class="block text-xs text-muted">{{ $document->uploader ?? '—' }}</span></td>
                    <td class="text-right whitespace-nowrap">
                        <a class="btn-icon" href="{{ route('project.documents.download', [$project, $document->id]) }}" aria-label="Unduh {{ $document->title }}"><x-icon name="download" class="size-4" /></a>
                        @if ($canUpload)
                            <form method="POST" action="{{ route('project.documents.destroy', [$project, $document->id]) }}" class="inline" data-confirm="Hapus dokumen {{ $document->title }}? Berkasnya ikut terhapus.">
                                @csrf @method('DELETE')
                                <button class="btn-icon" aria-label="Hapus {{ $document->title }}"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-8! text-center text-muted">Belum ada dokumen project.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

@if ($canUpload)
    <dialog id="document-dialog" class="box max-w-xl" aria-label="Unggah dokumen project" @if ($documentErrors) data-autoopen @endif>
        <form method="POST" action="{{ route('project.documents.store', $project) }}" enctype="multipart/form-data" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="document">
            <h2 class="text-base font-bold">Unggah dokumen project</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="category" label="Kategori"><x-select name="category" :options="ProjectQuality::DOCUMENT_CATEGORIES" value="asbuilt" required /></x-field>
                <x-field name="title" label="Judul" input-id="document_title"><input id="document_title" name="title" class="input" maxlength="160" placeholder="As-built cluster A" value="{{ old('_form') === 'document' ? old('title') : '' }}" required></x-field>
                <x-field name="document" label="Berkas" class="sm:col-span-2" :hint="'PDF, DOCX, XLSX, JPG, PNG, KML/KMZ, DWG, atau ZIP. Maks '.number_format(\App\Http\Controllers\ProjectWorkOrderController::maxKilobytes(), 0, ',', '.').' KB.'">
                    <input id="document" name="document" type="file" accept=".pdf,.docx,.xlsx,.jpg,.jpeg,.png,.kml,.kmz,.dwg,.zip" class="input min-w-0 py-1.5 text-sm" required>
                </x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Unggah</button></div>
        </form>
    </dialog>
@endif
