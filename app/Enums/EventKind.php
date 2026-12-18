<?php

namespace App\Enums;

/**
 * The one icon-tile scheme for events, shared by the admin dashboard's
 * Recent activity feed (ActivityFeedType::kind()) and the notification
 * bell (forNotificationType()). heiwa-design-system.md §3.7: "colored icon
 * tile (icon + color keyed to event type: pay=green, quote=orange,
 * new=amber, ship=teal, user, fail=red, clock=slate)". <x-ui.event-icon>
 * draws a kind; it never decides one.
 */
enum EventKind: string
{
    case Payment = 'payment';
    case Quote = 'quote';
    case NewRequest = 'new_request';
    case OrderConfirmed = 'order_confirmed';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case VendorShipped = 'vendor_shipped';
    case AtWarehouse = 'at_warehouse';
    case Buyer = 'buyer';
    case Failed = 'failed';
    /** Anything not mapped: a neutral tile, never a hidden event. */
    case Other = 'other';

    /**
     * A database notification's stored `type` (the notifications.types.*
     * key each app/Notifications class writes) to its kind. An unknown
     * type -- a new notification, or an old record of a retired one --
     * gets Other.
     */
    public static function forNotificationType(?string $type): self
    {
        return match ($type) {
            'payment_confirmed', 'payment_confirmed_free',
            'payment_confirmed_admin', 'payment_confirmed_admin_free', 'payment_confirmed_admin_url' => self::Payment,
            'quote_presented', 'quote_ready', 'quote_selected', 'vendor_response_submitted' => self::Quote,
            'part_request_submitted', 'request_broadcast' => self::NewRequest,
            'order_confirmed_to_vendor' => self::OrderConfirmed,
            'vendor_shipped', 'vendor_handed_over' => self::VendorShipped,
            'order_shipped' => self::Shipped,
            'order_delivered' => self::Delivered,
            'buyer_registered', 'buyer_approved' => self::Buyer,
            default => self::Other,
        };
    }

    /** The tile's colour -- <x-ui.event-icon> holds the classes for each. */
    public function tone(): string
    {
        return match ($this) {
            self::Payment => 'green',
            self::Quote => 'orange',
            self::NewRequest => 'amber',
            self::OrderConfirmed => 'blue',
            self::Shipped, self::Delivered => 'teal',
            self::VendorShipped, self::AtWarehouse => 'slate',
            self::Buyer, self::Other => 'grey',
            self::Failed => 'red',
        };
    }

    /** The tile's glyph -- <x-ui.event-icon> holds the path for each. */
    public function icon(): string
    {
        return match ($this) {
            self::Payment => 'pay',
            self::Quote => 'quote',
            self::NewRequest => 'new',
            self::OrderConfirmed => 'order',
            self::Shipped, self::VendorShipped => 'ship',
            self::Delivered => 'check',
            self::AtWarehouse => 'box',
            self::Buyer => 'user',
            self::Failed => 'fail',
            self::Other => 'bell',
        };
    }
}
