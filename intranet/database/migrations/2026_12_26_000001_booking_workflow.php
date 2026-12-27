<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slot booking → HIMPRO 254 reception.
 *
 * A ticket is now booked for a chosen date/slot (state BOOKED), verified from
 * pt.pt / pt.ptclass at booking time and written to opd.opd + opd.oqueue when
 * staff press "รับเข้าคิว". The HIS write link lives on the ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_points', function (Blueprint $t) {
            // Map a QFlow service point to the codes expected by HIMPRO 254.
            $t->string('roomcode', 20)->nullable();       // opd.opd.regroom / opd.oqueue.regroom
            $t->string('clinic', 20)->nullable();         // opd.opd.clinic
            $t->string('send_scr_room', 20)->nullable();  // opd.opd.sendScrRoom / opd.oqueue.sendscrroom
        });

        Schema::table('queue_tickets', function (Blueprint $t) {
            // null = not requested yet, manual = written by staff only (HIS 254 not enabled),
            // confirmed = his_frequency/his_queue present, ambiguous = waiting for reconciliation.
            $t->string('his_status', 20)->nullable();
            $t->unsignedInteger('his_frequency')->nullable();
            $t->unsignedInteger('his_queue')->nullable();
            $t->dateTime('his_written_at')->nullable();
            $t->dateTime('his_verified_at')->nullable();
            $t->string('his_verify', 16)->nullable();     // pending | matched | mismatch
            $t->unsignedInteger('his_attempt')->default(0);
            // The pt.ptclass row confirmed by staff for this visit.
            $t->string('class_code', 12)->nullable();
            $t->unsignedInteger('class_listno')->nullable();
        });

        Schema::table('himpro_write_log', function (Blueprint $t) {
            $t->unsignedBigInteger('ticket_id')->nullable()->index();
            $t->text('result')->nullable();
            $t->string('reconciled_by', 50)->nullable();
            $t->dateTime('reconciled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('himpro_write_log', function (Blueprint $t) {
            $t->dropIndex(['ticket_id']);
            $t->dropColumn(['ticket_id', 'result', 'reconciled_by', 'reconciled_at']);
        });
        Schema::table('queue_tickets', function (Blueprint $t) {
            $t->dropColumn(['his_status', 'his_frequency', 'his_queue', 'his_written_at', 'his_verified_at',
                'his_verify', 'his_attempt', 'class_code', 'class_listno']);
        });
        Schema::table('service_points', function (Blueprint $t) {
            $t->dropColumn(['roomcode', 'clinic', 'send_scr_room']);
        });
    }
};
