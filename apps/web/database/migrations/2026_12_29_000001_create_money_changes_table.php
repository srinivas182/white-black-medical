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
        Schema::create('money_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 10)->comment('online or bank');
            $table->text('new')->comment('Locked: the new account');
            $table->string('state', 10)->comment('waiting, agreed, stopped or done');
            $table->uuid('asked_by');
            $table->uuid('agreed_by')->nullable();
            $table->uuid('stopped_by')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampsTz();
            $table->index(['centre_id', 'state']);
        });
        DB::statement("create unique index one_money_change_at_a_time on money_changes (centre_id, kind) where state in ('waiting', 'agreed')");
        (new CentreSeparation(DB::connection()))->protect('money_changes');
        DB::statement('revoke delete, truncate on money_changes from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('money_changes');
    }
};
