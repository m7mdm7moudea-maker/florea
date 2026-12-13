<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sister shop's code used on one of this store's orders. (iss, jti) is unique: a code works once. */
class FamilyRedemption extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];
}
