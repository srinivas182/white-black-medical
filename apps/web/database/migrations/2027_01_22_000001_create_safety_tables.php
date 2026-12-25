<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array INSIDE = ['look_flags', 'incidents', 'incident_steps', 'incident_lines', 'work_papers'];

    public function up(): void
    {
        Schema::create('look_flags', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->uuid('patient_id')->nullable()->comment('Null: about many files');
            $table->date('day');
            $table->unsignedInteger('looks');
            $table->jsonb('reasons');
            $table->string('state', 10)->default('open')->comment('open, fine or incident');
            $table->text('note')->nullable()->comment('Locked');
            $table->uuid('checked_by')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampsTz();
            $table->index(['centre_id', 'state', 'day']);
        });
        DB::statement('create unique index one_flag_a_day on look_flags (centre_id, staff_member_id, patient_id, day) nulls not distinct');

        Schema::create('incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->string('kind', 10);
            $table->string('harm', 10)->comment('What the reporter chose');
            $table->unsignedSmallInteger('level')->comment('1 is the worst');
            $table->text('words')->comment('Locked');
            $table->text('place')->comment('Locked');
            $table->date('day');
            $table->uuid('patient_id')->nullable();
            $table->uuid('reported_by')->nullable()->comment('Null: without a name. Then it is not kept anywhere');
            $table->string('stage', 10)->default('open');
            $table->text('learned')->nullable()->comment('Locked');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'stage']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        Schema::create('incident_steps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('incident_id');
            $table->string('key', 20)->nullable()->comment('Null: written by the centre');
            $table->text('title')->nullable()->comment('Locked, for own steps');
            $table->timestampTz('due_at');
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->text('note')->nullable()->comment('Locked');
            $table->timestampsTz();
            $table->foreign(['centre_id', 'incident_id'])->references(['centre_id', 'id'])->on('incidents')->restrictOnDelete();
            $table->index(['centre_id', 'incident_id']);
        });

        Schema::create('incident_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('incident_id');
            $table->uuid('staff_member_id')->nullable();
            $table->text('text')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'incident_id'])->references(['centre_id', 'id'])->on('incidents')->restrictOnDelete();
            $table->index(['centre_id', 'incident_id', 'id']);
        });

        Schema::create('work_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id')->nullable()->comment('Null: of the centre itself');
            $table->string('kind', 20);
            $table->string('title', 120)->nullable()->comment('For another paper');
            $table->text('number')->comment('Locked');
            $table->date('ends_on');
            $table->unsignedSmallInteger('reminded')->nullable();
            $table->boolean('gone')->default(false)->comment('Taken off the list');
            $table->timestampsTz();
            $table->index(['centre_id', 'ends_on']);
        });

        foreach (self::INSIDE as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        DB::statement('revoke update on incident_lines from bwm_app');

        // Between HQ or a vendor and centres. No patient is in here.
        Schema::create('safety_notices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs('start with 101')->unique();
            $table->string('kind', 10)->comment('recall, privacy or news');
            $table->foreignUuid('vendor_id')->nullable()->constrained('vendors')->restrictOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->string('product', 120)->nullable();
            $table->string('batch', 60)->nullable()->comment('Null: all of this product');
            $table->string('title', 160);
            $table->string('words', 1000);
            $table->string('todo', 500);
            $table->string('sender', 160);
            $table->timestampTz('created_at');
            $table->index(['product_id', 'kind']);
        });

        Schema::create('notice_centres', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('notice_id')->constrained('safety_notices')->restrictOnDelete();
            $table->uuid('for_centre_id');
            $table->unsignedInteger('bought')->nullable();
            $table->boolean('certain')->default(true)->comment('False: the order had no batch number');
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->unsignedInteger('found')->nullable()->comment('Put aside');
            $table->timestampsTz();
            $table->unique(['notice_id', 'for_centre_id']);
            $table->index(['for_centre_id', 'done_at']);
        });

        Schema::create('backups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('path', 200);
            $table->string('state', 8)->comment('made or failed');
            $table->string('reason', 300)->nullable();
            $table->unsignedBigInteger('bytes')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->jsonb('tables')->comment('How many rows each table had');
            $table->jsonb('files')->comment('Papers that the database knows, and that are missing on the disk');
            $table->timestampTz('created_at')->index();
        });

        Schema::create('restore_tests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('backup_id')->constrained('backups')->restrictOnDelete();
            $table->boolean('ok');
            $table->unsignedInteger('seconds');
            $table->jsonb('checks');
            $table->timestampTz('created_at')->index();
        });

        foreach (['safety_notices', 'backups', 'restore_tests'] as $table) {
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        DB::statement('revoke delete, truncate on notice_centres from bwm_app');
    }

    public function down(): void
    {
        foreach (['restore_tests', 'backups', 'notice_centres', 'safety_notices', 'incident_lines', 'incident_steps', 'incidents', 'look_flags', 'work_papers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
