<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * `price` is what the owner typed and no discount ever changes it. What a customer sees and pays is salePrice(), with
 * struckPrice() crossed out beside it: the catalog, the order, the popup and the dashboard all ask these two, never the columns.
 */
class Product extends Model
{
    public const MAX_DISCOUNT = 90;

    public const MAX_COST = 100000;

    use HasFactory, SoftDeletes;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    /** What the shop pays is the owner's own business: it never leaves through a model turned into JSON (the catalog names its fields one by one). */
    protected $hidden = ['cost'];

    protected function casts(): array
    {
        return ['images' => 'array', 'best' => 'bool', 'is_new' => 'bool', 'visible' => 'bool', 'discount_percent' => 'int', 'cost' => 'int'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** What one piece costs now. The discount is rounded up to a whole pound, in the customer's favour; same sum as sale() in public/admin/prices.js. */
    public function salePrice(): int
    {
        $price = (int) $this->price;
        $percent = (int) $this->discount_percent;

        return $percent > 0 ? max(1, $price - intdiv($price * $percent + 99, 100)) : $price;
    }

    /** The price crossed out beside it, or null: the old price the owner typed, or the full price while there is a percent off. */
    public function struckPrice(): ?int
    {
        $old = $this->discount_percent ? max((int) $this->old_price, (int) $this->price) : (int) $this->old_price;

        return $old > $this->salePrice() ? $old : null;
    }

    /** What is left of the price a customer pays after the cost, in percent; null while there is no cost. Same sum as public/admin/costs.js. */
    public function margin(): ?float
    {
        $price = $this->salePrice();

        return $this->cost === null || $price < 1 ? null : round(($price - $this->cost) / $price * 100, 1);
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
