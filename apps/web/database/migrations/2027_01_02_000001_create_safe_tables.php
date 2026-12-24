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
        Schema::table('bill_settings', fn (Blueprint $table) => $table->unsignedInteger('small_difference_cents')->default(0)->comment('Up to this a person closes the own drawer with a reason, without a yes'));

        // What drawers bring into the safe follows from the drawers. Here is only what happens after that.
        Schema::create('safe_moves', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 10)->comment('bank, out, in, count or undo');
            $table->integer('amount_cents')->comment('Below zero: out of the safe. For a count: the difference');
            $table->text('note')->nullable()->comment('Locked: number of the slip, or the reason');
            $table->uuid('undoes_id')->nullable();
            $table->date('day');
            $table->uuid('key');
            $table->uuid('moved_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'undoes_id']);
            $table->index(['centre_id', 'day']);
        });
        DB::statement("alter table safe_moves add constraint safe_move_kind check (kind in ('bank', 'out', 'in', 'count', 'undo'))");

        Schema::create('bank_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('safe_move_id');
            $table->uuid('checked_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'safe_move_id']);
            $table->foreign(['centre_id', 'safe_move_id'])->references(['centre_id', 'id'])->on('safe_moves')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('safe_moves');
        $separation->protect('bank_checks');
        // A mistake is corrected with a new line, as with payments.
        DB::statement('revoke update, delete, truncate on safe_moves, bank_checks from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_checks');
        Schema::dropIfExists('safe_moves');
        Schema::table('bill_settings', fn (Blueprint $table) => $table->dropColumn('small_difference_cents'));
    }
};
