<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Stale Unpaid Order Retention (Days)
    |--------------------------------------------------------------------------
    |
    | Pending, failed, and cancelled orders older than this number of days
    | (with no successful payment or stock deduction) are pruned daily.
    | Paid and completed orders are never automatically deleted.
    |
    */
    'stale_prune_days' => max(1, (int) env('ORDER_STALE_PRUNE_DAYS', 30)),
];
