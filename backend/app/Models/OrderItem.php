<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['unit_cost'];

    protected function casts(): array
    {
        return ['spec' => 'array', 'unit_price' => 'int', 'unit_cost' => 'int', 'qty' => 'int'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
