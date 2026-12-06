<?php

namespace Database\Seeders;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use App\Services\ApprovalFlow;
use App\Services\AttendanceRecorder;
use App\Services\CashAdvancePolicy;
use App\Services\EmployeeRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Daily attendance, leave, permits, cash advances and a few corrections for the employees already in the system,
 * so the pages, reports and approvals can be tried with real names. Requests go through the approval flows as they
 * are set up. Everything it writes is listed in MANIFEST, and running it again replaces the earlier simulation
 * without touching anything else.
 */
class SimulationSeeder extends Seeder
{
    public const MANIFEST = 'simulasi/manifest.json';

    public const SOURCE = 'simulasi';

    /** The test account that keeps today's check-in for trying the app. */
    private const KEEPS_TODAY_OPEN = 'UJI-08';

    private const TABLES = ['leave' => 'leave_requests', 'permit' => 'permit_requests', 'cash_advance' => 'cash_advance_requests'];

    /** @var array{leave: list<int>, permit: list<int>, cash_advance: list<int>, corrections: list<int>, files: list<string>} */
    private array $made = ['leave' => [], 'permit' => [], 'cash_advance' => [], 'corrections' => [], 'files' => []];

    public function __construct(private readonly ApprovalFlow $flow, private readonly EmployeeRequests $desk, private readonly AttendanceRecorder $recorder) {}

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('SimulationSeeder hanya untuk lingkungan lokal.');
        }
        mt_srand(20261205);
        DB::transaction(function () {
            self::clear();
            $people = $this->people();
            if ($people->count() < 12) {
                throw new RuntimeException('Butuh minimal 12 karyawan aktif untuk simulasi.');
            }
            $this->leave($people);
            $this->permits($people);
            $this->cashAdvances($people);
            $this->attendance($people);
            $this->corrections($people);
            Storage::disk('local')->put(self::MANIFEST, (string) json_encode($this->made));
        });
        $this->command?->info(sprintf(
            'Simulasi siap untuk %d karyawan: %d absensi, %d cuti, %d izin, %d kasbon, %d koreksi.',
            $this->people()->count(), DB::table('attendance_records')->where('source', self::SOURCE)->count(),
            count($this->made['leave']), count($this->made['permit']), count($this->made['cash_advance']), count($this->made['corrections']),
        ));
    }

    /** Remove the simulation written earlier. */
    public static function clear(): void
    {
        $made = json_decode((string) Storage::disk('local')->get(self::MANIFEST), true) ?: [];
        foreach (self::TABLES as $type => $table) {
            $ids = $made[$type] ?? [];
            DB::table('approval_requests')->where('request_type', $type)->whereIn('request_id', $ids)->delete();
            DB::table($table)->whereIn('id', $ids)->delete();
        }
        DB::table('attendance_corrections')->whereIn('id', $made['corrections'] ?? [])->delete();
        Storage::disk('local')->delete($made['files'] ?? []);
        DB::table('attendance_records')->where('source', self::SOURCE)->delete();
        Storage::disk('local')->delete(self::MANIFEST);
    }

    /**
     * Active employees with a work schedule: the imported staff and the UJI test accounts.
     *
     * @return Collection<int, Employee>
     */
    private function people(): Collection
    {
        return Employee::with(['shift', 'user'])->where('employment_status', 'active')
            ->where('employee_number', 'not like', 'TSA-TEST%')
            ->where(fn ($query) => $query->where('employee_number', 'like', 'UJI-%')->orWhereNull('email')->orWhere('email', 'not like', '%'.DemoSeeder::DOMAIN))
            ->orderBy('id')->get()->values();
    }

    /**
     * Someone for each request, the same every run. Test accounts are left to the rows that name them.
     *
     * @param  Collection<int, Employee>  $people
     */
    private function pick(Collection $people, int $index): Employee
    {
        $staff = $people->reject(fn (Employee $employee) => str_starts_with($employee->employee_number, 'UJI-'))->values();

        return $staff[($index * 7 + 3) % $staff->count()];
    }

    /** @param Collection<int, Employee> $people */
    private function leave(Collection $people): void
    {
        $types = DB::table('leave_types')->pluck('id', 'code');
        $tester = $people->firstWhere('employee_number', self::KEEPS_TODAY_OPEN);
        foreach ([
            [0, 'ANNUAL', -29, -27, 'Acara keluarga di luar kota', 'approved'],
            [1, 'SICK', -22, -21, 'Demam, surat dokter terlampir', 'approved'],
            [2, 'ANNUAL', -18, -18, 'Mengurus perpanjangan SIM', 'approved'],
            [3, 'ANNUAL', -12, -10, 'Pulang kampung, orang tua sakit', 'approved'],
            [4, 'SICK', -4, -3, 'Tipes, rawat jalan', 'approved'],
            [5, 'OTHER', -8, -8, 'Wisuda adik', 'rejected'],
            [6, 'ANNUAL', 8, 10, 'Liburan keluarga', 'approved'],
            [7, 'ANNUAL', 17, 19, 'Libur akhir tahun', 'pending'],
            [8, 'ANNUAL', 20, 24, 'Pulang kampung Natal', 'pending'],
            [9, 'ANNUAL', 3, 4, 'Pernikahan saudara', 'forwarded'],
            ['tester', 'ANNUAL', 12, 13, 'Mengurus sekolah anak', 'pending'],
        ] as [$who, $type, $from, $to, $reason, $status]) {
            $employee = $who === 'tester' ? $tester : $this->pick($people, $who);
            if (! $employee) {
                continue;
            }
            [$start, $end] = [CarbonImmutable::today()->addDays($from), CarbonImmutable::today()->addDays($to)];
            $id = DB::table('leave_requests')->insertGetId([
                'employee_id' => $employee->id, 'leave_type_id' => $types[$type] ?? $types->first(), 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'requested_days' => max(1, $this->desk->workingDays($employee, $start, $end)), 'reason' => $reason, 'status' => 'pending',
                'submitted_by' => $employee->user_id, 'created_at' => now()->subDays(max(1, 5 - $from))->setTime(8, 30 + $from % 20), 'updated_at' => now(),
            ]);
            $this->made['leave'][] = $id;
            $this->decide('leave', $id, $employee, $status, $status === 'rejected' ? 'Bertepatan dengan target pemasangan.' : null);
        }
    }

    /** @param Collection<int, Employee> $people */
    private function permits(Collection $people): void
    {
        $types = DB::table('permit_types')->pluck('id', 'code');
        $tester = $people->firstWhere('employee_number', self::KEEPS_TODAY_OPEN);
        foreach ([
            [10, 'SICK', -26, -26, 8, 16, 'Sakit gigi, ke dokter', 'approved'],
            [11, 'PERSONAL', -19, -19, 13, 16, 'Mengurus dokumen kependudukan', 'approved'],
            [12, 'MEDICAL', -15, -15, 8, 12, 'Kontrol rutin ke rumah sakit', 'approved'],
            [13, 'FAMILY_DEATH', -11, -10, 8, 16, 'Kakek meninggal dunia', 'approved'],
            [14, 'PERSONAL', -6, -6, 10, 14, 'Mengantar anak imunisasi', 'approved'],
            [15, 'MARRIAGE', -40, -38, 8, 16, 'Pernikahan saya', 'approved'],
            [16, 'PERSONAL', -2, -2, 8, 16, 'Urusan keluarga', 'rejected'],
            [17, 'MEDICAL', 0, 0, 8, 11, 'Cek kesehatan berkala', 'approved'],
            [18, 'PERSONAL', 2, 2, 13, 16, 'Mengurus surat tanah', 'pending'],
            [19, 'BIRTH', 6, 7, 8, 16, 'Istri melahirkan', 'pending'],
            ['tester', 'PERSONAL', 4, 4, 9, 12, 'Mengurus BPJS', 'pending'],
        ] as [$who, $type, $day, $until, $fromHour, $toHour, $reason, $status]) {
            $employee = $who === 'tester' ? $tester : $this->pick($people, $who);
            if (! $employee) {
                continue;
            }
            $id = DB::table('permit_requests')->insertGetId([
                'employee_id' => $employee->id, 'permit_type_id' => $types[$type] ?? $types->first(), 'starts_at' => today()->addDays($day)->setTime($fromHour, 0),
                'ends_at' => today()->addDays($until)->setTime($toHour, 0), 'reason' => $reason, 'status' => 'pending',
                'submitted_by' => $employee->user_id, 'created_at' => now()->subDays(max(1, 2 - $day))->setTime(7, 45), 'updated_at' => now(),
            ]);
            $this->made['permit'][] = $id;
            $this->decide('permit', $id, $employee, $status, $status === 'rejected' ? 'Tim sedang kekurangan orang hari itu.' : null);
        }
    }

    /** @param Collection<int, Employee> $people */
    private function cashAdvances(Collection $people): void
    {
        $month = CarbonImmutable::today()->startOfMonth();
        $tester = $people->firstWhere('employee_number', self::KEEPS_TODAY_OPEN);
        foreach ([
            [20, 1_500_000, 'Biaya sekolah anak', 'approved', $month->subMonth()->setDay(10)],
            [21, 1_000_000, 'Perbaikan motor operasional', 'approved', $month->subMonth()->setDay(14)],
            [22, 2_000_000, 'Renovasi atap rumah', 'approved', $month->subMonth()->setDay(19)],
            [23, 750_000, 'Biaya berobat orang tua', 'approved', $month->setDay(min(2, today()->day))],
            [24, 4_000_000, 'Uang muka kendaraan', 'rejected', $month->subMonth()->setDay(24)],
            [25, 1_200_000, 'Biaya persalinan istri', 'forwarded', now()->subDays(2)],
            [26, 500_000, 'Servis motor', 'pending', now()->subDay()],
            ['tester', 600_000, 'Biaya berobat anak', 'pending', now()->subDay()],
        ] as $index => [$who, $amount, $reason, $status, $asked]) {
            $employee = $who === 'tester' ? $tester : $this->pick($people, $who);
            if (! $employee) {
                continue;
            }
            $asked = CarbonImmutable::parse($asked)->setTime(9, 10 + $index);
            $number = sprintf('KSB-%s-SIM%02d', $asked->format('ymd'), $index + 1);
            $signature = $this->signature($employee, $number);
            $id = DB::table('cash_advance_requests')->insertGetId([
                'employee_id' => $employee->id, 'request_number' => $number, 'amount' => $amount, 'admin_fee_percent' => 10, 'admin_fee' => $amount * 0.1,
                'disbursed_amount' => $amount * 0.9, 'repayment_installments' => 1, 'repayment_method' => 'payroll_deduction', 'limit_basis' => 'prorated',
                'limit_amount' => $status === 'rejected' ? 2_400_000 : ceil($amount * 1.6 / 100_000) * 100_000, 'reason' => $reason,
                'terms_snapshot' => CashAdvancePolicy::DEFAULT_TERMS, 'terms_accepted_at' => $asked, 'signature_path' => $signature, 'status' => 'pending',
                'disbursed_at' => $status === 'approved' ? $asked->addDay()->toDateString() : null,
                'submitted_by' => $employee->user_id, 'created_at' => $asked, 'updated_at' => now(),
            ]);
            $this->made['cash_advance'][] = $id;
            $this->decide('cash_advance', $id, $employee, $status, $status === 'rejected' ? 'Melebihi plafon bulan ini.' : null);
        }
    }

    /**
     * Check-ins from the first day of last month to today on each person's work days, around their shift, at one of
     * their work sites. A few days are missed or late; days on approved leave or permit, and days that already have a
     * check-in, are skipped. A join date equal
     * to the day the record was made was filled in by the import and is not known, so it does not limit the history.
     *
     * @param  Collection<int, Employee>  $people
     */
    private function attendance(Collection $people): void
    {
        $default = WorkShift::where('is_default', true)->first() ?? WorkShift::first();
        $sites = WorkSite::all()->keyBy('id');
        $siteIds = DB::table('employee_work_sites')->whereNull('effective_until')->get(['employee_id', 'work_site_id'])->groupBy('employee_id');
        $holidays = Holiday::get()->map(fn (Holiday $holiday) => $holiday->holiday_date->toDateString())->flip();
        $today = CarbonImmutable::today();
        $taken = DB::table('attendance_records')->whereIn('employee_id', $people->modelKeys())->get(['employee_id', 'work_date'])
            ->groupBy('employee_id')->map(fn (Collection $days) => $days->map(fn (object $day) => substr((string) $day->work_date, 0, 10))->flip());
        $rows = [];

        foreach ($people as $employee) {
            $shift = $employee->shift ?? $default;
            $own = $siteIds->get($employee->id, collect())->pluck('work_site_id')->all();
            $away = $this->awayDates($employee);
            $late = mt_rand(1, 100) <= 12;
            $joined = CarbonImmutable::parse($employee->join_date);
            $start = $today->subMonthNoOverflow()->startOfMonth();
            $start = $joined->isSameDay($employee->created_at) ? $start : $start->max($joined);
            for ($date = $start; $date->lte($today); $date = $date->addDay()) {
                $key = $date->toDateString();
                if (! $shift->worksOn($date) || isset($holidays[$key]) || isset($away[$key]) || isset($taken[$employee->id][$key])) {
                    continue;
                }
                $isToday = $date->isSameDay($today);
                if ($isToday ? $employee->employee_number === self::KEEPS_TODAY_OPEN || str_starts_with($employee->employee_number, 'UJI-') || mt_rand(1, 100) <= 8 : mt_rand(1, 1000) <= 25) {
                    continue;
                }
                $site = $sites->get($own ? $own[mt_rand(0, count($own) - 1)] : null);
                $offset = mt_rand(1, 100) <= ($late ? 30 : 6) ? mt_rand(31, 75) : mt_rand(-35, 25);
                $in = $shift->startsAt($date)->addMinutes($offset)->addSeconds(mt_rand(0, 59));
                $leaves = $shift->endsAt($date)->addMinutes(mt_rand(0, 45))->addSeconds(mt_rand(0, 59));
                $out = ($isToday && $leaves->isFuture()) || mt_rand(1, 1000) <= 15 ? null : $leaves;
                $rows[] = [
                    'employee_id' => $employee->id, 'work_site_id' => $site?->id, 'work_date' => $key, 'check_in_at' => $in, 'check_out_at' => $out,
                    'check_in_latitude' => $site ? $site->latitude + mt_rand(-50, 50) / 100000 : null, 'check_in_longitude' => $site ? $site->longitude + mt_rand(-50, 50) / 100000 : null,
                    'check_out_latitude' => $site && $out ? $site->latitude + mt_rand(-50, 50) / 100000 : null, 'check_out_longitude' => $site && $out ? $site->longitude + mt_rand(-50, 50) / 100000 : null,
                    'check_in_accuracy_meters' => mt_rand(4, 28), 'check_out_accuracy_meters' => $out ? mt_rand(4, 28) : null,
                    'source' => self::SOURCE, 'created_at' => $in, 'updated_at' => $out ?? $in, ...$this->recorder->punctuality($employee, $in),
                ];
            }
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('attendance_records')->insert($chunk);
        }
    }

    /** Three forgotten check-outs waiting for a decision. @param Collection<int, Employee> $people */
    private function corrections(Collection $people): void
    {
        $index = 27;
        foreach (['Baterai HP habis, tidak sempat absen pulang.', 'Langsung ke lokasi pelanggan, sinyal hilang saat absen pulang.', 'Aplikasi gagal mengirim foto.'] as $reason) {
            do {
                $employee = $this->pick($people, $index++);
                $record = DB::table('attendance_records')->where('employee_id', $employee->id)->where('source', self::SOURCE)
                    ->where('work_date', '<', today()->toDateString())->whereNotNull('check_out_at')->orderByDesc('work_date')->first();
            } while (! $record && $index < 27 + $people->count());
            if (! $record) {
                continue;
            }
            DB::table('attendance_records')->where('id', $record->id)->update(['check_out_at' => null, 'check_out_latitude' => null, 'check_out_longitude' => null, 'check_out_accuracy_meters' => null]);
            $this->made['corrections'][] = AttendanceCorrection::create([
                'employee_id' => $employee->id, 'work_date' => $record->work_date, 'check_in_time' => CarbonImmutable::parse($record->check_in_at)->format('H:i'),
                'check_out_time' => CarbonImmutable::parse($record->check_in_at)->addHours(8)->format('H:i'), 'reason' => $reason, 'status' => 'pending',
            ])->id;
        }
    }

    /** Send a request through the flow: approved, rejected, left pending, or forwarded after the first approval. */
    private function decide(string $type, int $requestId, Employee $employee, string $outcome, ?string $comments = null): void
    {
        $record = DB::table(self::TABLES[$type])->find($requestId);
        [$size, $startsOn] = $this->desk->size($type, $record, $employee);
        $state = $this->flow->start($type, $requestId, $employee, $employee->user_id, $size, $startsOn);
        if ($state === 'approved') {
            $this->desk->finish($type, $requestId, $state);
        }
        $action = $outcome === 'forwarded' ? 'approved' : $outcome;
        while ($state === 'pending' && $outcome !== 'pending') {
            $approval = DB::table('approval_requests')->where('request_type', $type)->where('request_id', $requestId)->first();
            $actor = DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->where('step_order', $approval->current_step)->value('actor');
            $approver = User::findOrFail($this->flow->people($actor, $employee, DB::table('approval_workflows')->where('id', $approval->approval_workflow_id)->value('fallback_approver_id'))->first());
            $state = $this->desk->decide($approval->id, $approver, $action, $comments);
            if ($outcome === 'forwarded') {
                break;
            }
        }
        $asked = CarbonImmutable::parse($record->created_at);
        $approvalId = DB::table('approval_requests')->where('request_type', $type)->where('request_id', $requestId)->value('id');
        DB::table('approval_requests')->where('id', $approvalId)->update(['created_at' => $asked]);
        foreach (DB::table('approval_actions')->where('approval_request_id', $approvalId)->orderBy('step_order')->pluck('step_order', 'id') as $id => $step) {
            DB::table('approval_actions')->where('id', $id)->update(['acted_at' => min(now()->toImmutable(), $asked->addMinutes($step * 95))]);
        }
    }

    /** A scribble standing in for the signature on the cash advance print-out. */
    private function signature(Employee $employee, string $requestNumber): string
    {
        $image = imagecreatetruecolor(360, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagesetthickness($image, 3);
        $ink = imagecolorallocate($image, 20, 27, 58);
        $seed = crc32($employee->employee_number);
        [$x, $y] = [24, 70];
        for ($step = 0; $step < 26; $step++) {
            $nextX = $x + 9 + ($seed >> $step) % 6;
            $nextY = 40 + (int) (34 * sin(($step + $seed % 7) * 1.3)) + ($step % 3) * 6;
            imageline($image, $x, $y, $nextX, $nextY, $ink);
            [$x, $y] = [$nextX, $nextY];
        }
        imageline($image, 30, 96, min(330, $x + 10), 92, $ink);
        ob_start();
        imagepng($image);
        $path = "hris/cash_advance/{$employee->employee_number}/{$requestNumber}-ttd.png";
        Storage::disk('local')->put($path, (string) ob_get_clean());
        $this->made['files'][] = $path;

        return $path;
    }

    /** @return array<string, true> dates covered by approved leave or a permit */
    private function awayDates(Employee $employee): array
    {
        $ranges = DB::table('leave_requests')->where('employee_id', $employee->id)->where('status', 'approved')->get(['start_date as starts', 'end_date as ends'])
            ->concat(DB::table('permit_requests')->where('employee_id', $employee->id)->where('status', 'approved')->get(['starts_at as starts', 'ends_at as ends']));
        $dates = [];
        foreach ($ranges as $range) {
            for ($date = CarbonImmutable::parse($range->starts)->startOfDay(); $date->toDateString() <= substr($range->ends, 0, 10); $date = $date->addDay()) {
                $dates[$date->toDateString()] = true;
            }
        }

        return $dates;
    }
}
