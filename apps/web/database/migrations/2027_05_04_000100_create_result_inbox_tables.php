<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tests that are often ordered together, and who reads the results of somebody who is away. */
return new class extends Migration
{
    private const array TABLES = ['order_sets', 'result_stand_ins'];

    public function up(): void
    {
        Schema::create('order_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 40);
            $table->jsonb('tests')->comment('Ids of lab_tests');
            $table->string('reason', 120)->nullable()->comment('Offered as the reason. It can be changed each time');
            $table->uuid('staff_id')->nullable()->comment('Empty: for the whole centre');
            $table->uuid('made_by');
            $table->timestampTz('gone_at')->nullable();
            $table->uuid('gone_by')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'gone_at']);
        });

        Schema::create('result_stand_ins', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_id')->comment('Who is away');
            $table->uuid('cover_id')->comment('Who reads');
            $table->date('first_day');
            $table->date('last_day');
            $table->uuid('made_by');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'ended_at', 'last_day']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on order_sets, result_stand_ins from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);
    }
};
