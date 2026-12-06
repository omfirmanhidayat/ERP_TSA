<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who has to approve a request, and what happens after each decision.
 *
 * The layers are copied to the request when it is sent, so changing the settings never
 * disturbs a request that is under way. The people behind a layer are looked up when
 * needed, so a new manager takes over the old one's queue.
 */
class ApprovalFlow
{
    public const MODES = [
        'direct' => ['Langsung', 'Diputuskan atasan karyawan itu.'],
        'sequential' => ['Berjenjang', 'Satu sampai tiga lapis, berurutan.'],
        'automatic' => ['Otomatis', 'Disetujui sistem selama di bawah batas.'],
    ];

    public const MAX_LAYERS = 3;

    /** Leaders (Super Admin, CEO, CFO, CTO, ...) whose decision ends the request at once, whatever layer it is at. */
    public const OVERRIDE = 'approval.override';

    /** What the automatic limit counts, per request type. */
    public const LIMITS = ['leave' => 'hari kerja', 'permit' => 'hari kerja', 'cash_advance' => 'rupiah', 'overtime' => 'jam', 'asset' => 'unit'];

    /** @var array<string, Collection<int, int>> */
    private array $roleMembers = [];

    /** @var Collection<int, string>|null names of the accounts that can still log in */
    private ?Collection $accounts = null;

    /**
     * Put a stored request into its flow.
     *
     * @param  float  $size  what the automatic limit is compared with: days, rupiah or hours
     * @return string approved when the system decided at once, otherwise pending
     */
    public function start(string $type, int $requestId, Employee $employee, ?int $submittedBy, float $size, ?CarbonImmutable $startsOn = null): string
    {
        $workflow = DB::table('approval_workflows')->where('request_type', $type)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['approval' => 'Alur persetujuan untuk '.mb_strtolower(EmployeeRequests::TYPES[$type]).' belum diatur HR.']);
        $automatic = $workflow->approval_mode === 'automatic' && $this->withinLimit($workflow, $size, $startsOn);
        $actors = $automatic ? [] : $this->actors($workflow);
        foreach ($actors as $actor) {
            if ($this->people($actor, $employee, $workflow->fallback_approver_id)->isEmpty()) {
                throw ValidationException::withMessages(['approval' => 'Belum ada yang bisa memutuskan pengajuan ini. Hubungi HR.']);
            }
        }

        $id = DB::table('approval_requests')->insertGetId([
            'approval_workflow_id' => $workflow->id, 'request_type' => $type, 'request_id' => $requestId, 'submitted_by' => $submittedBy,
            'current_step' => $automatic ? 0 : 1, 'status' => $automatic ? 'approved' : 'pending', 'completed_at' => $automatic ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (array_values($actors) as $index => $actor) {
            DB::table('approval_request_steps')->insert(['approval_request_id' => $id, 'step_order' => $index + 1, 'actor' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($automatic) {
            $this->record($id, null, 0, 'approved', null);
        }

        return $automatic ? 'approved' : 'pending';
    }

    /**
     * Record one decision and move the request on. Returns the request's status after it.
     * A leader with the override permission decides for every layer that is left.
     */
    public function decide(object $approval, Employee $employee, User $user, string $action, ?string $comments): string
    {
        abort_unless($this->canDecide($approval, $employee, $user), 403);
        $direct = $this->decidesDirectly($approval, $employee, $user);
        if ($direct && $action === 'approved' && blank($comments)) {
            $comments = 'Disetujui langsung oleh '.($user->primaryRoleName() ?? 'pimpinan').'.';
        }
        $this->record($approval->id, $user->id, $approval->current_step, $action, $comments);

        $next = $action === 'rejected' || $direct ? null : $this->nextStep($approval, $employee);
        $status = $next === null ? $action : 'pending';
        DB::table('approval_requests')->where('id', $approval->id)->update([
            'current_step' => $next ?? $approval->current_step, 'status' => $status, 'completed_at' => $next === null ? now() : null, 'updated_at' => now(),
        ]);

        return $status;
    }

    /**
     * The accounts that may decide the layer the request is waiting on now.
     *
     * @return Collection<int, int> user ids
     */
    public function currentApprovers(object $approval, Employee $employee): Collection
    {
        $actor = DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->where('step_order', $approval->current_step)->value('actor');

        return $actor === null ? collect() : $this->people($actor, $employee, $this->fallback($approval));
    }

    public function canDecide(object $approval, Employee $employee, User $user): bool
    {
        if ($approval->status !== 'pending' || $employee->user_id === $user->id) {
            return false;
        }

        return $user->can(self::OVERRIDE) || $this->currentApprovers($approval, $employee)->contains($user->id);
    }

    /** Whether this person's approval skips the layers still to come, or the layer they are not on. */
    public function decidesDirectly(object $approval, Employee $employee, User $user): bool
    {
        if (! $user->can(self::OVERRIDE)) {
            return false;
        }
        [$layer, $layers] = $this->progress($approval);

        return $layer < $layers || ! $this->currentApprovers($approval, $employee)->contains($user->id);
    }

    /**
     * Put a request that is still waiting into the flow as it is set now. Approvals already given
     * count for the new layers they fit; a layer nobody has approved yet becomes the one it waits on.
     *
     * @return string approved when no layer is left, otherwise pending
     */
    public function realign(object $approval, Employee $employee, float $size, ?CarbonImmutable $startsOn): string
    {
        $workflow = DB::table('approval_workflows')->where('request_type', $approval->request_type)->where('is_active', true)->first();
        if (! $workflow || $approval->status !== 'pending') {
            return $approval->status;
        }
        $automatic = $workflow->approval_mode === 'automatic' && $this->withinLimit($workflow, $size, $startsOn);
        $actors = $automatic ? [] : $this->actors($workflow);
        $given = DB::table('approval_actions')->where('approval_request_id', $approval->id)->where('action', 'approved')->orderBy('id')->get();

        DB::table('approval_actions')->where('approval_request_id', $approval->id)->update(['step_order' => DB::raw('step_order + 100')]);
        DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->delete();
        $waiting = null;
        $used = [];
        foreach (array_values($actors) as $index => $actor) {
            $order = $index + 1;
            DB::table('approval_request_steps')->insert(['approval_request_id' => $approval->id, 'step_order' => $order, 'actor' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            $people = $this->people($actor, $employee, $workflow->fallback_approver_id);
            $fit = $given->first(fn (object $action) => ! in_array($action->id, $used, true) && $people->contains($action->approver_id));
            if ($fit) {
                $used[] = $fit->id;
                DB::table('approval_actions')->where('id', $fit->id)->update(['step_order' => $order]);
            } elseif ($waiting === null) {
                $waiting = $order;
            }
        }
        if ($automatic) {
            $this->record($approval->id, null, 0, 'approved', null);
        }
        $done = $waiting === null;
        DB::table('approval_requests')->where('id', $approval->id)->update([
            'approval_workflow_id' => $workflow->id, 'current_step' => $automatic ? 0 : ($waiting ?? count($actors)),
            'status' => $done ? 'approved' : 'pending', 'completed_at' => $done ? now() : null, 'updated_at' => now(),
        ]);

        return $done ? 'approved' : 'pending';
    }

    /**
     * Accounts that may decide for one layer. Nobody decides on their own request, and a layer
     * without anyone goes to the stand-in, or to a Super Admin.
     *
     * @return Collection<int, int> user ids
     */
    public function people(string $actor, Employee $employee, ?int $fallback): Collection
    {
        [$kind, $value] = array_pad(explode(':', $actor, 2), 2, null);
        $named = match ($kind) {
            'manager' => collect([$employee->manager?->user_id]),
            'manager_2' => collect([$employee->manager?->manager?->user_id]),
            'role' => $this->members((string) $value),
            default => collect([(int) $value]),
        };
        foreach ([fn () => $named, fn () => collect([$fallback]), fn () => $this->members('Super Admin')] as $candidates) {
            $able = $candidates()->filter(fn (?int $id) => $id && $id !== $employee->user_id && $this->accounts()->has($id))->unique()->values();
            if ($able->isNotEmpty()) {
                return $able;
            }
        }

        return collect();
    }

    /** The layer's name on screen. */
    public function label(string $actor): string
    {
        [$kind, $value] = array_pad(explode(':', $actor, 2), 2, null);

        return match ($kind) {
            'manager' => 'Atasan langsung', 'manager_2' => 'Atasan dari atasan', 'role' => (string) $value,
            default => $this->accounts()->get((int) $value) ?? 'Akun yang sudah dihapus',
        };
    }

    /**
     * Every layer of one request with its outcome.
     *
     * @return list<array{label:string, state:string, who:string, at:?string, note:?string}> state: approved, rejected, waiting, next, skipped
     */
    public function trail(object $approval, Employee $employee): array
    {
        $actions = DB::table('approval_actions')->where('approval_request_id', $approval->id)->get()->keyBy('step_order');
        $at = fn (object $action) => CarbonImmutable::parse($action->acted_at)->translatedFormat('j M, H:i');
        if ($automatic = $actions->get(0)) {
            return [['label' => 'Otomatis', 'state' => 'approved', 'who' => 'Sistem', 'at' => $at($automatic), 'note' => null]];
        }

        return DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->orderBy('step_order')->get()->map(function (object $step) use ($approval, $employee, $actions, $at): array {
            $action = $actions->get($step->step_order);
            $state = match (true) {
                $action !== null => $action->action,
                $approval->status === 'pending' && (int) $step->step_order === (int) $approval->current_step => 'waiting',
                $approval->status === 'pending' && $step->step_order > $approval->current_step => 'next',
                default => 'skipped',
            };

            return [
                'label' => $this->label($step->actor), 'state' => $state,
                'who' => $action ? ($this->accounts()->get($action->approver_id) ?? 'Akun lama') : $this->names($this->people($step->actor, $employee, $this->fallback($approval))),
                'at' => $action ? $at($action) : null, 'note' => $action?->comments,
            ];
        })->all();
    }

    /** @return array{0:int, 1:int} the layer it is at now, and how many there are */
    public function progress(object $approval): array
    {
        return [(int) $approval->current_step, DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->count()];
    }

    /** @return list<string> the layers a request gets when it is not decided by the system */
    private function actors(object $workflow): array
    {
        return $workflow->approval_mode === 'sequential'
            ? DB::table('approval_workflow_steps')->where('approval_workflow_id', $workflow->id)->orderBy('step_order')->pluck('actor')->all()
            : ['manager'];
    }

    private function withinLimit(object $workflow, float $size, ?CarbonImmutable $startsOn): bool
    {
        $inTime = ! $workflow->auto_notice_days || ! $startsOn || $startsOn->gte(CarbonImmutable::today()->addDays((int) $workflow->auto_notice_days));

        return $inTime && $size <= (float) $workflow->auto_limit;
    }

    /** The next layer that still needs someone. Whoever has already approved is not asked twice. */
    private function nextStep(object $approval, Employee $employee): ?int
    {
        $approved = DB::table('approval_actions')->where('approval_request_id', $approval->id)->where('action', 'approved')->pluck('approver_id');
        foreach (DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->where('step_order', '>', $approval->current_step)->orderBy('step_order')->get() as $step) {
            if ($this->people($step->actor, $employee, $this->fallback($approval))->intersect($approved)->isEmpty()) {
                return (int) $step->step_order;
            }
        }

        return null;
    }

    private function record(int $approvalId, ?int $userId, int $step, string $action, ?string $comments): void
    {
        DB::table('approval_actions')->insert([
            'approval_request_id' => $approvalId, 'approver_id' => $userId, 'step_order' => $step, 'action' => $action,
            'comments' => $comments, 'acted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fallback(object $approval): ?int
    {
        return DB::table('approval_workflows')->where('id', $approval->approval_workflow_id)->value('fallback_approver_id');
    }

    /** @return Collection<int, int> */
    private function members(string $role): Collection
    {
        return $this->roleMembers[$role] ??= User::whereHas('roles', fn ($query) => $query->where('name', $role))->pluck('id');
    }

    /** @return Collection<int, string> */
    private function accounts(): Collection
    {
        if ($this->accounts === null) {
            $closed = Employee::withTrashed()->whereNotNull('user_id')->where(fn ($query) => $query->whereNotNull('deleted_at')->orWhere('employment_status', '!=', 'active'))
                ->pluck('user_id')->diff($this->members('Super Admin'));
            $this->accounts = User::whereNotIn('id', $closed)->pluck('name', 'id');
        }

        return $this->accounts;
    }

    /** @param Collection<int, int> $people */
    private function names(Collection $people): string
    {
        $names = $people->map(fn (int $id) => $this->accounts()->get($id));

        return $names->count() > 2 ? $names->take(2)->join(', ').' atau '.($names->count() - 2).' lainnya' : $names->join(' atau ');
    }
}
