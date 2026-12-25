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
        // The words live a day at most. What stays are numbers: how good the drafts are.
        Schema::create('note_helps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('asked_by');
            $table->string('way', 20)->comment('listen, speak or typed: see ai-note.json');
            $table->string('template', 40)->nullable();
            $table->unsignedSmallInteger('version')->comment('Which points the patient said yes to');
            $table->string('yes_by', 20)->comment('patient or carer');
            $table->string('state', 20)->comment('waits, ready, failed, used or thrown');
            $table->string('service', 40);
            $table->unsignedSmallInteger('seconds')->default(0)->comment('Length of the sound');
            $table->text('words')->nullable()->comment('Locked: what was typed, until the draft is there');
            $table->text('draft')->nullable()->comment('Locked: what was said and the lines. Gone after signing');
            $table->text('taken')->nullable()->comment('Locked: what the person put into the note. Gone after signing');
            $table->string('problem', 300)->nullable();
            $table->unsignedSmallInteger('took')->nullable()->comment('Seconds until the draft was there');
            $table->unsignedSmallInteger('lines')->default(0);
            $table->unsignedSmallInteger('flagged')->default(0);
            $table->unsignedSmallInteger('used_lines')->default(0);
            $table->unsignedSmallInteger('changed')->nullable()->comment('Percent of the words that the person changed');
            $table->uuid('note_id')->nullable();
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'asked_by', 'patient_id', 'created_at']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'note_id'])->references(['centre_id', 'id'])->on('notes')->restrictOnDelete();
        });

        // The second signature, by a doctor.
        Schema::create('note_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('note_id');
            $table->uuid('asked_by');
            $table->uuid('doctor_id')->comment('Who is asked');
            $table->text('question')->nullable()->comment('Locked');
            $table->boolean('urgent')->default(false);
            $table->boolean('agreed')->nullable()->comment('Null: waits');
            $table->text('answer')->nullable()->comment('Locked');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'note_id']);
            $table->index(['centre_id', 'agreed', 'doctor_id']);
            $table->foreign(['centre_id', 'note_id'])->references(['centre_id', 'id'])->on('notes')->restrictOnDelete();
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->boolean('helped')->default(false)->comment('A computer wrote the first draft');
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['note_helps', 'note_checks']);
    }

    public function down(): void
    {
        Schema::table('notes', fn (Blueprint $table) => $table->dropColumn('helped'));
        array_map(Schema::dropIfExists(...), ['note_checks', 'note_helps']);
    }
};
