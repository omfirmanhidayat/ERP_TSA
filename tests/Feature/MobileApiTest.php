<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Notifications\AppNotice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $tokens = [];

    /** @var array<string, array<string, string>> */
    private array $payslipKeys = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-05 10:00:00');
        $this->seed(DemoSeeder::class);
    }

    public function test_login_tells_the_app_what_each_role_may_open(): void
    {
        $flags = fn (string $user) => $this->api($user, 'GET', '/me')->assertOk()->json('data');

        $this->assertSame(['Karyawan', true, false], array_values(array_intersect_key($flags('karyawan.demo'), array_flip(['role', 'has_employee', 'sees_team']))));
        $this->assertSame(['Atasan', true, true], array_values(array_intersect_key($flags('atasan.demo'), array_flip(['role', 'has_employee', 'sees_team']))));
        $this->assertSame(['Super Admin', false, true], array_values(array_intersect_key($flags('admin.demo'), array_flip(['role', 'has_employee', 'sees_team']))));
        $this->postJson('/api/mobile/login', ['username' => 'hr.demo', 'password' => 'salah'])->assertUnprocessable();
    }

    public function test_employee_sees_own_month_and_today(): void
    {
        $this->api('karyawan.demo', 'GET', '/attendance/today')->assertOk()->assertJsonPath('data.status', 'waiting')->assertJsonPath('shift.starts', '08:00')->assertJsonPath('work_sites.0.radius', 200);
        $month = $this->api('karyawan.demo', 'GET', '/attendance?month=2026-11')->assertOk()->json();
        $this->assertSame('2026-10-21', $month['from']);
        $this->assertSame('2026-11-20', $month['to']);
        $this->assertSame('21 Okt – 20 Nov 2026', $month['title']);
        $this->assertCount(31, $month['data']);
        $this->actingAs(User::where('username', 'karyawan.demo')->firstOrFail())
            ->get(route('hris.me', ['month' => '2026-11']))
            ->assertOk()
            ->assertSee('Periode 21–20: 21 Okt – 20 Nov 2026');
        $this->api('admin.demo', 'GET', '/attendance/today')->assertForbidden();
    }

    public function test_home_shows_what_the_role_may_see(): void
    {
        $mine = $this->api('karyawan.demo', 'GET', '/home')->assertOk()->assertJsonPath('team', null)->assertJsonPath('attendance.data.status', 'waiting')->json('mine');
        $this->assertCount(7, $mine['week']);
        $this->assertEquals(12, $mine['leave']['quota']);

        $team = $this->api('atasan.demo', 'GET', '/home')->assertOk()->json('team');
        $this->assertSame($team['scheduled'], $team['present'] + $team['late'] + $team['away'] + $team['waiting'] + $team['absent']);
        $everyone = $this->api('admin.demo', 'GET', '/home')->assertOk()->assertJsonPath('mine', null)->assertJsonPath('attendance', null)->json('team');
        $this->assertGreaterThan($team['scheduled'], $everyone['scheduled']);
        $this->assertCount(7, $everyone['trend']);
    }

    public function test_request_shows_its_layers_and_pay(): void
    {
        $rows = collect($this->api('karyawan.demo', 'GET', '/requests')->json('data'));
        $advance = $rows->firstWhere('type', 'cash_advance');
        $this->assertSame(['approved', 'approved', 'approved'], array_column($advance['trail'], 'state'));
        $rule = collect($this->api('karyawan.demo', 'GET', '/reference-lists')->json('permit_types'))->firstWhere('name', 'Menikah')['pay'];
        $this->assertSame('Dibayar paling banyak 3 hari setiap pengajuan', $rule);
    }

    public function test_leave_is_counted_in_working_days_and_checked_against_the_balance(): void
    {
        $annual = DB::table('leave_types')->where('code', 'ANNUAL')->value('id');
        $sick = DB::table('leave_types')->where('code', 'SICK')->value('id');
        $leave = fn (string $from, string $to, array $more = []) => $this->api('karyawan.demo', 'POST', '/leave-requests', ['leave_type_id' => $annual, 'start_date' => $from, 'end_date' => $to, 'reason' => 'Acara keluarga', ...$more]);

        $leave('2026-12-10', '2026-12-14')->assertCreated();
        $this->assertEquals(4, DB::table('leave_requests')->where('start_date', '2026-12-10')->value('requested_days'), 'Minggu tidak dihitung');
        $leave('2026-12-11', '2026-12-11')->assertJsonValidationErrors('start_date');
        $leave('2026-12-13', '2026-12-13')->assertJsonValidationErrors('start_date');
        $leave('2026-12-15', '2026-12-28')->assertJsonValidationErrors('end_date');
        $leave('2026-12-16', '2026-12-16', ['leave_type_id' => $sick])->assertJsonValidationErrors('attachment');
        $leave('2026-12-16', '2026-12-16', ['leave_type_id' => $sick, 'attachment' => UploadedFile::fake()->image('surat.jpg')])->assertCreated();

        $mine = $this->api('karyawan.demo', 'GET', '/requests')->assertOk();
        $row = collect($mine->json('data'))->firstWhere('detail', '10 Des – 14 Des 2026, 4 hari kerja');
        $this->assertSame(['pending', 'Rudi Hartono'], [$row['status'], $row['waiting_for']]);
        $this->api('atasan.demo', 'DELETE', "/requests/leave/{$row['id']}")->assertNotFound();
        $this->api('karyawan.demo', 'DELETE', "/requests/leave/{$row['id']}")->assertOk();
        $leave('2026-12-11', '2026-12-11')->assertCreated();
    }

    public function test_cash_advance_signed_on_the_phone_is_taken_from_the_next_payslip(): void
    {
        $quote = $this->api('karyawan.demo', 'GET', '/cash-advance/quote')->assertOk()->json();
        $this->assertSame(['prorated', 10.0, false], [$quote['basis'], (float) $quote['fee_percent'], $quote['allow_installments']]);
        $this->api('karyawan.demo', 'POST', '/cash-advance-requests', ['amount' => 300_000, 'reason' => 'Ganti ban motor'])->assertJsonValidationErrors(['terms_accepted', 'signature']);
        $ask = fn () => $this->api('karyawan.demo', 'POST', '/cash-advance-requests', [
            'amount' => 300_000, 'reason' => 'Ganti ban motor', 'terms_accepted' => '1', 'signature' => UploadedFile::fake()->image('ttd.png', 300, 100),
        ]);
        $ask()->assertCreated();
        $ask()->assertJsonValidationErrors('amount');
        $row = DB::table('cash_advance_requests')->where('reason', 'Ganti ban motor')->first();
        $this->assertEquals([30_000, 270_000, 1], [$row->admin_fee, $row->disbursed_amount, $row->repayment_installments]);
        Storage::disk('local')->assertExists($row->signature_path);

        $approval = collect($this->api('atasan.demo', 'GET', '/approvals')->json('data'))->first(fn (array $item) => $item['request_type'] === 'cash_advance' && $item['employee'] === 'Andi Saputra');
        $this->assertSame([1, 3], [$approval['layer'], $approval['layers']]);
        $act = fn (string $username, string $action) => $this->api($username, 'POST', "/approvals/{$approval['id']}/action", ['action' => $action]);
        $act('hr.demo', 'approved')->assertForbidden();
        $act('atasan.demo', 'rejected')->assertJsonValidationErrors('comments');
        $act('atasan.demo', 'approved')->assertOk()->assertJsonPath('status', 'pending');
        $act('hr.demo', 'approved')->assertOk()->assertJsonPath('status', 'pending');
        $act('bambang.suryanto', 'approved')->assertOk()->assertJsonPath('status', 'approved');

        $this->assertEquals([300_000], DB::table('cash_advance_repayments')->where('cash_advance_request_id', $approval['request_id'])->orderBy('id')->pluck('amount')->all());
        $facts = collect($this->api('karyawan.demo', 'GET', '/requests')->json('data'))->firstWhere('id', $approval['request_id'])['facts'];
        $this->assertSame(['Nominal kasbon', 'Biaya admin 10%', 'Diterima', 'Potong gaji'], array_column($facts, 'label'));
    }

    public function test_leaders_approve_directly_from_the_phone(): void
    {
        $this->api('karyawan.demo', 'POST', '/cash-advance-requests', [
            'amount' => 300_000, 'reason' => 'Ganti ban motor', 'terms_accepted' => '1', 'signature' => UploadedFile::fake()->image('ttd.png', 300, 100),
        ])->assertCreated();
        $find = fn (string $username) => collect($this->api($username, 'GET', '/approvals')->json('data'))->first(fn (array $item) => $item['request_type'] === 'cash_advance' && $item['employee'] === 'Andi Saputra');
        $this->assertFalse($find('atasan.demo')['direct']);
        $approval = $find('admin.demo');
        $this->assertSame([true, 'Rudi Hartono', 1, 3], [$approval['direct'], $approval['waiting_for'], $approval['layer'], $approval['layers']]);
        $this->assertTrue($this->api('admin.demo', 'GET', '/me')->json('data.approves_directly'));
        $this->assertFalse($this->api('karyawan.demo', 'GET', '/me')->json('data.approves_directly'));

        $this->api('finance.demo', 'POST', "/approvals/{$approval['id']}/action", ['action' => 'approved'])->assertForbidden();
        $this->api('admin.demo', 'POST', "/approvals/{$approval['id']}/action", ['action' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertSame('approved', DB::table('cash_advance_requests')->where('id', $approval['request_id'])->value('status'));
        $this->assertNull($find('atasan.demo'));
    }

    public function test_employee_asks_the_warehouse_for_equipment_from_the_phone(): void
    {
        $mine = $this->api('karyawan.demo', 'GET', '/assets')->assertOk();
        $this->assertContains('Motor operasional', array_column($mine->json('data'), 'name'));
        $item = collect($mine->json('items'))->firstWhere('name', 'Optical power meter');
        $this->assertNotContains('OTDR', array_column($mine->json('items'), 'name'));

        $this->api('karyawan.demo', 'POST', '/asset-requests', ['asset_item_id' => $item['id'], 'quantity' => 1])->assertJsonValidationErrors('reason');
        $this->api('karyawan.demo', 'POST', '/asset-requests', ['asset_item_id' => $item['id'], 'quantity' => 1, 'reason' => 'Power meter lama rusak'])
            ->assertCreated()->assertJsonPath('status', 'pending');
        $request = collect($this->api('karyawan.demo', 'GET', '/requests')->json('data'))->firstWhere('type', 'asset');
        $this->assertSame('Optical power meter', $request['title']);

        $this->assertSame([], collect($this->api('atasan.demo', 'GET', '/approvals')->json('data'))->where('request_type', 'asset')->values()->all());
        $approval = collect($this->api('warehouse.demo', 'GET', '/approvals')->json('data'))->firstWhere('request_id', $request['id']);
        $this->assertSame('asset', $approval['request_type']);

        $this->api('karyawan.demo', 'DELETE', '/requests/asset/'.$request['id'])->assertOk();
        $this->assertSame('cancelled', DB::table('asset_requests')->find($request['id'])->status);
    }

    public function test_permit_and_overtime_follow_the_schedule(): void
    {
        $permit = DB::table('permit_types')->where('code', 'PERSONAL')->value('id');
        $this->api('karyawan.demo', 'POST', '/permit-requests', ['permit_type_id' => $permit, 'starts_at' => '2026-12-08 08:00', 'ends_at' => '2026-12-08 12:00', 'reason' => 'Ke bank'])->assertCreated();

        $overtime = fn (string $date, float $hours) => $this->api('karyawan.demo', 'POST', '/overtime-requests', ['work_date' => $date, 'hours' => $hours, 'reason' => 'Gangguan jaringan']);
        $overtime('2026-12-04', 5)->assertJsonValidationErrors('hours');
        $overtime('2026-12-04', 3)->assertCreated();
        $overtime('2026-11-29', 8)->assertCreated();
        $this->assertSame(['rest_day_6_day', 'weekday'], DB::table('overtime_records')->where('reason', 'Gangguan jaringan')->orderBy('work_date')->pluck('day_type')->all());
    }

    public function test_supervisor_sees_the_team_and_decides_corrections(): void
    {
        $team = $this->api('atasan.demo', 'GET', '/team')->assertOk()->json('data');
        $this->assertContains('Andi Saputra', array_column($team, 'name'));
        $this->assertNotContains('Lestari Handayani', array_column($team, 'name'));
        $this->assertCount(34, $this->api('hr.demo', 'GET', '/team')->json('data'));
        $this->api('karyawan.demo', 'GET', '/team')->assertForbidden();

        $this->api('karyawan.demo', 'POST', '/corrections', ['work_date' => '2026-12-04', 'check_in_time' => '08:00', 'check_out_time' => '16:30', 'reason' => 'Lupa absen pulang'])->assertCreated();
        $correction = AttendanceCorrection::where('status', 'pending')->where('reason', 'Lupa absen pulang')->sole();
        $this->api('karyawan.demo', 'POST', "/corrections/{$correction->id}/action", ['action' => 'approved'])->assertForbidden();
        $this->api('atasan.demo', 'POST', "/corrections/{$correction->id}/action", ['action' => 'approved'])->assertOk();
        $this->assertSame('16:30', $correction->employee->attendance()->whereDate('work_date', '2026-12-04')->sole()->check_out_at->format('H:i'));
    }

    public function test_payslips_open_with_the_birth_date(): void
    {
        $this->api('karyawan.demo', 'GET', '/payslips')->assertStatus(423);
        $this->api('karyawan.demo', 'POST', '/payslips/unlock', ['birth_date' => '1900-01-01'])->assertUnprocessable()->assertJsonPath('errors.birth_date.0', 'Tanggal lahir tidak cocok.');
        $birth = Employee::where('employee_number', 'TSA-0012')->value('birth_date')->toDateString();
        $key = $this->api('karyawan.demo', 'POST', '/payslips/unlock', ['birth_date' => $birth])->assertOk()->json('key');
        $this->api('karyawan.demo', 'GET', '/payslips', headers: ['HTTP_X_PAYSLIP_KEY' => $key])->assertOk();
        $this->api('atasan.demo', 'GET', '/payslips', headers: ['HTTP_X_PAYSLIP_KEY' => $key])->assertStatus(423);
        $this->travel(11)->minutes();
        $this->api('karyawan.demo', 'GET', '/payslips', headers: ['HTTP_X_PAYSLIP_KEY' => $key])->assertStatus(423);
    }

    public function test_payslips_are_own_and_paid_only(): void
    {
        $this->unlockPayslips('karyawan.demo', 'TSA-0012');
        $list = $this->api('karyawan.demo', 'GET', '/payslips')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'November 2026')->json('data');
        $slip = $this->api('karyawan.demo', 'GET', "/payslips/{$list[0]['id']}")->assertOk()->json('data');
        $this->assertEquals($slip['net'], array_sum(array_column($slip['earnings'], 'amount')) - array_sum(array_column($slip['deductions'], 'amount')));

        $other = PayrollPeriod::where('period_code', '2026-11')->sole()->items()->where('employee_id', Employee::where('employee_number', 'TSA-0001')->value('id'))->value('id');
        $this->api('karyawan.demo', 'GET', "/payslips/{$other}")->assertNotFound();
    }

    public function test_the_warehouse_hears_about_a_request_and_the_employee_hears_the_answer(): void
    {
        $item = collect($this->api('karyawan.demo', 'GET', '/assets')->json('items'))->firstWhere('name', 'Optical power meter');
        $this->api('karyawan.demo', 'POST', '/asset-requests', ['asset_item_id' => $item['id'], 'quantity' => 1, 'reason' => 'Power meter lama rusak'])->assertCreated();

        $inbox = $this->api('warehouse.demo', 'GET', '/notifications')->assertOk();
        $this->assertSame('approvals', collect($inbox->json('data'))->firstWhere('title', 'Perlu persetujuan: permintaan aset')['target']);
        $this->assertGreaterThan(0, $inbox->json('unread'));

        $approval = collect($this->api('warehouse.demo', 'GET', '/approvals')->json('data'))->where('request_type', 'asset')->sortByDesc('request_id')->first();
        $this->api('warehouse.demo', 'POST', "/approvals/{$approval['id']}/action", ['action' => 'approved'])->assertOk();
        $mine = collect($this->api('karyawan.demo', 'GET', '/notifications')->json('data'))->firstWhere('title', 'Permintaan aset disetujui');
        $this->assertSame(['Permintaan aset disetujui', 'assets', false], [$mine['title'], $mine['target'], $mine['read']]);

        $this->api('karyawan.demo', 'POST', '/notifications/read', ['ids' => [$mine['id']]])->assertOk();
        $this->assertTrue(collect($this->api('karyawan.demo', 'GET', '/notifications')->json('data'))->firstWhere('id', $mine['id'])['read']);
    }

    public function test_notifications_can_be_deleted_one_by_one_or_all_at_once(): void
    {
        $karyawan = User::where('username', 'karyawan.demo')->sole();
        $karyawan->notify(new AppNotice('Pertama', 'Isi pertama', 'home', '/'));
        $karyawan->notify(new AppNotice('Kedua', 'Isi kedua', 'home', '/'));
        $karyawan->notify(new AppNotice('Ketiga', 'Isi ketiga', 'home', '/'));
        $hr = User::where('username', 'hr.demo')->sole();
        $hr->notify(new AppNotice('Milik HR', 'Bukan untuk karyawan', 'home', '/'));
        $first = $karyawan->notifications()->where('data->title', 'Pertama')->value('id');

        $this->api('karyawan.demo', 'DELETE', "/notifications/{$first}")->assertOk()->assertJsonPath('unread', $karyawan->unreadNotifications()->count());
        $this->assertNull($karyawan->notifications()->find($first));
        $titles = array_column($this->api('karyawan.demo', 'GET', '/notifications')->json('data'), 'title');
        $this->assertNotContains('Pertama', $titles);
        $this->assertContains('Kedua', $titles);

        $theirs = $hr->notifications()->value('id');
        $this->api('karyawan.demo', 'DELETE', "/notifications/{$theirs}")->assertNotFound();

        $hrCount = $hr->notifications()->count();
        $this->api('karyawan.demo', 'DELETE', '/notifications')->assertOk()->assertJsonPath('unread', 0);
        $this->assertSame(0, $karyawan->notifications()->count());
        $this->assertSame($hrCount, $hr->notifications()->count());
    }

    public function test_asset_pages_follow_the_role(): void
    {
        $this->api('admin.demo', 'GET', '/me')->assertJsonPath('data.sees_assets', true)->assertJsonPath('data.manages_assets', true);
        $this->api('finance.demo', 'GET', '/me')->assertJsonPath('data.role', 'Finance')->assertJsonPath('data.manages_assets', false);
        $this->api('karyawan.demo', 'GET', '/me')->assertJsonPath('data.sees_assets', false);

        $overview = $this->api('admin.demo', 'GET', '/asset-overview')->assertOk();
        $this->assertContains('Ponsel operasional', array_column($overview->json('available'), 'item'));
        $list = $this->api('warehouse.demo', 'GET', '/asset-list?q=ponsel')->assertOk()->json('data');
        $this->assertNotEmpty($list);
        $this->api('finance.demo', 'GET', '/asset-list/'.$list[0]['id'])->assertOk()->assertJsonPath('data.tag', $list[0]['tag']);
        $this->api('warehouse.demo', 'GET', '/asset-requests')->assertOk()->assertJsonCount(5, 'data');

        foreach (['/asset-overview', '/asset-list', '/asset-requests'] as $path) {
            $this->api('karyawan.demo', 'GET', $path)->assertForbidden();
        }
    }

    public function test_changing_the_password_on_the_phone_signs_out_other_devices(): void
    {
        $other = $this->token('karyawan.demo');
        $this->api('karyawan.demo', 'POST', '/password', ['current_password' => 'salah', 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])->assertJsonValidationErrors('current_password');
        $this->api('karyawan.demo', 'POST', '/password', ['current_password' => DemoSeeder::PASSWORD, 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertJsonValidationErrors('password');
        $this->api('karyawan.demo', 'POST', '/password', ['current_password' => DemoSeeder::PASSWORD, 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])->assertOk();

        $this->api('karyawan.demo', 'GET', '/me')->assertOk();
        $this->getJson('/api/mobile/me', ['Authorization' => 'Bearer '.$other])->assertUnauthorized();
        $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => 'BaruSekali1'])->assertOk();
    }

    /** @param array<string, mixed> $data */
    /** @param array<string, string> $headers */
    private function api(string $username, string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        $this->tokens[$username] ??= $this->token($username);

        return $this->call($method, '/api/mobile'.$path, $data, [], array_filter($data, fn ($value) => $value instanceof UploadedFile), [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->tokens[$username], 'HTTP_ACCEPT' => 'application/json', ...($this->payslipKeys[$username] ?? []), ...$headers,
        ]);
    }

    /** Type the birth date once so later payslip calls of this account carry the key. */
    private function unlockPayslips(string $username, string $employeeNumber): void
    {
        $birth = Employee::where('employee_number', $employeeNumber)->value('birth_date')->toDateString();
        $key = $this->api($username, 'POST', '/payslips/unlock', ['birth_date' => $birth])->assertOk()->json('key');
        $this->payslipKeys[$username] = ['HTTP_X_PAYSLIP_KEY' => $key];
    }

    private function token(string $username): string
    {
        $this->assertTrue(User::where('username', $username)->exists());

        return $this->postJson('/api/mobile/login', ['username' => $username, 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Uji'])->assertOk()->json('access_token');
    }
}
