<?php

// Japanese drafts (pending client review) of the email-verification UI a
// vendor sees. The vendor portal renders in English today (CONVENTIONS.md
// "Vendor portal strings are English; Japanese drafts are ready"); these
// show only if a Japanese portal is turned on. Same keys as lang/en/auth.php;
// anything missing here falls back to English.

return [

    'verification' => [
        'banner' => 'ご回答の前に、メールアドレスの確認をお願いいたします。',
        'resend_button' => '確認メールを再送する',
        'sent' => '新しい確認リンクをメールでお送りしました。',
        'verified' => 'メールアドレスの確認が完了しました。',
        'already_verified' => 'メールアドレスは確認済みです。',
        'link_expired_resent' => 'パスワードを変更しました。確認リンクの有効期限が切れていたため、新しい確認メールをお送りしました。',
        'link_expired' => 'パスワードを変更しました。確認リンクの有効期限が切れています。上の「確認メールを再送する」からお手続きください。',
    ],

];
