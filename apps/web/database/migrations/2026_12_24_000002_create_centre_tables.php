<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('account_id');
            $table->text('name');
            $table->text('phone');
            $table->jsonb('roles');
            $table->string('status', 20)->default('invited');
            $table->timestampTz('first_opened_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'account_id']);
        });

        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id')->nullable();
            $table->text('actor');
            $table->string('action', 60);
            $table->text('details');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'created_at']);
        });

        Schema::create('hq_activities', function (Blueprint $table): void {
            $table->id();
            $table->uuid('hq_member_id')->nullable();
            $table->string('actor', 120);
            $table->string('action', 60);
            $table->jsonb('details');
            $table->timestampTz('created_at')->index();
        });

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('staff_members');
        $separation->protect('activities');

        // The app can add to a log and read it. It can never change or delete a line.
        DB::statement('revoke update, delete, truncate on activities, hq_activities from bwm_app');
    }

    public function down(): void
    {
        foreach (['hq_activities', 'activities', 'staff_members'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
