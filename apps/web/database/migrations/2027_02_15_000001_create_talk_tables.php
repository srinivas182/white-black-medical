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
        // A doctor asks another one about a patient. It belongs to the file.
        Schema::create('talks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('patient_id');
            $table->uuid('asked_by');
            $table->string('kind', 10)->comment('team, named or nameless');
            $table->boolean('urgent')->default(false);
            $table->text('question')->comment('Locked');
            $table->text('shown')->comment('Locked: exactly what the other doctor could read');
            $table->text('yes')->nullable()->comment('Locked: who agreed, how, and the signature');
            $table->string('ended', 10)->nullable()->comment('yes, part, other or none');
            $table->text('end_words')->nullable()->comment('Locked: what was done');
            $table->uuid('ended_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('key');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'ended_at']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Who was asked: somebody of the team, or a doctor elsewhere.
        Schema::create('talk_guests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('talk_id');
            $table->uuid('staff_member_id')->nullable()->comment('Null: a doctor elsewhere');
            $table->text('details')->nullable()->comment('Locked: name, field, registration number, phone, how we know');
            $table->string('state', 10)->default('asked')->comment('asked, advised, declined or stopped');
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('open_until')->nullable()->comment('Only for a doctor elsewhere');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'talk_id']);
            $table->index(['centre_id', 'staff_member_id', 'state']);
            $table->foreign(['centre_id', 'talk_id'])->references(['centre_id', 'id'])->on('talks')->restrictOnDelete();
        });

        // Words, photos and signed advice. Only added to.
        Schema::create('talk_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('talk_id');
            $table->uuid('staff_member_id')->nullable();
            $table->uuid('talk_guest_id')->nullable()->comment('Written by a doctor elsewhere');
            $table->string('kind', 6)->comment('words, photo or advice');
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'talk_id', 'created_at']);
            $table->foreign(['centre_id', 'talk_id'])->references(['centre_id', 'id'])->on('talks')->restrictOnDelete();
        });

        // Finds the centre of a link. The link itself is not kept.
        Schema::create('talk_links', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('talk_guest_id')->index();
            $table->timestampTz('ends_at')->index();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['talks', 'talk_guests', 'talk_lines']);
        DB::statement('revoke update, delete, truncate on talk_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['talk_links', 'talk_lines', 'talk_guests', 'talks']);
    }
};
