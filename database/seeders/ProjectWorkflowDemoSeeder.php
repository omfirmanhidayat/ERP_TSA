<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\ProjectComponents;
use App\Services\ProjectTemplates;
use App\Services\ProjectWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Example projects for the active clients, one per workflow they take on: the first client runs both IKR and
 * Maintenance, the others take IKR, Maintenance, and NRO in turn.
 *
 * Everything stays inside the Project module (no journals, stock, or payroll), so each example can be removed
 * from the project page. Projects are marked as demo and skipped when their code already exists.
 */
class ProjectWorkflowDemoSeeder extends Seeder
{
    private const PLACES = ['Bandung Timur', 'Cimahi', 'Sumedang', 'Garut', 'Tasikmalaya', 'Cianjur', 'Purwakarta'];

    private const CUSTOMERS = ['Andi Saputra', 'Siti Rahma', 'Budi Hartono', 'Dewi Lestari', 'Rizky Pratama', 'Nur Aini', 'Agus Setiawan', 'Maya Sari',
        'Hendra Gunawan', 'Lina Marlina', 'Fajar Nugraha', 'Rina Wulandari', 'Dedi Kurnia', 'Yuni Kartika', 'Arif Hidayat', 'Wulan Sari'];

    /** Work items of earlier demo data renamed to the component that replaced them. */
    private const LEGACY = ['Pasang baru pelanggan (SSL)' => 'Uji redaman & aktivasi layanan', 'Penanganan tiket gangguan' => 'Penanganan gangguan pelanggan'];

    private ProjectComponents $components;

    private int $user = 0;

    private CarbonImmutable $today;

    /** @var list<int> */
    private array $employees = [];

    public function run(ProjectTemplates $templates, ProjectComponents $components): void
    {
        $this->components = $components;
        $this->today = CarbonImmutable::today();
        $this->user = (int) User::role('Super Admin')->orderBy('id')->value('id');
        $this->employees = DB::table('employees')->where('employment_status', 'active')->orderBy('id')->limit(40)->pluck('id')->all();
        $types = ProjectType::where('is_active', true)->orderBy('id')->get()->groupBy(fn (ProjectType $type) => $type->category ?? 'nro')->map->first();
        $clients = ProjectClient::where('is_active', true)->orderBy('id')->get();

        $plan = [];
        foreach ($clients as $index => $client) {
            foreach ($index === 0 ? ['ikr', 'maintenance'] : [['ikr', 'maintenance', 'nro'][($index - 1) % 3]] as $workflow) {
                if ($types->has($workflow)) {
                    $plan[] = [$client, $types[$workflow], $workflow];
                }
            }
        }

        foreach ($plan as $number => [$client, $type, $workflow]) {
            $code = 'DMY-'.$client->code.'-'.$type->code;
            $existing = Project::where('code', $code)->first();
            if ($existing) {
                if ($existing->is_demo) {
                    DB::transaction(fn () => $this->syncWork($existing, $type, $workflow));
                }

                continue;
            }
            DB::transaction(fn () => $this->project($templates, $client, $type, $workflow, $code, self::PLACES[$number % count(self::PLACES)], $number));
        }
    }

    private function project(ProjectTemplates $templates, ProjectClient $client, ProjectType $type, string $workflow, string $code, string $place, int $seed): void
    {
        mt_srand(crc32($code));
        $name = ['ikr' => 'IKR Pasang Baru '.$place, 'maintenance' => 'Manage Service FTTH '.$place, 'nro' => 'New Roll Out FTTH '.$place][$workflow];
        $value = ['ikr' => 450_000_000, 'maintenance' => 360_000_000, 'nro' => 1_250_000_000][$workflow];
        $starts = $this->today->subDays(70 + $seed * 5);
        $team = array_slice($this->employees, ($seed * 6) % max(1, count($this->employees)), 6);

        $project = Project::create([
            'code' => $code, 'name' => $name, 'client' => $client->name, 'location' => $place, 'project_client_id' => $client->id,
            'project_type_id' => $type->id, 'pic_employee_id' => $team[0] ?? null, 'status' => 'active',
            'starts_on' => $starts, 'ends_on' => $starts->addMonths($workflow === 'nro' ? 6 : 12), 'budget' => (int) ($value * 0.72), 'contract_value' => $value,
            'description' => ProjectWorkflow::DESCRIPTIONS[$workflow].' Data contoh untuk simulasi.',
        ]);
        $project->forceFill(['is_demo' => true])->save();
        $id = $project->id;
        $stamp = ['created_at' => now(), 'updated_at' => now()];

        $this->components->addDefaultSchedule($type->id, $workflow);
        if ($templates->apply($project) === 0) {
            foreach ([['Kick off & survei', 0, 'milestone'], ['Mobilisasi tim', 7, 'task'], ['Evaluasi bulanan', 35, 'milestone'], ['Serah terima', 170, 'milestone']] as [$label, $day, $kind]) {
                DB::table('project_milestones')->insert(['project_id' => $id, 'name' => $label, 'kind' => $kind, 'starts_on' => $kind === 'task' ? $starts->addDays($day) : null,
                    'due_on' => $starts->addDays($day + ($kind === 'task' ? 6 : 0)), 'completed_on' => $starts->addDays($day + 7)->lt($this->today) ? $starts->addDays($day + 6) : null] + $stamp);
            }
        }

        DB::table('project_contracts')->insert(['project_id' => $id, 'kind' => 'contract', 'number' => 'KTR/'.$code.'/'.$starts->year, 'signed_on' => $starts->subDays(5),
            'value' => $value, 'ends_on' => $project->ends_on, 'description' => 'Kontrak '.ProjectWorkflow::TYPES[$workflow], 'uploaded_by' => $this->user] + $stamp);
        $terms = $workflow === 'nro'
            ? [['Uang muka', 20, 0, 'Kontrak ditandatangani'], ['Progres 50%', 30, 5, 'BA progres 50%'], ['BAST I', 40, 5, 'BAST I'], ['BAST II', 10, 0, 'Masa pemeliharaan selesai']]
            : [['Rekon bulan 1', 33.33, 0, 'BA rekon bulanan'], ['Rekon bulan 2', 33.33, 0, 'BA rekon bulanan'], ['Rekon bulan 3', 33.34, 0, 'BA rekon bulanan']];
        foreach ($terms as $index => [$label, $percent, $retention, $requirement]) {
            DB::table('project_payment_terms')->insert(['project_id' => $id, 'name' => $label, 'percent' => $percent, 'retention_percent' => $retention,
                'requirement' => $requirement, 'planned_on' => $starts->addDays(30 * ($index + 1))] + $stamp);
        }

        $areas = [];
        foreach (array_slice(['A', 'B', 'C'], 0, $workflow === 'nro' ? 3 : 2) as $letter) {
            $areas[] = DB::table('project_areas')->insertGetId(['project_id' => $id, 'code' => strtoupper(substr($place, 0, 3)).'-'.$letter,
                'name' => ($workflow === 'nro' ? 'Cluster ' : 'Wilayah ').$place.' '.$letter] + $stamp);
        }

        $teams = [];
        foreach (array_chunk($team, 3) as $index => $members) {
            foreach ($members as $employee) {
                DB::table('project_employee')->insertOrIgnore(['project_id' => $id, 'employee_id' => $employee]);
            }
            $teamId = DB::table('project_teams')->insertGetId(['project_id' => $id, 'name' => 'Regu '.($index + 1), 'leader_employee_id' => $members[0]] + $stamp);
            foreach ($members as $employee) {
                DB::table('project_team_members')->insert(['project_team_id' => $teamId, 'employee_id' => $employee]);
            }
            $teams[] = [$teamId, $members];
        }

        $orders = match ($workflow) {
            'ikr' => $this->ikrOrders($id, $areas, $teams),
            'maintenance' => $this->tickets($id, $areas, $teams),
            default => $this->nroOrders($id, $areas, $teams),
        };
        $itemIds = $this->work($id, $type, $workflow, $areas, array_column($teams, 0), $orders);

        $issues = [
            'nro' => [['Izin galian belum keluar di cluster B', 'high', 'open'], ['Tiang PLN tidak bisa dipakai bersama', 'medium', 'resolved'], ['Stok kabel 24 core menipis', 'low', 'open']],
            'ikr' => [['ODP penuh di beberapa titik', 'high', 'open'], ['Pelanggan tidak di tempat saat jadwal', 'low', 'resolved'], ['ONT pengganti terlambat dikirim', 'medium', 'open']],
            'maintenance' => [['Gangguan massal akibat kabel putus tertimpa pohon', 'high', 'resolved'], ['Akses lokasi OLT perlu izin pengelola gedung', 'medium', 'open']],
        ][$workflow];
        foreach ($issues as $index => [$title, $severity, $status]) {
            $resolved = $status === 'resolved';
            DB::table('project_issues')->insert(['project_id' => $id, 'project_area_id' => $areas[$index % count($areas)], 'title' => $title, 'severity' => $severity,
                'status' => $status, 'reported_on' => $this->today->subDays(12 - $index * 3), 'resolved_on' => $resolved ? $this->today->subDays(4) : null,
                'resolution' => $resolved ? 'Sudah ditangani bersama pihak terkait.' : null, 'reported_by' => $this->user] + $stamp);
        }

        foreach ([['transport', 'BBM dan tol mobilisasi regu', 2_750_000, 'approved'], ['material', 'Pembelian aksesori pemasangan', 4_200_000, 'submitted'],
            ['labor', 'Uang makan lembur akhir pekan', 1_800_000, 'rejected']] as $index => [$category, $purpose, $amount, $status]) {
            DB::table('project_fund_requests')->insert(['project_id' => $id, 'number' => 'DANA-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT), 'category' => $category,
                'purpose' => $purpose, 'amount' => $amount, 'requested_on' => $this->today->subDays(6 - $index * 2), 'needed_on' => $this->today->addDays(2 + $index),
                'status' => $status, 'requested_by' => $this->user, 'decided_by' => $status === 'submitted' ? null : $this->user,
                'decided_at' => $status === 'submitted' ? null : now()->subDays(1), 'decision_note' => $status === 'rejected' ? 'Gunakan anggaran lembur bulan depan.' : null] + $stamp);
        }

        $template = DB::table('project_qc_templates')->where('is_active', true)->orderBy('id')->first();
        if ($template) {
            $checks = json_decode($template->items, true) ?: [];
            foreach ([[false, 9], [true, 3]] as [$fail, $daysAgo]) {
                DB::table('project_qc_checks')->insert(['project_id' => $id, 'project_qc_template_id' => $template->id, 'project_field_order_id' => $orders[$daysAgo] ?? null,
                    'project_area_id' => $areas[0], 'title' => ($workflow === 'nro' ? 'Pemeriksaan ' : 'QC hasil kerja ').($fail ? 'ulang' : 'rutin').' '.$place,
                    'checked_on' => $this->today->subDays($daysAgo),
                    'results' => json_encode(array_map(fn (string $item, int $index) => ['item' => $item, 'result' => $fail && $index === 0 ? 'fail' : 'pass'], $checks, array_keys($checks))),
                    'status' => $fail ? 'rework' : 'passed', 'rework_note' => $fail ? 'Rapikan dan ukur ulang.' : null, 'rework_due' => $fail ? $this->today->addDays(3) : null,
                    'inspected_by' => $this->user] + $stamp);
            }
        }

        if ($workflow === 'nro') {
            $opname = DB::table('project_opnames')->insertGetId(['project_id' => $id, 'number' => 'OPN-0001', 'period_end' => $this->today->subDays(10)->endOfMonth()->min($this->today->subDays(3)),
                'status' => 'approved', 'verified_by' => $this->user, 'verified_at' => now()->subDays(4), 'approved_on' => $this->today->subDays(2),
                'client_signer' => 'Perwakilan '.$client->name, 'created_by' => $this->user] + $stamp);
            foreach ($itemIds as $item) {
                $reported = (int) DB::table('project_daily_reports')->where('project_work_item_id', $item)->sum('volume_milli');
                if ($reported === 0) {
                    continue;
                }
                DB::table('project_opname_lines')->insert(['project_opname_id' => $opname, 'project_work_item_id' => $item, 'reported_milli' => $reported,
                    'verified_milli' => $reported, 'approved_milli' => (int) round($reported * 0.95)]);
            }
            DB::table('project_acceptances')->insert(['project_id' => $id, 'kind' => 'progress', 'number' => 'BA/'.$code.'/001', 'signed_on' => $this->today->subDays(2),
                'project_opname_id' => $opname, 'progress_percent' => 18, 'first_party' => $client->name, 'second_party' => config('app.name'), 'created_by' => $this->user] + $stamp);
        }
    }

    /** Brings a demo project made before work components to the component breakdown of its type. */
    private function syncWork(Project $project, ProjectType $type, string $workflow): void
    {
        mt_srand(crc32($project->code.'-components'));
        $this->ensureComponents($type, $workflow);
        $components = DB::table('project_type_components')->where('project_type_id', $type->id)->get()->keyBy('name');
        foreach (self::LEGACY as $old => $new) {
            $component = $components->get($new);
            if ($component && ! DB::table('project_work_items')->where('project_id', $project->id)->where('name', $new)->exists()) {
                DB::table('project_work_items')->where('project_id', $project->id)->where('name', $old)
                    ->update(['name' => $new, 'unit' => $component->unit, 'project_type_component_id' => $component->id, 'updated_at' => now()]);
            }
        }
        foreach ($components as $component) {
            DB::table('project_work_items')->where('project_id', $project->id)->whereNull('project_type_component_id')->where('name', $component->name)
                ->update(['unit' => $component->unit, 'project_type_component_id' => $component->id, 'updated_at' => now()]);
        }

        $areas = DB::table('project_areas')->where('project_id', $project->id)->orderBy('id')->pluck('id')->all();
        $teams = DB::table('project_teams')->where('project_id', $project->id)->orderBy('id')->pluck('id')->all();
        $orders = DB::table('project_field_orders')->where('project_id', $project->id)->orderBy('id')->pluck('id')->all();
        $this->work($project->id, $type, $workflow, $areas, $teams, $orders);
    }

    private function ensureComponents(ProjectType $type, string $workflow): void
    {
        if (! DB::table('project_type_components')->where('project_type_id', $type->id)->exists()) {
            $this->components->addDefaults($type->id, $workflow);
        }
    }

    /**
     * Work items for every component of the type the project does not have yet (per cluster on NRO), with three
     * weeks of daily progress on the new ones.
     *
     * @param  list<int>  $areas
     * @param  list<int>  $teams
     * @param  list<int>  $orders
     * @return list<int> every work item of the project
     */
    private function work(int $project, ProjectType $type, string $workflow, array $areas, array $teams, array $orders): array
    {
        $this->ensureComponents($type, $workflow);
        $have = DB::table('project_work_items')->where('project_id', $project)->whereNotNull('project_type_component_id')
            ->get(['project_type_component_id', 'project_area_id'])->map(fn (object $item) => $item->project_type_component_id.'-'.(int) $item->project_area_id)->all();
        $added = [];
        foreach ($this->components->rows($type->id) as $component) {
            foreach ($workflow === 'nro' ? $areas : [null] as $area) {
                if (in_array($component->id.'-'.(int) $area, $have, true)) {
                    continue;
                }
                $daily = $component->production_target_milli ? intdiv($component->production_target_milli, 1000) : null;
                $target = $daily ? $daily * ($workflow === 'nro' ? 20 : 30) : ($component->unit === 'dokumen' ? 3 : 1);
                $added[] = [DB::table('project_work_items')->insertGetId(['project_id' => $project, 'project_area_id' => $area, 'project_type_component_id' => $component->id,
                    'name' => $component->name, 'unit' => $component->unit, 'target_milli' => $target * 1000, 'production_target_milli' => $component->production_target_milli,
                    'production_period' => 'day', 'created_at' => now(), 'updated_at' => now()]), $daily, $component->name];
            }
        }

        for ($day = 20; $day >= 1; $day--) {
            $date = $this->today->subDays($day);
            if ($date->isSunday()) {
                continue;
            }
            foreach ($added as $index => [$item, $daily, $name]) {
                if ($daily === null ? $day !== 15 : mt_rand(0, 9) < 5) {
                    continue;
                }
                $volume = $daily === null ? 1 : max(1, (int) round($daily * mt_rand(60, 120) / 100));
                DB::table('project_daily_reports')->insert(['project_id' => $project, 'report_date' => $date, 'project_work_item_id' => $item,
                    'project_team_id' => $teams[$index % max(1, count($teams))] ?? null, 'project_field_order_id' => $orders[($day + $index) % max(1, count($orders))] ?? null,
                    'volume_milli' => $volume * 1000, 'notes' => 'Progres '.mb_strtolower($name),
                    'latitude' => -6.9 + mt_rand(-3000, 3000) / 100000, 'longitude' => 107.6 + mt_rand(-3000, 3000) / 100000, 'reported_by' => $this->user,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return DB::table('project_work_items')->where('project_id', $project)->orderBy('id')->pluck('id')->all();
    }

    /**
     * @param  list<int>  $areas
     * @param  list<array{0: int, 1: list<int>}>  $teams
     * @return list<int>
     */
    private function ikrOrders(int $project, array $areas, array $teams): array
    {
        $ids = [];
        for ($index = 0; $index < 26; $index++) {
            $scheduled = $this->today->subDays(26 - $index);
            $status = match (true) {
                $index < 19 => 'done',
                $index === 19 => 'cancelled',
                $index < 23 => 'in_progress',
                default => 'open',
            };
            if ($status === 'open') {
                $scheduled = $this->today->addDays($index - 23);
            }
            $ids[] = $this->order($project, $index, 'install', 'Pasang baru paket '.[30, 50, 100][$index % 3].' Mbps', $areas, $teams, $scheduled, $status, [
                'customer' => 'Bpk/Ibu '.self::CUSTOMERS[$index % count(self::CUSTOMERS)], 'service_id' => (string) (1220030000 + $project * 100 + $index),
                'location' => 'Jl. Melati No. '.($index + 3).', ODP-'.str_pad((string) ($index % 8 + 1), 2, '0', STR_PAD_LEFT),
            ]);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $areas
     * @param  list<array{0: int, 1: list<int>}>  $teams
     * @return list<int>
     */
    private function tickets(int $project, array $areas, array $teams): array
    {
        $complaints = [['Internet mati, ONT LOS merah', 'Kabel drop putus, sambung ulang'], ['Koneksi lambat sore hari', 'Konektor kotor, dibersihkan'],
            ['Redaman tinggi di ODP', 'Splitter diganti'], ['Wifi sering putus', 'ONT di-reset dan firmware diperbarui'], ['Tidak bisa browsing', 'Konfigurasi ulang VLAN']];
        $priorities = ['critical', 'high', 'medium', 'medium', 'low', 'high'];
        $ids = [];
        for ($index = 0; $index < 20; $index++) {
            $priority = $priorities[$index % count($priorities)];
            $reported = $this->today->subDays(20 - $index)->setTime(8 + $index % 9, ($index * 17) % 60);
            $due = $reported->addHours(ProjectWorkflow::PRIORITIES[$priority][1]);
            $status = $index < 16 ? 'done' : ($index < 18 ? 'in_progress' : 'open');
            $finished = $status === 'done' ? $reported->addHours((int) round(ProjectWorkflow::PRIORITIES[$priority][1] * ($index % 5 === 0 ? 1.4 : 0.6))) : null;
            [$complaint, $cause] = $complaints[$index % count($complaints)];
            $ids[] = $this->order($project, $index, 'maintenance', $complaint, $areas, $teams, $reported, $status, [
                'customer' => 'Bpk/Ibu '.self::CUSTOMERS[($index + 5) % count(self::CUSTOMERS)], 'service_id' => (string) (1330040000 + $project * 100 + $index),
                'priority' => $priority, 'reported_at' => $reported->toDateTimeString(), 'due_at' => $due->toDateTimeString(),
                'completed_at' => $finished?->toDateTimeString(), 'completed_on' => $finished?->toDateString(), 'cause' => $finished ? $cause : null,
                'location' => 'Perum Griya Asri Blok '.chr(65 + $index % 6).'-'.($index + 1),
            ]);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $areas
     * @param  list<array{0: int, 1: list<int>}>  $teams
     * @return list<int>
     */
    private function nroOrders(int $project, array $areas, array $teams): array
    {
        $jobs = ['Tarik kabel feeder segmen', 'Pasang ODC', 'Splicing closure', 'Pasang ODP dan uji redaman', 'Tanam tiang', 'Uji end to end'];
        $ids = [];
        foreach ($jobs as $index => $job) {
            $status = $index < 3 ? 'done' : ($index < 5 ? 'in_progress' : 'open');
            $ids[] = $this->order($project, $index, 'install', $job.' '.chr(65 + $index % 3), $areas, $teams, $this->today->subDays(18 - $index * 4), $status, []);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $areas
     * @param  list<array{0: int, 1: list<int>}>  $teams
     * @param  array<string, mixed>  $extra
     */
    private function order(int $project, int $index, string $type, string $title, array $areas, array $teams, CarbonImmutable $scheduled, string $status, array $extra): int
    {
        [$teamId, $members] = $teams[$index % max(1, count($teams))] ?? [null, []];
        $done = $status === 'done';

        return DB::table('project_field_orders')->insertGetId(array_merge([
            'project_id' => $project, 'number' => 'WO-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT), 'type' => $type, 'title' => $title,
            'project_area_id' => $areas[$index % count($areas)], 'project_team_id' => $teamId, 'employee_id' => $members[$index % max(1, count($members))] ?? null,
            'scheduled_on' => $scheduled->toDateString(), 'status' => $status,
            'completed_on' => $done ? $scheduled->addDay()->min($this->today)->toDateString() : null,
            'completed_at' => $done ? $scheduled->addDay()->min($this->today)->setTime(15, 0)->toDateTimeString() : null,
            'created_by' => $this->user, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }
}
