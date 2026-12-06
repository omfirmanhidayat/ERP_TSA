<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\EmployeeRequests;
use App\Services\PaidPermits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** HR's lists of leave, permit and overtime requests, and the organizational units. Cash advances have their own page. */
class HrisWorkspaceController extends Controller
{
    /** Menu slug => title, request type, permission to open it. */
    private const MENUS = [
        'leave' => ['Cuti', 'leave', 'hris.leave.view'],
        'permit' => ['Izin', 'permit', 'hris.permit.view'],
        'overtime' => ['Lembur', 'overtime', 'hris.overtime.view'],
        'organization' => ['Unit organisasi', null, 'hris.master_data.view'],
    ];

    public function __construct(private readonly EmployeeRequests $requests) {}

    public function show(Request $request, PaidPermits $permits, string $slug): View
    {
        [$title, $type, $permission] = self::MENUS[$slug] ?? abort(404);
        abort_unless($request->user()->can($permission), 403);

        return view('hris::workspace', [
            'slug' => $slug,
            'title' => $title,
            'type' => $type,
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
            'records' => $type ? $this->records($type) : OrganizationalUnit::with('parent')->orderBy('code')->get(),
            'types' => match ($type) {
                'leave' => DB::table('leave_types')->where('is_active', true)->orderBy('name')->get(),
                'permit' => DB::table('permit_types')->where('is_active', true)->orderBy('id')->get()->each(fn (object $row) => $row->rule = $permits->rule($row)),
                null => OrganizationalUnit::where('is_active', true)->orderBy('name')->get(),
                default => collect(),
            },
        ]);
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        [, $type] = self::MENUS[$slug] ?? abort(404);
        abort_unless($request->user()->can($type ? 'hris.attendance.manage' : 'hris.settings.manage'), 403);

        if ($type) {
            $employee = Employee::findOrFail($request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id']])['employee_id']);
            $status = $this->requests->submit($request, $type, $employee);
        } else {
            $this->createOrganizationUnit($request);
        }

        return redirect()->route('hris.feature', $slug)->with('status', match ($status ?? null) {
            'approved' => 'Pengajuan langsung disetujui sesuai aturan otomatis.', 'pending' => 'Pengajuan dikirim untuk disetujui.', default => 'Unit ditambahkan.',
        });
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approved', 'rejected'])],
            'comments' => ['nullable', 'required_if:action,rejected', 'string', 'max:2000'],
        ], ['comments.required_if' => 'Isi alasan penolakan.']);
        $status = $this->requests->decide($id, $request->user(), $data['action'], $data['comments'] ?? null);

        return back()->with('status', match ($status) {
            'approved' => 'Pengajuan disetujui.', 'rejected' => 'Pengajuan ditolak.', default => 'Disetujui. Pengajuan diteruskan ke penyetuju berikutnya.',
        });
    }

    /** Supporting document, for HR, the approver and the employee who sent it. */
    public function attachment(Request $request, string $type, int $id): StreamedResponse
    {
        abort_unless(in_array($type, ['leave', 'permit'], true), 404);
        $row = DB::table(EmployeeRequests::TABLES[$type])->find($id) ?? abort(404);
        $user = $request->user();
        abort_unless($user->can("hris.{$type}.view") || $user->employee?->id === $row->employee_id
            || $this->requests->pendingFor($user)->contains(fn (object $item) => $item->type === $type && $item->request->id === $id), 403);
        abort_unless($row->attachment_path && Storage::disk('local')->exists($row->attachment_path), 404);

        return Storage::disk('local')->response($row->attachment_path);
    }

    /** @return Collection<int, object> */
    private function records(string $type): Collection
    {
        $table = EmployeeRequests::TABLES[$type];

        return DB::table($table)->join('employees', 'employees.id', '=', "{$table}.employee_id")
            ->when(in_array($type, ['leave', 'permit'], true), fn ($query) => $query->join("{$type}_types", "{$type}_types.id", '=', "{$table}.{$type}_type_id")->addSelect("{$type}_types.name as type_name"))
            ->addSelect("{$table}.*", 'employees.employee_number', 'employees.full_name')
            ->orderByRaw("CASE WHEN {$table}.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc($type === 'overtime' ? "{$table}.work_date" : "{$table}.created_at")->limit(200)->get()
            ->each(function (object $row) use ($type): void {
                $row->display_detail = $this->requests->detail($type, $row);
                $employee = Employee::withTrashed()->with('manager.manager')->find($row->employee_id);
                $row->trail = $this->requests->progress($type, $row->id, $employee)['trail'];
                $row->pay = $type === 'permit' && in_array($row->status, ['pending', 'approved'], true) ? $this->requests->pay($row, $employee) : null;
            });
    }

    private function createOrganizationUnit(Request $request): void
    {
        OrganizationalUnit::create($request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:organizational_units,code'],
            'name' => ['required', 'string', 'max:255'], 'unit_type' => ['required', 'string', 'max:40'],
            'parent_id' => ['nullable', 'exists:organizational_units,id'],
        ]) + ['is_active' => true]);
    }
}
