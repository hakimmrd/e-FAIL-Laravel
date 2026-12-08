<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prevent duplicate jilid numbers within the same parent file.
        $duplicateJilid = DB::table('files')
            ->select('parent_file_id', 'jilid_no')
            ->whereNotNull('parent_file_id')
            ->groupBy('parent_file_id', 'jilid_no')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateJilid) {
            throw new RuntimeException(
                "Duplicate jilid {$duplicateJilid->jilid_no} " .
                "exists for parent file {$duplicateJilid->parent_file_id}."
            );
        }

        // Only root/parent files must have unique file numbers.
        $duplicateFileNumber = DB::table('files')
            ->select('kategori', 'no_fail')
            ->whereNull('parent_file_id')
            ->whereNotNull('no_fail')
            ->groupBy('kategori', 'no_fail')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateFileNumber) {
            throw new RuntimeException(
                "Duplicate parent file number: {$duplicateFileNumber->no_fail} " .
                "in category {$duplicateFileNumber->kategori}."
            );
        }

        Schema::table('files', function (Blueprint $table) {
            $table->unique(
                ['parent_file_id', 'jilid_no'],
                'files_parent_jilid_unique'
            );
        });

        // MySQL/MariaDB: unique generated column applies only to root files.
        DB::statement("
            ALTER TABLE files
            ADD COLUMN root_file_no VARCHAR(255)
            GENERATED ALWAYS AS (
                CASE
                    WHEN parent_file_id IS NULL THEN no_fail
                    ELSE NULL
                END
            ) STORED
        ");

        Schema::table('files', function (Blueprint $table) {
            $table->unique(
                ['kategori', 'root_file_no'],
                'files_category_root_file_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropUnique('files_category_root_file_unique');
            $table->dropUnique('files_parent_jilid_unique');
        });

        Schema::table('files', function (Blueprint $table) {
            $table->dropColumn('root_file_no');
        });
    }
};
