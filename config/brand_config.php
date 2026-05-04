<?php
/**
 * config/brand_config.php
 *
 * Single source of truth for all CID-based brand configuration.
 * Included by: cc_landing.php, cc_tracking.php, cc_admin.php
 *
 * To add a new partner:
 *   1. Add an entry to $BRAND_CONFIG keyed by the ?cid= value.
 *   2. Set the 'commission' block (flat amount + fd_ranges).
 *   3. No other files need changing.
 *
 * commission.flat             : INR per approval for flat-type cards (never gated by fd_amount).
 * commission.fd_amount_default : FD amount assumed when lead's fd_amount is absent (e.g. 2000).
 *                                Gives a minimum commission estimate before the real FD is booked.
 * commission.fd_ranges        : Ordered tiers for FD-backed cards.
 *                               Each tier: ['min' => int, 'max' => int|null, 'amount' => int]
 *                               amount is a fixed INR commission paid when fd_amount falls in range.
 *                               Use max=null for the open-ended top tier.
 */

$BRAND_CONFIG = [

    // ── FindiBankit ───────────────────────────────────────────────
    'findibankit' => [
        'brand_name'      => 'FindiBankit',
        'brand_short'     => 'FB',
        'brand_color'     => '#4f46e5',
        'brand_color2'    => '#7c3aed',
        'brand_color_rgb' => '79,70,229',
        'tagline'         => 'Find Your Perfect Credit Card',
        'sub_tagline'     => 'Compare top cards & apply in 2 minutes.',
        'logo_url'        => 'https://www.bankit.in/assets/images/logo.png',
        'favicon_url'     => '',
        'stats'           => [
            ['num' => '50+',   'lbl' => 'Cards Available'],
            ['num' => '2 min', 'lbl' => 'Apply Time'],
            ['num' => '100%',  'lbl' => 'Secure'],
        ],
        'footer_text'     => '© 2025 FindiBankit. All rights reserved.',
        'affiliate'       => 'findipay',
        'landing_path'    => 'cc_landing',
        'privacy_url'     => 'https://www.bankit.in/privacy-policy',
        'terms_url'       => 'https://www.bankit.in/terms-conditions',
        'commission'      => [
            'flat'             => 500,
            'fd_amount_default' => 2000,
            'fd_ranges'        => [
                ['min' => 0,    'max' => 1999, 'amount' => 0  ],
                ['min' => 2000, 'max' => 4999, 'amount' => 500],
                ['min' => 5000, 'max' => null, 'amount' => 750],
            ],
        ],
    ],

    // ── CardKart ──────────────────────────────────────────────────
    'cardkart' => [
        'brand_name'      => 'CardKart',
        'brand_short'     => 'CK',
        'brand_color'     => '#0ea5e9',
        'brand_color2'    => '#0284c7',
        'brand_color_rgb' => '14,165,233',
        'tagline'         => 'Smart Cards for Smart People',
        'sub_tagline'     => "India's fastest growing card comparison platform.",
        'logo_url'        => '',
        'favicon_url'     => '',
        'stats'           => [
            ['num' => '80+',   'lbl' => 'Cards Listed'],
            ['num' => '5 min', 'lbl' => 'Apply Time'],
            ['num' => '4.8★',  'lbl' => 'Rated'],
        ],
        'footer_text'     => '© 2025 CardKart. All rights reserved.',
        'affiliate'       => 'cardkart',
        'landing_path'    => 'cc_landing',
        'privacy_url'     => '',
        'terms_url'       => '',
        'commission'      => [
            'flat'             => 500,
            'fd_amount_default' => 2000,
            'fd_ranges'        => [
                ['min' => 0,    'max' => 1999, 'amount' => 0  ],
                ['min' => 2000, 'max' => 4999, 'amount' => 500],
                ['min' => 5000, 'max' => null, 'amount' => 750],
            ],
        ],
    ],

    // ── RupeeRank ─────────────────────────────────────────────────
    'rupeerank' => [
        'brand_name'      => 'RupeeRank',
        'brand_short'     => 'RR',
        'brand_color'     => '#059669',
        'brand_color2'    => '#047857',
        'brand_color_rgb' => '5,150,105',
        'tagline'         => 'Rank Your Savings Not Your Debt',
        'sub_tagline'     => 'Compare rewards & cashback across top Indian cards.',
        'logo_url'        => '',
        'favicon_url'     => '',
        'stats'           => [
            ['num' => '60+',   'lbl' => 'Cards'],
            ['num' => '₹5Cr+', 'lbl' => 'Cashback Tracked'],
            ['num' => '1M+',   'lbl' => 'Users'],
        ],
        'footer_text'     => '© 2025 RupeeRank. All rights reserved.',
        'affiliate'       => 'rupeerank',
        'landing_path'    => 'cc_landing',
        'privacy_url'     => '',
        'terms_url'       => '',
        'commission'      => [
            'flat'             => 500,
            'fd_amount_default' => 2000,
            'fd_ranges'        => [
                ['min' => 0,    'max' => 1999, 'amount' => 0  ],
                ['min' => 2000, 'max' => 4999, 'amount' => 500],
                ['min' => 5000, 'max' => null, 'amount' => 750],
            ],
        ],
    ],

    // ── ZXPay ─────────────────────────────────────────────────────
    'zxpay' => [
        'brand_name'      => 'ZXPay',
        'brand_short'     => 'ZX',
        'brand_color'     => '#7c3aed',
        'brand_color2'    => '#6d28d9',
        'brand_color_rgb' => '124,58,237',
        'tagline'         => 'Pay Smarter Earn Better',
        'sub_tagline'     => 'Top credit cards curated for you.',
        'logo_url'        => '',
        'favicon_url'     => '',
        'stats'           => [
            ['num' => '40+',   'lbl' => 'Cards'],
            ['num' => '3 min', 'lbl' => 'Apply Time'],
            ['num' => '100%',  'lbl' => 'Secure'],
        ],
        'footer_text'     => '© 2025 ZXPay. All rights reserved.',
        'affiliate'       => 'zxpay',
        'landing_path'    => 'cc_landing',
        'privacy_url'     => '',
        'terms_url'       => '',
        'commission'      => [
            'flat'             => 500,
            'fd_amount_default' => 2000,
            'fd_ranges'        => [
                ['min' => 0,    'max' => 1999, 'amount' => 0  ],
                ['min' => 2000, 'max' => 4999, 'amount' => 500],
                ['min' => 5000, 'max' => null, 'amount' => 750],
            ],
        ],
    ],

    // ── Default fallback (used when ?cid= is unrecognised) ────────
    'default' => [
        'brand_name'      => 'FindiBankit',
        'brand_short'     => 'FB',
        'brand_color'     => '#4f46e5',
        'brand_color2'    => '#7c3aed',
        'brand_color_rgb' => '79,70,229',
        'tagline'         => 'Find Your Perfect Credit Card',
        'sub_tagline'     => 'Compare top cards & apply instantly.',
        'logo_url'        => 'https://www.bankit.in/assets/images/logo.png',
        'favicon_url'     => '',
        'stats'           => [
            ['num' => '50+',   'lbl' => 'Cards Available'],
            ['num' => '2 min', 'lbl' => 'Apply Time'],
            ['num' => '100%',  'lbl' => 'Secure'],
        ],
        'footer_text'     => '© 2025 FindiBankit.',
        'affiliate'       => 'findipay',
        'landing_path'    => 'cc_landing',
        'privacy_url'     => 'https://www.bankit.in/privacy-policy',
        'terms_url'       => 'https://www.bankit.in/terms-conditions',
        'commission'      => [
            'flat'             => 500,
            'fd_amount_default' => 2000,
            'fd_ranges'        => [
                ['min' => 0,    'max' => 1999, 'amount' => 0  ],
                ['min' => 2000, 'max' => 4999, 'amount' => 500],
                ['min' => 5000, 'max' => null, 'amount' => 750],
            ],
        ],
    ],
];

// ── Card type config ──────────────────────────────────────────────
// 'fd'   = FD-backed card: commission derived from partner fd_ranges (fixed amount by fd bracket).
//          Uses fd_amount_default when lead fd_amount is absent.
// 'flat' = Standard card: fixed INR from partner commission['flat'], not gated by fd_amount.
// Keys must match productid values stored in findipay_leads exactly.
// Cards not listed fall back to 'default' (flat).
$CARD_CONFIG = [
    'yesb-bank-kwik-credit-card' => ['type' => 'flat'],
    'sbm-zet-credit-card'        => ['type' => 'fd'],
    'default'                    => ['type' => 'flat'],
];

/**
 * Resolve a brand config from a CID string. Falls back to 'default'.
 */
function getBrand(string $cid, string $aid = ''): array
{
    global $BRAND_CONFIG;
    $brand = $BRAND_CONFIG[$cid] ?? $BRAND_CONFIG['default'];

    $brand['landing_url']  = $brand['landing_path'] . "?cid={$cid}&aid={$aid}&product=cc";
    $brand['tracking_url'] = "cc_tracking?cid={$cid}&aid={$aid}";

    return $brand;
}

/**
 * Calculate commission for a single application.
 *
 * @param  array      $commCfg   Partner's commission config (flat + fd_ranges).
 * @param  string     $cardType  'fd' or 'flat' from $CARD_CONFIG.
 * @param  float|null $fdAmount  Actual FD amount booked for this lead.
 * @return float                 Commission in INR.
 */
function computeCommission(array $commCfg, string $cardType, $fdAmount): float
{
    if ($cardType === 'flat') {
        return (float)($commCfg['flat'] ?? 0);
    }

    // FD-backed: use actual fd_amount or fall back to configured default for minimum estimate
    $amount = (!empty($fdAmount) && (float)$fdAmount > 0)
        ? (float)$fdAmount
        : (float)($commCfg['fd_amount_default'] ?? 2000);

    foreach ($commCfg['fd_ranges'] as $range) {
        $inRange = $amount >= $range['min']
            && ($range['max'] === null || $amount <= $range['max']);
        if ($inRange) {
            return (float)($range['amount'] ?? 0);
        }
    }

    return 0.0;
}
