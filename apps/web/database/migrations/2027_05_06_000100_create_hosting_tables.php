<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What this cell costs, how big it is, and how long its regular work takes. Sums only: no centre and no person stands here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosting_numbers', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 20)->comment('Of packages/domain/hosting.json');
            $table->bigInteger('value')->nullable()->comment('Cents, or a plain number. Null: taken out again');
            $table->string('source', 200)->comment('The offer, the invoice or the test it comes from');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->index(['key', 'id']);
        });

        Schema::create('cell_sizes', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->unsignedInteger('centres');
            $table->unsignedBigInteger('database_bytes');
            $table->unsignedBigInteger('file_bytes')->nullable()->comment('Null: the store of files did not answer');
            $table->unsignedBigInteger('messages')->comment('Of the last 30 days, that HQ pays');
            $table->jsonb('packages')->comment('For each package: centres, patients and messages, as sums');
            $table->jsonb('tables')->comment('The biggest tables with their bytes');
            $table->timestampTz('created_at');
        });

        Schema::create('job_times', function (Blueprint $table): void {
            $table->date('day');
            $table->string('job', 80);
            $table->unsignedInteger('every')->comment('Minutes between two starts. 0: once a day or less');
            $table->unsignedInteger('runs')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedBigInteger('total_ms')->default(0);
            $table->unsignedInteger('longest_ms')->default(0);
            $table->primary(['day', 'job']);
        });

        DB::statement('revoke update, delete, truncate on hosting_numbers from bwm_app');
        DB::statement('revoke truncate on cell_sizes, job_times from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['job_times', 'cell_sizes', 'hosting_numbers']);
    }
};
