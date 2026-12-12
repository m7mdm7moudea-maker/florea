<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['images' => 'array', 'best' => 'bool', 'is_new' => 'bool', 'visible' => 'bool'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return array<int, string> */
    public function imageUrls(): array
    {
        $base = rtrim((string) config('florea.store_url'), '/');

        return array_map(
            fn ($path) => preg_match('#^https?://#i', $path) ? $path : $base.'/'.ltrim($path, '/'),
            array_values($this->images ?? [])
        );
    }
}
