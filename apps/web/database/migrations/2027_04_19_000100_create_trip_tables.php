<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Emergency trips of a centre, and the emergency card that belongs to a patient. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key')->comment('Made on the phone, before there is internet');
            $table->unsignedInteger('number');
            $table->string('state', 6)->default('on')->comment('on, handed or off');
            $table->text('who')->comment('Locked: name, age and sex, as far as known');
            $table->uuid('patient_id')->nullable()->comment('The file, when somebody has checked who it is');
            $table->boolean('to_us')->default(false);
            $table->timestampTz('due_at')->nullable();
            $table->string('ended', 8)->nullable();
            $table->text('taken')->nullable()->comment('Locked: who took over');
            $table->uuid('taken_by')->nullable();
            $table->timestampTz('handed_at')->nullable()->comment('When it was tapped');
            $table->timestampTz('closed_at')->nullable()->comment('When the server heard of it');
            $table->uuid('made_by');
            $table->timestampTz('started_at');
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'number']);
            $table->foreign(['centre_id', 'patient_id'])->references(['centre_id', 'id'])->on('patients');
            $table->index(['centre_id', 'state', 'started_at']);
        });

        // Nobody can change a line. Something wrong is taken back with another line.
        Schema::create('trip_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('trip_id');
            $table->uuid('key');
            $table->string('kind', 8);
            $table->string('mark', 8)->nullable()->comment('Only for the times: called, go, there, leave or door');
            $table->text('body')->comment('Locked');
            $table->boolean('late')->default(false)->comment('It came after somebody had taken over');
            $table->uuid('made_by');
            $table->timestampTz('at')->comment('When it was tapped');
            $table->timestampTz('created_at');
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'trip_id'])->references(['centre_id', 'id'])->on('trips');
            $table->index(['centre_id', 'trip_id', 'at']);
        });

        // A handover for somebody without an account. Nothing about health in it, and only a fingerprint of the code.
        Schema::create('trip_links', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
            $table->uuid('for_centre_id');
            $table->uuid('trip_id')->index();
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('ends_at')->index();
        });

        // Belongs to the patient, like the passport.
        Schema::create('emergency_cards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('person_id')->unique()->constrained('people')->restrictOnDelete();
            $table->text('body')->nullable()->comment('Locked. Null: turned off');
            $table->char('fingerprint', 64)->nullable()->unique();
            $table->text('code')->nullable()->comment('Locked, because the patient sees it again');
            $table->timestampTz('agreed_at')->nullable();
            $table->timestampsTz();
            $table->index('account_id');
        });

        Schema::create('emergency_looks', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('card_id')->constrained('emergency_cards')->restrictOnDelete();
            $table->uuid('for_centre_id');
            $table->uuid('trip_id');
            $table->uuid('staff_member_id');
            $table->text('name')->comment('Locked');
            $table->string('reason', 8);
            $table->char('fingerprint', 64)->comment('A new number on the card closes it');
            $table->timestampTz('ends_at');
            $table->timestampTz('created_at');
            $table->index(['card_id', 'created_at']);
            $table->index(['trip_id', 'staff_member_id']);
        });

        array_map(app(CentreSeparation::class)->protect(...), ['trips', 'trip_lines']);
        DB::statement('revoke delete, truncate on trips, emergency_cards from bwm_app');
        DB::statement('revoke update, delete, truncate on trip_lines, emergency_looks from bwm_app');
        $this->erasing(<<<'SQL'
                delete from emergency_looks where card_id in (select id from emergency_cards where account_id = who or person_id in (select id from people where account_id = who));
                delete from emergency_cards where account_id = who or person_id in (select id from people where account_id = who);
            SQL);
    }

    /** The one way to erase an account now takes the emergency cards too. The rest is as in 2027_02_25_000001. */
    private function erasing(string $more): void
    {
        DB::unprepared(<<<SQL
            create or replace function erase_account(who uuid, empty_phone text) returns void language plpgsql security definer set search_path = public, pg_temp as \$\$
            declare many smallint;
            begin
                perform 1 from accounts where id = who and leave_on is not null and leave_on <= now() for update;
                if not found then raise exception 'This account did not ask for it, or the time is not over.'; end if;
                select count(*) into many from people where account_id = who;
                {$more}
                delete from passport_looks where share_id in (select id from passport_shares where account_id = who or person_id in (select id from people where account_id = who));
                delete from passport_shares where account_id = who or person_id in (select id from people where account_id = who);
                delete from papers where person_id in (select id from people where account_id = who);
                delete from consents where account_id = who or person_id in (select id from people where account_id = who);
                delete from home_helps where account_id = who;
                update home_helps set helper_id = null, state = case when state in ('asked', 'on') then 'stopped' else state end where helper_id = who;
                delete from people where account_id = who;
                delete from help_messages where request_id in (select id from help_requests where account_id = who and for_centre_id is null and vendor_id is null and id not in (select request_id from support_looks where request_id is not null));
                delete from help_requests where account_id = who and for_centre_id is null and vendor_id is null and id not in (select request_id from support_looks where request_id is not null);
                delete from account_events where account_id = who;
                delete from sign_in_codes where phone_index = (select phone_index from accounts where id = who);
                delete from personal_access_tokens where tokenable_id = who;
                update accounts set phone_index = encode(sha256(('gone:' || who)::bytea), 'hex'), phone = empty_phone, authenticator_secret = null, authenticator_confirmed_at = null, authenticator_last_step = null,
                    recovery_codes = null, verified_at = null, remember_token = null, new_owner_asked_at = null, parked_at = null, leave_on = null, session_round = session_round + 1 where id = who;
                insert into account_erasures (people, created_at) values (many, now());
            end \$\$;
            SQL);
    }

    public function down(): void
    {
        $this->erasing('');
        array_map(Schema::dropIfExists(...), ['emergency_looks', 'emergency_cards', 'trip_links', 'trip_lines', 'trips']);
    }
};
