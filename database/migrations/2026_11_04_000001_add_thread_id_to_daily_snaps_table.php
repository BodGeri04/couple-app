<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deliberately not a foreign key: the thread must survive deletion of its first snap.
        Schema::table('daily_snaps', function (Blueprint $table) {
            $table->unsignedBigInteger('thread_id')->nullable()->after('reply_to_id')->index();
        });

        // Parents always have a lower id than their replies, so one ordered pass is enough.
        $threads = [];
        DB::table('daily_snaps')->orderBy('id')->select('id', 'reply_to_id')->each(function ($snap) use (&$threads) {
            $threads[$snap->id] = $threads[$snap->reply_to_id] ?? $snap->id;

            DB::table('daily_snaps')->where('id', $snap->id)->update(['thread_id' => $threads[$snap->id]]);
        });
    }

    public function down(): void
    {
        Schema::table('daily_snaps', function (Blueprint $table) {
            $table->dropIndex(['thread_id']);
            $table->dropColumn('thread_id');
        });
    }
};
