<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quality and hand-over of a project: progress opname checked internally and then by the client, the minutes
 * (BA progres, BAST) that are signed on top of it, QC checklists with rework, and the project's documents.
 */
class ProjectQuality
{
    public const OPNAME_STATUSES = ['draft' => 'Draf', 'verified' => 'Diverifikasi internal', 'approved' => 'Disetujui client'];

    public const ACCEPTANCE_KINDS = ['progress' => 'BA Progres', 'bast1' => 'BAST I (PHO)', 'bast2' => 'BAST II (FHO)'];

    public const QC_RESULTS = ['pass' => 'Sesuai', 'fail' => 'Tidak sesuai', 'na' => 'Tidak berlaku'];

    public const QC_STATUSES = ['passed' => 'Lulus', 'rework' => 'Perlu rework', 'reworked' => 'Rework selesai'];

    public const DOCUMENT_CATEGORIES = ['contract' => 'Kontrak & addendum', 'asbuilt' => 'As-built drawing', 'report' => 'Laporan', 'minutes' => 'Berita acara', 'permit' => 'Perizinan', 'other' => 'Lainnya'];

    /** Opens an opname with every work item and what the daily reports realised up to [periodEnd]. */
    public function createOpname(Project $project, string $periodEnd, ?string $notes, int $actor): int
    {
        return DB::transaction(function () use ($project, $periodEnd, $notes, $actor) {
            Project::query()->whereKey($project)->lockForUpdate()->firstOrFail();
            $last = DB::table('project_opnames')->where('project_id', $project->id)->where('number', 'like', 'OPN-%')
                ->pluck('number')->map(fn (string $number) => (int) substr($number, 4))->max() ?? 0;
            $id = DB::table('project_opnames')->insertGetId([
                'project_id' => $project->id, 'number' => 'OPN-'.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT),
                'period_end' => $periodEnd, 'status' => 'draft', 'notes' => $notes, 'created_by' => $actor,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $reported = DB::table('project_daily_reports')->where('project_id', $project->id)->where('report_date', '<=', $periodEnd)
                ->whereNotNull('project_work_item_id')->groupBy('project_work_item_id')
                ->selectRaw('project_work_item_id, SUM(volume_milli) as total')->pluck('total', 'project_work_item_id');
            $lines = DB::table('project_work_items')->where('project_id', $project->id)->pluck('id')
                ->map(fn ($item) => ['project_opname_id' => $id, 'project_work_item_id' => $item, 'reported_milli' => (int) ($reported[$item] ?? 0)])->all();
            DB::table('project_opname_lines')->insert($lines);

            return $id;
        });
    }

    /** @return Collection<int, object> */
    public function lines(int $opnameId): Collection
    {
        return DB::table('project_opname_lines as l')->join('project_work_items as w', 'w.id', '=', 'l.project_work_item_id')
            ->leftJoin('project_areas as a', 'a.id', '=', 'w.project_area_id')->where('l.project_opname_id', $opnameId)
            ->orderByRaw('a.code IS NULL')->orderBy('a.code')->orderBy('w.id')
            ->get(['l.*', 'w.name', 'w.unit', 'w.target_milli', 'a.code as area_code']);
    }

    /** Progress of an opname: approved volumes first, then verified, then reported, each item capped at 100%. */
    public static function percent(Collection $lines): ?int
    {
        $measured = $lines->filter(fn (object $line) => $line->target_milli > 0);
        if ($measured->isEmpty()) {
            return null;
        }

        return (int) round($measured->avg(fn (object $line) => min(1, ($line->approved_milli ?? $line->verified_milli ?? $line->reported_milli) / $line->target_milli)) * 100);
    }

    /** Progress the client last approved, or null when no opname is approved yet. */
    public function approvedProgress(Project $project): ?int
    {
        $latest = DB::table('project_opnames')->where('project_id', $project->id)->where('status', 'approved')
            ->orderByDesc('period_end')->orderByDesc('id')->value('id');

        return $latest ? self::percent($this->lines($latest)) : null;
    }

    /**
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    public function tabData(Request $request, Project $project, string $tab, array $access): array
    {
        if ($tab === 'overview') {
            return ['approvedProgress' => $this->approvedProgress($project)];
        }
        if ($tab === 'contract') {
            return ['documents' => DB::table('project_documents as d')->leftJoin('users as u', 'u.id', '=', 'd.uploaded_by')
                ->where('d.project_id', $project->id)->orderBy('d.category')->orderByDesc('d.id')->get(['d.*', 'u.name as uploader'])];
        }
        if ($tab !== 'quality') {
            return [];
        }

        $sections = ProjectWorkflow::visibleSections($project, 'quality') ?: ['opname'];
        $section = in_array($request->query('section'), $sections, true) ? $request->query('section') : $sections[0];
        $opnames = DB::table('project_opnames')->where('project_id', $project->id)->orderByDesc('period_end')->orderByDesc('id')->get();
        $opnames->each(fn (object $opname) => $opname->percent = self::percent($this->lines($opname->id)));
        $data = [
            'qualitySection' => $section, 'qualitySections' => $sections, 'opnames' => $opnames, 'workItemCount' => DB::table('project_work_items')->where('project_id', $project->id)->count(),
            'reworkCount' => DB::table('project_qc_checks')->where('project_id', $project->id)->where('status', 'rework')->count(),
            'acceptanceCount' => DB::table('project_acceptances')->where('project_id', $project->id)->count(),
            'approvedProgress' => $this->approvedProgress($project),
        ];

        return $data + match ($section) {
            'minutes' => [
                'acceptances' => DB::table('project_acceptances as b')->leftJoin('project_opnames as o', 'o.id', '=', 'b.project_opname_id')
                    ->where('b.project_id', $project->id)->orderByDesc('b.signed_on')->orderByDesc('b.id')->get(['b.*', 'o.number as opname_number']),
                'approvedOpnames' => $opnames->where('status', 'approved')->mapWithKeys(fn (object $opname) => [$opname->id => $opname->number.' · s.d. '.$opname->period_end.' · '.$opname->percent.'%'])->all(),
            ],
            'qc' => [
                'checks' => DB::table('project_qc_checks as c')->leftJoin('project_field_orders as o', 'o.id', '=', 'c.project_field_order_id')
                    ->leftJoin('project_areas as a', 'a.id', '=', 'c.project_area_id')->leftJoin('users as u', 'u.id', '=', 'c.inspected_by')
                    ->where('c.project_id', $project->id)->orderByRaw("c.status = 'rework' DESC")->orderByDesc('c.checked_on')->orderByDesc('c.id')
                    ->select('c.*', 'o.number as order_number', 'a.code as area_code', 'u.name as inspector')->paginate(20)->withQueryString(),
                'qcTemplates' => DB::table('project_qc_templates')->where('is_active', true)->orderBy('name')->get(),
                'orderChoices' => DB::table('project_field_orders')->where('project_id', $project->id)->where('status', '!=', 'cancelled')->orderByDesc('id')
                    ->get(['id', 'number', 'title'])->mapWithKeys(fn (object $order) => [$order->id => $order->number.' · '.$order->title])->all(),
                'areaChoices' => DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name'])
                    ->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all(),
            ],
            default => [],
        };
    }
}
