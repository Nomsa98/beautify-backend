<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\Tenant;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('user_id')->index(); // Customer who left review
            $table->unsignedBigInteger('appointment_id')->index(); // Related appointment
            $table->unsignedBigInteger('service_id')->index(); // Service being reviewed
            $table->unsignedBigInteger('staff_id')->nullable()->index(); // Staff member reviewed
            
            // Rating fields
            $table->tinyInteger('service_rating')->unsigned(); // 1-5 stars for service
            $table->tinyInteger('staff_rating')->nullable()->unsigned(); // 1-5 stars for staff
            $table->tinyInteger('overall_rating')->unsigned(); // 1-5 overall
            
            // Review content
            $table->string('title')->nullable();
            $table->text('comment')->nullable();
            
            // Additional fields
            $table->boolean('is_verified')->default(false); // Verified purchase
            $table->boolean('is_approved')->default(true); // Moderation
            $table->boolean('is_featured')->default(false); // Featured reviews
            $table->integer('helpful_count')->default(0); // Helpful votes
            
            $table->timestamps();
            $table->softDeletes();
            
            // Foreign keys
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('appointment_id')->references('id')->on('appointments')->onDelete('cascade');
            $table->foreign('service_id')->references('id')->on('services')->onDelete('cascade');
            $table->foreign('staff_id')->references('id')->on('users')->onDelete('set null');
            
            // Ensure one review per appointment
            $table->unique('appointment_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
