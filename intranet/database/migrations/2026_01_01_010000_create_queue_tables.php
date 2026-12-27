<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $fk = ! (DB::getDriverName() === 'mysql' && config('flow.live'));
        Schema::create('service_points', function (Blueprint $t) {
            $t->string('code', 12)->primary();
            $t->string('name');
            $t->string('room');
            $t->boolean('open');
            $t->string('prefix', 12)->unique();
            $t->string('english')->nullable();
            $t->string('building')->nullable();
            $t->string('floor')->nullable();
            $t->string('description')->nullable();
            $t->unsignedInteger('version')->default(1);
        });
        Schema::create('service_slots', function (Blueprint $t) use ($fk) {
            $t->id();
            $t->string('point', 12);
            if ($fk) {
                $t->foreign('point')->references('code')->on('service_points');
            }
            $t->date('date');
            $t->string('start', 5);
            $t->string('end', 5);
            $t->unsignedInteger('capacity');
            $t->unsignedInteger('reserved')->default(0);
            $t->unsignedInteger('used')->default(0);
            $t->boolean('open');
            $t->unsignedInteger('version')->default(1);
            $t->unique(['point', 'date', 'start']);
        });
        Schema::create('queue_sequences', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->unsignedBigInteger('value')->default(0);
        });
        DB::table('queue_sequences')->insert(['key' => 'writer']);
        Schema::create('patient_journeys', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->date('date');
            $t->text('hn');
            $t->text('name');
            $t->char('active_key', 64)->nullable()->unique();
            $t->char('hash', 64)->unique();
            $t->text('token');
            $t->unsignedBigInteger('expires');
            $t->boolean('revoked')->default(false);
            $t->unsignedInteger('version')->default(0);
            $t->dateTime('created_at');
            $t->dateTime('completed_at')->nullable();
        });
        Schema::create('queue_tickets', function (Blueprint $t) use ($fk) {
            $t->id();
            $t->uuid('journey');
            $t->string('point', 12);
            $t->unsignedBigInteger('slot')->nullable();
            if ($fk) {
                $t->foreign('journey')->references('id')->on('patient_journeys');
                $t->foreign('point')->references('code')->on('service_points');
                $t->foreign('slot')->references('id')->on('service_slots');
            }
            $t->date('date');
            $t->string('number', 30);
            $t->unsignedInteger('step');
            $t->unsignedInteger('version')->default(1);
            $t->string('state', 32);
            $t->boolean('priority');
            $t->dateTime('created_at');
            foreach (['checked_in_at', 'called_at', 'started_at', 'completed_at'] as $f) {
                $t->dateTime($f)->nullable();
            }
            $t->unique(['journey', 'step']);
            $t->unique(['date', 'number']);
            $t->index(['date', 'point', 'state']);
        });
        Schema::create('queue_events', function (Blueprint $t) use ($fk) {
            $t->id();
            $t->unsignedBigInteger('ticket')->nullable();
            if ($fk) {
                $t->foreign('ticket')->references('id')->on('queue_tickets');
            }
            $t->string('actor');
            $t->string('point', 12);
            $t->string('action', 40);
            $t->string('previous', 32)->nullable();
            $t->string('state', 32)->nullable();
            $t->unsignedInteger('version')->nullable();
            $t->text('reason')->nullable();
            $t->uuid('correlation');
            $t->dateTime('created_at');
            $t->index(['point', 'created_at']);
            $t->unique(['ticket', 'version']);
        });
    }

    public function down(): void
    {
        foreach (['queue_events', 'queue_tickets', 'patient_journeys', 'queue_sequences', 'service_slots', 'service_points'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
