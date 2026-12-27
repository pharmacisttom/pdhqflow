<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Last oqueue.status seen on the HIMPRO 251 re-check after "รับเข้าคิว".
 * Shown next to the HIS queue number on the TV display and in the QR snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->string('his_oqueue_status', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->dropColumn('his_oqueue_status');
        });
    }
};
