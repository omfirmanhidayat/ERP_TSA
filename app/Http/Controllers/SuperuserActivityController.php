<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\ActivityLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Portal superuser > Log aktivitas: who did what, when and from where. Open to the Super Admin only, as the whole portal is. */
class SuperuserActivityController extends Controller
{
    public function index(Request $request): View
    {
        $today = CarbonImmutable::today();

        return view('superuser.activity', [
            'logs' => $this->filtered($request)->with('user.roles')->latest('id')->paginate(50)->withQueryString(),
            'accounts' => User::whereIn('id', ActivityLog::query()->whereNotNull('user_id')->distinct()->select('user_id'))->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'today' => ActivityLog::where('created_at', '>=', $today)->count(),
                'people' => ActivityLog::where('created_at', '>=', $today)->whereNotNull('user_id')->distinct()->count('user_id'),
                'app' => ActivityLog::where('created_at', '>=', $today)->where('channel', 'app')->count(),
                'failed' => ActivityLog::where('created_at', '>=', $today->subDays(6))->where('event', 'login_failed')->count(),
            ],
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $rows = $this->filtered($request)->latest('id')->limit(20000)->get()->map(fn (ActivityLog $log) => [
            $log->created_at->format('d/m/Y H:i:s'), $log->actor ?? '', ActivityLog::EVENTS[$log->event] ?? $log->event, ActivityLog::MODULES[$log->module] ?? $log->module,
            $log->description, $log->subject ?? '', $log->result ?? '', ActivityLog::CHANNELS[$log->channel] ?? $log->channel, $log->ip_address ?? '',
        ])->all();

        return Excel::download(new TableExport('Log aktivitas', ['Waktu', 'Akun', 'Jenis', 'Modul', 'Aktivitas', 'Data', 'Hasil', 'Kanal', 'Alamat IP'], $rows),
            'log-aktivitas-'.today()->format('Y-m-d').'.xlsx');
    }

    /** @return Builder<ActivityLog> */
    private function filtered(Request $request): Builder
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d'],
            'user' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) $request->query('q'));

        return ActivityLog::query()
            ->when($request->filled('user'), fn (Builder $query) => $query->where('user_id', $request->integer('user')))
            ->when(array_key_exists((string) $request->query('event'), ActivityLog::EVENTS), fn (Builder $query) => $query->where('event', $request->query('event')))
            ->when(array_key_exists((string) $request->query('module'), ActivityLog::MODULES), fn (Builder $query) => $query->where('module', $request->query('module')))
            ->when(array_key_exists((string) $request->query('channel'), ActivityLog::CHANNELS), fn (Builder $query) => $query->where('channel', $request->query('channel')))
            ->when($request->filled('from'), fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse($request->query('from'))->startOfDay()))
            ->when($request->filled('until'), fn (Builder $query) => $query->where('created_at', '<', CarbonImmutable::parse($request->query('until'))->addDay()->startOfDay()))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('description', 'like', "%{$search}%")
                ->orWhere('actor', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")->orWhere('result', 'like', "%{$search}%")->orWhere('ip_address', 'like', "%{$search}%")));
    }
}
