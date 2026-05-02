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

// Maps normalised class → 4-step merchant timeline index
// Steps: 0=New, 1=In Progress, 2=KYC Pending, 3=Approved
$STATUS_STEP = [
    'new'         => 0,
    'progress'    => 1,
    'kyc_pending' => 2,
    'approved'    => 3,
    'rejected'    => 2,
];

// Maps raw DB lead_status (any casing/spacing variant) → canonical class
$STATUS_CLASS = [
    'new'          => 'new',
    'progress'     => 'progress',
    'in progress'  => 'progress',
    'inprogress'   => 'progress',
    'kyc pending'  => 'kyc_pending',
    'kyc_pending'  => 'kyc_pending',
    'kycpending'   => 'kyc_pending',
    'approved'     => 'approved',
    'dispatched'   => 'approved',
    'rejected'     => 'rejected',
];

// Human-readable display labels for each canonical class
$STATUS_LABEL = [
    'new'         => 'New',
    'progress'    => 'In Progress',
    'kyc_pending' => 'KYC Pending',
    'approved'    => 'Approved',
    'rejected'    => 'Rejected',
];

try {
    $appDao = new CCApplicationDAO();
    $cDao   = new CreditCardDAO();
    $result = $appDao->getApplicationByAgent($aid);

    $counts    = ['total' => 0, 'new' => 0, 'progress' => 0, 'kyc_pending' => 0, 'approved' => 0, 'rejected' => 0];
    $earnings  = ['potential' => 0, 'earned' => 0];
    $kyc_leads = [];

    foreach ($result as &$r) {
        // Card details — guard against missing card
        $card            = $cDao->getByID($r['productid'] ?? '');
        $r['card_name']  = $card['title'] ?? 'Credit Card';
        $r['card_image'] = $card['image'] ?? '';

        // Normalise status → canonical class + display label
        $raw              = strtolower(trim($r['lead_status'] ?? ''));
        $r['class']       = $STATUS_CLASS[$raw] ?? 'new';
        $r['lead_status'] = $STATUS_LABEL[$r['class']];

        $r['timeline_step'] = $STATUS_STEP[$r['class']] ?? 0;
        $r['is_rejected']   = ($r['class'] === 'rejected');

        // Mobile alias so template can use app.mobile
        $r['mobile'] = $r['phone'] ?? '';

        // Format created date for display
        $r['created'] = !empty($r['created'])
            ? date('d M Y', strtotime($r['created']))
            : '';

        $counts['total']++;
        if (isset($counts[$r['class']])) {
            $counts[$r['class']]++;
        }

        // Commission — type from $CARD_CONFIG, rate from partner fd_ranges or flat
        $cardType        = ($CARD_CONFIG[$r['productid']] ?? $CARD_CONFIG['default'])['type'];
        $fdAmount        = isset($r['fd_amount']) && $r['fd_amount'] !== '' ? (float)$r['fd_amount'] : null;
        $commission      = computeCommission($brand['commission'], $cardType, $fdAmount);
        $r['commission'] = $commission;

        // WhatsApp follow-up link — message varies by application status
        $phone      = preg_replace('/\D/', '', $r['phone'] ?? '');
        $apply_link = "https://fintra.co.in/" . $brand['landing_url'];
        $name       = $r['name'];
        $card       = $r['card_name'];

        switch ($r['class']) {
            case 'new':
                $wa_msg = "Hi {$name}, you started a {$card} credit card application but haven't completed it yet. Complete your application here: {$apply_link}";
                break;
            case 'progress':
                $wa_msg = "Hi {$name}, your {$card} credit card application is under review. We'll update you soon! Track your status: https://fintra.co.in/cc_tracking?cid={$cid}&aid={$aid}";
                break;
            case 'kyc_pending':
                $wa_msg = "Hi {$name}, your {$card} application is almost done — just complete your KYC to proceed. Complete KYC here: {$apply_link}";
                break;
            case 'approved':
                $wa_msg = "Hi {$name}, great news! Your {$card} credit card has been approved. Thank you for applying through us!";
                break;
            case 'rejected':
                $wa_msg = "Hi {$name}, unfortunately your {$card} application was not approved this time. You may be eligible for other cards — explore options here: {$apply_link}";
                break;
            default:
                $wa_msg = "Hi {$name}, regarding your {$card} credit card application. For any queries, feel free to reply here.";
        }

        $r['wa_link'] = $phone ? "https://wa.me/91{$phone}?text=" . urlencode($wa_msg) : '#';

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
