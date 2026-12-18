<?php

namespace App\Enums;

use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\PresentedQuote;
use Spatie\Activitylog\Models\Activity;

/**
 * The admin dashboard's "Recent activity" display mapping: which
 * activity-log entries appear in the feed, and how each one looks (a label
 * from lang/en/admin.php dashboard.activity.types.*, plus an icon tile
 * tone and icon -- see <x-ui.event-icon>). The log itself is written by
 * the actions and models (activity()->event(...), LogsActivity); this enum
 * only reads it. An entry it doesn't recognize is never shown, so a new
 * kind of log entry stays out of the feed until it's added here.
 */
enum ActivityFeedType: string
{
    case RequestSubmitted = 'request_submitted';
    case QuotePresented = 'quote_presented';
    case FreeQuotePresented = 'free_quote_presented';
    case UrlPriced = 'url_priced';
    case PaymentConfirmed = 'payment_confirmed';
    case FreeOrderConfirmed = 'free_order_confirmed';
    case PaymentFailed = 'payment_failed';
    case OrderConfirmed = 'order_confirmed';
    case PurchasedFromUrl = 'purchased_from_url';
    case VendorShipped = 'vendor_shipped';
    case VendorHandedOver = 'vendor_handed_over';
    case ReceivedAtWarehouse = 'received_at_warehouse';
    case ShippedToBuyer = 'shipped_to_buyer';
    case Delivered = 'delivered';
    case BuyerRegistered = 'buyer_registered';
    case BuyerApproved = 'buyer_approved';

    /**
     * The (subject model, log event) pairs the feed reads, so the query
     * only fetches entries fromActivity() can map.
     *
     * @var array<class-string, list<string>>
     */
    public const LOGGED_EVENTS = [
        PartRequest::class => [
            'submitted', 'url_priced', 'payment_confirmed', 'free_order_confirmed',
            'payment_failed', 'order_confirmed_to_vendor', 'purchased_from_url',
            'vendor_shipped', 'received_at_warehouse', 'shipped_to_buyer', 'delivered',
        ],
        PresentedQuote::class => ['created'],
        BuyerProfile::class => ['created', 'updated'],
    ];

    public static function fromActivity(Activity $activity): ?self
    {
        return match ($activity->subject_type) {
            PartRequest::class => match ($activity->event) {
                'submitted' => self::RequestSubmitted,
                'url_priced' => self::UrlPriced,
                'payment_confirmed' => self::PaymentConfirmed,
                'free_order_confirmed' => self::FreeOrderConfirmed,
                'payment_failed' => self::PaymentFailed,
                'order_confirmed_to_vendor' => self::OrderConfirmed,
                'purchased_from_url' => self::PurchasedFromUrl,
                'vendor_shipped' => $activity->getProperty('handed_over') ? self::VendorHandedOver : self::VendorShipped,
                'received_at_warehouse' => self::ReceivedAtWarehouse,
                'shipped_to_buyer' => self::ShippedToBuyer,
                'delivered' => self::Delivered,
                default => null,
            },
            PresentedQuote::class => match ($activity->event) {
                'created' => self::changedAttribute($activity, 'is_free') ? self::FreeQuotePresented : self::QuotePresented,
                default => null,
            },
            // BuyerProfile logs only approved_at, so an update is an approval.
            BuyerProfile::class => match ($activity->event) {
                'created' => self::BuyerRegistered,
                'updated' => self::changedAttribute($activity, 'approved_at') !== null ? self::BuyerApproved : null,
                default => null,
            },
            default => null,
        };
    }

    /**
     * The yen amount shown on the right of the row, where the event has
     * one: what the buyer paid or was quoted -- never a vendor cost.
     */
    public function amount(Activity $activity): ?int
    {
        $amount = match ($this) {
            self::PaymentConfirmed, self::PaymentFailed => $activity->getProperty('amount'),
            self::UrlPriced => $activity->getProperty('buyer_price'),
            self::QuotePresented => self::changedAttribute($activity, 'buyer_price'),
            default => null,
        };

        return is_numeric($amount) ? (int) $amount : null;
    }

    /** A 無償 (free) event: shown with "Free" where a paid one has an amount. */
    public function isFree(): bool
    {
        return $this === self::FreeQuotePresented || $this === self::FreeOrderConfirmed;
    }

    /** The icon tile's colour -- see <x-ui.event-icon>. */
    public function tone(): string
    {
        return match ($this) {
            self::PaymentConfirmed, self::FreeOrderConfirmed => 'green',
            self::QuotePresented, self::FreeQuotePresented, self::UrlPriced => 'orange',
            self::RequestSubmitted => 'amber',
            self::OrderConfirmed, self::PurchasedFromUrl => 'blue',
            self::VendorShipped, self::VendorHandedOver, self::ReceivedAtWarehouse => 'slate',
            self::ShippedToBuyer, self::Delivered => 'teal',
            self::BuyerRegistered, self::BuyerApproved => 'grey',
            self::PaymentFailed => 'red',
        };
    }

    /** The icon tile's glyph -- see <x-ui.event-icon>. */
    public function icon(): string
    {
        return match ($this) {
            self::PaymentConfirmed, self::FreeOrderConfirmed => 'pay',
            self::QuotePresented, self::FreeQuotePresented, self::UrlPriced => 'quote',
            self::RequestSubmitted => 'new',
            self::OrderConfirmed, self::PurchasedFromUrl => 'order',
            self::VendorShipped, self::VendorHandedOver, self::ShippedToBuyer => 'ship',
            self::ReceivedAtWarehouse => 'box',
            self::Delivered => 'check',
            self::BuyerRegistered, self::BuyerApproved => 'user',
            self::PaymentFailed => 'fail',
        };
    }

    public function label(): string
    {
        return __('admin.dashboard.activity.types.'.$this->value);
    }

    private static function changedAttribute(Activity $activity, string $key): mixed
    {
        return $activity->attribute_changes?->get('attributes')[$key] ?? null;
    }
}
