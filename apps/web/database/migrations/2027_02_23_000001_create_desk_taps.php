<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What reception did without internet, and what came of it. The key makes sure that a tap counts once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desk_taps', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('staff_member_id');
            $table->string('kind', 8);
            $table->string('state', 8)->comment('done, or by_hand: a person solved it');
            $table->uuid('patient_id')->nullable();
            $table->uuid('visit_id')->nullable();
            $table->uuid('bill_id')->nullable();
            $table->text('words')->nullable()->comment('Locked: the answer, the number on the paper, or how it was solved');
            $table->timestampTz('happened_at')->comment('When it was tapped');
            $table->timestampTz('created_at')->comment('When it came here');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'created_at']);
        });
        (new CentreSeparation(DB::connection()))->protect('desk_taps');
        DB::statement('revoke update, delete, truncate on desk_taps from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('desk_taps');
    }
};
