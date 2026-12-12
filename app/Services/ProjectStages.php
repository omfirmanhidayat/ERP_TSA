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
     * One card per stage the user may see, in the order the work happens.
     *
     * @param  array{physical: ?int, items: int, open_orders: int, done_orders: int, open_issues: int, high_issues: int, today_reports: int}  $field
     * @return list<array{key: string, label: string, state: string, detail: string, tab: string}>
     */
    public function forProject(Project $project, User $user, array $field, ?int $approvedProgress): array
    {
        $count = fn (string $table) => DB::table($table)->where('project_id', $project->id)->count();
        $stages = [];

        if ($user->can('project.documents.view')) {
            $contracts = $count('project_contracts');
            $orders = $count('project_work_orders');
            $termPercent = (float) DB::table('project_payment_terms')->where('project_id', $project->id)->sum('percent');
            $stages[] = [
                'key' => 'contract', 'label' => 'Kontrak', 'tab' => 'contract',
                'state' => $contracts > 0 && round($termPercent, 2) >= 100 ? 'done' : ($contracts + $orders > 0 ? 'active' : 'todo'),
                'detail' => $contracts + $orders > 0
                    ? $contracts.' kontrak · termin '.rtrim(rtrim(number_format($termPercent, 2, ',', '.'), '0'), ',').'% · '.$orders.' SPK'
                    : 'Catat kontrak, termin, dan SPK',
            ];
        }

        $schedule = $count('project_milestones');
        $items = $field['items'];
        $stages[] = [
            'key' => 'plan', 'label' => 'Perencanaan', 'tab' => 'milestones',
            'state' => $schedule > 0 && $items > 0 ? 'done' : ($schedule + $items > 0 ? 'active' : 'todo'),
            'detail' => $schedule + $items > 0 ? $schedule.' jadwal · '.$items.' pekerjaan · '.$count('project_areas').' area' : 'Susun jadwal, area, dan target volume',
        ];

        $physical = $field['physical'];
        $started = $physical > 0 || $field['open_orders'] + $field['done_orders'] > 0 || $count('project_daily_reports') > 0;
        $stages[] = [
            'key' => 'execute', 'label' => 'Pelaksanaan', 'tab' => 'field',
            'state' => $physical !== null && $physical >= 100 ? 'done' : ($started ? 'active' : 'todo'),
            'detail' => $started
                ? 'Fisik '.($physical ?? 0).'% · '.$field['open_orders'].' WO berjalan · '.$field['open_issues'].' kendala'
                : 'Lapor progres harian dan jalankan WO',
        ];

        $kinds = DB::table('project_acceptances')->where('project_id', $project->id)->distinct()->pluck('kind')->all();
        $opnames = $count('project_opnames');
        $stages[] = [
            'key' => 'quality', 'label' => 'Kualitas & Serah Terima', 'tab' => 'quality',
            'state' => in_array('bast2', $kinds, true) ? 'done' : ($opnames > 0 || $kinds !== [] || $count('project_qc_checks') > 0 ? 'active' : 'todo'),
            'detail' => $opnames > 0 || $kinds !== []
                ? 'Disetujui client '.($approvedProgress ?? 0).'%'.(in_array('bast1', $kinds, true) ? ' · BAST I' : '').(in_array('bast2', $kinds, true) ? ' · BAST II' : '')
                : 'Opname, QC, lalu BAST I dan II',
        ];

        $funds = DB::table('project_fund_requests')->where('project_id', $project->id)->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
        $waiting = (int) ($funds['submitted'] ?? 0) + (int) ($funds['approved'] ?? 0);
        $stages[] = [
            'key' => 'money', 'label' => 'Biaya & Dana', 'tab' => 'funds',
            'state' => $project->status === 'completed' && $waiting === 0 ? 'done' : ($funds->sum() > 0 ? 'active' : 'todo'),
            'detail' => $funds->sum() > 0
                ? (int) ($funds['submitted'] ?? 0).' menunggu persetujuan · '.(int) ($funds['approved'] ?? 0).' menunggu dicairkan'
                : 'Ajukan dana operasional lapangan',
        ];

        return $stages;
    }

    /**
     * What needs someone's attention across open projects, with the projects that have the most of it.
     *
     * @return list<array{label: string, hint: string, tone: string, total: int, more: int, tab: array<string, string>, projects: list<object>}>
     */
    public function attention(User $user): array
    {
        $today = today()->toDateString();
        $checks = [
            ['Opname menunggu persetujuan client', 'Sudah diverifikasi internal', 'fiber', ['tab' => 'quality'], DB::table('project_opnames as x')->where('x.status', 'verified')],
            ['Dana menunggu persetujuan', 'Pengajuan dana lapangan', 'amber', ['tab' => 'funds'], DB::table('project_fund_requests as x')->where('x.status', 'submitted')],
            ['Dana menunggu dicairkan', 'Sudah disetujui, belum dibayar Accounting', 'amber', ['tab' => 'funds'], DB::table('project_fund_requests as x')->where('x.status', 'approved')],
            ['Kendala tingkat tinggi', 'Kendala lapangan yang masih terbuka', 'danger', ['tab' => 'field', 'section' => 'issues'], DB::table('project_issues as x')->where('x.status', 'open')->where('x.severity', 'high')],
            ['WO lewat jadwal', 'Belum selesai melewati tanggal rencana', 'danger', ['tab' => 'field', 'section' => 'orders'], DB::table('project_field_orders as x')->whereIn('x.status', ['open', 'in_progress'])->where('x.scheduled_on', '<', $today)],
        ];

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
