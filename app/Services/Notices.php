<?php

namespace App\Services;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Notifications\AppNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Tells people what needs them, and what happened to what they asked for. */
class Notices
{
    public function __construct(private readonly ApprovalFlow $flow) {}

    /** Someone has to decide: tell everyone on the request's current layer. */
    public function awaitingDecision(int $approvalId, string $type, Employee $employee): void
    {
        $approval = DB::table('approval_requests')->find($approvalId);
        if (! $approval || $approval->status !== 'pending') {
            return;
        }
        $people = $this->flow->currentApprovers($approval, $employee);
        $this->send($people, new AppNotice(
            'Perlu persetujuan: '.mb_strtolower(EmployeeRequests::TYPES[$type]),
            $employee->full_name.' menunggu keputusan Anda'.($approval->current_step > 1 ? ' (lapis '.$approval->current_step.')' : '').'.',
            'approvals',
            route('hris.approvals.inbox'),
        ));
    }

    /** The request is decided, or moved to the next layer: tell the person who asked. */
    public function requestDecided(string $type, Employee $employee, string $status, User $by): void
    {
        $label = EmployeeRequests::TYPES[$type];
        [$title, $body] = match ($status) {
            'approved' => [$label.' disetujui', $type === 'asset' ? 'Gudang akan menyiapkan barangnya.' : 'Disetujui oleh '.$by->name.'.'],
            'rejected' => [$label.' ditolak', 'Ditolak oleh '.$by->name.'. Buka pengajuan untuk melihat alasannya.'],
            default => [$label.' lanjut ke lapis berikutnya', 'Disetujui oleh '.$by->name.', menunggu persetujuan berikutnya.'],
        };
        $this->send(collect([$employee->user_id]), new AppNotice($title, $body, $type === 'asset' ? 'assets' : 'requests', $type === 'asset' ? route('asset.mine') : route('hris.me')));
    }

    /** The system approved at once. */
    public function approvedAutomatically(string $type, Employee $employee): void
    {
        $this->send(collect([$employee->user_id]), new AppNotice(EmployeeRequests::TYPES[$type].' disetujui', 'Disetujui otomatis karena masih di bawah batas.', $type === 'asset' ? 'assets' : 'requests', route('hris.me')));
    }

    public function correctionSubmitted(AttendanceCorrection $correction): void
    {
        $employee = $correction->employee;
        $people = collect([$employee->manager?->user_id])->filter();
        if ($people->isEmpty()) {
            $people = User::permission('hris.attendance.manage')->pluck('id');
        }
        $this->send($people->reject(fn (int $id): bool => $id === $employee->user_id), new AppNotice(
            'Koreksi absensi menunggu',
            $employee->full_name.' minta koreksi absen '.$correction->work_date->translatedFormat('j M Y').'.',
            'approvals',
            route('hris.attendance.corrections'),
        ));
    }

    public function correctionDecided(AttendanceCorrection $correction): void
    {
        $approved = $correction->status === 'approved';
        $this->send(collect([$correction->employee->user_id]), new AppNotice(
            'Koreksi absensi '.($approved ? 'disetujui' : 'ditolak'),
            'Absen '.$correction->work_date->translatedFormat('j M Y').($approved ? ' sudah diperbaiki.' : ': '.$correction->review_note),
            'attendance',
            route('hris.me'),
        ));
    }

    /**
     * Assets were handed to an employee.
     *
     * @param  list<string>  $names
     */
    public function assetsHandedOver(Employee $employee, array $names, string $number): void
    {
        $this->send(collect([$employee->user_id]), new AppNotice(
            'Aset diserahkan ke Anda',
            implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ' dan '.(count($names) - 3).' lainnya' : '').'. Dokumen '.$number.'.',
            'assets',
            route('asset.mine'),
        ));
    }

    public function payslipsPaid(PayrollPeriod $period): void
    {
        $users = Employee::whereIn('id', $period->items()->pluck('employee_id'))->whereNotNull('user_id')->pluck('user_id');
        $this->send($users, new AppNotice('Gaji '.$period->title().' sudah dibayar', 'Slip gaji bisa dilihat sekarang.', 'payslips', route('hris.me.payslips')));
    }

    /**
     * @param  Collection<int, int|null>  $userIds
     */
    private function send(Collection $userIds, AppNotice $notice): void
    {
        $users = User::whereIn('id', $userIds->filter()->unique())->get();
        if ($users->isNotEmpty()) {
            Notification::send($users, $notice);
        }
    }
}
