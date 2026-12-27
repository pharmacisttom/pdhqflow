<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('himpro_write_log', function (Blueprint $t) {
            $t->id();
            $t->uuid('correlation')->index();
            $t->string('operation', 32)->index();
            $t->char('idempotency_key', 64)->unique();
            $t->char('payload_hash', 64);
            $t->string('status', 24)->index();
            $t->string('target_ref', 64)->nullable();
            $t->string('error', 250)->nullable();
            $t->string('actor', 50);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('himpro_write_log');
    }
};
