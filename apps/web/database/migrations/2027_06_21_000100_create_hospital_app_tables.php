<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sums over many hospitals only. On purpose no centre and no patient stands here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospital_app_weeks', function (Blueprint $table): void {
            $table->date('week')->comment('The Monday');
            $table->string('key', 20)->comment('A step or a kind of question from hospital-app.json');
            $table->unsignedInteger('centres');
            $table->unsignedInteger('of');
            $table->unsignedInteger('done');
            $table->jsonb('waits')->default('[]')->comment('Questions by how long they waited');
            $table->timestampTz('counted_at');
            $table->primary(['week', 'key']);
        });
        Schema::create('hospital_app_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 20);
            $table->string('words', 300)->comment('What HQ made better, for everybody to read');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
        });
        DB::statement('grant select, insert, update, delete on hospital_app_weeks to bwm_app');
        DB::statement('grant select, insert on hospital_app_changes to bwm_app');
        DB::statement('revoke update, delete, truncate on hospital_app_changes from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['hospital_app_changes', 'hospital_app_weeks']);
    }
};
