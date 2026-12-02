<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Ghana's payroll rates (Sprint 15, step 1): national, so a platform table that only Orange
     * Tree changes, in the console. Each row applies from the first of a month until the next
     * row; a month is paid with the row in force then, so a new budget never changes a past
     * month. PAYE bands are a list of [width in pesewas (null: the rest), rate in basis points].
     * Seeded with the rates in force from 1 September 2026 (GRA; SSNIT 2026 limits).
     */
    public function up(): void
    {
        Schema::create('payroll_rates', function (Blueprint $table) {
            $table->id();
            $table->date('effective_from')->unique();
            $table->json('paye_bands');
            $table->unsignedSmallInteger('ssnit_employee_bp');
            $table->unsignedSmallInteger('ssnit_employer_bp');
            $table->unsignedSmallInteger('ssnit_tier1_bp');
            $table->unsignedBigInteger('ssnit_min_pesewas');
            $table->unsignedBigInteger('ssnit_max_pesewas');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('payroll_rates')->insert([
            'effective_from' => '2026-09-01',
            'paye_bands' => json_encode([[58800, 0], [8000, 500], [10000, 1000], [290000, 1750], [1600000, 2500], [3033200, 3000], [null, 3500]]),
            'ssnit_employee_bp' => 550,
            'ssnit_employer_bp' => 1300,
            'ssnit_tier1_bp' => 1350,
            'ssnit_min_pesewas' => 58779,
            'ssnit_max_pesewas' => 6900000,
            'note' => 'GRA monthly bands from 1 Sep 2026; SSNIT 2026 insurable earnings GH₵587.79 to GH₵69,000.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_rates');
    }
};
