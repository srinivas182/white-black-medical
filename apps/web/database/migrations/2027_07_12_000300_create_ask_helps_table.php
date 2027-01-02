<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the helper on the website has answered. The same question again costs nothing. Without numbers in it, and never who asked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ask_helps', function (Blueprint $table): void {
            $table->id();
            $table->string('words', 120);
            $table->string('book', 64)->comment('Which words of the website it knew. Other words, another answer');
            $table->string('answer', 800)->nullable()->comment('Empty: it did not know');
            $table->integer('times')->default(1);
            $table->timestampTz('created_at', 6);
            $table->unique(['words', 'book']);
            $table->index('created_at');
        });
        DB::statement('grant select, insert, delete on ask_helps to bwm_app');
        DB::statement('revoke update, truncate on ask_helps from bwm_app');
        DB::statement('grant update (times) on ask_helps to bwm_app');
        DB::statement('grant usage on sequence ask_helps_id_seq to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('ask_helps');
    }
};
