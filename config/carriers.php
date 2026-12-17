<?php

/*
|--------------------------------------------------------------------------
| Shipment carriers (docs/prototype/fulfillment_shipment_spec.md §4)
|--------------------------------------------------------------------------
|
| Two fixed lists, one per leg, of stable carrier keys. Display names live
| in lang/{locale}/carriers.php (__('carriers.<key>')), never here.
|
| 'other' is the free-text fallback: when it is chosen, the carrier the
| user types is stored in the same *_carrier column (part_requests.
| vendor_carrier / buyer_carrier) instead of a key.
|
| A config array for now; can become an admin-managed setting later.
|
*/

return [

    // Leg 1 -- vendor -> Heiwa, within Japan (part_requests.vendor_carrier).
    'domestic' => ['yamato', 'sagawa', 'japan_post', 'seino', 'other'],

    // Leg 2 -- Heiwa -> buyer, international (part_requests.buyer_carrier).
    'international' => ['ems', 'dhl_express', 'fedex', 'sea_freight', 'other'],

];
