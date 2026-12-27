<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_points', function (Blueprint $table) {
            // Opt-in: only points the hospital chooses show on the public queue board.
            $table->boolean('public_board')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('service_points', function (Blueprint $table) {
            $table->dropColumn('public_board');
        });
    }
};
