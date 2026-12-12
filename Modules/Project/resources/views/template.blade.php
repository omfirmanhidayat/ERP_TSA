@php
    use App\Services\ProjectSchedule;
    use App\Services\ProjectTemplates;
@endphp
<x-layouts.app :title="'Template '.$type->label">
    <x-page-head :title="'Template jadwal · '.$type->label" meta="Jadwal bawaan yang disalin ke project baru berjenis ini. Hari ke-0 adalah tanggal mulai project." :back="route('project.settings', 'types')" back-label="Jenis Project" />

        <section class="panel min-w-0">
            <div class="panel-head"><div><h2 class="panel-title">Isi template</h2><span class="num text-xs text-muted">{{ $rows->count() }} / {{ ProjectTemplates::MAX_ROWS }} baris</span></div><button type="button" class="btn btn-primary" data-open="template-dialog"><x-icon name="plus" class="size-4" />Tambah baris</button></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Jadwal</th><th>Jenis</th><th class="text-right">Mulai hari ke-</th><th class="text-right">Lama</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="font-semibold">{{ $row->name }}</td>
                            <td>{{ ProjectSchedule::KINDS[$row->kind] ?? $row->kind }}</td>
                            <td class="num text-right">{{ $row->start_day }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $row->kind === 'task' ? $row->duration_days.' hari' : '—' }}</td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('project.settings.template.destroy', [$type, $row->id]) }}" data-confirm="Hapus {{ $row->name }} dari template? Project yang sudah dibuat tidak berubah.">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus {{ $row->name }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8! text-center text-muted">Template masih kosong. Tambahkan milestone dan pekerjaan yang selalu ada pada jenis project ini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

    <dialog id="template-dialog" class="box max-w-md" aria-label="Tambah baris template" @if ($errors->any()) data-autoopen @endif>
        <form method="POST" action="{{ route('project.settings.template.store', $type) }}" class="p-4">
            @csrf
            <h2 class="text-base font-bold">Tambah baris</h2>
            <div class="mt-4 grid gap-4">
                <x-field name="name" label="Nama jadwal"><x-input name="name" maxlength="120" placeholder="Survei lokasi" required /></x-field>
                <x-field name="kind" label="Jenis"><x-select name="kind" :options="ProjectSchedule::KINDS" value="task" required /></x-field>
                <div class="grid grid-cols-2 gap-3">
                    <x-field name="start_day" label="Mulai hari ke-"><x-input name="start_day" type="number" min="0" max="3650" value="0" required /></x-field>
                    <x-field name="duration_days" label="Lama (hari)" hint="Untuk pekerjaan."><x-input name="duration_days" type="number" min="1" max="3650" value="1" /></x-field>
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambah ke template</button></div>
        </form>
    </dialog>
</x-layouts.app>
