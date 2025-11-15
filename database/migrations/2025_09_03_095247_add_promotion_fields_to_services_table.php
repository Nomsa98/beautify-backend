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
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('is_on_promotion')->default(false)->after('is_active');
            $table->decimal('promotion_price', 10, 2)->nullable()->after('is_on_promotion');
            $table->integer('promotion_discount_percentage')->nullable()->after('promotion_price');
            $table->date('promotion_start_date')->nullable()->after('promotion_discount_percentage');
            $table->date('promotion_end_date')->nullable()->after('promotion_start_date');
            $table->string('promotion_title')->nullable()->after('promotion_end_date');
            $table->text('promotion_description')->nullable()->after('promotion_title');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn([
                'is_on_promotion',
                'promotion_price',
                'promotion_discount_percentage',
                'promotion_start_date',
                'promotion_end_date',
                'promotion_title',
                'promotion_description'
            ]);
        });
    }
};
