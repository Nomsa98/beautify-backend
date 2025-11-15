<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\Tenant;

return new class extends Migration
{
    /**
     * @return void
     */
    public function up(): void
    {
        Schema::create('audit_trails', function (Blueprint $table) {
            $table->id();
            $table->string('action_type');
            $table->string('action_outcome')->nullable();
            $table->text('description')->nullable();
            $table->json('changes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('object')->nullable();
            $table->unsignedBigInteger('object_id')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();

            $table->string('url')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->string('method')->nullable();

            $table->timestamps();
        });

    }

    /**
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_trails');
    }
};
