<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What HQ changed in the Share and Earn library. Everything else comes from packages/domain/share-library.json. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('share_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 40);
            $table->string('for', 20);
            $table->string('title', 120);
            $table->string('text', 400);
            $table->string('ask', 160);
            $table->string('tag', 60);
            $table->boolean('hidden')->default(false);
            $table->string('state', 8)->comment('asked, agreed or old');
            $table->foreignUuid('made_id')->constrained('hq_members');
            $table->string('made_by', 120);
            $table->string('agreed_by', 120)->nullable();
            $table->timestampsTz(6);
            $table->index(['key', 'state']);
        });
        DB::statement("alter table share_posts add constraint share_posts_state check (state in ('asked', 'agreed', 'old') and (state = 'asked') = (agreed_by is null))");
        // One that counts and one that waits, never more.
        DB::statement("create unique index share_posts_one on share_posts (key, state) where state in ('asked', 'agreed')");
        DB::statement('grant select, insert, delete on share_posts to bwm_app');
        DB::statement('revoke update, truncate on share_posts from bwm_app');
        DB::statement('grant update (state, agreed_by, updated_at) on share_posts to bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('share_posts');
    }
};
