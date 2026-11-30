<?php

use App\Enums\InquiryStatus;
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
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('type', 20)->index();
            $table->string('status', 20)->default(InquiryStatus::New->value)->index();

            $table->string('name', 100);
            $table->string('email', 254)->index();
            $table->string('company', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('country', 80)->nullable();

            $table->string('subject', 150)->nullable();
            $table->text('message');
            $table->string('interest', 80)->nullable();
            $table->string('budget', 40)->nullable();
            $table->string('timeline', 40)->nullable();

            $table->timestamp('consented_at')->nullable();
            $table->char('ip_hash', 64)->nullable()->index();
            $table->string('user_agent', 255)->nullable();

            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
