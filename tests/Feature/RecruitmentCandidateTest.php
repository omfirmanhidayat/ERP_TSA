<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\RecruitmentCandidate;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\Branding;
use App\Services\ImageCompressor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $this->get(route('hris.guide'))->assertOk()->assertSee('Periksa calon karyawan')->assertSee(route('hris.recruitment.index'));
        $this->get(route('hris.recruitment.show', $candidate))->assertOk()->assertSee('Komunikasi')->assertSee('Buka di Google Drive')->assertDontSee('Link CV');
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

    public function test_the_applicant_files_are_kept_shown_and_used_for_the_new_employee(): void
    {
        Storage::fake('local');
        $key = $this->key();
        $image = UploadedFile::fake()->image('foto.jpg', 600, 800);
        $photo = base64_encode(file_get_contents($image->getRealPath()));
        $pdf = base64_encode("%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
        $files = ['foto' => ['name' => 'Foto_REC.jpg', 'mime' => 'image/jpeg', 'data' => $photo], 'cv' => ['name' => 'CV_REC.pdf', 'mime' => 'application/pdf', 'data' => $pdf],
            'ktp' => ['name' => 'KTP.exe', 'mime' => 'image/png', 'data' => base64_encode('MZ not a picture')]];

        $this->postJson('/api/recruitment/candidates', $this->applicant(['files' => $files]), ['Authorization' => 'Bearer '.$key])
            ->assertCreated()->assertJson(['files' => 2]);
        $candidate = RecruitmentCandidate::sole();
        $this->assertTrue($candidate->isImage('foto'));
        $this->assertSame('application/pdf', $candidate->document('cv')['mime']);
        $this->assertNull($candidate->document('ktp'));

        $this->actingAs($this->hr)->get(route('hris.recruitment.show', $candidate))->assertOk()
            ->assertSee(route('hris.recruitment.document', [$candidate, 'cv']))->assertSee('<iframe', false)->assertSee('KTP belum dikirim dari Rekrutmen.');
        $this->get(route('hris.recruitment.document', [$candidate, 'cv']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename=rina-marlina-CV_REC.pdf');
        $this->get(route('hris.recruitment.document', [$candidate, 'ktp']))->assertNotFound();
        auth()->logout();

        $candidate->update(['status' => 'dismissed']);
        $this->postJson('/api/recruitment/candidates', $this->applicant(['refresh' => true, 'files' => ['ktp' => ['name' => 'KTP.png', 'mime' => 'image/png', 'data' => $photo]]]), ['Authorization' => 'Bearer '.$key])
            ->assertOk()->assertJson(['status' => 'dismissed', 'files' => 1]);
        $this->assertTrue($candidate->fresh()->isImage('ktp'));
        $this->postJson('/api/recruitment/candidates', $this->applicant(['application_id' => 'REC-DIHAPUS', 'refresh' => true]), ['Authorization' => 'Bearer '.$key])
            ->assertOk()->assertJson(['status' => 'missing']);
        $this->assertSame(1, RecruitmentCandidate::count());

        $candidate->update(['status' => 'new']);
        $this->actingAs($this->hr)->post(route('hris.employees.store'), $this->employee(['recruitment_candidate_id' => $candidate->id]))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'TSA-0199')->firstOrFail();
        $this->assertNotNull($employee->photo_path);
        Storage::disk('local')->assertExists($employee->photo_path);
        $this->get(route('hris.employees.show', $employee))->assertSee('Berkas lamaran');
    }

    public function test_hr_can_delete_a_candidate_with_their_files(): void
    {
        Storage::fake('local');
        $candidate = RecruitmentCandidate::create(['application_id' => 'REC-3', 'full_name' => 'Sari', 'received_at' => now()]);
        $candidate->storeDocument('cv', "%PDF-1.4\n%%EOF\n", 'CV.pdf', app(ImageCompressor::class));
        $candidate->save();
        $path = $candidate->document('cv')['path'];

        $this->actingAs(User::factory()->create())->delete(route('hris.recruitment.destroy', $candidate))->assertForbidden();
        $this->actingAs($this->hr)->get(route('hris.recruitment.index'))->assertSee(route('hris.recruitment.destroy', $candidate));
        $this->delete(route('hris.recruitment.destroy', $candidate))->assertRedirect(route('hris.recruitment.index', ['status' => 'new']));
        $this->assertModelMissing($candidate);
        Storage::disk('local')->assertMissing($path);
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
