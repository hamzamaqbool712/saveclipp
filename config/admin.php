<?php

return [
    'allow_custom_ad_html' => (bool) env('VIDDOWNLOADER_ALLOW_CUSTOM_AD_HTML', false),
    'roles' => [
        'super_admin' => ['*'],
        'admin' => ['dashboard.view', 'users.manage', 'downloads.manage', 'subscriptions.manage', 'payments.view', 'settings.manage', 'content.manage', 'analytics.view', 'contact.view', 'contact.manage', 'contact.reply', 'advanced_media.manage'],
        'support_agent' => ['dashboard.view', 'users.manage', 'downloads.manage', 'contact.view', 'contact.manage', 'contact.reply'],
        'content_manager' => ['dashboard.view', 'content.manage'],
        'finance_manager' => ['dashboard.view', 'subscriptions.manage', 'payments.view', 'analytics.view'],
    ],
];
