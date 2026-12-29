<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who opens patients of which ward, the size of a band, and a cell that belongs to one group. */
return new class extends Migration
{
    private const array KEPT = ['ward_access_rules', 'ward_openings', 'ward_opening_looks'];

    private const array TABLES = [...self::KEPT, 'band_settings'];

    public function up(): void
    {
        Schema::create('ward_access_rules', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->boolean('on')->comment('Off: everybody opens patients of every ward, as their role allows');
            $table->unsignedSmallInteger('before_minutes')->comment('So long before a shift');
            $table->unsignedSmallInteger('after_minutes')->comment('So long after it');
            $table->unsignedSmallInteger('open_minutes')->comment('So long counts "I need it now"');
            $table->jsonb('always')->comment('Roles that see every ward. The hospital chooses them');
            $table->text('words')->comment('Locked: who decided it');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'id']);
        });
        DB::statement('alter table ward_access_rules add constraint ward_rule_fits check (not "on" or (jsonb_array_length(always) > 0 and open_minutes > 0))');

        Schema::create('ward_openings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('ward_id')->nullable()->comment('Where the patient was at that moment');
            $table->uuid('staff_member_id');
            $table->text('why')->comment('Locked');
            $table->timestampTz('until_at');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'staff_member_id', 'until_at']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
        });

        Schema::create('ward_opening_looks', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('opening_id');
            $table->uuid('opened_by')->comment('The same person as in the opening');
            $table->boolean('right');
            $table->text('words')->nullable()->comment('Locked: what was done about it');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'opening_id']);
            $table->foreign(['centre_id', 'opening_id'])->references(['centre_id', 'id'])->on('ward_openings')->restrictOnDelete();
        });
        DB::statement('alter table ward_opening_looks add constraint ward_look_is_of_another check (made_by <> opened_by)');

        Schema::create('band_settings', function (Blueprint $table): void {
            $table->uuid('centre_id')->primary();
            $table->string('kind', 6)->comment('sheet: a normal printer. roll: a printer for bands');
            $table->unsignedSmallInteger('width')->comment('Millimetres');
            $table->unsignedSmallInteger('length');
            $table->unsignedSmallInteger('margin');
            $table->string('code', 6)->comment('bars or square');
            $table->boolean('turned')->default(false)->comment('The printer wants the band upright');
            $table->string('printer', 80)->nullable()->comment('Which one, in the words of the hospital');
            $table->timestampTz('tested_at')->nullable()->comment('Somebody scanned a test band of exactly this size');
            $table->uuid('tested_by')->nullable();
            $table->uuid('made_by');
            $table->timestampsTz();
        });

        // Of this cell itself. The others hear it with the numbers of each minute.
        Schema::create('cell_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('cell', 30);
            $table->string('name', 80)->nullable()->comment('Only for this group. Null: for everybody');
            $table->string('words', 200);
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['cell', 'id']);
        });
        DB::statement('grant select, insert on cell_groups to bwm_app');
        DB::statement('revoke update, delete, truncate on cell_groups from bwm_app');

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
        array_map(Schema::dropIfExists(...), ['cell_groups', 'band_settings', 'ward_opening_looks', 'ward_openings', 'ward_access_rules']);
    }
};
