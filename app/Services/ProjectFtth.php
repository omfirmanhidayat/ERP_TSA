<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * FTTH view of a project: homepass and homeconnected per cluster, network points (OLT, ODC, ODP, closures, poles)
 * with their position and port use, work orders per type, and cable or material installed per cluster or ODN segment
 * as Inventory recorded it.
 */
class ProjectFtth
{
    public const POINT_TYPES = ['olt' => 'OLT', 'odc' => 'ODC', 'odp' => 'ODP', 'closure' => 'Joint closure', 'pole' => 'Tiang', 'other' => 'Lainnya'];

    public const POINT_STATUSES = ['planned' => 'Rencana', 'installed' => 'Terpasang'];

    /** Map colours per point type, as CSS classes of the design tokens. */
    public const POINT_TONES = ['olt' => 'fill-navy', 'odc' => 'fill-fiber', 'odp' => 'fill-ok', 'closure' => 'fill-amber-ink', 'pole' => 'fill-muted', 'other' => 'fill-ink'];

    public const MAX_POINTS = 2000;

    /** Whether the FTTH tab belongs on this project: its type is marked FTTH or it already has network points. */
    public function applies(Project $project): bool
    {
        return (bool) $project->projectType?->is_ftth || DB::table('project_network_points')->where('project_id', $project->id)->exists();
    }

    /**
     * Clusters with their homepass target, homes passed, and homes connected. A home counts as connected when an
     * install work order in the cluster is done.
     *
     * @return Collection<int, object>
     */
    public function clusters(Project $project): Collection
    {
        $connected = DB::table('project_field_orders')->where('project_id', $project->id)->where('type', 'install')->where('status', 'done')
            ->groupBy('project_area_id')->selectRaw('project_area_id, COUNT(*) as total')->pluck('total', 'project_area_id');
        $points = DB::table('project_network_points')->where('project_id', $project->id)->whereNotNull('project_area_id')
            ->groupBy('project_area_id', 'type')->selectRaw('project_area_id, type, COUNT(*) as total, SUM(capacity) as ports, SUM(used_ports) as used')->get()->groupBy('project_area_id');

        return DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get()
            ->each(function (object $area) use ($connected, $points) {
                $area->connected = (int) ($connected[$area->id] ?? 0);
                $area->odp = (int) ($points->get($area->id)?->firstWhere('type', 'odp')?->total ?? 0);
                $area->ports = (int) ($points->get($area->id)?->firstWhere('type', 'odp')?->ports ?? 0);
                $area->used_ports = (int) ($points->get($area->id)?->firstWhere('type', 'odp')?->used ?? 0);
                $area->homepass_percent = $area->homepass_target ? min(100, (int) round(100 * $area->homepassed / $area->homepass_target)) : null;
                $area->take_up = $area->homepassed > 0 ? (int) round(100 * $area->connected / $area->homepassed) : null;
            });
    }

    /** @return Collection<int, object> */
    public function points(Project $project): Collection
    {
        return DB::table('project_network_points as p')->leftJoin('project_areas as a', 'a.id', '=', 'p.project_area_id')
            ->where('p.project_id', $project->id)->orderByRaw("CASE p.type WHEN 'olt' THEN 1 WHEN 'odc' THEN 2 WHEN 'closure' THEN 3 WHEN 'odp' THEN 4 WHEN 'pole' THEN 5 ELSE 6 END")
            ->orderBy('p.code')->get(['p.*', 'a.code as area_code']);
    }

    /**
     * Positions of the points scaled into an SVG box, keeping the map's aspect close to the ground. Longitude is
     * shrunk by the cosine of the latitude so a square on the ground stays square on screen.
     *
     * @param  Collection<int, object>  $points
     * @return array{width: int, height: int, points: list<array<string, mixed>>}
     */
    public function map(Collection $points, int $width = 640): array
    {
        $placed = $points->filter(fn (object $point) => $point->latitude !== null && $point->longitude !== null)->values();
        if ($placed->isEmpty()) {
            return ['width' => $width, 'height' => 0, 'points' => []];
        }
        $lat = $placed->map(fn (object $point) => (float) $point->latitude);
        $lng = $placed->map(fn (object $point) => (float) $point->longitude);
        $scale = cos(deg2rad($lat->avg()));
        $spanX = max(($lng->max() - $lng->min()) * $scale, 0.0005);
        $spanY = max($lat->max() - $lat->min(), 0.0005);
        $pad = 24;
        $height = (int) max(220, min(520, round(($width - 2 * $pad) * $spanY / $spanX) + 2 * $pad));
        $inner = [$width - 2 * $pad, $height - 2 * $pad];
        $ratio = min($inner[0] / $spanX, $inner[1] / $spanY);
        $offset = [($inner[0] - $spanX * $ratio) / 2, ($inner[1] - $spanY * $ratio) / 2];

        return ['width' => $width, 'height' => $height, 'points' => $placed->map(fn (object $point) => [
            'code' => $point->code, 'type' => $point->type, 'status' => $point->status,
            'x' => round($pad + $offset[0] + ((float) $point->longitude - $lng->min()) * $scale * $ratio, 1),
            'y' => round($pad + $offset[1] + ($lat->max() - (float) $point->latitude) * $ratio, 1),
            'url' => self::mapsUrl($point),
        ])->all()];
    }

    /**
     * Work orders per type and status, with how many were finished in the current month.
     *
     * @return Collection<string, array<string, int>>
     */
    public function orderRecap(Project $project): Collection
    {
        $monthStart = today()->startOfMonth()->toDateString();
        $rows = DB::table('project_field_orders')->where('project_id', $project->id)
            ->groupBy('type', 'status')->selectRaw("type, status, COUNT(*) as total, SUM(CASE WHEN status = 'done' AND completed_on >= ? THEN 1 ELSE 0 END) as this_month", [$monthStart])->get();

        return collect(ProjectFieldWork::ORDER_TYPES)->map(function (string $label, string $type) use ($rows) {
            $ofType = $rows->where('type', $type);

            return [
                'label' => $label,
                'open' => (int) $ofType->whereIn('status', ProjectFieldWork::ACTIVE_STATUSES)->sum('total'),
                'done' => (int) $ofType->where('status', 'done')->sum('total'),
                'cancelled' => (int) $ofType->where('status', 'cancelled')->sum('total'),
                'this_month' => (int) $ofType->sum('this_month'),
            ];
        })->filter(fn (array $row) => $row['open'] + $row['done'] + $row['cancelled'] > 0);
    }

    /**
     * Material issued from Inventory per cluster or ODN segment, net of field returns, in each item's base unit.
     *
     * @return Collection<int, object>
     */
    public function segmentUsage(Project $project): Collection
    {
        return DB::table('inventory_movements as m')->join('inventory_items as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('inventory_uoms as u', 'u.id', '=', 'i.base_uom_id')->leftJoin('project_areas as a', 'a.id', '=', 'm.project_area_id')
            ->where('m.project_id', $project->id)->whereIn('m.transaction_type', ['issue', 'return_field'])
            ->groupBy('m.project_area_id', 'a.code', 'a.name', 'i.id', 'i.code', 'i.name', 'u.code')
            ->selectRaw("m.project_area_id, a.code as area_code, a.name as area_name, i.code, i.name, u.code as unit, SUM(CASE WHEN m.transaction_type = 'issue' THEN m.base_qty ELSE -m.base_qty END) as net")
            ->orderByRaw('a.code IS NULL')->orderBy('a.code')->orderBy('i.code')->get();
    }

    /** KML document of the points that have a position, for Google Earth or My Maps. */
    public function kml(Project $project): string
    {
        $escape = fn (?string $value) => htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $placemarks = $this->points($project)->filter(fn (object $point) => $point->latitude !== null && $point->longitude !== null)
            ->map(fn (object $point) => '<Placemark><name>'.$escape($point->code).'</name><description>'.$escape(implode(' · ', array_filter([
                self::POINT_TYPES[$point->type] ?? $point->type, $point->area_code, self::POINT_STATUSES[$point->status] ?? $point->status,
                $point->capacity ? $point->used_ports.'/'.$point->capacity.' port' : null, $point->notes,
            ]))).'</description><Point><coordinates>'.(float) $point->longitude.','.(float) $point->latitude.',0</coordinates></Point></Placemark>')
            ->implode('');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>'.$escape($project->code.' · '.$project->name).'</name>'.$placemarks.'</Document></kml>';
    }

    public static function mapsUrl(object $point): ?string
    {
        return $point->latitude !== null && $point->longitude !== null
            ? 'https://www.google.com/maps?q='.number_format((float) $point->latitude, 7, '.', '').','.number_format((float) $point->longitude, 7, '.', '')
            : null;
    }

    /**
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    public function tabData(Project $project, string $tab, array $access): array
    {
        if ($tab !== 'ftth') {
            return [];
        }
        $points = $this->points($project);

        return [
            'clusters' => $this->clusters($project),
            'networkPoints' => $points,
            'networkMap' => $this->map($points),
            'orderRecap' => $this->orderRecap($project),
            'segmentUsage' => $access['materials'] ? $this->segmentUsage($project) : null,
        ];
    }
}
