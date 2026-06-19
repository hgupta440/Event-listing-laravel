<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('event_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->timestamp('three_day_reminder_sent_at')->nullable();
            $table->timestamp('day_before_reminder_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'email']);
            $table->index('email');
            $table->index('three_day_reminder_sent_at');
            $table->index('day_before_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_attendees');
    }
};
