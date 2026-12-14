<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One send, as «الميلات» lists it: the address is masked before it gets here (App\Support\Email::mask). */
class MailLog extends Model
{
    use MassPrunable;

    public const KEEP_DAYS = 90;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['test' => 'bool', 'created_at' => 'datetime'];
    }

    /** The host runs no scheduler: OrderMailer prunes as it sends. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
