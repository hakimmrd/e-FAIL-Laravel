
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();

            // Application reference
            $table->string('no_permohonan');

            // Applicant
            $table->foreignId('pemohon_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Application type and file category
            $table->string('jenis_permohonan', 50);
            $table->string('kategori_fail', 20)->nullable();

            // Related file and volume
            $table->foreignId('file_id')
                ->nullable()
                ->constrained('files')
                ->nullOnDelete();

            $table->foreignId('volume_id')
                ->nullable()
                ->constrained('volumes')
                ->nullOnDelete();

            // Original submitted form data
            $table->json('maklumat_permohonan');

            // Approval status
            $table->string('status', 50)
                ->default('Menunggu Pengesahan');

            // Applicant remarks
            $table->text('catatan_pemohon')->nullable();

            // Administrator decision
            $table->foreignId('pelulus_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('catatan_pelulus')->nullable();

            // Application dates
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
