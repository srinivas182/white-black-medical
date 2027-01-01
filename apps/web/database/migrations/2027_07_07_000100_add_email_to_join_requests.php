<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_requests', function (Blueprint $table): void {
            $table->text('email')->nullable()->comment('Locked. If the person gave one');
        });
    }

    public function down(): void
    {
        Schema::table('join_requests', fn (Blueprint $table) => $table->dropColumn('email'));
    }
};
