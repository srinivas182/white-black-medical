<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HQ chooses a real photo for a post. Empty: the photo that came with the post. 'none': it is drawn. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('share_posts', fn (Blueprint $table) => $table->string('photo', 20)->default(''));
    }

    public function down(): void
    {
        Schema::table('share_posts', fn (Blueprint $table) => $table->dropColumn('photo'));
    }
};
