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
        $connection = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 20);
            $table->string('service', 40);
            $table->text('keys')->comment('Locked. Never sent to a screen again');
            $table->boolean('active')->default(true);
            $table->timestampTz('tested_at')->nullable();
            $table->boolean('test_ok')->nullable();
            $table->string('test_note', 200)->nullable();
            $table->timestampsTz();
        };
        $message = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('template', 40);
            $table->text('phone')->comment('Locked');
            $table->text('values')->nullable()->comment('Locked. Empty for a sign-in code');
            $table->jsonb('ways')->comment('Ways that are still to try');
            $table->string('way', 20)->nullable();
            $table->string('state', 20);
            $table->string('reason', 200)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->string('service_id', 200)->nullable()->index()->comment('The number the service gave it');
            $table->timestampTz('send_after')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
        };

        Schema::create('connections', function (Blueprint $table) use ($connection): void {
            $connection($table);
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'kind']);
        });
        Schema::create('hq_connections', function (Blueprint $table) use ($connection): void {
            $connection($table);
            $table->boolean('shared')->default(false)->comment('Centres without their own may use it');
            $table->unique('kind');
        });
        Schema::create('messages', function (Blueprint $table) use ($message): void {
            $message($table);
            $table->uuid('centre_id');
            $table->uuid('patient_id')->nullable();
            $table->index(['centre_id', 'created_at']);
        });
        Schema::create('hq_messages', function (Blueprint $table) use ($message): void {
            $message($table);
            $table->string('about', 60)->nullable()->index();
            $table->index('created_at');
        });
        Schema::create('launch_checks', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->string('note', 300);
            $table->string('done_by', 120);
            $table->timestampTz('done_at');
        });
        Schema::table('patients', function (Blueprint $table): void {
            $table->string('messages', 10)->nullable()->comment('yes, no or stop. Empty: not asked');
        });

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('connections');
        $separation->protect('messages');
    }

    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('messages'));
        array_map(Schema::dropIfExists(...), ['launch_checks', 'hq_messages', 'messages', 'hq_connections', 'connections']);
    }
};
