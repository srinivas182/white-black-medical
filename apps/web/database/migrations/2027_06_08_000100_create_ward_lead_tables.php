<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the ward manager reads: how much care each person needs, risks by bed, who came, and who was asked. */
return new class extends Migration
{
    /** Table, and what may still change in it. */
    private const array TABLES = ['lead_rules' => 'signed_by, signed_at, off_by, off_at', 'stay_marks' => null, 'lead_lines' => null];

    public function up(): void
    {
        Schema::create('lead_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 4)->comment('care: levels and how many people one nurse looks after. risk: one risk and what to do');
            $table->uuid('root_id')->comment('The same for all versions of one rule');
            $table->jsonb('body')->comment('Words and numbers of the hospital. Nothing about a patient');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });
        DB::statement("alter table lead_rules add constraint lead_rule_kind check (kind in ('care', 'risk')), add constraint lead_rule_has_a_second_person check ((signed_by is null) = (signed_at is null) and signed_by is distinct from made_by)");
        DB::statement('create unique index lead_rules_one on lead_rules (centre_id, root_id) where signed_at is not null and off_at is null');
        DB::statement("create unique index lead_rules_care on lead_rules (centre_id) where kind = 'care' and signed_at is not null and off_at is null");
        DB::statement(<<<'SQL'
            create function lead_rule_stays() returns trigger language plpgsql as $$
            begin
                if old.signed_at is not null and (new.signed_by is distinct from old.signed_by or new.signed_at is distinct from old.signed_at) then
                    raise exception 'A signed rule cannot be changed. Write a new version.';
                end if;
                return new;
            end $$
            SQL);
        DB::statement('create trigger lead_rules_stay before update on lead_rules for each row execute function lead_rule_stays()');

        Schema::create('stay_marks', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('stay_id');
            $table->uuid('rule_id');
            $table->uuid('root_id');
            $table->string('kind', 5)->comment('level, on, look or off');
            $table->string('level', 8)->nullable();
            $table->text('words')->nullable()->comment('Locked');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'stay_id'])->references(['centre_id', 'id'])->on('stays')->restrictOnDelete();
            $table->foreign(['centre_id', 'rule_id'])->references(['centre_id', 'id'])->on('lead_rules')->restrictOnDelete();
            $table->index(['centre_id', 'stay_id', 'id']);
        });
        DB::statement("alter table stay_marks add constraint stay_mark_kind check (kind in ('level', 'on', 'look', 'off') and (kind = 'level') = (level is not null))");

        Schema::create('lead_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('ward_id');
            $table->uuid('shift_id');
            $table->date('day')->comment('On which the shift begins');
            $table->string('kind', 6)->comment('absent, here, asked, yes, no or note');
            $table->uuid('staff_id')->nullable()->comment('About whom. Null: a note about the shift');
            $table->text('words')->nullable()->comment('Locked. Never a reason why somebody is away');
            $table->uuid('key');
            $table->uuid('made_by');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'ward_id'])->references(['centre_id', 'id'])->on('wards')->restrictOnDelete();
            $table->foreign(['centre_id', 'shift_id'])->references(['centre_id', 'id'])->on('ward_shifts')->restrictOnDelete();
            $table->index(['centre_id', 'day', 'ward_id', 'shift_id']);
        });
        DB::statement("alter table lead_lines add constraint lead_line_kind check (kind in ('absent', 'here', 'asked', 'yes', 'no', 'note') and (kind = 'note') = (staff_id is null) and (kind = 'note') = (words is not null))");
        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === null || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(array_keys(self::TABLES)));
        DB::statement('drop function if exists lead_rule_stays()');
    }
};
