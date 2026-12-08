
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('volumes', function (Blueprint $table) {
            $table->id();

            // Parent file relationship
            $table->foreignId('file_id')
                ->constrained('files')
                ->restrictOnDelete();

            // Volume information
            $table->unsignedInteger('jilid_no');

            // Independent volume classification and location
            $table->string('peringkat_fail', 50)->nullable();
            $table->string('lokasi')->nullable();
            $table->text('keterangan_lokasi')->nullable();
            $table->text('catatan')->nullable();

            // Volume status
            $table->string('status_jilid', 30)->default('Aktif');
            $table->string('status_pinjaman', 30)->default('Tersedia');

            // Borrowing information
            $table->string('peminjam')->nullable();
            $table->dateTime('tarikh_pinjam')->nullable();
            $table->dateTime('tarikh_pulang')->nullable();

            // Approval date
            $table->dateTime('tarikh_kelulusan')->nullable();

            $table->timestamps();

            // Prevent duplicate volume numbers for the same file
            $table->unique(['file_id', 'jilid_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volumes');
    }
};
