<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\RecruitmentCandidate;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\Branding;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecruitmentCandidateTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $this->hr = User::where('username', 'hr.demo')->firstOrFail();
    }

    public function test_an_accepted_applicant_arrives_from_recruitment_and_becomes_an_employee(): void
    {
        $key = $this->key();
        $this->postJson('/api/recruitment/candidates', $this->applicant(), ['Authorization' => 'Bearer '.$key])
            ->assertCreated()->assertJson(['ok' => true, 'status' => 'new']);
        $this->postJson('/api/recruitment/candidates', $this->applicant(['phone' => '0812 3456 7891']), ['Authorization' => 'Bearer '.$key])
            ->assertOk()->assertJson(['message' => 'Data calon karyawan diperbarui.']);
        $candidate = RecruitmentCandidate::sole();
        $this->assertSame('0812 3456 7891', $candidate->phone);
        $this->assertTrue($this->hr->notifications()->where('data->title', 'Calon karyawan baru')->exists());

        $this->actingAs($this->hr)->get(route('hris.recruitment.index'))->assertOk()->assertSee('Rina Marlina')->assertSee('Teknisi FO');
        $this->get(route('hris.recruitment.show', $candidate))->assertOk()->assertSee('Komunikasi')->assertSee('Buka di Google Drive');
        $this->get(route('hris.employees.create', ['candidate' => $candidate->id]))->assertOk()
            ->assertSee('value="Rina Marlina"', false)->assertSee('value="3275010101900001"', false)->assertSee('value="081234567891"', false)
            ->assertSee('name="recruitment_candidate_id" value="'.$candidate->id.'"', false);

        $this->post(route('hris.employees.store'), $this->employee(['recruitment_candidate_id' => $candidate->id]))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'TSA-0199')->firstOrFail();
        $this->assertSame('hired', $candidate->fresh()->status);
        $this->assertSame($employee->id, $candidate->fresh()->employee_id);

        $this->postJson('/api/recruitment/candidates', $this->applicant(), ['Authorization' => 'Bearer '.$key])
            ->assertOk()->assertJson(['status' => 'hired']);
        $this->post(route('hris.employees.store'), $this->employee(['employee_number' => 'TSA-0200', 'identity_number' => '3275999900000200', 'recruitment_candidate_id' => $candidate->id]))
            ->assertSessionHasErrors('recruitment_candidate_id');
    }

    public function test_a_candidate_can_be_set_aside_and_brought_back(): void
    {
        $candidate = RecruitmentCandidate::create(['application_id' => 'REC-2', 'full_name' => 'Budi', 'received_at' => now()]);

        $this->actingAs($this->hr)->post(route('hris.recruitment.dismiss', $candidate))->assertRedirect();
        $this->assertSame('dismissed', $candidate->fresh()->status);
        $this->post(route('hris.recruitment.restore', $candidate))->assertRedirect();
        $this->assertSame('new', $candidate->fresh()->status);
    }

    public function test_the_api_needs_the_current_key_and_the_page_needs_hr_access(): void
    {
        $this->postJson('/api/recruitment/candidates', $this->applicant())->assertUnauthorized();
        $old = $this->key();
        $new = $this->key();
        $this->postJson('/api/recruitment/candidates', $this->applicant(), ['Authorization' => 'Bearer '.$old])->assertUnauthorized();
        $this->postJson('/api/recruitment/candidates', ['full_name' => 'Tanpa ID'], ['Authorization' => 'Bearer '.$new])->assertUnprocessable();
        $this->assertSame(0, RecruitmentCandidate::count());

        $this->actingAs(User::factory()->create())->get(route('hris.recruitment.index'))->assertForbidden();
    }

    private function key(): string
    {
        $this->actingAs(User::where('username', 'super.admin')->first() ?? tap(User::factory()->create())->assignRole('Super Admin'))
            ->post(route('hris.recruitment.key'))->assertSessionHas('recruitmentKey');
        $key = session('recruitmentKey');
        $this->assertSame(hash('sha256', $key), app(Branding::class)->get('recruitment_token_hash'));
        auth()->logout();

        return $key;
    }

    /** @return array<string, mixed> */
    private function applicant(array $changes = []): array
    {
        return [
            'application_id' => 'REC-20261212-001', 'full_name' => 'Rina Marlina', 'identity_number' => '3275010101900001',
            'birth_place' => 'Bekasi', 'birth_date' => '1990-01-01', 'gender' => 'Perempuan', 'phone' => '+62 812-3456-7891',
            'email' => 'Rina@Example.com', 'address' => 'Jl. Melati No. 3, Bekasi', 'vacancy' => 'Teknisi FO', 'placement' => 'Bekasi',
            'ready_to_join' => 'Segera', 'details' => ['Keahlian' => 'Komunikasi', 'Link CV' => 'https://drive.google.com/file/d/abc/view'],
            ...$changes,
        ];
    }

    /** @return array<string, mixed> */
    private function employee(array $changes = []): array
    {
        $position = Position::where('code', 'ADM-WH')->firstOrFail();

        return [
            'employee_number' => 'TSA-0199', 'full_name' => 'Rina Marlina', 'position_id' => $position->id, 'employment_type' => 'permanent', 'employment_status' => 'active',
            'manager_id' => Employee::where('position_id', $position->parent_id)->where('employment_status', 'active')->value('id'),
            'organizational_unit_id' => $position->organizational_unit_id ?? DB::table('organizational_units')->value('id'),
            'work_shift_id' => DB::table('work_shifts')->value('id'), 'work_site_ids' => [WorkSite::where('is_active', true)->value('id')],
            'identity_number' => '3275010101900001', 'bank_name' => 'BCA', 'bank_account_number' => '1234567899', 'bank_account_name' => 'Rina Marlina',
            'join_date' => today()->toDateString(),
            ...$changes,
        ];
    }
}
