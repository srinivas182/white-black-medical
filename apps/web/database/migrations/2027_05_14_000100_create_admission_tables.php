<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Taking somebody in: permission of the medical aid, deposit, who this is, the band, and things that are kept. */
return new class extends Migration
{
    /** Only added to. A mistake is a new line. */
    private const array KEPT = ['stay_permissions', 'stay_deposit_asks', 'stay_money', 'stay_checks', 'stay_valuables', 'stay_valuable_moves'];

    private const array TABLES = ['admissions', 'stay_permissions', 'stay_deposit_asks', 'stay_money', 'stay_checks', 'stay_bands', 'stay_valuables', 'stay_valuable_moves'];

    public function up(): void
    {
        $start = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();

        Schema::create('admissions', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('plan_id')->nullable()->comment('Before the day');
            $table->uuid('stay_id')->nullable()->comment('From the day on');
            $table->timestampsTz();
            $table->unique(['centre_id', 'plan_id']);
            $table->unique(['centre_id', 'stay_id']);
            $to($table, 'plan_id', 'stay_plans');
            $to($table, 'stay_id', 'stays');
        });
        DB::statement('alter table admissions add constraint admission_is_of_something check (plan_id is not null or stay_id is not null)');

        Schema::create('stay_permissions', function (Blueprint $table) use ($to): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('admission_id');
            $table->string('state', 5)->comment('asked, yes, part or no');
            $table->text('number')->nullable()->comment('Locked: the number that the medical aid gave');
            $table->date('until_day')->nullable();
            $table->unsignedSmallInteger('days')->nullable()->comment('Days that are allowed. Null: nobody said');
            $table->text('said_by')->nullable()->comment('Locked: who said it, at the medical aid');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'admission_id']);
            $to($table, 'admission_id', 'admissions');
        });

        Schema::create('stay_deposit_asks', function (Blueprint $table) use ($to): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('admission_id');
            $table->unsignedInteger('cents')->comment('0: no deposit is asked any more');
            $table->text('words')->nullable()->comment('Locked. The patient reads it');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'admission_id']);
            $to($table, 'admission_id', 'admissions');
        });

        Schema::create('stay_money', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('admission_id');
            $table->unsignedInteger('number')->comment('The number of the receipt');
            $table->string('way', 20);
            $table->integer('amount_cents')->comment('Below zero: went back, or to a bill');
            $table->uuid('payment_id')->nullable()->comment('The payment of a bill that this money became, or came back from');
            $table->uuid('drawer_id')->nullable();
            $table->text('note')->nullable()->comment('Locked');
            $table->date('day');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'number']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'admission_id']);
            $table->index(['centre_id', 'day']);
            $table->index(['centre_id', 'drawer_id']);
            $table->index(['centre_id', 'payment_id']);
            $to($table, 'admission_id', 'admissions');
            $to($table, 'payment_id', 'payments');
            $to($table, 'drawer_id', 'drawers');
        });
        DB::statement("alter table stay_money add constraint stay_money_fits check (amount_cents <> 0 and (way <> 'cash' or drawer_id is not null))");

        Schema::create('stay_checks', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('stay_id');
            $table->boolean('known')->comment('False: nobody knows yet who this is');
            $table->boolean('name_said');
            $table->boolean('born_said')->comment('The birth date was said, and is the one in the file');
            $table->string('document', 20)->nullable()->comment('Seen, with name and photo');
            $table->string('told_by', 10)->comment('patient, other or nobody');
            $table->text('words')->nullable()->comment('Locked: who the other person is, or how to recognise somebody');
            $table->uuid('checked_by');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'id', 'stay_id', 'known']);
            $to($table, 'stay_id', 'stays');
        });
        // Two things have to fit. The database says so too, not only the program.
        DB::statement('alter table stay_checks add constraint stay_check_two_things check (not known or name_said::int + born_said::int + (document is not null)::int >= 2)');

        Schema::create('stay_bands', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->uuid('stay_id');
            $table->uuid('check_id')->comment('No band without a check, and one band for each check');
            $table->boolean('known');
            $table->string('code', 12)->comment('Chance numbers. They say nothing about the person');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->text('end_words')->nullable()->comment('Locked: why there is a new one');
            $table->unique(['centre_id', 'code']);
            $table->unique(['centre_id', 'check_id']);
            $table->foreign(['centre_id', 'check_id', 'stay_id', 'known'])->references(['centre_id', 'id', 'stay_id', 'known'])->on('stay_checks')->restrictOnDelete();
        });
        DB::statement('create unique index stay_bands_one_at_a_time on stay_bands (centre_id, stay_id) where ended_at is null');

        Schema::create('stay_valuables', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('stay_id');
            $table->text('what')->comment('Locked: what it looks like. Never what it is worth');
            $table->text('kept')->comment('Locked: where it lies');
            $table->uuid('taken_by');
            $table->uuid('witness_id')->nullable()->comment('Null: the patient was the second one');
            $table->text('witness')->comment('Locked: the name of the second person');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'stay_id']);
            $to($table, 'stay_id', 'stays');
        });
        DB::statement('alter table stay_valuables add constraint stay_valuable_two_people check (witness_id is null or witness_id <> taken_by)');

        Schema::create('stay_valuable_moves', function (Blueprint $table) use ($to): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('valuable_id');
            $table->string('kind', 5)->comment('back or moved');
            $table->text('words')->comment('Locked: to whom, or where it lies now');
            $table->uuid('made_by');
            $table->uuid('witness_id')->nullable();
            $table->text('witness')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'valuable_id']);
            $to($table, 'valuable_id', 'stay_valuables');
        });
        DB::statement("create unique index stay_valuables_back_once on stay_valuable_moves (centre_id, valuable_id) where kind = 'back'");
        DB::statement('alter table stay_valuable_moves add constraint stay_valuable_move_two_people check (witness_id is null or witness_id <> made_by)');

        // Somebody at the hospital can write for a patient without the app.
        Schema::table('stay_forms', function (Blueprint $table): void {
            $table->uuid('written_by')->nullable()->comment('Null: the patient, in the own account');
            $table->text('told_by')->nullable()->comment('Locked: who said it');
        });
        Schema::table('stay_answers', fn (Blueprint $table) => $table->uuid('written_by')->nullable()->comment('Null: the patient, in the own account'));

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table) {
            $separation->protect($table);
            DB::statement("revoke delete, truncate on {$table} from bwm_app");
        }

        foreach ([...self::KEPT, 'stay_bands'] as $table) {
            DB::statement("revoke update on {$table} from bwm_app");
        }

        // A band can end, and nothing else about it can change.
        DB::statement('grant update (ended_at, ended_by, end_words) on stay_bands to bwm_app');
    }

    public function down(): void
    {
        Schema::table('stay_answers', fn (Blueprint $table) => $table->dropColumn('written_by'));
        Schema::table('stay_forms', fn (Blueprint $table) => $table->dropColumn(['written_by', 'told_by']));
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
