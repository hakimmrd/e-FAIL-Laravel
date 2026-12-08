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
            // File-level lifecycle is distinct from the active/inactive state of an individual jilid.
            $table->string('status_fail', 30)->default('Aktif')->after('status_jilid');
            // Store borrower identity by user ID; the name remains for display/history compatibility.
            $table->foreignId('peminjam_id')->nullable()->after('peminjam')
                ->constrained('users')->nullOnDelete();
        });

        // Existing records must participate in the five-year inactivity calculation.
        DB::table('files')
            ->whereNull('last_activity_at')
            ->update(['last_activity_at' => DB::raw('COALESCE(updated_at, created_at)')]);

        // Keep the parent file's inactivity clock aligned with the most recent jilid activity.
        $parentFiles = DB::table('files')->whereNull('parent_file_id')->pluck('id');
        foreach ($parentFiles as $parentId) {
            $latestActivity = DB::table('files')
                ->where(function ($query) use ($parentId) {
                    $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
                })
                ->max('last_activity_at');

            if ($latestActivity !== null) {
                DB::table('files')->where('id', $parentId)->update([
                    'last_activity_at' => $latestActivity,
                ]);
            }
        }

        // Backfill borrower IDs only where a name identifies exactly one user.
        $borrowedFiles = DB::table('files')
            ->where('status_pinjaman', 'Dipinjam')
            ->whereNull('peminjam_id')
            ->whereNotNull('peminjam')
            ->get(['id', 'peminjam']);

        foreach ($borrowedFiles as $file) {
            $matchingIds = DB::table('users')->where('name', $file->peminjam)->pluck('id');
            if ($matchingIds->count() === 1) {
                DB::table('files')->where('id', $file->id)->update([
                    'peminjam_id' => $matchingIds->first(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('peminjam_id');
            $table->dropColumn('status_fail');
        });
    }
};
