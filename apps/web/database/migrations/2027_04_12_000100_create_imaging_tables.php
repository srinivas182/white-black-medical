<?php

declare(strict_types=1);

use App\Tenancy\CentreSeparation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pictures from machines: X-ray, CT, ultrasound, MRI. */
return new class extends Migration
{
    private const array TABLES = ['image_machines', 'image_exams', 'image_accepts', 'image_orders', 'image_files', 'image_lines'];

    public function up(): void
    {
        $own = function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('centre_id');
            $table->unique(['centre_id', 'id']);
        };

        Schema::create('image_machines', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->string('name', 80);
            $table->string('kind', 8);
            $table->string('place', 80)->default('');
            $table->string('dap_unit', 10)->default('mGy·cm²')->comment('What stands on the machine');
            $table->string('from', 5)->default('08:00');
            $table->string('until', 5)->default('17:00');
            $table->string('licence', 40)->default('')->comment('Of SAHPRA, for a machine with radiation');
            $table->date('licence_until')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('image_exams', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->string('name', 80);
            $table->string('kind', 8);
            $table->unsignedSmallInteger('minutes');
            $table->string('prepare', 300)->default('')->comment('For the patient');
            $table->boolean('sided')->default(false)->comment('Left or right');
            $table->boolean('womb')->default(false)->comment('The beam goes between knees and diaphragm');
            $table->jsonb('asks')->default('[]')->comment('More questions of this centre. A yes stops');
            $table->decimal('level', 12, 3)->nullable()->comment('For the middle of many patients, never for one. DAP in mGy·cm²');
            $table->string('level_from', 160)->default('')->comment('Who says so');
            $table->boolean('active')->default(true);
            $table->uuid('written_by');
            $table->timestampsTz();
        });

        Schema::create('image_accepts', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->char('mark', 64)->comment('Of the exact words that were read');
            $table->uuid('accepted_by');
            $table->string('registration', 40)->comment('HPCSA number of who read them');
            $table->timestampTz('created_at');
            $table->index(['centre_id', 'mark']);
        });

        Schema::create('image_orders', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->unsignedInteger('number');
            $table->uuid('patient_id');
            $table->uuid('exam_id');
            $table->text('about')->comment('Locked: name of the picture, why, and who asked from outside');
            $table->string('kind', 8);
            $table->string('side', 6)->default('');
            $table->unsignedSmallInteger('minutes');
            $table->boolean('urgent')->default(false);
            $table->string('state', 5)->default('wait')->comment('wait, plan, here, stop, ready, done or off');
            $table->uuid('machine_id')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->uuid('ordered_by');
            $table->uuid('checked_by')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->text('answers')->nullable()->comment('Locked');
            $table->text('decision')->nullable()->comment('Locked: who decided after a stop, and why');
            $table->uuid('done_by')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->unsignedSmallInteger('exposures')->nullable()->comment('With the ones that were made again');
            $table->unsignedSmallInteger('repeats')->nullable();
            $table->string('repeat_why', 8)->nullable();
            $table->jsonb('dose')->nullable()->comment('DAP always in mGy·cm²');
            $table->text('done_words')->nullable()->comment('Locked: who held the patient, and a note');
            $table->text('problem')->nullable()->comment('Locked: why it was not made');
            $table->uuid('key')->unique();
            $table->timestampsTz();
            $table->foreign(['centre_id', 'exam_id'])->references(['centre_id', 'id'])->on('image_exams');
            $table->foreign(['centre_id', 'machine_id'])->references(['centre_id', 'id'])->on('image_machines');
            $table->unique(['centre_id', 'number']);
            $table->index(['centre_id', 'patient_id']);
            $table->index(['centre_id', 'state', 'starts_at']);
            $table->index(['centre_id', 'done_at']);
        });

        Schema::create('image_files', function (Blueprint $table) use ($own): void {
            $own($table);
            $table->uuid('order_id');
            $table->string('kind', 5)->comment('photo or dicom');
            $table->unsignedInteger('bytes');
            $table->boolean('shown')->comment('Is there a picture that a browser can show?');
            $table->text('about')->comment('Locked: what the file says about itself');
            $table->uuid('added_by');
            $table->timestampTz('hidden_at')->nullable();
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('image_orders');
            $table->index(['centre_id', 'order_id']);
        });

        Schema::create('image_lines', function (Blueprint $table): void {
            $table->id();
            $table->uuid('centre_id');
            $table->uuid('order_id');
            $table->text('words')->comment('Locked');
            $table->text('actor')->comment('Locked');
            $table->timestampTz('created_at');
            $table->foreign(['centre_id', 'order_id'])->references(['centre_id', 'id'])->on('image_orders');
            $table->index(['centre_id', 'order_id', 'id']);
        });

        $separation = new CentreSeparation(DB::connection());
        array_map($separation->protect(...), self::TABLES);
        // The law wants the register for years. Nothing here can be deleted by the program.
        DB::statement('revoke delete, truncate on image_machines, image_exams, image_orders, image_files from bwm_app');
        DB::statement('revoke update, delete, truncate on image_accepts, image_lines from bwm_app');
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), array_reverse(self::TABLES));
    }
};
