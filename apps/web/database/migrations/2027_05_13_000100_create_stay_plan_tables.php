<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who comes on which day, and what somebody prepares at home for it. */
return new class extends Migration
{
    /** Only added to: nobody changes what was asked, answered or told. */
    private const array KEPT = ['stay_answers', 'stay_costs'];

    private const array TABLES = ['stay_plans', 'stay_papers', 'stay_things', 'stay_forms', ...self::KEPT];

    public function up(): void
    {
        $start = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };
        $to = fn (Blueprint $table, string $column, string $on) => $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();

        Schema::create('stay_plans', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('patient_id');
            $table->date('day');
            $table->time('time')->nullable()->comment('When to be there');
            $table->unsignedSmallInteger('nights')->nullable()->comment('What the hospital expects. Null: nobody can say');
            $table->uuid('ward_id')->nullable();
            $table->uuid('doctor_id')->nullable()->comment('Who treats');
            $table->text('why')->comment('Locked');
            $table->string('state', 8)->default('planned')->comment('planned, here or off');
            $table->text('off_words')->nullable()->comment('Locked');
            $table->uuid('stay_id')->nullable()->comment('The stay it became');
            $table->uuid('made_by');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state', 'day']);
            $table->index(['centre_id', 'patient_id']);
            $to($table, 'patient_id', 'patients');
            $to($table, 'ward_id', 'wards');
            $to($table, 'stay_id', 'stays');
        });
        DB::statement("create unique index stay_plans_one_a_day on stay_plans (centre_id, patient_id, day) where state = 'planned'");

        Schema::create('stay_papers', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('title', 100);
            $table->text('body')->comment('In the words of the hospital. Never changed: new words are a new paper');
            $table->string('no', 300)->comment('What happens when somebody says no');
            $table->uuid('replaces_id')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('place')->default(0);
            $table->uuid('made_by');
            $table->timestampsTz();
        });

        Schema::create('stay_things', function (Blueprint $table) use ($start): void {
            $start($table);
            $table->string('words', 120);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('place')->default(0);
            $table->uuid('made_by');
            $table->timestampsTz();
        });

        Schema::create('stay_forms', function (Blueprint $table) use ($start, $to): void {
            $start($table);
            $table->uuid('plan_id');
            $table->text('health')->nullable()->comment('Locked: medicines, allergies, more');
            $table->text('about')->nullable()->comment('Locked: whom to call, food, help, language');
            $table->jsonb('packed')->default('[]')->comment('What the patient has ticked on the list');
            $table->timestampTz('filled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'plan_id']);
            $to($table, 'plan_id', 'stay_plans');
        });

        Schema::create('stay_answers', function (Blueprint $table) use ($to): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->uuid('paper_id');
            $table->boolean('answer');
            $table->text('by')->comment('Locked: who answered, in the own account');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'plan_id']);
            $to($table, 'plan_id', 'stay_plans');
            $to($table, 'paper_id', 'stay_papers');
        });

        Schema::create('stay_costs', function (Blueprint $table) use ($to): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('plan_id');
            $table->unsignedBigInteger('total_cents')->comment('What the whole stay costs most likely');
            $table->unsignedBigInteger('least_cents')->comment('What the patient pays, at least');
            $table->unsignedBigInteger('most_cents');
            $table->text('words')->nullable()->comment('Locked: what is not in it');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'plan_id']);
            $to($table, 'plan_id', 'stay_plans');
        });
        DB::statement('alter table stay_costs add constraint stay_cost_fits check (least_cents <= most_cents and most_cents <= total_cents)');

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
    }
};
