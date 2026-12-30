<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** How many beds each night had, the own goals of a hospital, and months of hospitals that agreed to be counted together. */
return new class extends Migration
{
    private const array NUMBERS = ['nights', 'taken', 'people', 'stays', 'stayed', 'waited', 'minutes', 'unplanned', 'older'];

    public function up(): void
    {
        // Beds come and go. Without this nobody could say later how many there were.
        Schema::create('ward_nights', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('ward_id');
            $table->date('day')->comment('The day on which the night begins');
            $table->unsignedSmallInteger('beds');
            $table->unsignedSmallInteger('shut')->comment('Broken or closed');
            $table->unsignedSmallInteger('taken')->comment('At midnight');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'ward_id', 'day']);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });
        Schema::create('hospital_goals', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->string('kind', 5)->comment('bed: from the question to the bed. going: from may go to gone');
            $table->unsignedInteger('minutes')->nullable()->comment('Null: no goal any more');
            $table->uuid('made_by');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'kind', 'id']);
        });

        foreach (['ward_nights', 'hospital_goals'] as $table) {
            (new CentreSeparation(DB::connection()))->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
        }

        Schema::table('centres', function (Blueprint $table): void {
            $table->timestampTz('hospital_counted_since')->nullable()->comment('The owner agreed that HQ counts beds and waits together with other hospitals. Empty: no');
            $table->uuid('hospital_counted_by')->nullable();
        });

        // One month of one hospital. It lies here only until the month is added up, then it is deleted.
        Schema::create('hospital_sums', function (Blueprint $table): void {
            $table->uuid('for_centre_id');
            $table->date('month');
            $this->numbers($table, false);
            $table->boolean('few')->nullable()->comment('Fewer than ten infections in 12 months. Null: this hospital does not write them down');
            $table->timestampTz('made_at');
            $table->primary(['for_centre_id', 'month']);
            $table->index('month');
        });
        // What HQ reads. No hospital in it. Null: too few hospitals. A month is written once.
        Schema::create('hospital_trends', function (Blueprint $table): void {
            $table->date('month')->primary();
            $table->unsignedInteger('hospitals');
            $this->numbers($table, true);
            $table->unsignedInteger('few')->nullable()->comment('Hospitals with fewer than ten infections in 12 months');
            $table->unsignedInteger('writes')->nullable()->comment('Hospitals that write infections down');
            $table->timestampTz('made_at');
        });
        DB::statement('revoke update, delete, truncate on hospital_trends from bwm_app');
        DB::statement('revoke truncate on hospital_sums from bwm_app');
    }

    private function numbers(Blueprint $table, bool $mayHide): void
    {
        foreach (self::NUMBERS as $column) {
            $table->unsignedBigInteger($column)->nullable($mayHide);
        }
    }

    public function down(): void
    {
        foreach (['hospital_trends', 'hospital_sums', 'hospital_goals', 'ward_nights'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('centres', fn (Blueprint $table) => $table->dropColumn(['hospital_counted_since', 'hospital_counted_by']));
    }
};
