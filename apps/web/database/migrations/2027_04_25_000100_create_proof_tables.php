<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a medical aid asked for about one claim, the papers for it, letters to ask again, and the page that closes. */
return new class extends Migration
{
    private const array TABLES = ['claim_asks', 'claim_papers', 'claim_appeals', 'claim_doors', 'claim_looks', 'claim_questions'];

    public function up(): void
    {
        Schema::create('claim_asks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->uuid('answer_id')->nullable()->comment('The answer in which they asked');
            $table->date('day');
            $table->date('until');
            $table->text('words')->comment('Locked. What they ask, in their words');
            $table->string('state', 5)->comment('open, given or gone');
            $table->string('agreed', 3)->nullable()->comment('yes or no of the patient, only for health papers');
            $table->string('agreed_way', 5)->nullable()->comment('app, paper or here');
            $table->timestampTz('agreed_at')->nullable();
            $table->uuid('agreed_by')->nullable()->comment('Who wrote it down. Empty: the patient in the app');
            $table->string('given_way', 5)->nullable();
            $table->date('given_on')->nullable();
            $table->uuid('given_by')->nullable();
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'state', 'until']);
        });
        DB::statement("create unique index claim_asks_one_open on claim_asks (centre_id, claim_id) where state = 'open'");

        Schema::create('claim_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('ask_id');
            $table->string('kind', 6);
            $table->string('state', 6)->comment('wanted, ready or no');
            $table->text('body')->nullable()->comment('Locked. The paper as it was released, not a link to the file');
            $table->string('why', 9)->nullable()->comment('Why there is no such paper');
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'ask_id', 'kind']);
            $table->foreign(['centre_id', 'ask_id'])->references(['centre_id', 'id'])->on('claim_asks');
        });

        Schema::create('claim_appeals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->uuid('answer_id')->comment('The answer that the letter is about');
            $table->unsignedSmallInteger('step')->comment('1: to the medical aid. 2: to the council');
            $table->string('state', 6)->comment('draft, signed, given, won, part, lost, silent or off');
            $table->unsignedInteger('cents')->comment('What we ask for');
            $table->text('body')->comment('Locked. The letter');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->string('given_way', 5)->nullable();
            $table->date('given_on')->nullable();
            $table->date('result_on')->nullable();
            $table->unsignedInteger('won_cents')->nullable()->comment('What they said they pay now');
            $table->uuid('result_id')->nullable()->comment('The answer that came. Its payment says what is in the account');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'state']);
        });
        DB::statement("create unique index claim_appeals_one_open on claim_appeals (centre_id, claim_id) where state in ('draft', 'signed', 'given')");

        Schema::create('claim_doors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->text('who')->comment('Locked. The one person, and where this person works');
            $table->jsonb('papers')->comment('Ids of the papers that may be seen');
            $table->uuid('appeal_id')->nullable();
            $table->string('code_print', 64);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('until');
            $table->timestampTz('stopped_at')->nullable();
            $table->string('stopped_why', 7)->nullable()->comment('centre, patient or codes');
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'claim_id']);
        });

        // Only so that the link finds the centre. No name and no claim may ever stand here.
        Schema::create('claim_door_links', function (Blueprint $table): void {
            $table->string('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('door_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::create('claim_looks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('door_id');
            $table->string('what', 6)->comment('opened, wrong, letter or the kind of a paper');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'door_id'])->references(['centre_id', 'id'])->on('claim_doors');
            $table->index(['centre_id', 'door_id']);
        });

        Schema::create('claim_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('door_id');
            $table->uuid('key');
            $table->text('words');
            $table->text('answer')->nullable();
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'door_id'])->references(['centre_id', 'id'])->on('claim_doors');
        });

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on claim_looks from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['claim_door_links', ...array_reverse(self::TABLES)]);
    }
};
