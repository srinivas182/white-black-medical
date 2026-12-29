<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The day of a patient in hospital: what comes next, meals, needs, and questions for the round. */
return new class extends Migration
{
    private const array KEPT = ['food_rules', 'food_choices'];

    private const array TABLES = ['food_kinds', 'food_meals', 'food_dishes', 'day_lines', 'patient_needs', 'round_questions', ...self::KEPT];

    public function up(): void
    {
        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->uuid('key');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        };
        $menu = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->uuid('made_by');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('food_kinds', function (Blueprint $table) use ($menu): void {
            $menu($table);
        });
        Schema::create('food_meals', function (Blueprint $table) use ($menu): void {
            $menu($table);
            $table->string('at', 5)->comment('When it comes, HH:MM');
            $table->string('until', 5)->comment('Until when a patient can choose, HH:MM');
            $table->boolean('day_before')->comment('The choice ends on the day before');
        });
        Schema::create('food_dishes', function (Blueprint $table) use ($menu): void {
            $menu($table);
            $table->string('words', 300)->comment('What is in it. Written by the kitchen');
            $table->jsonb('meals')->comment('At which meals');
            $table->jsonb('kinds')->comment('For which kinds of food it is right');
            $table->jsonb('days')->comment('1 is Monday. Empty: each day');
        });

        Schema::create('food_rules', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->boolean('eats')->comment('False: nothing by mouth');
            $table->uuid('kind_id')->nullable();
            $table->text('words')->nullable()->comment('Locked. For the kitchen, never for the patient');
            $table->uuid('made_by');
            $table->foreign(['centre_id', 'kind_id'])->references(['centre_id', 'id'])->on('food_kinds')->restrictOnDelete();
        });

        Schema::create('food_choices', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->date('day');
            $table->uuid('meal_id');
            $table->uuid('dish_id')->nullable()->comment('Null: does not want to eat then');
            $table->uuid('made_by')->nullable()->comment('Of the ward. Null: the patient');
            $table->foreign(['centre_id', 'meal_id'])->references(['centre_id', 'id'])->on('food_meals')->restrictOnDelete();
            $table->foreign(['centre_id', 'dish_id'])->references(['centre_id', 'id'])->on('food_dishes')->restrictOnDelete();
            $table->index(['centre_id', 'day', 'meal_id']);
        });

        Schema::create('day_lines', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->text('words')->comment('Locked. In words for the patient, released by a person');
            $table->date('day');
            $table->string('at', 5)->nullable()->comment('About HH:MM');
            $table->uuid('task_id')->nullable()->comment('Done together with this task of the ward');
            $table->uuid('made_by');
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->foreign(['centre_id', 'task_id'])->references(['centre_id', 'id'])->on('ward_tasks')->restrictOnDelete();
        });

        Schema::create('patient_needs', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('kind', 8)->comment('From wards.json');
            $table->text('words')->nullable()->comment('Locked');
            $table->text('by')->comment('Locked. Who asked: the patient, or a parent');
            $table->uuid('coming_by')->nullable();
            $table->timestampTz('coming_at')->nullable();
            $table->uuid('done_by')->nullable()->comment('Null with done_at: taken back by the patient');
            $table->timestampTz('done_at')->nullable();
            $table->index(['centre_id', 'done_at']);
        });

        Schema::create('round_questions', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->text('words')->comment('Locked');
            $table->text('by')->comment('Locked. Who asked');
            $table->text('answer')->nullable()->comment('Locked. Null with answered_at: talked about at the bed');
            $table->uuid('answered_by')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('off_at')->nullable()->comment('Taken back by the patient');
            $table->index(['centre_id', 'answered_at']);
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
        array_map(Schema::dropIfExists(...), ['food_choices', 'food_rules', 'day_lines', 'patient_needs', 'round_questions', 'food_dishes', 'food_meals', 'food_kinds']);
    }
};
