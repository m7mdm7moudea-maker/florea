<?php

namespace App\Console\Commands;

use App\Services\UploadPruner;
use Illuminate\Console\Command;

class PruneUploads extends Command
{
    protected $signature = 'florea:prune-uploads {--days= : Minimum age in days (default from config)}';

    protected $description = 'Delete old pending order photos that no order references';

    public function handle(UploadPruner $pruner): int
    {
        $n = $pruner->prune($this->option('days') !== null ? (int) $this->option('days') : null);
        $this->info("Removed {$n} orphaned upload(s).");

        return self::SUCCESS;
    }
}
