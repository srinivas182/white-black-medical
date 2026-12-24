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
        // Directory: finds the centre of a link. No name, no amount, and the link itself only as a fingerprint.
        Schema::create('pay_links', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('bill_id');
            $table->timestampTz('ends_at')->index();
        });

        Schema::create('online_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary()->comment('Our number at the service');
            $table->uuid('centre_id');
            $table->uuid('bill_id');
            $table->string('service', 40);
            $table->integer('amount_cents');
            $table->char('currency', 3);
            $table->string('state', 10)->default('open')->comment('open, paid, failed or ended');
            $table->text('page')->nullable()->comment('Locked: where the patient pays');
            $table->uuid('payment_id')->nullable()->comment('The line on the bill');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'bill_id']);
            $table->foreign(['centre_id', 'bill_id'])->references(['centre_id', 'id'])->on('bills')->restrictOnDelete();
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->uuid('id')->primary()->comment('Our number at the service, so the money goes back once');
            $table->uuid('centre_id');
            $table->uuid('online_payment_id');
            $table->uuid('bill_id');
            $table->integer('amount_cents');
            $table->text('reason')->comment('Locked');
            $table->string('state', 10)->default('waiting')->comment('waiting, refused, sent, done or failed');
            $table->string('note', 200)->nullable()->comment('What the service said, in our words');
            $table->uuid('key');
            $table->uuid('asked_by');
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('accepted_at')->nullable()->comment('When the service took it');
            $table->timestampsTz();
            $table->unique(['centre_id', 'key']);
            $table->index(['centre_id', 'state']);
            $table->index(['centre_id', 'bill_id']);
            $table->foreign(['centre_id', 'online_payment_id'])->references(['centre_id', 'id'])->on('online_payments')->restrictOnDelete();
        });
        DB::statement('alter table refunds add constraint refund_is_money check (amount_cents > 0)');

        Schema::table('payments', fn (Blueprint $table) => $table->uuid('received_by')->nullable()->change());

        $separation = new CentreSeparation(DB::connection());
        $separation->protect('online_payments');
        $separation->protect('refunds');
        DB::statement('revoke delete, truncate on online_payments, refunds from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['refunds', 'online_payments', 'pay_links']);
    }
};
