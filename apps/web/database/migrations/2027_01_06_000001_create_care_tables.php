<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vital_signs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('visit_id')->nullable();
            $table->text('values')->comment('Locked. Empty: taken out as wrong');
            $table->text('note')->nullable()->comment('Locked');
            $table->text('signals')->nullable()->comment('Locked: the points and the version of the levels that the person saw');
            $table->uuid('corrects_id')->nullable()->comment('Stands in place of this line');
            $table->text('why')->nullable()->comment('Locked: reason of the correction');
            $table->timestampTz('taken_at');
            $table->uuid('taken_by');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'corrects_id']);
            $table->index(['centre_id', 'patient_id', 'taken_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'corrects_id'])->references(['centre_id', 'id'])->on('vital_signs')->restrictOnDelete();
        });

        Schema::create('treatments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('visit_id')->nullable();
            $table->uuid('service_id')->nullable()->comment('So the bill does not forget it');
            $table->text('what')->comment('Locked');
            $table->text('items')->comment('Locked: name, how many, batch');
            $table->uuid('undoes_id')->nullable();
            $table->uuid('done_by');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'undoes_id']);
            $table->index(['centre_id', 'patient_id', 'created_at']);
            $table->index(['centre_id', 'visit_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'undoes_id'])->references(['centre_id', 'id'])->on('treatments')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('vital_signs');
        $separation->protect('treatments');

        // Of HQ, no data of patients: which doctor approved which warning levels.
        Schema::create('level_approvals', function (Blueprint $table): void {
            $table->id();
            $table->char('fingerprint', 64)->index()->comment('Of the levels. One changed number, and the approval is gone');
            $table->string('version', 60);
            $table->boolean('approved');
            $table->string('doctor', 120)->nullable();
            $table->string('registration', 40)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('hq_member_id')->constrained('hq_members')->restrictOnDelete();
            $table->timestampTz('created_at');
        });

        // What was measured and done stays. A mistake gets a new line.
        DB::statement('revoke update, delete, truncate on vital_signs, treatments, level_approvals from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('level_approvals');
        Schema::dropIfExists('treatments');
        Schema::dropIfExists('vital_signs');
    }
};
