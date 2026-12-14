<?php

namespace App\Enums;

enum OrderSource: string
{
    case Site = 'site';
    case SiteCustom = 'site_custom';
    case Whatsapp = 'whatsapp';
    case Instagram = 'instagram';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Site => 'من الموقع',
            self::SiteCustom => 'صمّم هديتك',
            self::Whatsapp => 'واتساب',
            self::Instagram => 'إنستجرام',
            self::Other => 'تانية',
        };
    }

    /** Placed by a customer on the store, not typed in the dashboard. */
    public function fromStore(): bool
    {
        return $this === self::Site || $this === self::SiteCustom;
    }

    /** @return array<int, self> */
    public static function adminChoices(): array
    {
        return [self::Whatsapp, self::Instagram, self::Other];
    }
}
