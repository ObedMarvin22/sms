<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Staff leave (Sprint 14, steps 3–4; Obed's choice C). Each school sets its leave types
     * (from Labour Act defaults); a type gives a number of days a year (null: no limit, only
     * recorded, e.g. sick leave), counted in working days or calendar days. Entitlements change a
     * person's days for one academic year (the leave year) and hold days carried over. Requests
     * hold the days they take, worked out when asked, so a later holiday never changes them.
     */
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('days_per_year')->nullable();
            $table->string('counts', 10)->default('working'); // working | calendar
            $table->string('for', 10)->default('all'); // all | female | male
            $table->boolean('paid')->default(true);
            $table->unsignedSmallInteger('carry_over_max')->default(0);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('leave_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('days')->nullable(); // null: the type's days
            $table->unsignedSmallInteger('carried')->default(0);
            $table->timestamps();

            $table->unique(['school_id', 'staff_id', 'leave_type_id', 'academic_year_id'], 'leave_entitlement_unique');
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('days');
            $table->string('reason', 300)->nullable();
            $table->string('status', 12)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'staff_id', 'academic_year_id'], 'leave_request_staff_index');
            $table->index(['school_id', 'status', 'starts_on'], 'leave_request_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_entitlements');
        Schema::dropIfExists('leave_types');
    }
};
