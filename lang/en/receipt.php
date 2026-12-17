<?php

// The buyer's payment receipt (PDF) -- resources/views/pdf/receipt.blade.php.
// Buyer-facing only: never cost, margin or vendor.

return [
    'title' => 'Receipt',
    'receipt_number' => 'Receipt #',
    'issued_on' => 'Issue date',
    'registration' => 'Registration no. :number',

    'bill_to' => 'Bill to',
    'details' => 'Details',
    'payment' => 'Payment',
    'order_reference' => 'Order ref.',
    'part' => 'Part',
    'paid_on' => 'Paid',
    'amount_paid' => 'Amount',
    'payment_method_label' => 'Method',
    // Keyed by payments.gateway. Only "Card (Stripe)" -- no card details
    // are stored (Stripe keeps them), so there is no last-4 to print.
    'payment_method' => [
        'stripe' => 'Card (Stripe)',
        'card' => 'Card',
    ],

    'item' => 'Item',
    'quantity' => 'Qty',
    'price' => 'Price',
    'amount' => 'Amount',
    'shipping_line' => 'Shipping (:method)',
    'grade' => 'Grade :rank (:label)',
    'subtotal' => 'Subtotal',
    'total' => 'Total paid',
    'currency_note' => 'All amounts in Japanese yen (JPY).',

    'thank_you' => 'Thank you for your order.',
    'contact_email' => 'Questions about this receipt? Contact us at :email.',
    'contact_portal' => 'Questions about this receipt? Contact us through your account at :url.',
    'computer_generated' => 'This is a computer-generated receipt and is valid without a signature.',
];
