<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_boards', function (Blueprint $table) {
            // one row per facility board; the id is also the Bus event aggregate id
            $table->uuid('id')->primary();
            $table->string('facility', 20)->index();
            $table->longText('snapshot');
            $table->unsignedBigInteger('version')->default(0);
            $table->bigInteger('stamp')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_boards');
    }
};
