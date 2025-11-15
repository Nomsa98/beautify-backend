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
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->string('name'); // e.g., "Cash", "Card", "EFT", "Mobile Payment"
            $table->string('type'); // e.g., "cash", "card", "bank_transfer", "mobile", "crypto"
            $table->text('description')->nullable();
            $table->json('config')->nullable(); // Store method-specific configuration
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_reference')->default(false); // For tracking transaction refs
            $table->decimal('processing_fee_percentage', 5, 2)->default(0); // e.g., 2.5%
            $table->decimal('processing_fee_fixed', 10, 2)->default(0); // e.g., R2.50
            $table->string('icon')->nullable(); // Icon name for UI
            $table->string('color', 7)->default('#6b7280'); // Hex color for UI
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index(['tenant_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
