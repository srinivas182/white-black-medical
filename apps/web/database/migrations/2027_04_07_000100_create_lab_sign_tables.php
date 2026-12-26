<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who signed a result, with the own words of that person. A signature is never changed: more words are a new line. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_tests', function (Blueprint $table): void {
            $table->string('signer', 11)->default('any')->comment('any, or pathologist: nobody else may release it');
            $table->boolean('grouped')->default(false)->comment('The laboratory allows to sign several usual ones together');
        });

        Schema::table('lab_works', function (Blueprint $table): void {
            $table->string('sign', 4)->default('')->comment('open: it could not wait and went out before the pathologist. done, or empty');
            $table->timestampTz('raised_at')->nullable()->comment('Nobody confirmed it in time, and more people got a message');
            $table->index(['centre_id', 'sign']);
        });

        Schema::create('lab_signs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('work_id');
            $table->uuid('result_id')->comment('The version that was signed');
            $table->string('kind', 4)->comment('sign, or more: words added later');
            $table->uuid('group_id')->nullable()->comment('Signed together');
            $table->text('words')->nullable()->comment('Locked: for the doctor');
            $table->uuid('signed_by');
            $table->text('name')->comment('Locked: as it was on that day');
            $table->text('paper')->nullable()->comment('Locked: number of the registration on that day');
            $table->boolean('pathologist');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'work_id'])->references(['centre_id', 'id'])->on('lab_works');
            $table->index(['centre_id', 'work_id']);
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('lab_phrases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('title', 60);
            $table->string('words', 500);
            $table->uuid('made_by');
            $table->boolean('gone')->default(false);
            $table->timestampsTz();
            $table->index(['centre_id', 'gone']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['lab_signs', 'lab_phrases']);
        DB::statement('revoke update, delete, truncate on lab_signs from bwm_app');
        DB::statement('revoke delete, truncate on lab_phrases from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['lab_phrases', 'lab_signs']);
        Schema::table('lab_works', fn (Blueprint $table) => $table->dropColumn(['sign', 'raised_at']));
        Schema::table('lab_tests', fn (Blueprint $table) => $table->dropColumn(['signer', 'grouped']));
    }
};
