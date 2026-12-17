<?php

// Carrier display names, keyed by the carrier keys in config/carriers.php.
// 'other' is the free-text fallback (the typed name is stored instead).

return [
    // Domestic (Leg 1: vendor -> Heiwa).
    'yamato' => 'Yamato (ヤマト運輸)',
    'sagawa' => 'Sagawa (佐川急便)',
    'japan_post' => 'Japan Post (日本郵便)',
    'seino' => 'Seino (西濃運輸)',

    // International (Leg 2: Heiwa -> buyer).
    'ems' => 'EMS (Japan Post)',
    'dhl_express' => 'DHL Express',
    'fedex' => 'FedEx',
    'sea_freight' => 'Sea freight (consolidated)',

    'other' => 'Other',
];
