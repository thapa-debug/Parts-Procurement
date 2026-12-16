<?php

// Shared UI components (resources/views/components/ui), heiwa-design-system.md §2.2/§3.

return [

    // <x-ui.button busy-target>: shown, with a spinner, while the action runs.
    'button' => [
        'processing' => 'Processing…',
    ],

    'field' => [
        'show_password' => 'Show',
        'hide_password' => 'Hide',
    ],

    // Quality rank chip (<x-ui.rank-chip>), §2.2.
    'rank' => [
        's' => 'Like new',
        'a' => 'Good used',
        'b' => 'Fair',
        'c' => 'As-is',
    ],

];
