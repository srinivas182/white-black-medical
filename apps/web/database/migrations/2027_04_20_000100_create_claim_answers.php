<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What medical aids answer to claims, and claims that were sent together. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('claim_id');
            $table->string('key', 100)->comment('The same answer twice counts once');
            $table->string('way', 5)->comment('link or hand');
            $table->string('kind', 5)->comment('paid, less, none or needs');
            $table->date('day');
            $table->date('until')->nullable()->comment('The last day to ask again');
            $table->unsignedInteger('cents')->comment('What the medical aid says that it pays');
            $table->text('body')->comment('Locked: each line, with the words of the medical aid');
            $table->uuid('made_by')->nullable();
            $table->timestampTz('created_at');
            $table->uuid('confirmed_by')->nullable()->comment('Who has read it, and seen the money');
            $table->timestampTz('confirmed_at')->nullable();
            $table->uuid('payment_id')->nullable();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'claim_id'])->references(['centre_id', 'id'])->on('claims');
            $table->index(['centre_id', 'claim_id']);
            $table->index(['centre_id', 'day']);
        });

        Schema::create('claim_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->unsignedInteger('many');
            $table->unsignedBigInteger('cents');
            $table->uuid('made_by');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'number']);
        });

        Schema::table('claims', function (Blueprint $table): void {
            $table->uuid('answer_id')->nullable()->comment('The newest answer. Null: none, or opened again');
            $table->string('answer_kind', 5)->nullable();
        });
        Schema::table('link_jobs', fn (Blueprint $table) => $table->uuid('batch_id')->nullable()->comment('Sent together'));

        array_map(app(CentreSeparation::class)->protect(...), ['claim_answers', 'claim_batches']);
        // What the medical aid said never changes. Only that somebody has read it is added.
        DB::statement('revoke update, delete, truncate on claim_answers, claim_batches from bwm_app');
        DB::statement('grant update (confirmed_by, confirmed_at, payment_id) on claim_answers to bwm_app');
    }

    public function down(): void
    {
        Schema::table('link_jobs', fn (Blueprint $table) => $table->dropColumn('batch_id'));
        Schema::table('claims', fn (Blueprint $table) => $table->dropColumn(['answer_id', 'answer_kind']));
        array_map(Schema::dropIfExists(...), ['claim_batches', 'claim_answers']);
    }
};
