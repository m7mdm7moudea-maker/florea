<?php

namespace App\Enums;

enum OrderSource: string
{
    case Site = 'site';
    case SiteCustom = 'site_custom';
    case Whatsapp = 'whatsapp';
    case Instagram = 'instagram';
    case Other = 'other';
}
