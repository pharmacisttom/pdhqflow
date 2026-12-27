<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_accounts', fn (Blueprint $t) => $t->dropColumn(['secret', 'counter']));
    }

    public function down(): void
    {
        Schema::table('staff_accounts', function (Blueprint $t) {
            $t->text('secret')->nullable();
            $t->bigInteger('counter')->default(0);
        });
    }
};
