<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The level's promotion rule: the year's average a student needs to be recommended for
     * promotion. Null means no rule (everyone is recommended).
     */
    public function up(): void
    {
        Schema::table('grade_scales', function (Blueprint $table) {
            $table->unsignedTinyInteger('promotion_min_average')->nullable()->after('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('grade_scales', function (Blueprint $table) {
            $table->dropColumn('promotion_min_average');
        });
    }
};
