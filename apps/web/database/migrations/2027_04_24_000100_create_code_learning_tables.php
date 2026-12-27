<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a doctor chose, what came back because of a code, and examples that a doctor wrote. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('code_choices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->uuid('person_id');
            $table->string('kind', 5)->comment('first, self, asked or back');
            $table->text('about')->comment('Locked: words of the note, codes taken, offered and refused');
            $table->unsignedSmallInteger('offered')->comment('How many were shown');
            $table->unsignedSmallInteger('taken')->comment('How many of them were taken');
            $table->unsignedSmallInteger('own')->comment('Codes that the doctor found');
            $table->jsonb('refused')->comment('Reason and how many. Never a code');
            $table->string('why', 13)->nullable()->comment('Why it was changed');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'created_at']);
            $table->index(['centre_id', 'person_id', 'id']);
        });

        Schema::create('code_returns', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->uuid('person_id')->comment('Who had confirmed the codes');
            $table->string('source', 5)->comment('asked: by the claims desk. back: by the medical aid');
            $table->uuid('made_by');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('code_examples', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->text('words')->comment('What could stand in a note. Made up, never copied from a patient');
            $table->text('codes');
            $table->text('why');
            $table->uuid('made_by')->comment('The doctor who signs it');
            $table->uuid('stopped_by')->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        array_map(app(CentreSeparation::class)->protect(...), ['code_choices', 'code_returns', 'code_examples']);
        DB::statement('revoke update, delete, truncate on code_choices, code_returns from bwm_app');
        DB::statement('revoke delete, truncate on code_examples from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['code_examples', 'code_returns', 'code_choices']);
    }
};
