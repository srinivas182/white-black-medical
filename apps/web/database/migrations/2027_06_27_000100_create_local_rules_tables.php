<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Papers that a country asks for, who has looked up a number at the council, and the first practice of a country. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('country_forms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('country', 2);
            $table->string('title', 100);
            $table->string('who', 6)->comment('doctor or care: who may sign it');
            $table->string('source', 300)->comment('Where it stands that this paper is needed');
            $table->json('fields');
            $table->foreignUuid('replaces_id')->nullable()->comment('The paper before it. It ends when this one is checked');
            $table->foreignUuid('made_by')->constrained('hq_members');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->foreignUuid('checked_id')->nullable()->constrained('hq_members');
            $table->string('checked_by', 120)->nullable();
            $table->string('expert', 120)->nullable()->comment('Who works there and has read it');
            $table->string('expert_is', 120)->nullable()->comment('What this person does');
            $table->date('read_on')->nullable();
            $table->timestampTz('checked_at', 6)->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->string('off_by', 120)->nullable();
            $table->index(['country', 'created_at']);
        });
        Schema::create('country_pilots', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('country', 2);
            $table->foreignUuid('for_centre_id')->constrained('centres');
            $table->string('by', 120);
            $table->timestampTz('created_at', 6);
            $table->timestampTz('off_at')->nullable();
        });
        Schema::create('local_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unsignedInteger('number');
            $table->foreignUuid('form_id')->constrained('country_forms');
            $table->uuid('patient_id');
            $table->text('body')->comment('Locked. Who it is about, the answers, and who signed');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('back_at', 6)->nullable();
            $table->uuid('back_by')->nullable();
            $table->text('back_why')->nullable()->comment('Locked');
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'patient_id']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients')->restrictOnDelete();
        });
        Schema::create('register_looks', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('staff_member_id');
            $table->string('result', 6)->comment('yes, limits, no or none: no register for this work');
            $table->text('body')->comment('Locked. The number, how somebody looked, and what stood there');
            $table->date('looked_on');
            $table->date('until')->nullable()->comment('The last day, as the register says');
            $table->boolean('alone')->default(false)->comment('Typed by the person: nobody else works there who could look');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->index(['centre_id', 'staff_member_id', 'id']);
        });
        DB::statement('create unique index country_pilots_one on country_pilots (country) where off_at is null');
        DB::statement('alter table country_forms add constraint country_form_two_people check (checked_id is null or (checked_id <> made_by and expert is not null and expert_is is not null and read_on is not null))');
        DB::statement('alter table register_looks add constraint register_look_not_own check (alone = (staff_member_id = made_by))');
        DB::statement("alter table register_looks add constraint register_look_result check (result in ('yes', 'limits', 'no', 'none'))");
        $separation = app(CentreSeparation::class);

        foreach (['local_papers', 'register_looks'] as $name) {
            $separation->protect($name);
        }

        DB::statement('grant select, insert on country_forms, country_pilots to bwm_app');
        DB::statement('grant usage, select on sequence country_pilots_id_seq to bwm_app');
        DB::statement('revoke update, delete, truncate on country_forms, country_pilots, local_papers, register_looks from bwm_app');
        DB::statement('grant update (checked_id, checked_by, expert, expert_is, read_on, checked_at, off_at, off_by) on country_forms to bwm_app');
        DB::statement('grant update (off_at) on country_pilots to bwm_app');
        DB::statement('grant update (back_at, back_by, back_why) on local_papers to bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['register_looks', 'local_papers', 'country_pilots', 'country_forms']);
    }
};
