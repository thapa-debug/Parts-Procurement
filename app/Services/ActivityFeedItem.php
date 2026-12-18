<?php

namespace App\Services;

use App\Enums\ActivityFeedType;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use Carbon\CarbonInterface;

/**
 * One row of the admin dashboard's "Recent activity" feed. Built by
 * DashboardMetricsService::recentActivity(); exactly one of $request or
 * $buyer is set, depending on what the entry is about.
 */
final readonly class ActivityFeedItem
{
    public function __construct(
        public ActivityFeedType $type,
        public CarbonInterface $at,
        public ?int $amount = null,
        public ?PartRequest $request = null,
        public ?BuyerProfile $buyer = null,
    ) {}
}
