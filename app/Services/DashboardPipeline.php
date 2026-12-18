<?php

namespace App\Services;

/**
 * The admin dashboard's Pipeline panel: open requests by status right now
 * (a live snapshot, independent of the KPI period), plus what closed in
 * the last 30 days. Built by DashboardMetricsService::pipeline().
 */
final readonly class DashboardPipeline
{
    /**
     * @param  array<string, int>  $open  RequestStatus value => count, in lifecycle order (every open status present, zeros included)
     */
    public function __construct(
        public array $open,
        public int $receivedLast30Days,
        public int $failedLast30Days,
    ) {}

    public function totalOpen(): int
    {
        return array_sum($this->open);
    }

    /** The largest single-status count -- the full-width bar. */
    public function maxCount(): int
    {
        return $this->open === [] ? 0 : max($this->open);
    }
}
