<x-layouts.app title="Pemakaian Project / Teknisi">
    <x-page-head title="Laporan Pemakaian per Project & Teknisi" meta="Rekap pengeluaran material dikurangi retur lapangan berdasarkan Project dan nama Teknisi." />

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Filter Laporan</h2>
            <form method="GET" class="flex flex-wrap gap-2">
                <select name="project_id" class="input w-44">
                    <option value="">Semua Project</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected($projectId === $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
                <select name="employee_id" class="input w-44">
                    <option value="">Semua Teknisi</option>
                    @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}" @selected($employeeId === $emp->id)>{{ $emp->full_name }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ $from }}" class="input w-36">
                <input type="date" name="to" value="{{ $to }}" class="input w-36">
                <button class="btn btn-primary">Filter</button>
            </form>
        </div>
    </section>

    <div class="mt-3 grid gap-3 lg:grid-cols-2">
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Ringkasan per Project</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Project</th><th class="text-right">Keluar</th><th class="text-right">Retur</th><th class="text-right">Neto</th><th class="text-right">Nilai Biaya</th></tr></thead>
                    <tbody>
                        @forelse ($report['by_project'] as $row)
                            <tr>
                                <td class="font-medium">{{ $row['project']?->name ?? '—' }}</td>
                                <td class="num text-right">{{ number_format($row['issued_qty'], 2, ',', '.') }}</td>
                                <td class="num text-right text-ok">{{ number_format($row['returned_qty'], 2, ',', '.') }}</td>
                                <td class="num text-right font-semibold">{{ number_format($row['net_qty'], 2, ',', '.') }}</td>
                                <td class="num text-right">Rp {{ number_format($row['net_cost'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Belum ada pemakaian bertaut ke Project.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Ringkasan per Teknisi</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Teknisi</th><th class="text-right">Keluar</th><th class="text-right">Retur</th><th class="text-right">Neto</th><th class="text-right">Nilai Biaya</th></tr></thead>
                    <tbody>
                        @forelse ($report['by_employee'] as $row)
                            <tr>
                                <td class="font-medium">{{ $row['employee']?->full_name ?? '—' }}</td>
                                <td class="num text-right">{{ number_format($row['issued_qty'], 2, ',', '.') }}</td>
                                <td class="num text-right text-ok">{{ number_format($row['returned_qty'], 2, ',', '.') }}</td>
                                <td class="num text-right font-semibold">{{ number_format($row['net_qty'], 2, ',', '.') }}</td>
                                <td class="num text-right">Rp {{ number_format($row['net_cost'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Belum ada pemakaian bertaut ke Teknisi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
