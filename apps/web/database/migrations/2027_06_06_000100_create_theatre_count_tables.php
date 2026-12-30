<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The count, the samples, and the plan of the theatre. Only added. */
return new class extends Migration
{
    /** Which columns the program may change. Empty: none. */
    private const array TABLES = [
        'theatre_count_lists' => 'signed_by, signed_at, off_by, off_at',
        'theatre_counts' => '',
        'theatre_samples' => 'gone_by, gone_at, gone_who, gone_to, here_by, here_at, here_number, off_by, off_at, off_words',
        'theatre_places' => 'name, minutes, off_at',
        'theatre_slots' => 'off_by, off_at',
    ];

    public function up(): void
    {
        Schema::create('theatre_count_lists', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->jsonb('body')->comment('What is counted, and when. The hospital writes it');
            $table->uuid('made_by');
            $table->uuid('signed_by')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });
        DB::statement('create unique index theatre_count_lists_one on theatre_count_lists (centre_id) where signed_at is not null and off_at is null');
        DB::statement('alter table theatre_count_lists add constraint theatre_count_lists_two check (signed_by is null or signed_by <> made_by)');

        Schema::create('theatre_counts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('case_id');
            $table->string('kind', 8)->comment('in, undo, count, settle, without, team or nosample');
            $table->text('body')->comment('Locked');
            $table->uuid('staff_id');
            $table->uuid('second_id')->nullable()->comment('Who counted aloud with this person');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->index(['centre_id', 'case_id', 'id']);
        });
        DB::statement("alter table theatre_counts add constraint theatre_counts_two check ((kind not in ('in', 'count') or second_id is not null) and (second_id is null or second_id <> staff_id))");

        Schema::create('theatre_samples', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('case_id');
            $table->unsignedSmallInteger('number');
            $table->string('code', 12);
            $table->text('what')->comment('Locked');
            $table->string('side', 5);
            $table->text('keep')->nullable()->comment('Locked. In what it lies');
            $table->text('over')->nullable()->comment('Locked. Why it is another side than the operation');
            $table->uuid('made_by');
            $table->uuid('second_id')->comment('Who read the label aloud');
            $table->uuid('gone_by')->nullable();
            $table->timestampTz('gone_at')->nullable();
            $table->string('gone_who', 120)->nullable();
            $table->string('gone_to', 160)->nullable();
            $table->uuid('here_by')->nullable();
            $table->timestampTz('here_at')->nullable();
            $table->string('here_number', 60)->nullable()->comment('The number that the laboratory gave it');
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->text('off_words')->nullable()->comment('Locked');
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->unique(['centre_id', 'code']);
            $table->unique(['centre_id', 'case_id', 'number']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
        });
        DB::statement('alter table theatre_samples add constraint theatre_samples_two check (second_id <> made_by)');

        Schema::create('theatre_places', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('kind', 4)->comment('room, or a tool of which there is only one');
            $table->string('name', 80);
            $table->unsignedSmallInteger('minutes')->default(0)->comment('Between two operations, for cleaning');
            $table->uuid('made_by');
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
        });

        // One line for each time that somebody planned it. The newest one that is not off counts.
        Schema::create('theatre_slots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->uuid('key');
            $table->uuid('case_id');
            $table->uuid('room_id');
            $table->timestampTz('from_at');
            $table->timestampTz('till_at');
            $table->jsonb('team');
            $table->jsonb('tools');
            $table->text('anyway')->nullable()->comment('Locked. Why it stands there although something clashes');
            $table->uuid('made_by');
            $table->uuid('off_by')->nullable();
            $table->timestampTz('off_at')->nullable();
            $table->timestampTz('created_at', 6);
            $table->unique(['centre_id', 'id']);
            $table->unique(['centre_id', 'key']);
            $table->foreign(['centre_id', 'case_id'])->references(['centre_id', 'id'])->on('theatre_cases')->restrictOnDelete();
            $table->foreign(['centre_id', 'room_id'])->references(['centre_id', 'id'])->on('theatre_places')->restrictOnDelete();
            $table->index(['centre_id', 'from_at']);
        });
        DB::statement('create unique index theatre_slots_one on theatre_slots (centre_id, case_id) where off_at is null');
        DB::statement('alter table theatre_slots add constraint theatre_slots_time check (till_at > from_at)');

        $separation = new CentreSeparation(DB::connection());

        foreach (self::TABLES as $name => $free) {
            $separation->protect($name);
            DB::statement("revoke update, delete, truncate on {$name} from bwm_app");
            $free === '' || DB::statement("grant update ({$free}) on {$name} to bwm_app");
        }

        // An implant that is made for one side only.
        Schema::table('shelf_items', function (Blueprint $table): void {
            $table->string('side', 5)->nullable()->comment('left or right: made for this side only');
        });
    }

    public function down(): void
    {
        Schema::table('shelf_items', fn (Blueprint $table) => $table->dropColumn('side'));
        array_map(Schema::dropIfExists(...), array_reverse(array_keys(self::TABLES)));
    }
};
