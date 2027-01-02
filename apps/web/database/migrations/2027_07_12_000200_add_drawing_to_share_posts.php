<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Three kinds of posts, and what is drawn on each. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('share_posts', function (Blueprint $table): void {
            $table->string('kind', 10)->default('challenge');
            $table->string('look', 10)->default('doctor');
            $table->jsonb('things')->default('[]');
            $table->jsonb('tips')->default('[]');
        });
        DB::statement("alter table share_posts add constraint share_posts_kind check (kind in ('challenge', 'solution', 'tips') and (kind <> 'tips' or jsonb_array_length(tips) = 3))");
    }

    public function down(): void
    {
        DB::statement('alter table share_posts drop constraint if exists share_posts_kind');
        Schema::table('share_posts', fn (Blueprint $table) => $table->dropColumn(['kind', 'look', 'things', 'tips']));
    }
};
