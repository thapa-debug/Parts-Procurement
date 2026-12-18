<?php

namespace App\Services;

use App\Models\BuyerProfile;

/**
 * One row of the admin dashboard's Top buyers panel. Built by
 * DashboardMetricsService::topBuyers().
 */
final readonly class DashboardTopBuyer
{
    /**
     * @param  int  $spend  sum of the snapshotted buyer_price on their orders paid in the window (yen)
     * @param  int  $orders  those orders, free (無償) ones included
     */
    public function __construct(
        public BuyerProfile $buyer,
        public int $spend,
        public int $orders,
    ) {}
}
