<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {

            // IC number (separate from staff_no)
            $table->string('no_kp')->nullable()->unique()->after('staff_no');

            // User security clearance
            $table->string('clearance_level')
                ->default('Terbuka')
                ->after('role');

        });

        // Automatically assign the highest clearance to Pentadbir accounts.
        DB::table('users')
            ->where('role', 'Pentadbir')
            ->update(['clearance_level' => 'Rahsia Besar']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {

            $table->dropUnique(['no_kp']);

            $table->dropColumn([
                'no_kp',
                'clearance_level',
            ]);

        });
    }
};
