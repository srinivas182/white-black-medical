<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who may be told during a stay, what they were told, and when people may visit. */
return new class extends Migration
{
    private const array KEPT = ['family_yeses', 'family_news', 'family_looks', 'visit_times'];

    private const array TABLES = ['family_people', ...self::KEPT, 'visit_breaks'];

    public function up(): void
    {
        Schema::create('family_people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('plan_id')->nullable();
            $table->uuid('stay_id')->nullable();
            $table->text('name')->comment('Locked');
            $table->text('phone')->comment('Locked');
            $table->text('who')->comment('Locked. For example my sister');
            $table->text('code')->comment('Locked. The patient or the ward says it to this person');
            $table->text('token')->comment('Locked. Stands in the link');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('stopped_at')->nullable()->comment('Too many wrong codes. A new code opens it again');
            $table->uuid('made_by')->nullable()->comment('Null: the patient');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'stay_id']);
            $table->index(['centre_id', 'plan_id']);

            foreach (['patient_id' => 'patients', 'plan_id' => 'stay_plans', 'stay_id' => 'stays'] as $column => $on) {
                $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();
            }
        });
        DB::statement('alter table family_people add constraint family_has_a_stay check (plan_id is not null or stay_id is not null)');

        $about = function (Blueprint $table): void {
            $table->uuid('centre_id');
            $table->uuid('relative_id');
            $table->foreign(['centre_id', 'relative_id'])->references(['centre_id', 'id'])->on('family_people')->restrictOnDelete();
        };

        Schema::create('family_yeses', function (Blueprint $table) use ($about): void {
            $table->id();
            $about($table);
            $table->boolean('yes')->comment('False: taken back');
            $table->jsonb('topics')->comment('What this person may be told');
            $table->string('way', 8)->comment('app: tapped by the patient. paper: signed. hospital: the patient cannot decide');
            $table->text('words')->nullable()->comment('Locked. Where the paper lies, or who decided and why');
            $table->uuid('made_by')->nullable()->comment('Null: the patient');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'relative_id', 'id']);
        });
        // A yes that nobody tapped always says who wrote it and where it stands.
        DB::statement("alter table family_yeses add constraint yes_has_a_ground check (not yes or (jsonb_array_length(topics) > 0 and ((way = 'app' and made_by is null) or (way in ('paper', 'hospital') and made_by is not null and words is not null))))");

        Schema::create('family_news', function (Blueprint $table) use ($about): void {
            $table->uuid('id')->primary();
            $about($table);
            $table->uuid('stay_id');
            $table->string('kind', 8);
            $table->text('words')->nullable()->comment('Locked. Only for a word from the ward');
            $table->uuid('message_id')->nullable();
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
        });

        Schema::create('family_looks', function (Blueprint $table) use ($about): void {
            $table->id();
            $about($table);
            $table->boolean('fits')->comment('False: a wrong code');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'relative_id', 'id']);
        });

        Schema::create('visit_times', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('ward_id')->nullable()->comment('Null: for all wards that have no own times');
            $table->jsonb('hours')->comment('Days of the week 1 to 7, from, until');
            $table->unsignedSmallInteger('people')->nullable()->comment('At the bed at one time');
            $table->string('words', 500)->default('')->comment('In the words of the hospital');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'ward_id', 'id']);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });

        Schema::create('visit_breaks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('ward_id')->nullable()->comment('Null: the whole hospital');
            $table->date('from_day');
            $table->date('until_day');
            $table->string('words', 200);
            $table->uuid('made_by');
            $table->timestampTz('off_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });
        DB::statement('alter table visit_breaks add constraint break_goes_forward check (from_day <= until_day)');

        // Only so that the link finds the centre. No name may ever stand here.
        Schema::create('family_links', function (Blueprint $table): void {
            $table->string('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('relative_id')->unique();
        });
        DB::statement('grant select, insert, update, delete on family_links to bwm_app');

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
        array_map(Schema::dropIfExists(...), ['family_links', ...array_reverse(self::TABLES)]);
    }
};
