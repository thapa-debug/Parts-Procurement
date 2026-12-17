<?php

// DRAFT -- pending client review. Japanese wording for the vendor portal's
// confirmed-order indicators only.
//
// The vendor portal currently renders in the app locale (English, CLAUDE.md
// §2), so these are not shown yet -- User::preferredLocale() switches
// notifications/mail only, not web pages. They're kept here, with the same
// keys and :params as lang/en/vendor.php, so turning on a Japanese vendor
// portal later needs no new copywriting for these screens. Anything missing
// falls back to English.

return [

    'inbox' => [
        'confirmed_section' => '発注確定済み（ご対応をお願いします）',
        'confirmed_help' => '以下のご注文は、お見積もりが採用され発注が確定しています。部品の納品と、請求書のご送付をお願いいたします。',
        'confirmed_badge' => '発注確定',
        'confirmed_hint' => '部品を納品のうえ、請求書をお送りください。',
        'shipped_section' => '発送済み・入荷待ち',
        'shipped_help' => '弊社宛てに発送済みのご注文です。ご対応は不要です。到着後「入荷済み」と表示されます。',
    ],

    'request_response' => [
        'confirmed_badge' => '発注確定',
        'confirmed_heading' => 'お見積もりが採用され、発注が確定しました',
        'confirmed_help' => '下記のとおり、部品の納品手配をお願いいたします。',
        'delivery_section' => '納品先',
        'next_steps_heading' => '今後のお手続き',
        'next_step_deliver' => [
            'carry' => '納品先まで部品をお持ち込みください。',
            'deliver' => '納品先まで部品をご発送ください。',
            'both' => '納品先まで部品をお持ち込み、またはご発送ください。',
        ],
        'next_step_invoice' => '本件の請求書をお送りください（お見積もり金額：¥:price）。',
        'next_step_reference' => '納品書・請求書には依頼番号「:request_code」をご記載ください。',

        // 発送登録（デザイン 10b）と登録後の表示（10c）。下書き、クライアント確認待ち。
        'ship' => [
            'form_heading' => '発送・持ち込みの登録',
            'form_help' => '部品を発送（またはお持ち込み）されたら、こちらからご登録ください。',
            'mode_label' => '納品方法',
            'mode_ship' => '配送業者で発送',
            'mode_ship_help' => '配送業者で発送します。配送業者と送り状番号をご入力ください。',
            'mode_handover' => '持ち込み',
            'mode_handover_help' => '納品先へ直接お持ち込みいただきます。配送業者・送り状番号の入力は不要です。',
            'carrier_label' => '配送業者',
            'carrier_placeholder' => '配送業者を選択',
            'carrier_other_label' => '配送業者名',
            'tracking_label' => '送り状番号（追跡番号）',
            'invoice_label' => '請求書（任意）',
            'invoice_help' => 'PDF・JPG・PNG、10MBまで。別途ご送付いただくことも可能です。',
            'invoice_uploading' => 'アップロード中...',
            'submit_ship' => '発送済みにする',
            'submit_handover' => '持ち込み済みにする',
            'confirm' => '登録しますか？登録後は変更できません。',
            'submit_error' => 'このご注文は発送登録できなくなりました。ページを再読み込みしてください。',
            'shipped_toast' => '発送を登録しました。ありがとうございます。',
            'handed_over_toast' => '持ち込みを登録しました。ありがとうございます。',

            'shipped_badge' => '発送済み',
            'shipped_heading' => '弊社宛てに発送済みです',
            'handed_over_heading' => '弊社へお持ち込み済みです',
            'shipped_help' => '部品が到着しましたら、このページでお知らせします。',
            'received_badge' => '入荷済み',
            'received_heading' => '弊社にて入荷いたしました。ありがとうございました',
            'received_help' => '部品が到着しました。本件でのお手続きはすべて完了です。',
            'summary_heading' => '発送内容',
            'method_label' => '納品方法',
            'shipped_at_label' => '登録日時',
            'invoice_summary_label' => '請求書',
            'invoice_link' => '請求書をダウンロード',
            'invoice_none' => '添付なし',
            'received_at_label' => '入荷日時',
        ],
    ],

];
