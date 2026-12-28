<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queue_boards', function (Blueprint $table) {
            // Last successful signed sync (even when the snapshot text did not change).
            $table->unsignedBigInteger('heartbeat')->nullable()->after('stamp');
        });
    }

    public function down(): void
    {
        Schema::table('queue_boards', function (Blueprint $table) {
            $table->dropColumn('heartbeat');
        });
    }
};
