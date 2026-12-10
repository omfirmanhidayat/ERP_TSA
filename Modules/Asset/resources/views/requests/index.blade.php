@php
    use App\Http\Controllers\Asset\AssetRequestController;
    use Illuminate\Support\Carbon;
    $canHandOver = auth()->user()->can('asset.transactions.assignment.record');
@endphp
<x-layouts.app title="Permintaan aset">
    <x-page-head title="Permintaan aset" meta="Karyawan meminta peralatan dari menu Aset saya atau aplikasi. Gudang menyetujui, lalu menyerahkan unitnya lewat serah terima.">
        @can('hris.settings.manage')<a href="{{ route('hris.approvals.index') }}" class="btn"><x-icon name="route" class="size-4" />Alur persetujuan</a>@endcan
    </x-page-head>

    <div class="panel">
        <nav class="tabs" aria-label="Status">
            <a href="{{ route('asset.requests') }}" class="tab" @if (! $status) aria-current="page" @endif>Semua <span class="num">{{ $counts->sum() }}</span></a>
            @foreach (AssetRequestController::STATUSES as $key => $label)
                <a href="{{ route('asset.requests', ['status' => $key]) }}" class="tab" @if ($status === $key) aria-current="page" @endif>{{ $label }} <span class="num">{{ $counts[$key] ?? 0 }}</span></a>
            @endforeach
        </nav>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Permintaan</th><th>Karyawan</th><th>Barang</th><th>Dibutuhkan</th><th>Status</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $decision = $decidable->get($row->id);
                            $stock = (int) ($available[$row->asset_item_id] ?? 0);
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap"><b class="num">{{ $row->request_number }}</b><span class="num block text-xs text-muted">{{ Carbon::parse($row->created_at)->translatedFormat('j M Y, H:i') }}</span></td>
                            <td class="min-w-40"><b>{{ $row->full_name }}</b><span class="num block text-xs text-muted">{{ $row->employee_number }}</span></td>
                            <td class="min-w-52"><b>{{ $row->item_name_current }}</b> <span class="num text-muted">× {{ $row->quantity }}</span>
                                <span class="block max-w-72 truncate text-xs text-muted" title="{{ $row->reason }}">{{ $row->reason }}</span>
                                @if (in_array($row->status, ['pending', 'approved'], true))<span @class(['num block text-xs', 'text-ok' => $stock >= $row->quantity, 'font-semibold text-amber-ink' => $stock < $row->quantity])>Stok tersedia {{ $stock }}</span>@endif
                            </td>
                            <td class="num whitespace-nowrap">{{ $row->needed_by ? Carbon::parse($row->needed_by)->translatedFormat('j M Y') : '–' }}</td>
                            <td class="min-w-40"><x-request-status :status="$row->status" />
                                @if ($row->status === 'fulfilled')<span class="num block text-xs text-muted">{{ Carbon::parse($row->fulfilled_at)->translatedFormat('j M Y') }}</span>@else<x-approval-trail :trail="$row->trail" />@endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($decision)
                                    <form method="POST" action="{{ route('hris.approvals.decide', $decision->id) }}" class="inline">@csrf<input type="hidden" name="action" value="approved"><button class="btn btn-primary">Setujui</button></form>
                                    <button type="button" class="btn btn-danger" data-open="reject-{{ $decision->id }}">Tolak</button>
                                @elseif ($row->status === 'approved' && $canHandOver)
                                    <a class="btn btn-primary" href="{{ route('asset.transactions.create', ['type' => 'assignment', 'reason' => 'assign', 'request' => $row->id]) }}"><x-icon name="handover" class="size-4" />Serahkan</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada permintaan{{ $status ? ' dengan status ini' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @foreach ($decidable as $decision)
        <dialog id="reject-{{ $decision->id }}" class="box" aria-label="Tolak permintaan">
            <form method="POST" action="{{ route('hris.approvals.decide', $decision->id) }}" class="p-4">
                @csrf
                <input type="hidden" name="action" value="rejected">
                <h2 class="text-base font-bold">Tolak permintaan {{ $decision->employee?->full_name }}</h2>
                <p class="mt-1 text-[13px] text-muted">{{ $decision->detail }}</p>
                <label class="label mt-4" for="comments-{{ $decision->id }}">Alasan penolakan</label>
                <textarea id="comments-{{ $decision->id }}" name="comments" rows="3" required maxlength="2000" class="input"></textarea>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-danger">Tolak permintaan</button></div>
            </form>
        </dialog>
    @endforeach
</x-layouts.app>
