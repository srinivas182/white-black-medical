<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The phone apps: notifications, the oldest version that still works, and accounts that people delete. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->string('app', 8)->nullable();
            $table->string('app_version', 20)->nullable();
        });

        Schema::create('push_phones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained()->cascadeOnDelete();
            // Signing out deletes the token, in every way there is. So the phone goes with it.
            $table->foreignId('token_id')->unique()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('app', 8);
            $table->text('address')->comment('Locked');
            $table->char('address_index', 64)->unique()->comment('One phone belongs to one account: the last one that signed in');
            $table->jsonb('off')->default('[]')->comment('Groups that this person does not want');
            $table->boolean('quiet')->default(true)->comment('No sound at night');
            $table->timestampsTz();
            $table->index(['account_id', 'app']);
        });

        // Tapping a notification asks the server where to go. The phone, Expo, Apple and Google only see this number.
        Schema::create('push_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained()->cascadeOnDelete();
            $table->string('open', 40);
            $table->timestampTz('created_at')->index();
        });

        Schema::create('push_tickets', function (Blueprint $table): void {
            $table->string('id', 80)->primary()->comment('Number of the push service');
            $table->uuid('for_centre_id')->nullable();
            $table->uuid('message_id')->index();
            $table->foreignUuid('push_phone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 6)->default('sent')->comment('sent, ok or failed');
            $table->timestampTz('created_at')->index();
        });

        Schema::create('app_rules', function (Blueprint $table): void {
            $table->string('app', 8)->primary();
            $table->string('oldest', 20)->default('0.0.0')->comment('Older ones have to be updated');
            $table->string('ios_link', 200)->default('');
            $table->string('android_link', 200)->default('');
            $table->string('changed_by', 80)->nullable();
            $table->timestampTz('updated_at')->nullable();
        });
        DB::table('app_rules')->insert(array_map(fn (string $app): array => ['app' => $app], ['patient', 'care', 'delivery']));

        // For the support page that opens without sign-in. Both stores ask for it.
        Schema::create('app_contact', function (Blueprint $table): void {
            $table->smallInteger('id')->primary();
            $table->string('email', 200)->default('');
            $table->string('phone', 30)->default('');
        });
        DB::table('app_contact')->insert(['id' => 1]);

        Schema::table('accounts', fn (Blueprint $table) => $table->timestampTz('leave_on')->nullable()->index()->comment('The person deletes the account. Erased after this time'));

        Schema::create('account_erasures', function (Blueprint $table): void {
            $table->id();
            $table->smallInteger('people')->comment('How many people were under it. Nothing about who');
            $table->timestampTz('created_at');
        });

        $this->erasing();
        DB::statement('revoke insert, delete, truncate on app_rules, app_contact from bwm_app');
        DB::statement('revoke insert, update, delete, truncate on account_erasures from bwm_app');
    }

    /**
     * Answers and history of a person can only be added to: the app has no right to delete them. So the one way to erase is this
     * function. It works for an account that asked for it, and after the time to think is over. The app cannot get around that.
     * The empty row stays, without phone and without anything else, because old work of staff can point to it.
     */
    private function erasing(): void
    {
        DB::unprepared(<<<'SQL'
            create function erase_account(who uuid, empty_phone text) returns void language plpgsql security definer set search_path = public, pg_temp as $$
            declare many smallint;
            begin
                perform 1 from accounts where id = who and leave_on is not null and leave_on <= now() for update;
                if not found then raise exception 'This account did not ask for it, or the time is not over.'; end if;
                select count(*) into many from people where account_id = who;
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
            end $$;
            revoke all on function erase_account(uuid, text) from public;
            grant execute on function erase_account(uuid, text) to bwm_app;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop function if exists erase_account(uuid, text)');
        array_map(Schema::dropIfExists(...), ['account_erasures', 'app_contact', 'app_rules', 'push_tickets', 'push_notes', 'push_phones']);
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('leave_on'));
        Schema::table('personal_access_tokens', fn (Blueprint $table) => $table->dropColumn(['app', 'app_version']));
    }
};
