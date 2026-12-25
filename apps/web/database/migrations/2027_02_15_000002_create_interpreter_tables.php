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
        // Somebody who translates in one online visit. Only with a yes of the patient, and with an own promise.
        Schema::create('interpreters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('call_id');
            $table->text('details')->comment('Locked: name, language, phone');
            $table->string('kind', 10)->comment('trained, team or family');
            $table->uuid('asked_by');
            $table->boolean('agreed')->nullable()->comment('The answer of the patient. Null: not yet');
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('promised_at')->nullable()->comment('Grown up, says everything, keeps it secret, records nothing');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'call_id']);
            $table->foreign(['centre_id', 'call_id'])->references(['centre_id', 'id'])->on('calls')->restrictOnDelete();
        });

        Schema::create('interpreter_links', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('interpreter_id')->index();
            $table->timestampTz('ends_at')->index();
        });

        (new CentreSeparation(DB::connection()))->protect('interpreters');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['interpreter_links', 'interpreters']);
    }
};
