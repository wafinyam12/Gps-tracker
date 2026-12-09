<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id', 64)->index();
            $table->timestamp('occurred_at')->index();
            $table->string('method', 16)->index();
            $table->string('route', 255);
            $table->string('action', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('role', 80)->nullable();
            $table->unsignedSmallInteger('status')->index();
            $table->decimal('duration_ms', 10, 2)->default(0);
            $table->json('field_names')->nullable();
            $table->json('validation_fields')->nullable();
            $table->string('exception_class', 255)->nullable();
            $table->timestamps();

            $table->index(['occurred_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_request_logs');
    }
};
