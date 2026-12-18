<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One "Needs attention" queue on the admin dashboard: its live count and
 * its few most recent items. Built by DashboardMetricsService::needsAttention().
 *
 * @template TModel of Model
 */
final readonly class DashboardQueue
{
    /**
     * @param  Collection<int, TModel>  $items  the most recent few, newest first
     */
    public function __construct(
        public int $count,
        public Collection $items,
    ) {}
}
