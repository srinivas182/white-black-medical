<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Photos and words for a walk, proof for a repair, policies next to the methods of the laboratory, and risks. */
return new class extends Migration
{
    private const array TABLES = ['quality_marks', 'quality_task_lines', 'quality_risks', 'quality_risk_lines', 'quality_scales', 'policy_nudges'];

    public function up(): void
    {
        Schema::create('quality_risks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->text('title')->comment('Locked');
            $table->text('plan')->comment('Locked: what we do about it');
            $table->unsignedSmallInteger('likely')->comment('1 to 3, today');
            $table->unsignedSmallInteger('bad')->comment('1 to 3, today');
            $table->unsignedSmallInteger('first')->comment('Likely times bad, on the first day');
            $table->uuid('for_id');
            $table->date('look_on')->comment('Somebody looks again');
            $table->string('state', 6)->default('open')->comment('open or closed');
            $table->uuid('made_by');
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'state', 'look_on']);
        });

        Schema::create('quality_risk_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('risk_id');
            $table->unsignedSmallInteger('likely');
            $table->unsignedSmallInteger('bad');
            $table->text('words')->comment('Locked');
            $table->uuid('by_id');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'risk_id'])->references(['centre_id', 'id'])->on('quality_risks');
            $table->index(['centre_id', 'risk_id', 'id']);
        });

        Schema::create('quality_scales', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id')->unique();
            $table->jsonb('likely')->comment('Three words of the centre');
            $table->jsonb('bad');
            $table->timestampsTz();
        });

        Schema::table('quality_tasks', function (Blueprint $table): void {
            $table->uuid('risk_id')->nullable();
            $table->string('line', 20)->nullable()->comment('Which line of the walk');
            $table->boolean('want_photo')->default(false);
            $table->string('look', 4)->default('')->comment('wait, fine or back: somebody else looks if it is really done');
            $table->uuid('looked_by')->nullable();
            $table->timestampTz('looked_at')->nullable();
            $table->boolean('alone')->default(false)->comment('Nobody else could look');
        });

        Schema::table('quality_rounds', fn (Blueprint $table) => $table->timestampTz('sent_at')->nullable()->comment('A phone without internet kept it, and sent it then'));

        Schema::create('quality_task_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('task_id');
            $table->text('words')->comment('Locked');
            $table->uuid('by_id');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'task_id'])->references(['centre_id', 'id'])->on('quality_tasks');
            $table->index(['centre_id', 'task_id', 'id']);
        });

        // A walk itself can never be changed. A photo can be taken away when a person is on it, and that stays visible.
        Schema::create('quality_marks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('round_id')->nullable();
            $table->uuid('task_id')->nullable();
            $table->string('line', 20)->nullable();
            $table->text('words')->nullable()->comment('Locked');
            $table->boolean('photo')->default(false);
            $table->uuid('by_id');
            $table->timestampTz('gone_at')->nullable();
            $table->uuid('gone_by')->nullable();
            $table->text('gone_why')->nullable()->comment('Locked');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->foreign(['centre_id', 'round_id'])->references(['centre_id', 'id'])->on('quality_rounds');
            $table->foreign(['centre_id', 'task_id'])->references(['centre_id', 'id'])->on('quality_tasks');
            $table->index(['centre_id', 'round_id']);
            $table->index(['centre_id', 'task_id']);
        });

        // A policy has versions, a second person and readers, exactly like a method of the laboratory. So it is the same table.
        Schema::table('lab_methods', function (Blueprint $table): void {
            $table->string('area', 6)->default('lab')->comment('lab or policy');
            $table->jsonb('roles')->default('[]')->comment('Who has to read a policy. Empty: everybody');
        });
        Schema::table('lab_method_versions', fn (Blueprint $table) => $table->text('alone')->nullable()->comment('Why nobody else has approved it. Only for a policy'));

        Schema::create('policy_nudges', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->uuid('by_id');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'staff_member_id', 'created_at']);
        });

        array_map(app(CentreSeparation::class)->protect(...), self::TABLES);
        DB::statement('revoke delete, truncate on '.implode(', ', self::TABLES).' from bwm_app');
        DB::statement('revoke update on quality_task_lines, quality_risk_lines, policy_nudges from bwm_app');
    }

    public function down(): void
    {
        Schema::table('lab_method_versions', fn (Blueprint $table) => $table->dropColumn('alone'));
        Schema::table('lab_methods', fn (Blueprint $table) => $table->dropColumn(['area', 'roles']));
        array_map(Schema::dropIfExists(...), ['policy_nudges', 'quality_marks', 'quality_task_lines']);
        Schema::table('quality_tasks', fn (Blueprint $table) => $table->dropColumn(['risk_id', 'line', 'want_photo', 'look', 'looked_by', 'looked_at', 'alone']));
        Schema::table('quality_rounds', fn (Blueprint $table) => $table->dropColumn('sent_at'));
        array_map(Schema::dropIfExists(...), ['quality_scales', 'quality_risk_lines', 'quality_risks']);
    }
};
