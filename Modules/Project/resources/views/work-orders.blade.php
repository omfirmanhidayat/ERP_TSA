@php
    $orderKinds = [
        'po' => ['PO', 'Nomor PO', 'Tanggal PO', 'Pihak penerbit PO', 'Nilai PO (Rp)', 'Berkas PO', $purchaseOrders, 'Belum ada PO untuk project ini.'],
        'spk' => ['SPK', 'Nomor SPK', 'Tanggal SPK', 'Pihak pemberi pekerjaan', 'Nilai SPK (Rp)', 'Berkas SPK', $orders, 'Belum ada SPK untuk project ini.'],
    ];
@endphp
@can('project.contracts.manage')
    @foreach ($orderKinds as $kind => [$noun, $numberLabel, $dateLabel, $partyLabel, $amountLabel, $fileLabel])
        @continue(! isset($sections[$kind]))
        @php($mine = old('_form') === $kind)
        <dialog id="{{ $kind }}-dialog" class="box max-w-xl" aria-label="Unggah {{ $noun }}" @if ($errors->any() && $mine) data-autoopen @endif>
            <form method="POST" action="{{ route('project.work-orders.store', $project) }}" enctype="multipart/form-data" class="p-4">
                @csrf
                <input type="hidden" name="_form" value="{{ $kind }}">
                <input type="hidden" name="kind" value="{{ $kind }}">
                <h2 class="text-base font-bold">Unggah {{ $noun }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-field name="number" :label="$numberLabel" :input-id="$kind.'_number'"><input id="{{ $kind }}_number" name="number" class="input" value="{{ $mine ? old('number') : '' }}" maxlength="100" required></x-field>
                    <x-field name="issued_on" :label="$dateLabel" :input-id="$kind.'_issued_on'"><input id="{{ $kind }}_issued_on" name="issued_on" type="date" class="input" value="{{ $mine ? old('issued_on') : today()->toDateString() }}" required></x-field>
                    <x-field name="title" label="Judul pekerjaan" class="sm:col-span-2" :input-id="$kind.'_title'"><input id="{{ $kind }}_title" name="title" class="input" value="{{ $mine ? old('title') : '' }}" maxlength="150" required></x-field>
                    <x-field name="party" :label="$partyLabel" optional :input-id="$kind.'_party'"><input id="{{ $kind }}_party" name="party" class="input" value="{{ $mine ? old('party') : '' }}" maxlength="150"></x-field>
                    <x-field name="amount" :label="$amountLabel" optional :input-id="$kind.'_amount'"><x-money name="amount" :id="$kind.'_amount'" maxlength="15" /></x-field>
                    <x-field name="spk_file" :label="$fileLabel" class="sm:col-span-2" :input-id="$kind.'_file'" :hint="'PDF, DOCX, atau XLSX. Batas unggahan '.number_format(\App\Http\Controllers\ProjectWorkOrderController::maxKilobytes(), 0, ',', '.').' KB.'">
                        <input id="{{ $kind }}_file" name="spk_file" type="file" accept=".pdf,.docx,.xlsx" class="input min-w-0 py-1.5 text-sm" required>
                    </x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan {{ $noun }}</button></div>
            </form>
        </dialog>
    @endforeach
@endcan
@if (isset($orderKinds[$section]))
    @php([$noun, , , $partyLabel, , , $rows, $empty] = $orderKinds[$section])
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Nomor dan judul</th><th>Tanggal</th><th>{{ $partyLabel }}</th><th class="text-right">Nilai {{ $noun }}</th><th>Berkas</th></tr></thead>
            <tbody>
                @forelse ($rows as $order)
                    <tr>
                        <td><span class="block font-semibold">{{ $order->number }}</span><span class="text-sm text-muted">{{ $order->title }}</span></td>
                        <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($order->issued_on)->translatedFormat('j M Y') }}</td>
                        <td>{{ $order->party ?? '—' }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $order->amount === null ? '—' : $money($order->amount) }}</td>
                        <td><a class="link inline-flex max-w-48 items-center gap-1 text-sm" href="{{ route('project.work-orders.download', [$project, $order->id]) }}"><x-icon name="download" class="size-4 shrink-0" /><span class="truncate">{{ $order->file_name }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">{{ $empty }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $rows->links() }}</div>@endif
@endif
