<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A code this store gave to one of its customers, for a sister shop. One per order and offer. */
class FamilyCode extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'family_tokens';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
