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
        // The online room of one visit. No picture and no sound is ever kept.
        Schema::create('calls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('visit_id');
            $table->timestampTz('invited_at')->nullable();
            $table->timestampTz('agreed_at')->nullable()->comment('The yes to this online visit');
            $table->unsignedSmallInteger('agreed_version')->nullable()->comment('Which words the patient read');
            $table->uuid('agreed_by')->nullable()->comment('The person of the account');
            $table->string('want', 10)->nullable()->comment('video, voice or chat');
            $table->text('place')->nullable()->comment('Locked: where the patient is, for an emergency');
            $table->text('reach')->nullable()->comment('Locked: the phone next to the patient');
            $table->timestampTz('came_at')->nullable();
            $table->timestampTz('patient_seen_at')->nullable();
            $table->timestampTz('staff_seen_at')->nullable();
            $table->timestampTz('admitted_at')->nullable();
            $table->uuid('admitted_by')->nullable();
            $table->string('known', 10)->nullable()->comment('How we know who it is');
            $table->uuid('known_by')->nullable();
            $table->string('used', 10)->nullable()->comment('video, voice, chat or phone');
            $table->unsignedSmallInteger('drops')->default(0)->comment('How often a weak line took the picture away');
            $table->string('ended', 10)->nullable()->comment('enough, come, help or broken');
            $table->timestampTz('ended_at')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'visit_id']);
            $table->index(['centre_id', 'ended_at']);
            $table->foreign(['centre_id', 'visit_id'])->references(['centre_id', 'id'])->on('visits')->restrictOnDelete();
        });

        // The chat belongs to the file of the patient. The picture lies locked on the disk of papers.
        Schema::create('call_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('call_id');
            $table->uuid('staff_member_id')->nullable()->comment('Null: the patient');
            $table->text('words')->nullable()->comment('Locked');
            $table->unsignedInteger('bytes')->nullable()->comment('Size of the picture, if there is one');
            $table->uuid('key');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'call_id', 'created_at']);
            $table->foreign(['centre_id', 'call_id'])->references(['centre_id', 'id'])->on('calls')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), ['calls', 'call_lines']);
        DB::statement('revoke update, delete, truncate on call_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['call_lines', 'calls']);
    }
};
