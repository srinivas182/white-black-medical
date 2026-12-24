<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['drawers', 'drawer_moves', 'drawer_counts'];

    public function up(): void
    {
        Schema::create('drawers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('staff_member_id')->comment('Whose drawer it is');
            $table->string('state', 10)->default('open');
            $table->integer('float_cents')->comment('Cash for change at the start');
            $table->boolean('by_itself')->default(false)->comment('Opened by the first cash of a person who had not started a drawer');
            $table->timestampTz('opened_at');
            $table->date('closed_day')->nullable();
            $table->integer('counted_cents')->nullable();
            $table->integer('expected_cents')->nullable()->comment('Kept when the drawer is finished');
            $table->text('reason')->nullable()->comment('Locked: why the count differs');
            $table->text('note')->nullable()->comment('Locked: why the count was sent back');
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'closed_day']);
        });
        DB::statement("alter table drawers add constraint drawer_state check (state in ('open', 'counted', 'waiting', 'agreed') and float_cents >= 0)");
        DB::statement("create unique index one_open_drawer_per_person on drawers (centre_id, staff_member_id) where state = 'open'");

        Schema::create('drawer_moves', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('drawer_id');
            $table->integer('amount_cents')->comment('Below zero: taken out');
            $table->text('reason')->comment('Locked');
            $table->uuid('key');
            $table->uuid('moved_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'drawer_id']);
            $table->foreign(['centre_id', 'drawer_id'])->references(['centre_id', 'id'])->on('drawers')->restrictOnDelete();
        });

        Schema::create('drawer_counts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('drawer_id');
            $table->jsonb('pieces')->comment('How many of each note and coin, by cents');
            $table->integer('total_cents');
            $table->integer('expected_cents');
            $table->uuid('key');
            $table->uuid('counted_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'drawer_id']);
            $table->foreign(['centre_id', 'drawer_id'])->references(['centre_id', 'id'])->on('drawers')->restrictOnDelete();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->uuid('drawer_id')->nullable();
            $table->index(['centre_id', 'drawer_id']);
            $table->foreign(['centre_id', 'drawer_id'])->references(['centre_id', 'id'])->on('drawers')->restrictOnDelete();
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);

        // Each count and each move stays as it was. A finished drawer cannot be changed any more, not by the app either.
        DB::statement('revoke update, delete, truncate on drawer_moves, drawer_counts from bwm_app');
        DB::statement('revoke delete, truncate on drawers from bwm_app');
        DB::statement("create policy finished_stays on drawers as restrictive for update using (state <> 'agreed') with check (true)");
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['centre_id', 'drawer_id']);
            $table->dropColumn('drawer_id');
        });
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
