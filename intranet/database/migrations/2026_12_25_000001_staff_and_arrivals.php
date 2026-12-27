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
        Schema::create('staff_accounts', function (Blueprint $t) use ($fk) {
            $t->id();
            $t->string('username', 50)->unique();
            $t->string('password');
            $t->string('role', 20);
            $t->string('point', 12)->nullable();
            if ($fk) {
                $t->foreign('point')->references('code')->on('service_points');
            }
            $t->boolean('active')->default(true);
            $t->text('secret')->nullable();
            $t->bigInteger('counter')->default(0);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('access_events', function (Blueprint $t) use ($fk) {
            $t->id();
            $t->unsignedBigInteger('staff_id')->nullable();
            if ($fk) {
                $t->foreign('staff_id')->references('id')->on('staff_accounts');
            }
            $t->string('event', 32);
            $t->timestamp('created_at');
        });
        Schema::create('arrivals', function (Blueprint $t) use ($fk) {
            $t->id();
            $t->uuid('journey')->unique();
            if ($fk) {
                $t->foreign('journey')->references('id')->on('patient_journeys');
            }
            $t->string('visit_key', 64)->unique();
            $t->text('details');
            $t->string('actor', 50);
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['arrivals', 'access_events', 'staff_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
