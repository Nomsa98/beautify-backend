<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('specialization')->nullable()->after('phone');
            $table->date('hire_date')->nullable()->after('specialization');
            $table->decimal('salary', 10, 2)->nullable()->after('hire_date');
            $table->decimal('commission_rate', 5, 2)->nullable()->after('salary');
            $table->boolean('is_active')->default(true)->after('commission_rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'specialization', 
                'hire_date',
                'salary',
                'commission_rate',
                'is_active'
            ]);
        });
    }
};
