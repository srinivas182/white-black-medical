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
        Schema::create('vat_settings', function (Blueprint $table): void {
            $table->uuid('centre_id')->primary();
            $table->boolean('registered')->default(false);
            $table->string('number', 30)->nullable();
            $table->timestampsTz();
        });

        Schema::create('services', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->string('name', 80);
            $table->string('kind', 20);
            $table->unsignedSmallInteger('minutes');
            $table->string('vat_kind', 10);
            $table->boolean('offered')->default(true);
            $table->timestampsTz();
            $table->unique(['centre_id', 'id']);
        });
        DB::statement('create unique index services_name_once on services (centre_id, lower(name))');

        Schema::create('service_prices', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('service_id');
            $table->uuid('staff_member_id')->nullable()->comment('Empty: the price of the centre. Filled: the own price of this person.');
            $table->string('payer', 20);
            $table->unsignedInteger('amount_cents')->nullable()->comment('Including VAT. Empty: this person uses the price of the centre again.');
            $table->date('starts_on');
            $table->timestampsTz();
            // With the centre in the key, a price can never point to the service of another centre.
            $table->foreign(['centre_id', 'service_id'])->references(['centre_id', 'id'])->on('services')->restrictOnDelete();
        });
        DB::statement('create unique index service_prices_once_per_day on service_prices (centre_id, service_id, payer, staff_member_id, starts_on) nulls not distinct');
        DB::statement('alter table service_prices add constraint centre_price_has_amount check (staff_member_id is not null or amount_cents is not null)');

        $separation = new CentreSeparation(DB::connection());

        foreach (['vat_settings', 'services', 'service_prices'] as $table) {
            $separation->protect($table);
        }
    }

    public function down(): void
    {
        foreach (['service_prices', 'services', 'vat_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
