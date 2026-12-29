<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Medicines of a stay: signed by a doctor, looked at by the hospital pharmacist, compared with the list from home. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = [
        'medicine_orders' => '', 'stay_medicines' => 'stopped_at, stopped_by, stopped_words', 'medicine_talks' => 'end_as, end_words, end_by, end_at',
        'home_medicines' => 'gone_at, gone_by, gone_words', 'medicine_compares' => '', 'medicine_answers' => '', 'medicine_lists' => 'off_at, off_by',
        'medicine_risk_rules' => 'signed_at, signed_by, signed_as, off_at, off_by, updated_at',
    ];

    public function up(): void
    {
        $about = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('patient_id');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'stay_id', 'created_at']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        };

        Schema::create('medicine_orders', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->text('document')->comment('Locked. Exactly this text was signed');
            $table->string('signed', 10)->comment('paper, service or practice');
            $table->text('seal')->nullable()->comment('Locked. Signature and certificate');
        });

        Schema::create('stay_medicines', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('order_id');
            $table->uuid('replaces_id')->nullable()->comment('The line before the change');
            $table->text('details')->comment('Locked. Name, strength, form, amount, way and hours');
            $table->date('from_day');
            $table->date('until_day')->nullable()->comment('The last day');
            $table->timestampTz('stopped_at', 6)->nullable();
            $table->uuid('stopped_by')->nullable();
            $table->text('stopped_words')->nullable()->comment('Locked');
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('medicine_orders')->restrictOnDelete();
            $table->foreign(['centre_id', 'replaces_id'])->references(['centre_id', 'id'])->on('stay_medicines')->restrictOnDelete();
        });

        Schema::create('medicine_talks', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->uuid('medicine_id');
            $table->string('kind', 8)->comment('fine, ask, dose or stop');
            $table->text('words')->nullable()->comment('Locked');
            $table->text('source')->nullable()->comment('Locked. Where a proposed dose comes from');
            $table->string('end_as', 8)->nullable()->comment('said, done, no or back');
            $table->text('end_words')->nullable()->comment('Locked');
            $table->uuid('end_by')->nullable();
            $table->timestampTz('end_at')->nullable();
            $table->foreign(['centre_id', 'medicine_id'])->references(['centre_id', 'id'])->on('stay_medicines')->restrictOnDelete();
            $table->index(['centre_id', 'medicine_id', 'created_at']);
        });

        Schema::create('home_medicines', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->text('details')->comment('Locked. Name, strength and how, as it was told or read');
            $table->string('source', 10)->comment('From wards.json');
            $table->timestampTz('gone_at')->nullable()->comment('Was written down by mistake');
            $table->uuid('gone_by')->nullable();
            $table->text('gone_words')->nullable()->comment('Locked');
        });

        Schema::create('medicine_compares', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('moment', 5)->comment('in, move or out');
            $table->uuid('ward_id')->nullable();
            $table->string('source', 10)->comment('Who or what was asked');
            $table->smallInteger('lines');
            $table->smallInteger('differences');
            $table->boolean('nothing')->comment('Somebody asked, and the patient takes nothing at home');
        });

        Schema::create('medicine_answers', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('phase', 3)->comment('in: for the stay. out: for going home');
            $table->uuid('home_id')->nullable();
            $table->uuid('medicine_id')->nullable();
            $table->string('answer', 8)->comment('go, changed, stopped or new');
            $table->text('words')->nullable()->comment('Locked. Why');
            $table->uuid('doctor_id')->comment('Who decided it');
            $table->foreign(['centre_id', 'home_id'])->references(['centre_id', 'id'])->on('home_medicines')->restrictOnDelete();
            $table->foreign(['centre_id', 'medicine_id'])->references(['centre_id', 'id'])->on('stay_medicines')->restrictOnDelete();
        });

        Schema::create('medicine_lists', function (Blueprint $table) use ($about): void {
            $about($table);
            $table->string('kind', 4)->comment('now or home');
            $table->text('lines')->comment('Locked. In words for the patient, released by a person');
            $table->timestampTz('off_at')->nullable();
            $table->uuid('off_by')->nullable();
        });

        Schema::create('medicine_risk_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('replaces_id')->nullable();
            $table->string('name', 120);
            $table->string('source', 300);
            $table->jsonb('parts')->comment('Written by the hospital. None from us');
            $table->smallInteger('first_from')->comment('So many points: look first');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->string('signed_as', 120)->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $table => $changes) {
            $separation->protect($table);
            DB::statement("revoke update, delete, truncate on {$table} from bwm_app");
            $changes === '' || DB::statement("grant update ({$changes}) on {$table} to bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['medicine_risk_rules', 'medicine_lists', 'medicine_answers', 'medicine_compares', 'home_medicines', 'medicine_talks', 'stay_medicines', 'medicine_orders']);
    }
};
