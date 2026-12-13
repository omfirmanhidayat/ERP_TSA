<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The work a project type is broken down into: each component is a piece of work with a unit, grouped by phase,
 * that a project of the type turns into a work item with its own volume target.
 *
 * Every workflow has a standard breakdown, so a new type starts with the usual components and can then drop what
 * it does not do or add what it does.
 */
class ProjectComponents
{
    public const MAX_ROWS = 60;

    /**
     * Standard components per workflow: phase => list of [name, unit, usual production per day].
     *
     * @var array<string, array<string, list<array{0: string, 1: string, 2: int|null}>>>
     */
    public const DEFAULTS = [
        'nro' => [
            'Persiapan' => [['Survei & desain jaringan', 'homepass', 200], ['Perizinan jalur & tiang', 'dokumen', null]],
            'Jalur & tiang' => [['Tanam tiang', 'batang', 5], ['Galian & tanam duct HDPE', 'm', 100]],
            'Kabel' => [['Tarik kabel feeder', 'm', 150], ['Tarik kabel distribusi', 'm', 200]],
            'Perangkat' => [['Pasang ODC', 'unit', 1], ['Pasang ODP', 'unit', 2], ['Pasang closure & splicing', 'core', 48]],
            'Pengujian & dokumen' => [['Uji OTDR & redaman', 'link', 4], ['As-built drawing & ABD', 'paket', null]],
        ],
        'ikr' => [
            'Persiapan' => [['Survei & validasi alamat pelanggan', 'pelanggan', 8]],
            'Instalasi kabel' => [['Tarik kabel drop core', 'm', 600], ['Pasang tiang tambahan', 'batang', 1], ['Pasang klem & aksesoris drop', 'set', 8]],
            'Perangkat pelanggan' => [['Pasang roset / OTP', 'unit', 6], ['Pasang ONT / modem', 'unit', 6], ['Sambung fast connector di ODP & rumah', 'titik', 12]],
            'Aktivasi & dokumen' => [['Uji redaman & aktivasi layanan', 'SSL', 6], ['Foto & BA instalasi pelanggan', 'SSL', 6]],
        ],
        'maintenance' => [
            'Korektif' => [['Penanganan gangguan pelanggan', 'tiket', 4], ['Penanganan gangguan jaringan / massal', 'tiket', 1]],
            'Perbaikan' => [['Ganti kabel drop / feeder rusak', 'm', 150], ['Splicing ulang sambungan', 'core', 24], ['Ganti konektor, patchcord & splitter', 'unit', 6],
                ['Perbaikan / ganti ODP', 'unit', 1], ['Tegakkan / ganti tiang', 'batang', 1]],
            'Preventif' => [['Patroli & pemeliharaan rutin jaringan', 'km', 5], ['Ukur OTDR & redaman berkala', 'link', 4]],
        ],
        'dismantle' => [
            'Persiapan' => [['Survei & inventarisasi aset terpasang', 'titik', 20], ['Izin & pemberitahuan pemadaman layanan', 'dokumen', null]],
            'Pembongkaran' => [['Bongkar kabel udara', 'm', 400], ['Bongkar kabel tanam / duct', 'm', 150], ['Bongkar ODP & closure', 'unit', 6],
                ['Bongkar ODC / perangkat aktif', 'unit', 1], ['Cabut tiang', 'batang', 4], ['Lepas aksesoris (klem, bracket, strain)', 'set', 20]],
            'Pengembalian' => [['Angkut material ke gudang', 'rit', 1], ['Rapikan lokasi & dokumentasi', 'titik', 20]],
        ],
    ];

    /**
     * Standard schedule per workflow for types whose schedule template is still empty: [name, kind, start day, days].
     *
     * @var array<string, list<array{0: string, 1: string, 2: int, 3: int}>>
     */
    public const SCHEDULES = [
        'nro' => [['Kick off & survei', 'milestone', 0, 1], ['Perizinan', 'task', 7, 21], ['Desain & BOQ disetujui', 'milestone', 14, 1],
            ['Pembangunan jalur & tiang', 'task', 21, 45], ['Tarik kabel & pasang perangkat', 'task', 35, 60], ['Uji & commissioning', 'task', 95, 14],
            ['BAST I', 'milestone', 120, 1], ['BAST II (akhir pemeliharaan)', 'milestone', 300, 1]],
        'ikr' => [['Kick off & terima PO', 'milestone', 0, 1], ['Mobilisasi regu & material', 'task', 0, 7], ['Rekon bulan 1', 'milestone', 30, 1],
            ['Rekon bulan 2', 'milestone', 60, 1], ['Rekon bulan 3', 'milestone', 90, 1]],
        'maintenance' => [['Serah terima jaringan kelolaan', 'milestone', 0, 1], ['Inventarisasi & patroli awal', 'task', 0, 14],
            ['Laporan SLA bulan 1', 'milestone', 30, 1], ['Laporan SLA bulan 2', 'milestone', 60, 1], ['Laporan SLA bulan 3', 'milestone', 90, 1]],
        'dismantle' => [['Kick off & survei', 'milestone', 0, 1], ['Izin & pemadaman layanan', 'task', 0, 7], ['Pembongkaran', 'task', 7, 21],
            ['Pengembalian material ke gudang', 'task', 21, 10], ['BA dismantle', 'milestone', 35, 1]],
    ];

    /** @return Collection<int, object> */
    public function rows(int $projectTypeId): Collection
    {
        return DB::table('project_type_components')->where('project_type_id', $projectTypeId)
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return list<string> */
    public static function groups(string $workflow): array
    {
        return array_keys(self::DEFAULTS[$workflow] ?? self::DEFAULTS[ProjectWorkflow::DEFAULT]);
    }

    /** Adds the workflow's standard components the type does not have yet (matched by name) and returns how many. */
    public function addDefaults(int $projectTypeId, ?string $workflow): int
    {
        $existing = DB::table('project_type_components')->where('project_type_id', $projectTypeId)->pluck('name')
            ->map(fn (string $name) => mb_strtolower($name))->all();
        $order = (int) DB::table('project_type_components')->where('project_type_id', $projectTypeId)->max('sort_order');
        $rows = [];
        foreach (self::DEFAULTS[$workflow] ?? self::DEFAULTS[ProjectWorkflow::DEFAULT] as $group => $components) {
            foreach ($components as [$name, $unit, $daily]) {
                $order += 10;
                if (! in_array(mb_strtolower($name), $existing, true)) {
                    $rows[] = ['project_type_id' => $projectTypeId, 'group' => $group, 'name' => $name, 'unit' => $unit,
                        'production_target_milli' => $daily ? $daily * 1000 : null, 'sort_order' => $order, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        if ($rows !== []) {
            DB::table('project_type_components')->insert($rows);
        }

        return count($rows);
    }

    /** Fills an empty schedule template with the workflow's standard schedule and returns how many rows it added. */
    public function addDefaultSchedule(int $projectTypeId, ?string $workflow): int
    {
        if (DB::table('project_type_milestones')->where('project_type_id', $projectTypeId)->exists()) {
            return 0;
        }
        $rows = array_map(fn (array $row) => ['project_type_id' => $projectTypeId, 'name' => $row[0], 'kind' => $row[1], 'start_day' => $row[2],
            'duration_days' => $row[3], 'created_at' => now(), 'updated_at' => now()], self::SCHEDULES[$workflow] ?? self::SCHEDULES[ProjectWorkflow::DEFAULT]);
        DB::table('project_type_milestones')->insert($rows);

        return count($rows);
    }

    /** Sets up a newly created type with its workflow's components and schedule. */
    public function prepare(ProjectType $type): void
    {
        $this->addDefaults($type->id, $type->category);
        $this->addDefaultSchedule($type->id, $type->category);
    }

    /**
     * Components of the project's type, each with the work items the project already made from it.
     *
     * @return Collection<int, object>
     */
    public function forProject(Project $project): Collection
    {
        if (! $project->project_type_id) {
            return collect();
        }
        $used = DB::table('project_work_items')->where('project_id', $project->id)->whereNotNull('project_type_component_id')
            ->get(['project_type_component_id', 'project_area_id'])->groupBy('project_type_component_id');

        return $this->rows($project->project_type_id)->each(function (object $component) use ($used) {
            $component->areas = $used->get($component->id, collect())->pluck('project_area_id')->map(fn ($area) => (int) $area)->all();
        });
    }

    /**
     * Makes work items from the components given a target, in one area or none, skipping any the area already has.
     *
     * @param  array<int, int>  $targets  component id => target in thousandths
     * @return int how many work items were added
     */
    public function apply(Project $project, array $targets, ?int $areaId): int
    {
        $components = $this->forProject($project)->keyBy('id');
        $rows = [];
        foreach ($targets as $componentId => $target) {
            $component = $components->get($componentId);
            if (! $component || $target < 1 || in_array((int) $areaId, $component->areas, true)) {
                continue;
            }
            $rows[] = ['project_id' => $project->id, 'project_area_id' => $areaId, 'project_type_component_id' => $component->id,
                'name' => $component->name, 'unit' => $component->unit, 'target_milli' => $target,
                'production_target_milli' => $component->production_target_milli, 'production_period' => 'day',
                'created_at' => now(), 'updated_at' => now()];
        }
        if ($rows !== []) {
            DB::table('project_work_items')->insert($rows);
        }

        return count($rows);
    }
}
