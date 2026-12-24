<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Directory: strangers see a logo and a name on the payment page and when they look for a centre. Only the centre itself may change its line.
        Schema::create('centre_looks', function (Blueprint $table): void {
            $table->uuid('for_centre_id')->primary();
            $table->string('name', 60)->nullable()->comment('Shown to people. The registered name stays on bills');
            $table->string('message_name', 30)->nullable()->comment('Stands in messages, never names an illness');
            $table->char('colour', 7)->nullable();
            $table->text('logo')->nullable()->comment('PNG made by us, as base64');
            $table->char('logo_mark', 16)->nullable()->comment('Changes with the picture, so browsers may keep it');
            $table->timestampsTz();
            $table->foreign('for_centre_id')->references('id')->on('centres')->restrictOnDelete();
        });
        $own = "for_centre_id = nullif(current_setting('app.centre_id', true), '')::uuid";
        DB::statement('alter table centre_looks enable row level security');
        DB::statement('alter table centre_looks force row level security');
        DB::statement('create policy anyone_reads on centre_looks for select using (true)');
        DB::statement("create policy own_centre_writes on centre_looks for all using ({$own}) with check ({$own})");

        Schema::create('message_texts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('template', 40);
            $table->string('text', 300);
            $table->timestampsTz();
            $table->unique(['centre_id', 'template']);
        });
        (new CentreSeparation(DB::connection()))->protect('message_texts');

        Schema::table('messages', fn (Blueprint $table) => $table->string('own_text', 300)->nullable()->comment('The own text of the centre at that moment, with blanks. Later changes do not change what was sent'));
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('own_text'));
        Schema::dropIfExists('message_texts');
        Schema::dropIfExists('centre_looks');
    }
};
