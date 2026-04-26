<?php
/**
 * cc_tracking.php
 * Credit Card Application Tracking Page
 *
 * URL: /english/cc_tracking?cid=<partner>&aid=<agent_id>
 */

require_once 'vendor/autoload.php';
require_once 'apis/dao/CCApplicationDAO.php';
require_once 'apis/dao/CreditCardDAO.php';
require_once 'config/brand_config.php';

$loader = new Twig_Loader_Filesystem('templates');
$twig   = new Twig_Environment($loader);

$aid = trim($_REQUEST['aid'] ?? '');
$cid = trim($_REQUEST['cid'] ?? 'default');

$brand = getBrand($cid, $aid);

// Maps normalised lead_status → 4-step merchant timeline index
// Steps: 0=New, 1=In Progress, 2=KYC Pending, 3=Approved
$STATUS_STEP = [
    'new'         => 0,
    'progress'    => 1,
    'kyc_pending' => 2,
    'approved'    => 3,
    'dispatched'  => 3,
    'rejected'    => 2,
];

try {
    $appDao = new CCApplicationDAO();
    $cDao   = new CreditCardDAO();
    $result = $appDao->getApplicationByAgent($aid);

    $counts    = ['total' => 0, 'new' => 0, 'progress' => 0, 'kyc_pending' => 0, 'approved' => 0, 'rejected' => 0];
    $earnings  = ['potential' => 0, 'earned' => 0];
    $kyc_leads = [];

    foreach ($result as &$r) {
        $card            = $cDao->getByID($r['productid']);
        $r['card_name']  = $card['title'];
        $r['card_image'] = $card['image'];

        if (empty($r['lead_status'])) {
            $r['lead_status'] = 'New';
        }

        $r['class']         = strtolower(str_replace([' ', '_'], ['', '_'], $r['lead_status']));
        // Normalise "kycpending" → "kyc_pending"
        if ($r['class'] === 'kycpending') {
            $r['class'] = 'kyc_pending';
        }
        $r['timeline_step'] = $STATUS_STEP[$r['class']] ?? 0;
        $r['is_rejected']   = ($r['class'] === 'rejected');

        $counts['total']++;
        if (isset($counts[$r['class']])) {
            $counts[$r['class']]++;
        }

        // Earnings — commission config loaded from brand_config.php
        $commission      = $CARD_COMMISSION[$r['productid']] ?? $CARD_COMMISSION['default'];
        $r['commission'] = $commission;

        // WhatsApp follow-up link
        $phone        = preg_replace('/\D/', '', $r['phone'] ?? '');
        $wa_text      = urlencode("Hi {$r['name']}, regarding your {$r['card_name']} credit card application.");
        $r['wa_link'] = $phone ? "https://wa.me/91{$phone}?text={$wa_text}" : '#';

        if (in_array($r['class'], ['new', 'progress', 'kyc_pending'])) {
            $earnings['potential'] += $commission;
        } elseif ($r['class'] === 'approved') {
            $earnings['earned'] += $commission;
        }

        // Build KYC widget leads list
        if ($r['class'] === 'kyc_pending') {
            $kyc_leads[] = [
                'name'       => $r['name'],
                'card_name'  => $r['card_name'],
                'commission' => $commission,
                'wa_link'    => $r['wa_link'],
            ];
        }
    }
    unset($r);

    $kyc_total_commission = array_sum(array_column($kyc_leads, 'commission'));

    echo $twig->load('cc_tracking.twig.html')->render([
        'brand'                => $brand,
        'cid'                  => $cid,
        'aid'                  => $aid,
        'applications'         => $result,
        'counts'               => $counts,
        'earnings'             => $earnings,
        'kyc_leads'            => $kyc_leads,
        'kyc_total_commission' => $kyc_total_commission,
    ]);

} catch (Exception $e) {
    error_log('[cc_tracking] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch applications']);
}
