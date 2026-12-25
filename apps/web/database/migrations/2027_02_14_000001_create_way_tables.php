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
        // The own way of a centre through a visit. A version that was used is never changed: the next one is a new line.
        Schema::create('ways', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });

        Schema::create('way_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('way_id');
            $table->unsignedSmallInteger('number');
            $table->string('state', 8)->comment('draft, asked, live or old');
            $table->jsonb('services')->default('[]')->comment('Empty: every visit that has no own way');
            $table->jsonb('steps');
            $table->uuid('made_by');
            $table->uuid('agreed_by')->nullable();
            $table->string('answer', 300)->nullable()->comment('Why the owner said no');
            $table->timestampTz('began_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'way_id', 'number']);
            $table->index(['centre_id', 'state']);
            $table->foreign(['centre_id', 'way_id'])->references(['centre_id', 'id'])->on('ways')->restrictOnDelete();
        });

        // A visit keeps the version with which it began.
        Schema::create('visit_ways', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('visit_id');
            $table->uuid('way_version_id');
            $table->timestampsTz();
            $table->unique(['centre_id', 'visit_id']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
            $table->foreign(['centre_id', 'way_version_id'])->references(['centre_id', 'id'])->on('way_versions')->restrictOnDelete();
        });

        // Who did which step and when. Only added to: a mistake gets a new line.
        Schema::create('way_marks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('visit_id');
            $table->string('step', 40);
            $table->string('kind', 7)->comment('done, skipped or back');
            $table->string('answer', 20)->nullable();
            $table->text('words')->nullable()->comment('Locked');
            $table->unsignedInteger('took')->nullable()->comment('Minutes since it was the turn of this step');
            $table->uuid('staff_member_id');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'visit_id', 'created_at']);
            $table->index(['centre_id', 'created_at']);
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
        });

        Schema::create('way_proofs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('way_mark_id');
            $table->text('signature')->nullable()->comment('Locked: who, for whom, the text on the screen and the line that was drawn');
            $table->boolean('photo')->default(false)->comment('The file is locked on the disk');
            $table->text('witness')->nullable()->comment('Locked: who saw it when there is no photo');
            $table->text('spot')->nullable()->comment('Locked. Gone after 90 days');
            $table->timestampsTz();
            $table->unique(['centre_id', 'way_mark_id']);
            $table->foreign(['centre_id', 'way_mark_id'])->references(['centre_id', 'id'])->on('way_marks')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['ways', 'way_versions', 'visit_ways', 'way_marks', 'way_proofs']);
        DB::statement('revoke update, delete, truncate on way_marks from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['way_proofs', 'way_marks', 'visit_ways', 'way_versions', 'ways']);
    }
};
