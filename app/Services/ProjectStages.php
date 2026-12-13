<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Where a project stands in each stage of its life (contract, planning, execution, quality and hand-over,
 * costs and funds), and what needs attention across all open projects.
 */
class ProjectStages
{
    public const STATES = ['done' => 'Selesai', 'active' => 'Berjalan', 'todo' => 'Belum mulai'];

    /**
     * One card per stage of the project's workflow the user may see, in the order the work happens.
     *
     * @param  array{physical: ?int, items: int, open_orders: int, done_orders: int, open_issues: int, high_issues: int, today_reports: int, overdue_orders: int, done_this_month: int, sla_met: ?int}  $field
     * @return list<array{key: string, label: string, state: string, detail: string, tab: string}>
     */
    public function forProject(Project $project, User $user, array $field, ?int $approvedProgress, bool $materials = false): array
    {
        $workflow = ProjectWorkflow::of($project);
        $count = fn (string $table) => DB::table($table)->where('project_id', $project->id)->count();
        $kinds = DB::table('project_acceptances')->where('project_id', $project->id)->distinct()->pluck('kind')->all();
        $handedOver = in_array('bast2', $kinds, true) || ($workflow !== 'nro' && in_array('bast1', $kinds, true));
        $percent = fn (float $value) => rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
        $short = ProjectWorkflow::orderShort($workflow);
        $orders = $field['open_orders'] + $field['done_orders'];
        $late = $field['overdue_orders'] ? ' · '.$field['overdue_orders'].(ProjectWorkflow::hasTickets($workflow) ? ' lewat SLA' : ' lewat jadwal') : '';

        $cards = [
            'contract' => function () use ($project, $user, $count, $percent, $workflow) {
                if (! $user->can('project.documents.view')) {
                    return null;
                }
                $contracts = $count('project_contracts');
                $orders = $count('project_work_orders');
                $purchaseOrders = DB::table('project_work_orders')->where('project_id', $project->id)->where('kind', 'po')->count();
                $termPercent = (float) DB::table('project_payment_terms')->where('project_id', $project->id)->sum('percent');
                $todo = ['ikr' => 'Catat kontrak induk, PO, dan harga per SSL', 'maintenance' => 'Catat kontrak, SLA, dan termin bulanan', 'dismantle' => 'Catat kontrak, izin bongkar, dan SPK'][$workflow] ?? 'Catat kontrak, termin, dan SPK';

                return [
                    'state' => $contracts > 0 && round($termPercent, 2) >= 100 ? 'done' : ($contracts + $orders > 0 ? 'active' : 'todo'),
                    'detail' => $contracts + $orders > 0 ? $contracts.' kontrak · termin '.$percent($termPercent).'% · '.($purchaseOrders ? $purchaseOrders.' PO · ' : '').($orders - $purchaseOrders).' SPK' : $todo,
                ];
            },
            'plan' => function () use ($count, $field) {
                $schedule = $count('project_milestones');
                $items = $field['items'];

                return [
                    'state' => $schedule > 0 && $items > 0 ? 'done' : ($schedule + $items > 0 ? 'active' : 'todo'),
                    'detail' => $schedule + $items > 0 ? $schedule.' jadwal · '.$items.' pekerjaan · '.$count('project_areas').' area' : 'Susun jadwal, area, dan target volume',
                ];
            },
            'execute' => function () use ($count, $field, $workflow, $short, $late) {
                $physical = $field['physical'];
                $started = $physical > 0 || $field['open_orders'] + $field['done_orders'] > 0 || $count('project_daily_reports') > 0;

                return [
                    'state' => $physical !== null && $physical >= 100 && $field['open_orders'] === 0 ? 'done' : ($started ? 'active' : 'todo'),
                    'detail' => $started
                        ? ($workflow === 'dismantle' ? 'Terbongkar ' : 'Fisik ').($physical ?? 0).'% · '.$field['open_orders'].' '.$short.' berjalan'.$late
                        : ($workflow === 'dismantle' ? 'Jalankan WO bongkar dan lapor progres' : 'Lapor progres harian dan jalankan WO'),
                ];
            },
            'orders' => fn () => [
                'state' => $orders === 0 ? 'todo' : ($field['open_orders'] === 0 && $project->status === 'completed' ? 'done' : 'active'),
                'detail' => $orders ? $field['open_orders'].' order berjalan'.$late : 'Terima order pasang baru dan jadwalkan teknisi',
            ],
            'install' => fn () => [
                'state' => $field['done_orders'] === 0 ? ($count('project_daily_reports') > 0 ? 'active' : 'todo') : ($project->status === 'completed' ? 'done' : 'active'),
                'detail' => $field['done_orders'] ? $field['done_this_month'].' terpasang bulan ini · '.$field['done_orders'].' seluruhnya' : 'Pasang, aktivasi, dan catat material terpakai',
            ],
            'tickets' => fn () => [
                'state' => $orders === 0 ? 'todo' : ($field['open_orders'] === 0 && $project->status === 'completed' ? 'done' : 'active'),
                'detail' => $orders ? $field['open_orders'].' tiket terbuka'.$late.' · SLA '.($field['sla_met'] === null ? '—' : $field['sla_met'].'%') : 'Catat tiket gangguan dengan prioritas dan batas SLA',
            ],
            'resources' => function () use ($count, $field) {
                $teams = $count('project_teams');

                return [
                    'state' => $teams > 0 ? 'done' : ($field['done_orders'] > 0 ? 'active' : 'todo'),
                    'detail' => $teams > 0 ? $teams.' regu siaga · '.$field['done_orders'].' tiket ditangani' : 'Bentuk regu siaga dan siapkan material cadangan',
                ];
            },
            'survey' => function () use ($count, $field) {
                $areas = $count('project_areas');

                return [
                    'state' => $field['items'] > 0 && $areas > 0 ? 'done' : ($field['items'] + $areas > 0 ? 'active' : 'todo'),
                    'detail' => $field['items'] + $areas > 0 ? $field['items'].' item bongkar · '.$areas.' area' : 'Survei lokasi dan susun daftar yang dibongkar',
                ];
            },
            'recovery' => function () use ($project, $materials, $field) {
                if (! $materials) {
                    return null;
                }
                $returned = DB::table('inventory_movements')->where('project_id', $project->id)->where('transaction_type', 'return_field')->distinct()->count('item_id');

                return [
                    'state' => $returned === 0 ? 'todo' : ($field['physical'] !== null && $field['physical'] >= 100 ? 'done' : 'active'),
                    'detail' => $returned ? $returned.' jenis material sudah kembali ke gudang' : 'Kembalikan material bongkaran ke gudang lewat Retur dari Lapangan',
                ];
            },
            'quality' => function () use ($workflow, $kinds, $handedOver, $count, $approvedProgress, $field) {
                $opnames = $count('project_opnames');
                $checks = $count('project_qc_checks');
                $started = $opnames > 0 || $kinds !== [] || $checks > 0;
                $detail = match ($workflow) {
                    'ikr' => $started ? $checks.' QC · '.$opnames.' rekon'.($handedOver ? ' · BA selesai' : '') : 'QC hasil pasang, aktivasi, lalu rekon bulanan',
                    'maintenance' => $started ? $checks.' verifikasi · SLA '.($field['sla_met'] === null ? '—' : $field['sla_met'].'%').($kinds !== [] ? ' · BA ada' : '') : 'Verifikasi tiket tutup dan BA pemeliharaan',
                    'dismantle' => $started ? $checks.' pemeriksaan'.($handedOver ? ' · BA dismantle' : '') : 'Periksa lokasi bersih, lalu BA dismantle',
                    default => $opnames > 0 || $kinds !== []
                        ? 'Disetujui client '.($approvedProgress ?? 0).'%'.(in_array('bast1', $kinds, true) ? ' · BAST I' : '').(in_array('bast2', $kinds, true) ? ' · BAST II' : '')
                        : 'Opname, QC, lalu BAST I dan II',
                };

                return ['state' => $handedOver ? 'done' : ($started ? 'active' : 'todo'), 'detail' => $detail];
            },
            'money' => function () use ($project, $user) {
                if (! $user->can('project.funds.view')) {
                    return null;
                }
                $funds = DB::table('project_fund_requests')->where('project_id', $project->id)->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
                $waiting = (int) ($funds['submitted'] ?? 0) + (int) ($funds['approved'] ?? 0);

                return [
                    'state' => $project->status === 'completed' && $waiting === 0 ? 'done' : ($funds->sum() > 0 ? 'active' : 'todo'),
                    'detail' => $funds->sum() > 0
                        ? (int) ($funds['submitted'] ?? 0).' menunggu persetujuan · '.(int) ($funds['approved'] ?? 0).' menunggu dicairkan'
                        : 'Ajukan dana operasional lapangan',
                ];
            },
        ];

        $stages = [];
        foreach (ProjectWorkflow::visibleStages($project) as $key => [$label, $tabs]) {
            $card = isset($cards[$key]) ? $cards[$key]() : null;
            if ($card !== null) {
                $stages[] = ['key' => $key, 'label' => $label, 'tab' => $tabs[0]] + $card;
            }
        }

        return $stages;
    }

    /**
     * What needs someone's attention across open projects, with the projects that have the most of it.
     *
     * @return list<array{label: string, hint: string, tone: string, total: int, more: int, tab: array<string, string>, projects: list<object>}>
     */
    public function attention(User $user): array
    {
        $funds = $user->can('project.funds.view');
        $checks = array_filter([
            ['Opname menunggu persetujuan client', 'Sudah diverifikasi internal', 'fiber', ['tab' => 'quality'], DB::table('project_opnames as x')->where('x.status', 'verified')],
            $funds ? ['Dana menunggu persetujuan', 'Pengajuan dana lapangan', 'amber', ['tab' => 'funds'], DB::table('project_fund_requests as x')->where('x.status', 'submitted')] : null,
            $funds ? ['Dana menunggu dicairkan', 'Sudah disetujui, belum dibayar Accounting', 'amber', ['tab' => 'funds'], DB::table('project_fund_requests as x')->where('x.status', 'approved')] : null,
            ['Kendala tingkat tinggi', 'Kendala lapangan yang masih terbuka', 'danger', ['tab' => 'field', 'section' => 'issues'], DB::table('project_issues as x')->where('x.status', 'open')->where('x.severity', 'high')],
            ['WO atau tiket lewat jadwal / SLA', 'Belum selesai melewati jadwal atau batas SLA', 'danger', ['tab' => 'field', 'section' => 'orders', 'overdue' => '1'], app(ProjectFieldWork::class)->overdue(DB::table('project_field_orders as x'), 'x')],
        ]);

        $rows = [];
        foreach ($checks as [$label, $hint, $tone, $tab, $query]) {
            $perProject = (clone $query)->join('projects as p', 'p.id', '=', 'x.project_id')->whereIn('p.status', Project::OPEN)
                ->groupBy('x.project_id', 'p.code', 'p.name')->selectRaw('x.project_id, p.code, p.name, COUNT(*) as total')->orderByDesc('total')->orderBy('p.code')->get();
            if ($perProject->isNotEmpty()) {
                $rows[] = ['label' => $label, 'hint' => $hint, 'tone' => $tone, 'tab' => $tab, 'total' => (int) $perProject->sum('total'), 'more' => max(0, $perProject->count() - 3), 'projects' => $perProject->take(3)->values()->all()];
            }
        }

        if ($user->can('project.documents.view')) {
            $withoutContract = DB::table('projects as p')->whereIn('p.status', ['planning', 'active'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('project_contracts as c')->whereColumn('c.project_id', 'p.id'))
                ->orderBy('p.starts_on')->get(['p.id as project_id', 'p.code', 'p.name']);
            if ($withoutContract->isNotEmpty()) {
                $rows[] = ['label' => 'Project tanpa kontrak', 'hint' => 'Kontrak induk belum dicatat', 'tone' => 'muted', 'tab' => ['tab' => 'contract'], 'total' => $withoutContract->count(), 'more' => max(0, $withoutContract->count() - 3), 'projects' => $withoutContract->take(3)->map(fn (object $row) => (object) [...(array) $row, 'total' => null])->all()];
            }
        }

        return $rows;
    }
}
