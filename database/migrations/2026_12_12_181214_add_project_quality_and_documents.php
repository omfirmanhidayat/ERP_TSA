<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_opnames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->date('period_end');
            $table->string('status', 12)->default('draft');
            $table->string('notes', 500)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->date('approved_on')->nullable();
            $table->string('client_signer', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::create('project_opname_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_work_item_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reported_milli')->default(0);
            $table->unsignedBigInteger('verified_milli')->nullable();
            $table->unsignedBigInteger('approved_milli')->nullable();
            $table->unique(['project_opname_id', 'project_work_item_id'], 'project_opname_line_item_unique');
        });

        Schema::create('project_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('number', 60);
            $table->date('signed_on');
            $table->foreignId('project_opname_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('progress_percent')->nullable();
            $table->string('first_party', 120);
            $table->string('second_party', 120);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });

        Schema::create('project_qc_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->json('items');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('project_qc_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_qc_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_field_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_area_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->date('checked_on');
            $table->json('results');
            $table->string('status', 12);
            $table->string('rework_note', 500)->nullable();
            $table->date('rework_due')->nullable();
            $table->date('rework_done_on')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });

        foreach ([
            'Instalasi ODP' => ['Redaman output sesuai standar', 'Label ODP dan port terpasang', 'Box ODP tertutup rapat', 'Grounding terpasang', 'Kabel rapi dan terikat'],
            'Pasang baru pelanggan' => ['Redaman di ONT sesuai standar', 'Dropcore rapi dan terklem', 'ONT terdaftar dan online', 'Label di ODP dan rumah pelanggan', 'Foto instalasi lengkap'],
            'Tiang & kabel udara' => ['Tiang tegak dan tertanam sesuai kedalaman', 'Andongan kabel sesuai standar', 'Aksesori (clamp, bracket) lengkap', 'Slack kabel tersimpan rapi'],
        ] as $name => $items) {
            DB::table('project_qc_templates')->insert(['name' => $name, 'items' => json_encode($items), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('project_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('category', 16);
            $table->string('title', 160);
            $table->string('file_path');
            $table->string('file_name');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_documents');
        Schema::dropIfExists('project_qc_checks');
        Schema::dropIfExists('project_qc_templates');
        Schema::dropIfExists('project_acceptances');
        Schema::dropIfExists('project_opname_lines');
        Schema::dropIfExists('project_opnames');
    }
};
