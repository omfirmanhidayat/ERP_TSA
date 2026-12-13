@php
    use App\Services\ProjectFieldWork;

    $statusTone = ['open' => 'bg-fiber-soft text-fiber-ink', 'in_progress' => 'bg-amber-soft text-amber-ink', 'pending' => 'bg-amber-soft text-amber-ink',
        'submitted' => 'bg-fiber-soft text-fiber-ink', 'rejected' => 'bg-danger-soft text-danger', 'done' => 'bg-ok-soft text-ok', 'cancelled' => 'bg-mist text-muted'];
@endphp
<x-layouts.app title="WO Saya">
    <x-page-head title="WO Saya" meta="Work order, tiket, dan kunjungan yang ditugaskan kepada Anda atau regu Anda. Buka satu order untuk mengisi evidence dan closing." />

    <div class="panel">
        <nav class="tabs" aria-label="Status WO">
            <a class="tab" href="{{ route('project.my-orders') }}" @if ($status === 'active') aria-current="page" @endif>Perlu dikerjakan</a>
            <a class="tab" href="{{ route('project.my-orders', ['status' => 'done']) }}" @if ($status === 'done') aria-current="page" @endif>Selesai 30 hari</a>
        </nav>
        @if (! $employee)
            <p class="p-6 text-center text-sm text-muted">Akun ini belum terhubung ke data karyawan, jadi belum ada WO yang bisa ditugaskan.</p>
        @else
            <ul class="divide-y divide-line-2">
                @forelse ($orders as $order)
                    @php($late = in_array($order->status, ['open', 'in_progress', 'rejected'], true) && ($order->due_at ? $order->due_at < now()->toDateTimeString() : $order->scheduled_on < today()->toDateString()))
                    <li>
                        <a href="{{ route('project.orders.show', [$order->project_id, $order->id, 'mine' => 1]) }}" class="flex items-start gap-3 px-4 py-3 hover:bg-mist/60">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-1.5"><span class="num font-semibold">{{ $order->number }}</span><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusTone[$order->status] ?? '' }}">{{ ProjectFieldWork::ORDER_STATUSES[$order->status] ?? $order->status }}</span>@if ($late)<span class="text-xs font-semibold text-danger">{{ $order->due_at ? 'Lewat SLA' : 'Lewat jadwal' }}</span>@endif</p>
                                <p class="truncate">{{ $order->title }}</p>
                                <p class="truncate text-sm text-muted">{{ implode(' · ', array_filter([$order->customer, $order->service_id ? 'ID '.$order->service_id : null, $order->location])) }}</p>
                                <p class="text-xs text-muted">{{ $order->project_code }} · {{ $order->due_at ? 'SLA '.\Carbon\CarbonImmutable::parse($order->due_at)->translatedFormat('j M H:i') : \Carbon\CarbonImmutable::parse($order->scheduled_on)->translatedFormat('j M Y') }}{{ $order->rate_name ? ' · '.$order->rate_name : '' }}</p>
                                @if ($order->status === 'rejected' && $order->qc_note)<p class="text-xs text-danger">Rework: {{ $order->qc_note }}</p>@endif
                            </div>
                            <x-icon name="right" class="mt-1 size-4 shrink-0 text-muted" />
                        </a>
                    </li>
                @empty
                    <li class="p-8 text-center text-sm text-muted">{{ $status === 'active' ? 'Tidak ada WO yang perlu dikerjakan.' : 'Belum ada WO selesai dalam 30 hari terakhir.' }}</li>
                @endforelse
            </ul>
        @endif
    </div>
</x-layouts.app>
