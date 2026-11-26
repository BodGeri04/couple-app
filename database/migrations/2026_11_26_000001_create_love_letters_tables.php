<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('love_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body');
            $table->timestamp('scheduled_at')->index();
            $table->timestamp('delivered_at')->nullable(); // push notification handled
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_id', 'scheduled_at']);
        });

        Schema::create('love_letter_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('love_letter_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');      // path of the ENCRYPTED file (private disk)
            $table->string('mime_type', 50);
            $table->unsignedInteger('file_size')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('love_letter_photos');
        Schema::dropIfExists('love_letters');
    }
};
