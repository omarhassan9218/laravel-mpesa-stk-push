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
        Schema::create('mpesa_callbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->nullable()->constrained('mpesa_transactions')->nullOnDelete();
            $table->string('checkout_request_id', 100)->nullable();
            $table->string('result_code', 20)->nullable();
            $table->text('result_description')->nullable();
            $table->jsonb('payload');
            $table->boolean('processed')->default(false);
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('created_at')->nullable();

            $table->index('checkout_request_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mpesa_callbacks');
    }
};
