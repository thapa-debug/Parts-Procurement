<?php

namespace App\Support;

/**
 * Display name for a stored *_carrier value (part_requests.vendor_carrier /
 * buyer_carrier). The column holds either a stable key from
 * config/carriers.php (shown via lang/{locale}/carriers.php) or, when the
 * user picked "Other", the carrier name they typed -- shown as-is.
 */
class Carrier
{
    public static function label(?string $carrier): ?string
    {
        if ($carrier === null || $carrier === '') {
            return null;
        }

        $keys = array_merge(config('carriers.domestic', []), config('carriers.international', []));

        if ($carrier !== 'other' && in_array($carrier, $keys, true)) {
            return __('carriers.'.$carrier);
        }

        return $carrier;
    }
}
