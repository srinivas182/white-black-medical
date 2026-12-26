<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who said yes to going live, and how the first bookings go. Both belong to HQ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('launch_signs', function (Blueprint $table): void {
            $table->id();
            $table->string('door', 10)->comment('pilot, web or apps');
            $table->string('kind', 4)->comment('yes or stop');
            $table->string('words', 300)->nullable();
            $table->foreignUuid('hq_member_id')->constrained('hq_members')->restrictOnDelete();
            $table->string('by', 120);
            $table->timestampTz('created_at');
            $table->index(['door', 'id']);
        });

        Schema::create('booking_counts', function (Blueprint $table): void {
            $table->foreignUuid('for_centre_id')->constrained('centres')->cascadeOnDelete();
            $table->date('day');
            $table->string('step', 10);
            $table->unsignedInteger('n')->comment('Only how many. Never who');
            $table->primary(['for_centre_id', 'day', 'step']);
            $table->index(['step', 'day']);
        });

        DB::statement('revoke update, delete, truncate on launch_signs from bwm_app');
        DB::statement('revoke truncate on booking_counts from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['booking_counts', 'launch_signs']);
    }
};
