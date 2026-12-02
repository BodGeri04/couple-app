<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per reflected month ("2026-11" opens on 2026-12-01).
        Schema::create('monthly_checkins', function (Blueprint $table) {
            $table->id();
            $table->char('period', 7)->unique();   // the month being looked back on, YYYY-MM
            $table->timestamp('due_at');           // when the "it's time" push goes out
            $table->timestamp('revealed_at')->nullable(); // set once BOTH partners have submitted
            $table->string('stamp_key', 30)->nullable();  // playful label, chosen when revealed
            $table->timestamps();
        });

        // Each partner's own answers. Text is encrypted at rest and never leaves the author until the reveal.
        Schema::create('monthly_checkin_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_checkin_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('vibe')->nullable();   // 1..5
            $table->text('highlight')->nullable();
            $table->text('hard_moment')->nullable();
            $table->text('wish')->nullable();
            $table->timestamp('submitted_at')->nullable();     // null = still a private draft
            $table->timestamp('snoozed_until')->nullable();
            $table->timestamp('due_notified_at')->nullable();
            $table->timestamp('remind_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['monthly_checkin_id', 'user_id']);
        });

        // The private scratchpad: only ever shown to its author, even after the reveal.
        Schema::create('checkin_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7);             // the month the note was jotted down in
            $table->text('body');
            $table->timestamps();

            $table->index(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkin_notes');
        Schema::dropIfExists('monthly_checkin_entries');
        Schema::dropIfExists('monthly_checkins');
    }
};
