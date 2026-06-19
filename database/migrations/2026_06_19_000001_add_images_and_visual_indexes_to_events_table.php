<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->json('images')->nullable();
            $table->index('created_time', 'events_created_time_index');
            $table->index(['latitude', 'longitude'], 'events_latitude_longitude_index');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex('events_created_time_index');
            $table->dropIndex('events_latitude_longitude_index');
            $table->dropColumn('images');
        });
    }
};
