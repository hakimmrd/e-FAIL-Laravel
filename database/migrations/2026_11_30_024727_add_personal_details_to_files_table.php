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
    Schema::table('files', function (Blueprint $table) {
        $table->string('no_ic', 20)->nullable()->after('bahagian');
        $table->text('maklumat_fail')->nullable()->after('no_ic');
        $table->string('jawatan')->nullable()->after('maklumat_fail');
    });
}

public function down(): void
{
    Schema::table('files', function (Blueprint $table) {
        $table->dropColumn([
            'no_ic',
            'maklumat_fail',
            'jawatan',
        ]);
    });

    }
};
