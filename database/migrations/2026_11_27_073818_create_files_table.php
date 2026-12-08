
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();

            // File category
            $table->string('kategori', 20);

            // File information
            $table->string('no_fail', 100)->nullable();
            $table->string('tajuk');
            $table->text('deskripsi')->nullable();

            // File classification and location
            $table->string('peringkat_fail', 50)->nullable();
            $table->string('lokasi')->nullable();
            $table->text('keterangan_lokasi')->nullable();

            // Additional information
            $table->text('catatan')->nullable();
            $table->string('bahagian')->nullable();

            // User who created the record
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
