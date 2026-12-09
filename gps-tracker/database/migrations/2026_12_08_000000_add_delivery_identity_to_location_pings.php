<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('location_pings', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable();
            $table->string('integrity_reason', 64)->nullable();
            $table->unique(['user_id', 'client_uuid'], 'location_pings_user_client_uuid_unique');
        });
    }

    public function down(): void
    {
        Schema::table('location_pings', function (Blueprint $table) {
            $table->dropUnique('location_pings_user_client_uuid_unique');
            $table->dropColumn(['client_uuid', 'integrity_reason']);
        });
    }
};
