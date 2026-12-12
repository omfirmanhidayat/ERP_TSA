<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectFtth;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Homepass figures per cluster and the FTTH network points (OLT, ODC, ODP, closures, poles) of a project. */
class ProjectNetworkController extends Controller
{
    public function updateCluster(Request $request, Project $project, int $area): RedirectResponse
    {
        abort_unless(DB::table('project_areas')->where('project_id', $project->id)->where('id', $area)->exists(), 404);
        $data = $request->validate([
            'homepass_target' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'homepassed' => ['required', 'integer', 'min:0', 'max:1000000'],
            'rfs_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], ['rfs_on.before_or_equal' => 'Tanggal RFS tidak boleh melewati hari ini.'], ['homepass_target' => 'Target homepass', 'homepassed' => 'Homepass tercapai', 'rfs_on' => 'Tanggal RFS']);
        DB::table('project_areas')->where('id', $area)->update($data + ['updated_at' => now()]);

        return $this->back($project, 'Homepass cluster disimpan.');
    }

    public function storePoint(Request $request, Project $project): RedirectResponse
    {
        if (DB::table('project_network_points')->where('project_id', $project->id)->count() >= ProjectFtth::MAX_POINTS) {
            throw ValidationException::withMessages(['code' => 'Project ini sudah memiliki '.ProjectFtth::MAX_POINTS.' titik jaringan.']);
        }
        $this->save($request, $project);

        return $this->back($project, 'Titik jaringan ditambahkan.');
    }

    public function updatePoint(Request $request, Project $project, int $point): RedirectResponse
    {
        abort_unless(DB::table('project_network_points')->where('project_id', $project->id)->where('id', $point)->exists(), 404);
        $this->save($request, $project, $point);

        return $this->back($project, 'Titik jaringan disimpan.');
    }

    public function destroyPoint(Project $project, int $point): RedirectResponse
    {
        abort_unless(DB::table('project_network_points')->where('project_id', $project->id)->where('id', $point)->delete(), 404);

        return $this->back($project, 'Titik jaringan dihapus.');
    }

    public function kml(Project $project, ProjectFtth $ftth): Response
    {
        return response($ftth->kml($project), 200, [
            'Content-Type' => 'application/vnd.google-earth.kml+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($project->code).'-jaringan.kml"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function save(Request $request, Project $project, ?int $point = null): void
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => mb_strtoupper(trim($request->input('code')))]);
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ProjectFtth::POINT_TYPES))],
            'code' => ['required', 'string', 'max:40', Rule::unique('project_network_points')->where('project_id', $project->id)->ignore($point)],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1024'],
            'used_ports' => ['nullable', 'integer', 'min:0', 'max:1024', ...($request->filled('capacity') ? ['lte:capacity'] : [])],
            'status' => ['required', Rule::in(array_keys(ProjectFtth::POINT_STATUSES))],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['code.unique' => 'Kode ini sudah dipakai titik lain di project ini.', 'used_ports.lte' => 'Port terpakai tidak boleh melebihi kapasitas.'], [
            'type' => 'Jenis', 'code' => 'Kode', 'project_area_id' => 'Cluster', 'capacity' => 'Kapasitas port', 'used_ports' => 'Port terpakai',
        ]);
        $data['used_ports'] = (int) ($data['used_ports'] ?? 0);

        try {
            if ($point) {
                DB::table('project_network_points')->where('id', $point)->update($data + ['updated_at' => now()]);
            } else {
                DB::table('project_network_points')->insert($data + ['project_id' => $project->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Kode ini sudah dipakai titik lain di project ini.']);
        }
    }

    private function back(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'ftth'])->with('status', $status);
    }
}
