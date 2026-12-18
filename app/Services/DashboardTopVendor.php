<?php

namespace App\Services;

use App\Models\VendorProfile;
use Carbon\CarbonInterval;

/**
 * One row of the admin dashboard's Top vendors panel. Built by
 * DashboardMetricsService::topVendors().
 */
final readonly class DashboardTopVendor
{
    /**
     * @param  int  $fulfilled  orders confirmed to this vendor that reached received in the window
     * @param  int|null  $avgReplyMinutes  mean time from invitation to a real quote, over quotes sent in the window; null with none
     */
    public function __construct(
        public VendorProfile $vendor,
        public int $fulfilled,
        public ?int $avgReplyMinutes,
    ) {}

    /** e.g. "3h", "45m", "2d" -- null when there's no quote to average. */
    public function avgReplyForHumans(): ?string
    {
        if ($this->avgReplyMinutes === null) {
            return null;
        }

        return CarbonInterval::minutes(max(1, $this->avgReplyMinutes))->cascade()->forHumans(['short' => true, 'parts' => 1]);
    }
}
