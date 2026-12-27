<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_verifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('digest', 64);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at')->index();
            $t->timestamp('verified_at')->nullable();
        });
        Schema::create('registration_requests', function (Blueprint $t) {
            $t->uuid('reference')->primary();
            $t->string('owner', 64)->index();
            $t->string('active_key', 64)->nullable()->unique();
            $t->text('email');
            $t->text('profile');
            $t->string('locale', 5);
            $t->string('notice', 20);
            $t->string('status', 16)->index();
            $t->unsignedInteger('request_version');
            $t->unsignedInteger('result_version')->default(0);
            $t->text('hn')->nullable();
            $t->timestamps();
        });
        Schema::create('registration_status_history', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('reference')->constrained('registration_requests', 'reference');
            $t->string('status', 16);
            $t->timestamp('created_at');
        });
        Schema::create('email_notifications', function (Blueprint $t) {
            $t->id();
            $t->string('deduplication_key')->unique();
            $t->string('template', 32);
            $t->string('locale', 5);
            $t->string('delivery_status', 12)->index();
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['email_notifications', 'registration_status_history', 'registration_requests', 'email_verifications'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
