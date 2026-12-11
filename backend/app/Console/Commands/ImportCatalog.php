<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\CatalogImporter;
use Illuminate\Console\Command;

class ImportCatalog extends Command
{
    protected $signature = 'florea:import-catalog {--if-empty : Do nothing when products already exist}';

    protected $description = 'Import data/catalog.json into the database';

    public function handle(CatalogImporter $importer): int
    {
        if ($this->option('if-empty') && Product::withTrashed()->exists()) {
            $this->info('Catalog already has products; skipped.');

            return self::SUCCESS;
        }

        $path = base_path('../data/catalog.json');
        $catalog = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($catalog)) {
            $this->error("Cannot read catalog at {$path}");

            return self::FAILURE;
        }

        $importer->import($catalog);
        $this->info('Catalog imported.');

        return self::SUCCESS;
    }
}
