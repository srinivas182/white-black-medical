<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the radiologist writes about a picture, who has it when it cannot wait, and what the patient sees of it. */
return new class extends Migration
{
    private const array TABLES = ['image_reports', 'image_hands', 'image_letters'];

    public function up(): void
    {
        $separation = app(CentreSeparation::class);

        // Each version is a line of its own. Nobody can change one, not even the program.
        Schema::create('image_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('order_id');
            $table->unsignedSmallInteger('version');
            $table->text('body')->comment('Locked: seen, conclusion, limits and what it was compared with');
            $table->boolean('urgent')->default(false)->comment('Cannot wait');
            $table->string('read_on', 8)->comment('Where the pictures were read: see imaging.json');
            $table->boolean('drafted')->default(false)->comment('A computer wrote the first draft');
            $table->text('why')->nullable()->comment('Locked: why there is a new version');
            $table->uuid('signed_by');
            $table->string('title', 60)->comment('The profession on that day');
            $table->string('registration', 20)->comment('Number at the HPCSA');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'order_id', 'version']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('image_orders');
        });

        Schema::create('image_hands', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('order_id');
            $table->uuid('staff_id');
            $table->string('why', 6)->comment('See handWords in follow.json');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('image_orders');
            $table->index(['centre_id', 'order_id', 'id']);
        });

        Schema::create('image_letters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('order_id');
            $table->uuid('report_id')->comment('Belongs to exactly this version');
            $table->string('head', 6);
            $table->text('words')->comment('Locked: of the doctor');
            $table->string('next', 6);
            $table->date('next_on')->nullable();
            $table->string('lang', 3)->default('en');
            $table->boolean('whole')->default(false)->comment('The patient also reads the words of the radiologist');
            $table->uuid('shown_by');
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('gone_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'order_id', 'gone_at']);
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('image_orders');
            $table->foreign(['centre_id', 'report_id'])->references(['centre_id', 'id'])->on('image_reports');
        });

        Schema::table('image_orders', function (Blueprint $table): void {
            $table->string('reading', 4)->nullable()->comment('wait, out, or else: the report comes from outside. Null: made before there were reports');
            $table->uuid('reader_id')->nullable()->comment('Reads it now');
            $table->timestampTz('reader_at')->nullable();
            $table->text('read_draft')->nullable()->comment('Locked: not signed yet, only for the reader');
            $table->uuid('report_id')->nullable()->comment('The version that counts');
            $table->timestampTz('reported_at')->nullable();
            $table->string('call', 4)->default('')->comment('open: cannot wait and nobody has confirmed it');
            $table->uuid('holder_id')->nullable();
            $table->timestampTz('holder_at')->nullable();
            $table->timestampTz('called_at')->nullable();
            $table->uuid('report_seen_by')->nullable();
            $table->timestampTz('report_seen_at')->nullable();
            $table->index(['centre_id', 'reading', 'done_at']);
            $table->index(['centre_id', 'call']);
        });

        // A draft by the computer can be for a report too.
        Schema::table('note_helps', function (Blueprint $table): void {
            $table->uuid('image_id')->nullable()->comment('For a report about this picture, not for a note');
        });

        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke update, delete, truncate on image_reports, image_hands from bwm_app');
        DB::statement('revoke delete, truncate on image_letters from bwm_app');
    }

    public function down(): void
    {
        Schema::table('note_helps', fn (Blueprint $table) => $table->dropColumn('image_id'));
        Schema::table('image_orders', fn (Blueprint $table) => $table->dropColumn(['reading', 'reader_id', 'reader_at', 'read_draft', 'report_id', 'reported_at', 'call', 'holder_id', 'holder_at', 'called_at', 'report_seen_by', 'report_seen_at']));
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
