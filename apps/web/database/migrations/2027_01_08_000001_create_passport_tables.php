<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What patients write and add themselves. It belongs to the person under a phone number, not to a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('own_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('kind', 10)->comment('medicine or allergy');
            $table->text('details')->comment('Locked');
            $table->date('ended_on')->nullable()->comment('A medicine that is not taken any more');
            $table->timestampsTz();
            $table->index(['person_id', 'kind']);
        });

        Schema::create('papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people')->restrictOnDelete();
            $table->string('kind', 12);
            $table->text('title')->comment('Locked');
            $table->date('day')->comment('Of the paper itself');
            $table->unsignedInteger('bytes');
            $table->timestampTz('created_at');
            $table->index(['person_id', 'day']);
        });

        Schema::table('personal_access_tokens', fn (Blueprint $table) => $table->boolean('door_open')->default(false)->comment('The birth date was typed on this phone'));
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', fn (Blueprint $table) => $table->dropColumn('door_open'));
        Schema::dropIfExists('papers');
        Schema::dropIfExists('own_records');
    }
};
