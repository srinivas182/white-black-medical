<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The work of a case manager: asking a medical aid for more days, and telling the patient what a stay costs. */
return new class extends Migration
{
    private const array KEPT = ['case_tasks', 'case_papers', 'case_counts', 'case_talks'];

    private const array TABLES = ['case_asks', ...self::KEPT];

    public function up(): void
    {
        Schema::table('stay_permissions', function (Blueprint $table): void {
            $table->text('place')->nullable()->comment('Locked: for which kind of ward, in the words of the medical aid');
        });

        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'stay_id']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
        };

        Schema::create('case_asks', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('kind', 5)->comment('more: for more days. again: after a no');
            $table->string('way', 8)->comment('phone, portal, letter or mail');
            $table->date('until_day')->comment('Wanted until this day');
            $table->text('with_whom')->nullable()->comment('Locked');
            $table->text('number')->nullable()->comment('Locked: the number of the call or the message');
            $table->text('words')->comment('Locked: why more days are needed');
            $table->unsignedBigInteger('permission_id')->nullable()->comment('The answer');
            $table->timestampTz('answered_at')->nullable();
            $table->text('next_words')->nullable()->comment('Locked: what happens after a no');
            $table->date('next_day')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->text('off_words')->nullable()->comment('Locked');
        });
        DB::statement('alter table case_asks add constraint ask_ends_once check ((permission_id is null) = (answered_at is null) and (off_at is null or answered_at is null) and (off_at is null) = (off_words is null))');
        // One at a time for each stay. Two open ones would get two answers.
        DB::statement('create unique index one_open_ask on case_asks (centre_id, stay_id) where answered_at is null and off_at is null');

        Schema::create('case_tasks', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('follow_id')->comment('Where the doctor finds it, and answers');
            $table->text('words')->comment('Locked');
        });

        Schema::create('case_papers', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->text('lines')->comment('Locked: what a person ticked, as it was then');
        });

        Schema::create('case_counts', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('list_id');
            $table->date('day')->comment('Counted until this day');
            $table->date('end_day')->nullable()->comment('Goes home most likely. Null: nobody can say');
            $table->text('now_lines')->comment('Locked: names, how many and prices as they were');
            $table->text('end_lines')->nullable()->comment('Locked');
            $table->unsignedBigInteger('now_cents');
            $table->unsignedBigInteger('end_cents')->nullable();
            $table->unsignedBigInteger('least_cents');
            $table->unsignedBigInteger('most_cents');
            $table->text('words')->nullable()->comment('Locked: what is not in it');
            $table->foreign(['centre_id', 'list_id'])->references(['centre_id', 'id'])->on('stay_lists')->restrictOnDelete();
        });
        DB::statement('alter table case_counts add constraint count_fits check (least_cents <= most_cents and most_cents <= coalesce(end_cents, now_cents) and coalesce(end_cents, now_cents) >= now_cents and (end_day is null) = (end_cents is null) and (end_day is null) = (end_lines is null))');

        Schema::create('case_talks', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('count_id')->nullable()->comment('What was shown');
            $table->text('with_whom')->comment('Locked');
            $table->text('words')->comment('Locked');
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        foreach (self::KEPT as $table) {
            DB::statement("revoke update on {$table} from bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
        Schema::table('stay_permissions', fn (Blueprint $table) => $table->dropColumn('place'));
    }
};
