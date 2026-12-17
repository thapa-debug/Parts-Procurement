<?php

// Shared chrome of every notification email (resources/views/vendor/mail/*):
// the brand bar's tagline and the footer. The per-notification wording lives
// in notifications.php.
return [
    'tagline' => 'Japanese auto parts, sourced for the world',
    'copyright' => '© :year :name',
    'automated_notice' => "This is an automated message from :name — please don't reply.",
    'links' => [
        'support' => 'Support',
    ],
];
