<?php

namespace App\Console\Commands;

use App\Models\FileRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeactivateInactiveVolumes extends Command
{
    protected $signature = 'app:deactivate-inactive-volumes';

    protected $description = 'Mark files inactive after five years without qualifying activity';

    public function handle(): int
    {
        $cutoffDate = now()->subYears(5);
        $updated = 0;

        $eligibleParents = FileRecord::query()
            ->whereNull('parent_file_id')
            ->where('status_fail', 'Aktif')
            ->whereNotNull('last_activity_at')
            ->where('last_activity_at', '<=', $cutoffDate)
            ->pluck('id');

        foreach ($eligibleParents as $parentId) {
            $changed = DB::transaction(function () use ($parentId, $cutoffDate) {
                $parent = FileRecord::whereKey($parentId)->lockForUpdate()->first();

                if (!$parent || $parent->status_fail !== 'Aktif' ||
                    !$parent->last_activity_at || $parent->last_activity_at->gt($cutoffDate)) {
                    return false;
                }

                $latestJilid = FileRecord::where(function ($query) use ($parentId) {
                    $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
                })->orderByDesc('jilid_no')->lockForUpdate()->first();

                if (!$latestJilid) {
                    return false;
                }

                FileRecord::where(function ($query) use ($parentId) {
                    $query->where('id', $parentId)->orWhere('parent_file_id', $parentId);
                })->update(['status_fail' => 'Tidak Aktif']);
                $latestJilid->update(['status_jilid' => 'Tidak Aktif']);

                return true;
            });

            if ($changed) {
                $updated++;
            }
        }

        $this->info("Jumlah fail yang dinyahaktifkan selepas lima tahun: {$updated}");

        return self::SUCCESS;
    }
}
