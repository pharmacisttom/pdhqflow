<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        Schema::create('reviews', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->longText('body');
            $t->string('status')->default('pending');
            $t->integer('version')->default(1);
            $t->string('identity', 64)->nullable()->unique();
            $t->text('hn')->nullable();
        });
        Schema::create('review_log', function (Blueprint $t) {
            $t->id();
            $t->uuid('review')->index();
            if (! (DB::getDriverName() === 'mysql' && config('flow.live'))) {
                $t->foreign('review')->references('id')->on('reviews');
            }
            $t->string('actor');
            $t->string('status');
            $t->text('reason');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['review_log', 'reviews', 'nonces', 'inbox', 'outbox'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
