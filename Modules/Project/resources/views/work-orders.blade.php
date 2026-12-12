@can('project.manage')
    <dialog id="spk-dialog" class="box max-w-xl" aria-label="Unggah SPK" @if ($errors->any() && old('_form') === 'spk') data-autoopen @endif>
        <form method="POST" action="{{ route('project.work-orders.store', $project) }}" enctype="multipart/form-data" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="spk">
            <h2 class="text-base font-bold">Unggah SPK</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="number" label="Nomor SPK" input-id="spk_number"><input id="spk_number" name="number" class="input" value="{{ old('_form') === 'spk' ? old('number') : '' }}" maxlength="100" required></x-field>
                <x-field name="issued_on" label="Tanggal SPK"><x-input name="issued_on" type="date" :value="today()->toDateString()" required /></x-field>
                <x-field name="title" label="Judul pekerjaan" class="sm:col-span-2"><x-input name="title" maxlength="150" required /></x-field>
                <x-field name="party" label="Pihak pemberi pekerjaan" optional><x-input name="party" maxlength="150" /></x-field>
                <x-field name="amount" label="Nilai SPK (Rp)" optional><x-money name="amount" maxlength="15" /></x-field>
                <x-field name="spk_file" label="Berkas SPK" class="sm:col-span-2" :hint="'PDF, DOCX, atau XLSX. Batas unggahan '.number_format(\App\Http\Controllers\ProjectWorkOrderController::maxKilobytes(), 0, ',', '.').' KB.'">
                    <input id="spk_file" name="spk_file" type="file" accept=".pdf,.docx,.xlsx" class="input min-w-0 py-1.5 text-sm" required>
                </x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan SPK</button></div>
        </form>
    </dialog>
@endcan
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Daftar SPK</h2>
        @can('project.manage')<button type="button" class="btn btn-primary" data-open="spk-dialog"><x-icon name="plus" class="size-4" />Unggah SPK</button>@endcan
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Nomor dan judul</th><th>Tanggal</th><th>Pihak pemberi</th><th class="text-right">Nilai SPK</th><th>Berkas</th></tr></thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><span class="block font-semibold">{{ $order->number }}</span><span class="text-sm text-muted">{{ $order->title }}</span></td>
                        <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($order->issued_on)->translatedFormat('j M Y') }}</td>
                        <td>{{ $order->party ?? '—' }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $order->amount === null ? '—' : $money($order->amount) }}</td>
                        <td><a class="btn whitespace-nowrap" href="{{ route('project.work-orders.download', [$project, $order->id]) }}" title="{{ $order->file_name }}"><x-icon name="download" class="size-4" />Unduh SPK</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada SPK untuk project ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($orders->hasPages())<div class="p-4">{{ $orders->links() }}</div>@endif
</section>
