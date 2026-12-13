<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A store account: name, Egyptian mobile (App\Support\Phone, unique) and a hashed password, plus the favourites (product ids)
 * and the bag (the store's own line shape, App\Support\BagLines) kept in step across devices.
 * The mobile is typed, never verified (the shop has no SMS), so it alone never unlocks an order: see AccountOrderController.
 */
class Customer extends Model
{
    protected $guarded = [];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'favourites' => 'array',
            'bag' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(CustomerToken::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function firstName(): string
    {
        return (preg_split('/\s+/u', trim($this->name)) ?: [''])[0];
    }
}
