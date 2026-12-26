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
        Schema::table('centre_costs', function (Blueprint $table): void {
            $table->uuid('return_id')->nullable()->comment('Money back of the store, for goods that went back');
            $table->jsonb('less')->nullable()->comment('Returns that were taken off before the order became a cost');
            $table->unique(['centre_id', 'return_id']);
        });

        // A cost can be paid in parts, so it may stand on several lines of the bank. Everything else stands on one.
        DB::statement('drop index bank_matches_once');
        DB::statement("create unique index bank_matches_once on bank_matches (centre_id, kind, target_id) where undone_at is null and target_id is not null and kind <> 'cost'");
        DB::statement("create index bank_matches_cost on bank_matches (centre_id, target_id) where undone_at is null and kind = 'cost'");

        // Something does not fit, and somebody looked and wrote why. The first line stays when it is taken back.
        Schema::create('money_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('about', 12)->comment('Which check');
            $table->string('target', 80)->comment('What did not fit');
            $table->bigInteger('cents')->comment('As it was on that day. Another amount needs a new answer');
            $table->text('words')->comment('Locked');
            $table->uuid('made_by');
            $table->timestampTz('over_at')->nullable();
            $table->uuid('over_by')->nullable();
            $table->timestampsTz();
        });
        DB::statement('create unique index money_answers_once on money_answers (centre_id, about, target, cents) where over_at is null');

        (new CentreSeparation(DB::connection()))->protect('money_answers');
        DB::statement('revoke update, delete, truncate on money_answers from bwm_app');
        DB::statement('grant update (over_at, over_by, updated_at) on money_answers to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('money_answers');
        DB::statement('drop index bank_matches_cost');
        DB::statement('drop index bank_matches_once');
        DB::statement('create unique index bank_matches_once on bank_matches (centre_id, kind, target_id) where undone_at is null and target_id is not null');
        Schema::table('centre_costs', fn (Blueprint $table) => $table->dropColumn(['return_id', 'less']));
    }
};
