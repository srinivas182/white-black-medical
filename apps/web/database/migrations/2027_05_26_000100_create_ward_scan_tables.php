<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Scans on the wards, own labels, and tests of the devices. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = [
        'scan_labels' => '', 'ward_scans' => '', 'scan_tests' => '', 'scan_names' => 'signed_by, signed_at, off_at, off_by', 'scan_devices' => 'off',
    ];

    public function up(): void
    {
        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
        };
        $at = function (Blueprint $table, string $column, string $on, bool $null = true): void {
            $table->uuid($column)->nullable($null);
            $table->foreign(['centre_id', $column])->references(['centre_id', 'id'])->on($on)->restrictOnDelete();
        };

        Schema::create('scan_labels', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $table->string('code', 12)->comment('T: a thing, K: a cupboard. Ten figures, two of them prove the others');
            $at($table, 'item_id', 'shelf_items');
            $at($table, 'place_id', 'shelf_places');
            $table->string('batch', 40)->default('');
            $table->date('ends_on')->nullable();
            $table->unique(['centre_id', 'code']);
        });

        Schema::create('scan_names', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'item_id', 'shelf_items', false);
            $table->string('name', 120)->comment('As doctors write it');
            $table->string('strength', 60);
            $table->string('source', 300)->comment('Where the pharmacist knows it from');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->index(['centre_id', 'item_id']);
        });

        Schema::create('ward_scans', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'stay_id', 'stays');
            $at($table, 'patient_id', 'patients');
            $at($table, 'item_id', 'shelf_items');
            $at($table, 'medicine_id', 'stay_medicines');
            $table->string('batch', 40)->default('');
            $table->string('result', 20);
            $table->boolean('stopped');
            $table->index(['centre_id', 'created_at']);
            $table->index(['centre_id', 'stay_id', 'created_at']);
        });

        Schema::create('scan_devices', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('name', 80);
            $table->string('kind', 10)->comment('scanner, phone or printer');
            $table->boolean('off')->default(false);
        });

        Schema::create('scan_tests', function (Blueprint $table) use ($about, $at): void {
            $about($table);
            $at($table, 'device_id', 'scan_devices', false);
            $at($table, 'printer_id', 'scan_devices');
            $table->string('kind', 10);
            $table->string('want', 40);
            $table->string('got', 200)->comment('Test codes only, never one of a patient');
            $table->string('result', 10)->comment('right, other or unread');
            $table->index(['centre_id', 'device_id', 'created_at']);
        });

        // One row for each centre, as for the bands.
        Schema::create('label_settings', function (Blueprint $table): void {
            $table->uuid('centre_id')->primary();
            $table->string('kind', 6);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedSmallInteger('margin');
            $table->string('code', 6);
            $table->uuid('made_by');
            $table->timestampsTz();
        });

        DB::statement('alter table scan_names add constraint scan_names_two_people check (signed_by is null or signed_by <> made_by)');
        DB::statement('alter table scan_labels add constraint scan_labels_one check ((item_id is null) <> (place_id is null))');
        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table => $changes) {
            $separation->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
            $changes === '' || DB::statement("grant update ({$changes}) on {$table} to bwm_app");
        }

        $separation->protect('label_settings');
        DB::statement('revoke delete, truncate on label_settings from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['label_settings', 'scan_tests', ...array_keys(self::TABLES)]);
    }
};
