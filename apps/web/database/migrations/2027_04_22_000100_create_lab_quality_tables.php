<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a laboratory repairs, with proof, and how each test is done here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_fixes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->string('kind', 10)->comment('correction, late, machine, sample or other');
            $table->uuid('test_id')->nullable();
            $table->uuid('result_id')->nullable();
            $table->uuid('machine_id')->nullable();
            $table->unsignedBigInteger('check_id')->nullable();
            $table->uuid('sample_id')->nullable();
            $table->text('title')->comment('Locked');
            $table->uuid('for_id');
            $table->date('due_on');
            $table->string('step', 6)->comment('open, doing, proof or closed');
            $table->string('cause', 10)->nullable()->comment('See causes in quality.json');
            $table->text('why')->nullable()->comment('Locked');
            $table->text('what')->nullable()->comment('Locked');
            $table->text('proof')->nullable()->comment('Locked');
            $table->timestampTz('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'step']);
        });
        // One thing is repaired once at a time.
        foreach (['result_id', 'check_id', 'sample_id'] as $about) {
            DB::statement("create unique index lab_fixes_one_{$about} on lab_fixes (centre_id, {$about}) where step <> 'closed' and {$about} is not null");
        }
        DB::statement('alter table lab_fixes add constraint lab_fixes_two_people check (closed_by is null or closed_by <> done_by)');

        Schema::create('lab_fix_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('fix_id');
            $table->text('words')->comment('Locked');
            $table->string('actor', 120);
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'fix_id'])->references(['centre_id', 'id'])->on('lab_fixes');
            $table->index(['centre_id', 'fix_id', 'id']);
        });

        Schema::create('lab_methods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 120);
            $table->jsonb('test_ids');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('lab_method_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('method_id');
            $table->unsignedInteger('number');
            $table->text('words')->nullable();
            $table->string('changed', 300)->nullable()->comment('What is new, for who read the one before');
            $table->unsignedInteger('pdf_bytes')->nullable();
            $table->string('pdf_print', 64)->nullable();
            $table->string('state', 7)->comment('draft, current or old');
            $table->uuid('made_by');
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'method_id', 'number']);
            $table->foreign(['centre_id', 'method_id'])->references(['centre_id', 'id'])->on('lab_methods');
        });
        foreach (['draft', 'current'] as $state) {
            DB::statement("create unique index lab_method_versions_one_{$state} on lab_method_versions (centre_id, method_id) where state = '{$state}'");
        }
        DB::statement('alter table lab_method_versions add constraint lab_method_versions_two_people check (approved_by is null or approved_by <> made_by)');

        Schema::create('lab_method_reads', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('version_id');
            $table->uuid('staff_member_id');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'version_id', 'staff_member_id']);
            $table->foreign(['centre_id', 'version_id'])->references(['centre_id', 'id'])->on('lab_method_versions');
        });

        array_map(app(CentreSeparation::class)->protect(...), ['lab_fixes', 'lab_fix_lines', 'lab_methods', 'lab_method_versions', 'lab_method_reads']);
        DB::statement('revoke delete, truncate on lab_fixes, lab_methods, lab_method_versions from bwm_app');
        DB::statement('revoke update, delete, truncate on lab_fix_lines, lab_method_reads from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['lab_method_reads', 'lab_method_versions', 'lab_methods', 'lab_fix_lines', 'lab_fixes']);
    }
};
