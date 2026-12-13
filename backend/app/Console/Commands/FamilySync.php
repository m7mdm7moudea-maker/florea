<?php

namespace App\Console\Commands;

use App\Services\Family\FamilyHub;
use App\Services\Family\FamilyRefresher;
use App\Services\Family\FamilySnapshot;
use Illuminate\Console\Command;

/** Runs in the deploy and by hand. Never fails the deploy: the store works without its sister shops. */
class FamilySync extends Command
{
    protected $signature = 'family:sync';

    protected $description = 'Pull the family-of-shops settings from the hub now';

    public function handle(FamilyRefresher $refresher, FamilySnapshot $snapshot): int
    {
        if ($missing = FamilyHub::missing()) {
            $this->info('عائلة المتاجر لسه متظبطتش: ناقص '.implode(' و', $missing).' في ملف .env.');

            return self::SUCCESS;
        }
        if ($refresher->run(force: true)) {
            $this->info('اتسحبت نسخة عائلة المتاجر رقم '.$snapshot->row()['data']['version'].'.');
        } else {
            $this->warn('ماقدرناش نسحب من المحور: '.($snapshot->row()['error'] ?? 'فيه سحب شغال دلوقتي').'. آخر نسخة سليمة زي ما هي.');
        }

        return self::SUCCESS;
    }
}
