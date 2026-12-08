
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {

            // e-FAIL staff information
            $table->string('staff_no')->unique()->after('name');
            $table->string('department')->nullable()->after('staff_no');
            $table->string('position')->nullable()->after('department');

            // e-FAIL user access
            $table->string('role')->default('Pengguna')->after('position');
            $table->boolean('is_active')->default(true)->after('role');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {

            $table->dropUnique(['staff_no']);

            $table->dropColumn([
                'staff_no',
                'department',
                'position',
                'role',
                'is_active'
            ]);

        });
    }
};
