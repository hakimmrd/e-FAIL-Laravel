<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->foreignId('parent_file_id')
                ->nullable()
                ->after('id')
                ->constrained('files')
                ->restrictOnDelete();
            $table->unsignedInteger('jilid_no')->default(1)->after('no_fail');
            $table->string('status_jilid', 30)->default('Aktif');
            $table->string('status_pinjaman', 30)->default('Tersedia');
            $table->string('peminjam')->nullable();
            $table->dateTime('tarikh_pinjam')->nullable();
            $table->dateTime('tarikh_pulang')->nullable();
            $table->dateTime('tarikh_kelulusan')->nullable();
            $table->index(['parent_file_id', 'jilid_no'], 'files_parent_jilid_index');
        });

        // Convert the existing Volume 1 into the original file record and
        // create one independent files row for every subsequent volume.
        $files = DB::table('files')->orderBy('id')->get();

        foreach ($files as $file) {
            $volumes = DB::table('volumes')
                ->where('file_id', $file->id)
                ->orderBy('jilid_no')
                ->get();

            $volumeOne = $volumes->firstWhere('jilid_no', 1);

            $noFailJilidSatu = $this->noFailUntukJilid($file->no_fail, 1);

            DB::table('files')->where('id', $file->id)->update([
                'no_fail' => $noFailJilidSatu,
                'parent_file_id' => null,
                'jilid_no' => 1,
                'peringkat_fail' => $volumeOne ? $volumeOne->peringkat_fail : $file->peringkat_fail,
                'lokasi' => $volumeOne ? $volumeOne->lokasi : $file->lokasi,
                'keterangan_lokasi' => $volumeOne ? $volumeOne->keterangan_lokasi : $file->keterangan_lokasi,
                'catatan' => $volumeOne ? $volumeOne->catatan : $file->catatan,
                'status_jilid' => $volumeOne->status_jilid ?? 'Aktif',
                'status_pinjaman' => $volumeOne->status_pinjaman ?? 'Tersedia',
                'peminjam' => $volumeOne->peminjam ?? null,
                'tarikh_pinjam' => $volumeOne->tarikh_pinjam ?? null,
                'tarikh_pulang' => $volumeOne->tarikh_pulang ?? null,
                'tarikh_kelulusan' => $volumeOne->tarikh_kelulusan ?? $file->created_at,
                'updated_at' => now(),
            ]);

            if ($volumeOne) {
                DB::table('applications')
                    ->where('volume_id', $volumeOne->id)
                    ->update([
                        'file_id' => $file->id,
                    ]);
            }

            foreach ($volumes->where('jilid_no', '>', 1) as $volume) {
                $childFileId = DB::table('files')->insertGetId([
                    'parent_file_id' => $file->id,
                    'kategori' => $file->kategori,
                    'no_fail' => $this->noFailUntukJilid($noFailJilidSatu, (int) $volume->jilid_no),
                    'jilid_no' => $volume->jilid_no,
                    'tajuk' => $file->tajuk,
                    'deskripsi' => $file->deskripsi,
                    'peringkat_fail' => $volume->peringkat_fail,
                    'lokasi' => $volume->lokasi,
                    'keterangan_lokasi' => $volume->keterangan_lokasi,
                    'catatan' => $volume->catatan,
                    'bahagian' => $file->bahagian,
                    'no_ic' => $file->no_ic,
                    'maklumat_fail' => $file->maklumat_fail,
                    'jawatan' => $file->jawatan,
                    'created_by' => $file->created_by,
                    'status_jilid' => $volume->status_jilid,
                    'status_pinjaman' => $volume->status_pinjaman,
                    'peminjam' => $volume->peminjam,
                    'tarikh_pinjam' => $volume->tarikh_pinjam,
                    'tarikh_pulang' => $volume->tarikh_pulang,
                    'tarikh_kelulusan' => $volume->tarikh_kelulusan,
                    'created_at' => $volume->created_at ?? $file->created_at,
                    'updated_at' => $volume->updated_at ?? now(),
                ]);

                DB::table('applications')
                    ->where('volume_id', $volume->id)
                    ->update([
                        'file_id' => $childFileId,
                    ]);
            }

        }
    }

    public function down(): void
    {
        // Restore application file_id values to the original parent file IDs.
        // volume_id is retained as a legacy reference during this transition.
        $children = DB::table('files')->whereNotNull('parent_file_id')->get();
        foreach ($children as $child) {
            $legacyVolumeId = DB::table('volumes')
                ->where('file_id', $child->parent_file_id)
                ->where('jilid_no', $child->jilid_no)
                ->value('id');

            DB::table('applications')
                ->where('file_id', $child->id)
                ->update([
                    'file_id' => $child->parent_file_id,
                    'volume_id' => $legacyVolumeId,
                ]);
        }

        foreach (DB::table('volumes')->get() as $volume) {
            DB::table('applications')
                ->where('volume_id', $volume->id)
                ->update(['file_id' => $volume->file_id]);
        }

        // Remove the child-file rows created by this conversion.
        DB::table('files')->whereNotNull('parent_file_id')->delete();

        Schema::table('files', function (Blueprint $table) {
            $table->dropForeign(['parent_file_id']);
            $table->dropIndex('files_parent_jilid_index');
            $table->dropColumn([
                'parent_file_id',
                'jilid_no',
                'status_jilid',
                'status_pinjaman',
                'peminjam',
                'tarikh_pinjam',
                'tarikh_pulang',
                'tarikh_kelulusan',
            ]);
        });
    }

    private function noFailUntukJilid(?string $noFail, int $jilidNo): ?string
    {
        $noFail = trim((string) $noFail);
        if ($noFail === '') {
            return null;
        }

        if ($jilidNo === 1) {
            return preg_match('/\/1$/', $noFail) ? $noFail : $noFail . '/1';
        }

        if (preg_match('/\/1$/', $noFail)) {
            return preg_replace('/\/1$/', '/' . $jilidNo, $noFail);
        }

        return $noFail . '/' . $jilidNo;
    }
};
