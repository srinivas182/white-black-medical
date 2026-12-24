<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A late invoice gets a warning first. Only after that can add-ons close. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_invoice_warnings', function (Blueprint $table): void {
            $table->foreignUuid('invoice_id')->primary()->constrained('hq_invoices')->restrictOnDelete();
            $table->uuid('for_centre_id')->index();
            $table->date('warned_on');
            $table->date('closes_on')->comment('From this day the add-ons are closed');
            $table->string('told', 10)->default('late')->comment('Last message: late, soon or closed');
            $table->timestampsTz();
        });
        DB::statement('revoke delete, truncate on hq_invoice_warnings from bwm_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_invoice_warnings');
    }
};
