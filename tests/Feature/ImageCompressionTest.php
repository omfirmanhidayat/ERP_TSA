<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\ImageCompressor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageCompressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_big_photos_are_shrunk_and_saved_as_jpeg(): void
    {
        $photo = UploadedFile::fake()->image('wajah.png', 2000, 1200);
        $path = app(ImageCompressor::class)->store($photo, 'attendance/uji');

        $this->assertStringEndsWith('.jpg', $path);
        [$width, $height, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([ImageCompressor::MAX_SIDE, 960, IMAGETYPE_JPEG], [$width, $height, $type]);
    }

    public function test_signatures_stay_transparent_and_documents_stay_untouched(): void
    {
        $canvas = imagecreatetruecolor(400, 120);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imageline($canvas, 10, 60, 390, 60, imagecolorallocate($canvas, 0, 0, 0));
        ob_start();
        imagepng($canvas);
        $png = (string) ob_get_clean();

        $path = app(ImageCompressor::class)->put($png, 'hris/signatures/uji', 'png', keepTransparency: true);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring(Storage::disk('local')->get($path))[2]);

        $pdf = UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n% surat dokter\n%%EOF");
        $stored = app(ImageCompressor::class)->store($pdf, 'hris/leave/uji');
        $this->assertStringEndsWith('.pdf', $stored);
        $this->assertSame("%PDF-1.4\n% surat dokter\n%%EOF", Storage::disk('local')->get($stored));
    }

    public function test_leave_attachments_from_the_app_are_compressed(): void
    {
        $this->seed(DemoSeeder::class);
        $token = $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Uji'])->assertOk()->json('access_token');
        $attachment = UploadedFile::fake()->image('surat.jpg', 1800, 2400);

        $this->call('POST', '/api/mobile/leave-requests', [
            'leave_type_id' => DB::table('leave_types')->where('code', 'SICK')->value('id'), 'start_date' => '2026-12-16', 'end_date' => '2026-12-16', 'reason' => 'Demam',
        ], [], ['attachment' => $attachment], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'])->assertCreated();

        $path = DB::table('leave_requests')->where('start_date', '2026-12-16')->value('attachment_path');
        $this->assertSame([1200, ImageCompressor::MAX_SIDE], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2));
    }

    public function test_employees_and_hr_set_profile_photos_that_only_allowed_people_see(): void
    {
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $other = User::where('username', 'warehouse.demo')->firstOrFail();

        $this->actingAs($employee->user)->post(route('account.photo.update'), ['photo' => UploadedFile::fake()->image('saya.jpg', 1500, 1500)])->assertSessionHasNoErrors();
        $first = $employee->fresh()->photo_path;
        $this->assertSame([800, 800], array_slice(getimagesizefromstring(Storage::disk('local')->get($first)), 0, 2));
        $this->assertSame('Mengganti foto profil', DB::table('activity_logs')->latest('id')->value('description'));
        $this->get(route('employees.photo', $employee))->assertOk();
        $this->actingAs($other)->get(route('employees.photo', $employee))->assertForbidden();
        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail())->get(route('employees.photo', $employee))->assertOk();
        $this->actingAs($employee->user)->post(route('account.photo.update'), ['photo' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('photo');

        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $this->get(route('hris.employees.edit', $employee))->assertOk()->assertSee('name="photo"', false);
        $data = ['employee_number' => $employee->employee_number, 'full_name' => $employee->full_name, 'position_id' => $employee->position_id,
            'organizational_unit_id' => $employee->organizational_unit_id, 'employment_type' => $employee->employment_type, 'employment_status' => 'active',
            'join_date' => $employee->join_date->toDateString(), 'end_date' => $employee->end_date?->toDateString(), 'photo' => UploadedFile::fake()->image('baru.png', 600, 900)];
        $this->put(route('hris.employees.update', $employee), $data)->assertSessionHasNoErrors();

        $this->assertNotSame($first, $employee->fresh()->photo_path);
        Storage::disk('local')->assertMissing($first);
        $this->get(route('report.structure.employees'))->assertOk();
        $this->actingAs(User::where('username', 'finance.demo')->firstOrFail())->get(route('employees.photo', $employee))->assertForbidden();
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
        $this->get(route('hris.employees.show', $employee))->assertOk()->assertSee(route('employees.photo', ['employee' => $employee->id]), false);
    }
}
