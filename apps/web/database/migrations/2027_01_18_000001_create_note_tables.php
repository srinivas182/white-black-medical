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
        Schema::create('notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('visit_id')->nullable();
            $table->uuid('written_by');
            $table->text('body')->comment('Locked: the parts of the note');
            $table->boolean('closed')->comment('Only the writer reads it');
            $table->date('about_day')->comment('The day of care');
            $table->text('late')->nullable()->comment('Locked: why it was written on a later day');
            $table->uuid('corrects_id')->nullable()->comment('Stands in place of this version');
            $table->text('why')->nullable()->comment('Locked: reason of the correction');
            $table->uuid('key');
            $table->timestampTz('created_at')->comment('Signed');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'corrects_id']);
            $table->index(['centre_id', 'patient_id', 'about_day']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'corrects_id'])->references(['centre_id', 'id'])->on('notes')->restrictOnDelete();
        });

        // The last line counts. So it stays known what the patient could read, and when.
        Schema::create('note_openings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('note_id');
            $table->boolean('open')->comment('The patient may read the whole note');
            $table->uuid('staff_member_id');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'note_id', 'id']);
            $table->foreign(['centre_id', 'note_id'])->references(['centre_id', 'id'])->on('notes')->restrictOnDelete();
        });

        Schema::create('note_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('written_by');
            $table->text('body')->comment('Locked');
            $table->timestampsTz();
            $table->unique(['centre_id', 'written_by', 'patient_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['notes', 'note_openings', 'note_drafts']);
        // A signed note stays as it was signed. A mistake gets a new version.
        DB::statement('revoke update, delete, truncate on notes, note_openings from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['note_drafts', 'note_openings', 'notes']);
    }
};
