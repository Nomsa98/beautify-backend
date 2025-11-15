<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->integer('duration_minutes');
            $table->string('category');
            $table->boolean('is_active')->default(true);
            $table->string('image_url')->nullable();
            $table->boolean('staff_required')->default(true);
            $table->integer('booking_buffer_minutes')->default(15);
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index(['category', 'is_active']);
        });
    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
