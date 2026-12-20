<?php

declare(strict_types=1);

use App\Services\Payment\Gateways\BankTransferGateway;
use App\Services\Payment\Gateways\OfflineGateway;
use App\Services\Payment\Gateways\SandboxGateway;
use App\Services\Payment\Gateways\VietQrGateway;

/*
| Deployment-specific settings for Campe. Editable business data (branches,
| menus, rates) lives in the database; stable domain states live in app/Enums.
*/
return [
    'analytics' => [
        'enabled' => (bool) env('CAMPE_ANALYTICS_ENABLED', true),
        'retention_days' => (int) env('CAMPE_ANALYTICS_RETENTION_DAYS', 90),
    ],

    // Shows a site-wide "demonstration data" ribbon. Must be false in production.
    'demo_mode' => (bool) env('CAMPE_DEMO_MODE', false),

    'currency' => 'VND',

    // Both the public site and the admin panel are Vietnamese by default.
    'admin_locale' => env('CAMPE_ADMIN_LOCALE', 'vi'),
    // Independent of APP_LOCALE so an existing .env with APP_LOCALE=en cannot switch the site language.
    'public_locale' => env('CAMPE_PUBLIC_LOCALE', 'vi'),

    // Timezone for admin reports and dashboards (timestamps are stored in UTC).
    'display_timezone' => env('CAMPE_DISPLAY_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    'seo' => [
        'og_image' => env('CAMPE_SEO_OG_IMAGE'),
        'google_verification' => env('CAMPE_GOOGLE_SITE_VERIFICATION'),
    ],

    'brand' => [
        'name' => 'Campe',
        'tagline' => 'Camping & Coffee',
        // Optional real hero photograph (public URL). Falls back to illustrated artwork.
        'hero_image' => env('CAMPE_HERO_IMAGE'),
        'contact_email' => env('CAMPE_CONTACT_EMAIL'),
        'hotline' => env('CAMPE_HOTLINE'),
        'social' => array_filter([
            'Facebook' => env('CAMPE_SOCIAL_FACEBOOK'),
            'Instagram' => env('CAMPE_SOCIAL_INSTAGRAM'),
            'TikTok' => env('CAMPE_SOCIAL_TIKTOK'),
            'YouTube' => env('CAMPE_SOCIAL_YOUTUBE'),
        ]),
    ],

    'reservations' => [
        'max_nights' => 14,
        'max_advance_days' => 365,
        'max_units_per_booking' => 4,
        // How long a pending_payment reservation holds inventory, per payment method.
        'hold_minutes' => [
            'bank_transfer' => (int) env('CAMPE_HOLD_MINUTES_BANK_TRANSFER', 720),
            // VietQR confirmed automatically (SePay) vs. reconciled by staff.
            'vietqr' => (int) env('CAMPE_HOLD_MINUTES_VIETQR', 30),
            'vietqr_manual' => (int) env('CAMPE_HOLD_MINUTES_VIETQR_MANUAL', 720),
            'online' => (int) env('CAMPE_HOLD_MINUTES_ONLINE', 30),
        ],
    ],

    'handover' => [
        // Shown on every handover when the template has no approved terms of its own.
        // Neutral statement of fact only: no damage or compensation clauses.
        'default_terms' => 'Hai bên đã cùng kiểm tra số lượng và tình trạng các tài sản liệt kê trong biên bản này tại thời điểm bàn giao. Biên bản ghi nhận hiện trạng; mọi chi phí phát sinh (nếu có) chỉ được áp dụng theo nội quy đã công bố của điểm đến và phải được quản lý phê duyệt.',
        'signing_link_minutes' => (int) env('CAMPE_HANDOVER_LINK_MINUTES', 30),
        'max_photos_per_item' => 4,
    ],

    'orders' => [
        'qr_enabled' => (bool) env('CAMPE_QR_ORDERING_ENABLED', true),
        'max_lines' => 30,
        'max_line_quantity' => 20,
        // Menu prices are VAT-inclusive; a non-zero rate only splits out the included tax for display.
        'included_tax_percent' => (int) env('CAMPE_ORDER_INCLUDED_TAX_PERCENT', 0),
        // How long an order prepaid online/by VietQR waits for payment before it is cancelled.
        'online_payment_window_minutes' => (int) env('CAMPE_ORDER_PAYMENT_WINDOW_MINUTES', 15),
        // A VietQR order without automatic confirmation waits for staff to see the transfer.
        'manual_payment_window_minutes' => (int) env('CAMPE_ORDER_MANUAL_PAYMENT_WINDOW_MINUTES', 30),
    ],

    'staff' => [
        // Branch Admins/Staff belong to exactly one branch; reassignment replaces the membership.
        'single_branch' => true,
    ],

    'payments' => [
        // Payment methods offered to customers and the gateway that serves each.
        'methods' => [
            'pay_at_branch' => [
                'enabled' => true,
                'gateway' => 'offline',
            ],
            'bank_transfer' => [
                'enabled' => (bool) env('CAMPE_BANK_TRANSFER_ENABLED', false),
                'gateway' => 'bank_transfer',
            ],
            'vietqr' => [
                'enabled' => (bool) env('CAMPE_VIETQR_ENABLED', false),
                'gateway' => 'vietqr',
            ],
            'online' => [
                'enabled' => (bool) env('CAMPE_ONLINE_PAYMENTS_ENABLED', false),
                'gateway' => env('CAMPE_ONLINE_GATEWAY', 'sandbox'),
            ],
        ],

        'gateways' => [
            'offline' => [
                'driver' => OfflineGateway::class,
            ],
            'bank_transfer' => [
                'driver' => BankTransferGateway::class,
                'bank_name' => env('CAMPE_BANK_NAME'),
                'account_name' => env('CAMPE_BANK_ACCOUNT_NAME'),
                'account_number' => env('CAMPE_BANK_ACCOUNT_NUMBER'),
            ],
            // NAPAS VietQR to the business account. Auto-confirmation needs a SePay webhook token.
            'vietqr' => [
                'driver' => VietQrGateway::class,
                'bank_bin' => env('CAMPE_VIETQR_BANK_BIN'),
                'account_number' => env('CAMPE_VIETQR_ACCOUNT_NUMBER'),
                'account_name' => env('CAMPE_VIETQR_ACCOUNT_NAME'),
                'sepay_webhook_token' => env('CAMPE_SEPAY_WEBHOOK_TOKEN'),
            ],
            // Development-only simulated provider. Refuses to operate when APP_ENV=production.
            'sandbox' => [
                'driver' => SandboxGateway::class,
                'secret' => env('CAMPE_SANDBOX_WEBHOOK_SECRET'),
                'tolerance_seconds' => 300,
            ],
        ],
    ],

    'map' => [
        // A MapLibre style JSON URL (vector tiles, OpenMapTiles schema). Labels are rewritten to
        // Vietnamese in resources/js/map/vietnamese.js (docs/MAPS.md). Default: OpenFreeMap, free
        // and keyless. Set it to an empty string to fall back to the raster tiles below.
        'style_url' => env('CAMPE_MAP_STYLE_URL', 'https://tiles.openfreemap.org/styles/liberty'),
        // OpenStreetMap's public tiles are for development only (see OSM tile usage policy).
        'tile_url' => env('CAMPE_MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('CAMPE_MAP_ATTRIBUTION', '© OpenStreetMap contributors'),
    ],
];
