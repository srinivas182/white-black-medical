<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('news_pace', 6)->default('normal')->comment('first, normal or last');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('cold')->default(false)->comment('Travels between 2 and 8 degrees');
        });

        // The program before this one still works: it always writes a centre. Only pages of a vendor have none.
        DB::statement('alter table update_errors alter column for_centre_id drop not null');
        Schema::table('update_errors', function (Blueprint $table): void {
            $table->uuid('for_vendor_id')->nullable();
        });

        // An own list, not the team of the vendor: who stands here never sees a price, also not in an older program.
        Schema::create('crew_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('vendor_branches')->restrictOnDelete();
            $table->foreignUuid('account_id')->constrained()->restrictOnDelete();
            $table->text('name')->comment('Locked');
            $table->text('phone')->comment('Locked');
            $table->jsonb('duties')->comment('warehouse, driver, technician');
            $table->string('status', 7)->default('invited')->comment('invited, active or stopped');
            $table->timestampTz('invited_at');
            $table->timestampsTz();
            $table->unique(['vendor_id', 'account_id']);
            $table->index('account_id');
        });

        Schema::create('deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('vendor_branches')->restrictOnDelete();
            $table->foreignUuid('driver_id')->nullable()->constrained('crew_members')->restrictOnDelete();
            $table->string('stage', 6)->default('pick')->comment('pick, packed, loaded, on_way, back or done');
            $table->date('day')->nullable();
            $table->unsignedSmallInteger('place')->default(0)->comment('Which stop of the route');
            $table->boolean('cold')->default(false);
            $table->unsignedSmallInteger('boxes')->default(0);
            $table->text('packer')->nullable()->comment('Locked: name');
            $table->timestampTz('packed_at')->nullable();
            $table->decimal('temp_packed', 4, 1)->nullable();
            $table->decimal('temp_left', 4, 1)->nullable();
            $table->decimal('temp_door', 4, 1)->nullable();
            $table->text('code')->nullable()->comment('Locked. Only the centre sees it');
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->unsignedSmallInteger('trips')->default(0)->comment('How often it was on the road');
            $table->timestampTz('left_at')->nullable();
            $table->timestampTz('ended_at')->nullable()->comment('When it happened, by the clock of the phone');
            $table->timestampTz('heard_at')->nullable()->comment('When we heard of it');
            $table->text('receiver')->nullable()->comment('Locked: name');
            $table->string('proof', 6)->nullable()->comment('code, wait (the centre has to say yes) or centre');
            $table->string('problem', 300)->nullable()->comment('Somebody of the vendor has to look');
            $table->boolean('photo')->default(false);
            $table->text('spot')->nullable()->comment('Locked: where the phone was, only with a yes. Gone after 90 days');
            $table->string('paid', 5)->nullable()->comment('cash, card or later');
            $table->unsignedBigInteger('cash_cents')->default(0);
            $table->timestampTz('cash_in_at')->nullable();
            $table->string('why', 12)->nullable()->comment('Not delivered: see delivery.json');
            $table->string('words', 300)->nullable();
            $table->timestampsTz();
            $table->index(['branch_id', 'stage', 'day']);
            $table->index(['driver_id', 'stage']);
            $table->index(['vendor_id', 'ended_at']);
        });

        Schema::create('delivery_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('order_line_id')->constrained()->restrictOnDelete();
            $table->uuid('stock_id')->nullable()->comment('Null: the vendor does not count this product');
            $table->string('batch', 60)->default('');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('amount');
            $table->unsignedInteger('found')->default(0);
            $table->boolean('machine')->default(false)->comment('Needs a serial number');
            $table->jsonb('serials')->default('[]');
            $table->unsignedInteger('given')->nullable();
            $table->string('fault', 7)->nullable()->comment('missing or broken');
            $table->timestampsTz();
            $table->index('delivery_id');
        });

        Schema::create('setup_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('number')->generatedAs()->always();
            $table->foreignUuid('order_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('order_line_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('branch_id')->constrained('vendor_branches')->restrictOnDelete();
            $table->foreignUuid('technician_id')->nullable()->constrained('crew_members')->restrictOnDelete();
            $table->string('stage', 8)->default('open')->comment('open, planned, unsafe or done');
            $table->string('product', 160);
            $table->boolean('radiation')->default(false);
            $table->string('sent_serial', 60)->nullable()->comment('What the warehouse packed');
            $table->date('day')->nullable();
            $table->string('serial', 60)->nullable()->comment('What stands on the machine');
            $table->jsonb('checks')->default('{}');
            $table->string('reading', 200)->nullable();
            $table->string('words', 500)->nullable();
            $table->date('next_on')->nullable();
            $table->text('worker')->nullable()->comment('Locked: name on the certificate');
            $table->text('signer')->nullable()->comment('Locked: name');
            $table->string('proof', 6)->nullable()->comment('code, wait or centre');
            $table->string('problem', 300)->nullable();
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->text('code')->nullable()->comment('Locked. Only the centre sees it');
            $table->boolean('photo')->default(false);
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->timestampsTz();
            $table->index(['branch_id', 'stage']);
            $table->index(['technician_id', 'stage']);
            $table->index('order_id');
        });

        // One line for each step that a phone sent. The key stops a second time. Nobody can change a line.
        Schema::create('crew_steps', function (Blueprint $table): void {
            $table->uuid('key')->primary();
            $table->uuid('crew_id');
            $table->string('kind', 10);
            $table->uuid('about');
            $table->jsonb('said')->default('{}')->comment('Never a name, a code or a place');
            $table->timestampTz('happened_at');
            $table->timestampTz('heard_at');
            $table->index(['about', 'heard_at']);
        });
        DB::statement('revoke update, delete, truncate on crew_steps from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['crew_steps', 'setup_jobs', 'delivery_items', 'deliveries', 'crew_members']);
        Schema::table('update_errors', fn (Blueprint $table) => $table->dropColumn('for_vendor_id'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('cold'));
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn('news_pace'));
    }
};
