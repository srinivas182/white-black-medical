<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What patients and families say about how it was, and what became of it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_says', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('link_id')->nullable()->comment('Who said it in the app, so the answer finds this person. The staff never sees it');
            $table->text('name')->nullable()->comment('Locked. Null: said without a name');
            $table->string('about', 8);
            $table->unsignedSmallInteger('hard')->comment('1 easy, 2 a little hard, 3 very hard');
            $table->text('words')->comment('Locked');
            $table->uuid('made_by')->nullable()->comment('Staff who wrote down what somebody said. Null: written by the person');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'created_at']);
            $table->index('link_id');
        });
        DB::statement('alter table family_says add constraint family_says_whole check (hard between 1 and 3 and (link_id is null) = (made_by is not null))');

        Schema::create('family_say_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('say_id');
            $table->string('kind', 6)->comment('look, hq or answer');
            $table->text('words')->nullable()->comment('Locked. The answer to the family, or what was asked of HQ');
            $table->uuid('help_id')->nullable()->comment('The question to HQ');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'say_id'])->references(['centre_id', 'id'])->on('family_says')->restrictOnDelete();
            $table->index(['centre_id', 'say_id', 'id']);
        });
        DB::statement("alter table family_say_lines add constraint family_say_line_whole check (kind in ('look', 'hq', 'answer') and (kind = 'look') = (words is null) and (kind = 'hq') = (help_id is not null))");
        DB::statement("create unique index family_say_answered_once on family_say_lines (centre_id, say_id) where kind = 'answer'");
        $separation = new CentreSeparation(DB::connection());

        foreach (['family_says', 'family_say_lines'] as $name) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('family_say_lines');
        Schema::dropIfExists('family_says');
    }
};
