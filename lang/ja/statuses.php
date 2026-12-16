<?php

// Vendor status labels in Japanese, from heiwa-design-system.md §2. Same
// keys as lang/en/statuses.php. Not shown on web pages yet: the vendor
// portal renders in the app locale (see lang/ja/vendor.php). Anything
// missing falls back to English.

return [

    'vendor' => [
        'vendor_inquiry' => '未回答',
        'quotes_to_review' => '回答済み',
        'quoted' => '回答済み',
        'awaiting_payment' => '回答済み',
        'ordered_to_vendor' => '注文確定',
        'shipped' => '発送済み',
        'received' => '完了',
    ],

];
