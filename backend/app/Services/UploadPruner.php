<?php

namespace App\Services;

use App\Models\OrderItem;
use Illuminate\Support\Facades\Storage;

class UploadPruner
{
    /** Deletes pending/ photos older than $days that no order item references. Returns the number removed. */
    public function prune(?int $days = null): int
    {
        $days ??= (int) config('florea.uploads.orphan_days');
        $disk = Storage::disk('local');
        $cutoff = now()->subDays($days)->getTimestamp();
        $old = [];
        foreach ($disk->files('order-photos/pending') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $old[] = $file;
            }
        }
        if ($old === []) {
            return 0;
        }
        $tokens = array_map(fn ($f) => substr($f, strlen('order-photos/')), $old);
        $used = OrderItem::whereIn('photo_path', $tokens)->pluck('photo_path')->all();
        $removed = 0;
        foreach ($old as $i => $file) {
            if (! in_array($tokens[$i], $used, true)) {
                $disk->delete($file);
                $removed++;
            }
        }

        return $removed;
    }
}
