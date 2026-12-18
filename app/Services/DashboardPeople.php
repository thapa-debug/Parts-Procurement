<?php

namespace App\Services;

/**
 * The admin dashboard's People panel. Built by
 * DashboardMetricsService::people(). Accounts whose user was deleted are
 * not counted anywhere.
 */
final readonly class DashboardPeople
{
    public function __construct(
        /** Buyers with an order paid in the last 30 days. */
        public int $activeBuyers,
        /** Every buyer account, approved or not. */
        public int $registeredBuyers,
        /** Distinct countries across those registered buyers. */
        public int $buyerCountries,
        /** Vendors who sent a real quote (not a no-stock reply) in the last 30 days. */
        public int $activeVendors,
        /** Every vendor account, suspended ones included. */
        public int $totalVendors,
    ) {}
}
