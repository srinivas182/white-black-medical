<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Directory tables: a request exists before there is a centre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('join_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('number')->generatedAs()->unique();
            $table->string('centre_name', 120);
            $table->string('town', 80);
            $table->string('package', 40);
            $table->string('practice_number', 20)->nullable();
            // Of a person, so locked.
            $table->text('contact_name');
            $table->text('phone');
            $table->char('phone_index', 64)->index();
            $table->string('stage', 20)->default('new');
            $table->jsonb('checks');
            $table->text('reason')->nullable();
            $table->uuid('handled_by')->nullable();
            $table->uuid('opened_centre_id')->nullable()->comment('The centre that came out of this request');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['stage', 'created_at']);
        });
        Schema::table('staff_members', function (Blueprint $table): void {
            $table->timestampTz('invited_at')->nullable();
        });
        Schema::table('workplaces', function (Blueprint $table): void {
            $table->timestampTz('invitation_ends_at')->nullable()->comment('Empty: the person has come in');
        });
        Schema::table('centres', function (Blueprint $table): void {
            $table->timestampTz('first_opened_at')->nullable()->comment('The first person of the centre has come in');
        });
    }

    public function down(): void
    {
        Schema::table('centres', fn (Blueprint $table) => $table->dropColumn('first_opened_at'));
        Schema::table('workplaces', fn (Blueprint $table) => $table->dropColumn('invitation_ends_at'));
        Schema::table('staff_members', fn (Blueprint $table) => $table->dropColumn('invited_at'));
        Schema::dropIfExists('join_requests');
    }
};
