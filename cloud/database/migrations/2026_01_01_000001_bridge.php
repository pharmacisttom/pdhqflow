<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox', function (Blueprint $t) {
            $t->id();
            $t->uuid('event')->unique();
            $t->longText('body');
            $t->integer('attempts')->default(0);
            $t->bigInteger('available')->default(0);
            $t->boolean('sent')->default(false);
            $t->index(['sent', 'available']);
        });
        Schema::create('inbox', function (Blueprint $t) {
            $t->uuid('event')->primary();
            $t->string('aggregate');
            $t->integer('version');
            $t->boolean('acked')->default(false);
            $t->index(['aggregate', 'version']);
        });
        Schema::create('nonces', function (Blueprint $t) {
            $t->uuid('nonce')->primary();
            $t->bigInteger('stamp');
        });
        Schema::create('projections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('hash', 64)->unique();
            $t->text('snapshot');
            $t->bigInteger('stamp');
        });
    }

    public function down(): void
    {
        foreach (['projections', 'nonces', 'inbox', 'outbox'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
