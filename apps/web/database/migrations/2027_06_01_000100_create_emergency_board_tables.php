<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The board of the emergency department: the colours of the hospital, given by a person, and the bays. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arrival_bays', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 30);
            $table->boolean('many')->comment('A room for several people, for example where people wait');
            $table->unsignedSmallInteger('place');
            $table->uuid('made_by');
            $table->timestampTz('dirty_since')->nullable()->comment('Somebody was in it, and nobody has said that it is ready again');
            $table->uuid('ready_by')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });
        DB::statement('create unique index arrival_bays_one_name on arrival_bays (centre_id, lower(name)) where off_at is null');

        Schema::table('arrivals', function (Blueprint $table): void {
            $table->uuid('bay_id')->nullable()->comment('Where the patient lies now. Null: nobody has said it');
            $table->boolean('bay_alone')->default(false)->comment('This bay takes one person');
            $table->boolean('unnamed')->default(false)->comment('Came without a name. It stays so, also when a name is found');
            $table->foreign(['centre_id', 'bay_id'])->references(['centre_id', 'id'])->on('arrival_bays')->restrictOnDelete();
        });
        DB::statement("create unique index arrivals_one_in_a_bay on arrivals (centre_id, bay_id) where bay_alone and state = 'on'");
        DB::statement('grant update (bay_id, bay_alone) on arrivals to bwm_app');

        // The colours are a form like the sets: written by one person, signed by a doctor who did not write it, and never changed.
        DB::statement("create unique index hour_forms_one_sort on hour_forms (centre_id) where kind = 'sort' and signed_at is not null and off_at is null");

        Schema::create('arrival_sorts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('arrival_id');
            $table->uuid('key');
            $table->uuid('form_id');
            $table->string('line', 3)->comment('Which colour of the signed form');
            $table->text('words')->comment('Locked. What the person saw');
            $table->timestampTz('see_by')->nullable()->comment('Only from the signed minutes of the hospital');
            $table->timestampTz('again_by')->nullable()->comment('Only from the signed minutes of the hospital');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'arrival_id'])->references(['centre_id', 'id'])->on('arrivals')->restrictOnDelete();
            $table->foreign(['centre_id', 'form_id'])->references(['centre_id', 'id'])->on('hour_forms')->restrictOnDelete();
            $table->index(['centre_id', 'arrival_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (['arrival_bays' => 'name, dirty_since, ready_by, ready_at, off_at', 'arrival_sorts' => null] as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === null || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('arrival_sorts');
        DB::statement('drop index if exists hour_forms_one_sort');
        DB::statement('drop index if exists arrivals_one_in_a_bay');
        Schema::table('arrivals', function (Blueprint $table): void {
            $table->dropForeign(['centre_id', 'bay_id']);
            $table->dropColumn(['bay_id', 'bay_alone', 'unnamed']);
        });
        Schema::dropIfExists('arrival_bays');
    }
};
