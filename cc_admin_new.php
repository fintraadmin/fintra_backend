<?php
/**
 * cc_admin.php
 * Admin panel — lists all credit card applications for a CID.
 *
 * URL: /english/ccadmin?cid=findibankit&aid=abc
 */

require_once 'vendor/autoload.php';
require_once 'apis/dao/CCApplicationDAO.php';
require_once 'apis/dao/CreditCardDAO.php';
require_once 'config/brand_config.php';

$loader = new Twig_Loader_Filesystem('templates');
$twig   = new Twig_Environment($loader);

$aid = trim($_REQUEST['aid'] ?? '');
$cid = trim($_REQUEST['cid'] ?? 'findibankit');

$brand = getBrand($cid, $aid);

// Maps raw DB lead_status (any variant) → canonical class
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

    $result       = $appDao->getApplicationsByComp($cid);
    $applications = $result['applications'];

    // Enrich each row and tally summary counts
    $counts   = ['total' => 0, 'new' => 0, 'progress' => 0, 'kyc_pending' => 0, 'approved' => 0, 'rejected' => 0];
    $earnings = ['potential' => 0, 'earned' => 0];

    foreach ($applications as &$app) {
        // Normalise status → canonical class + display label
        $raw                  = strtolower(trim($app['lead_status'] ?? ''));
        $app['status_class']  = $STATUS_CLASS[$raw] ?? 'new';
        $app['status_label']  = $STATUS_LABEL[$app['status_class']];

        // Format date for display
        $app['created'] = !empty($app['created'])
            ? date('d M Y', strtotime($app['created']))
            : '';

        // Card name (guard against missing card)
        if (!empty($app['productid'])) {
            try {
                $card = $cDao->getByID($app['productid']);
                $app['card_name'] = $card['title'] ?? $app['productid'];
            } catch (Exception $e) {
                $app['card_name'] = $app['productid'];
            }
        } else {
            $app['card_name'] = '—';
        }

        // Counts
        $counts['total']++;
        if (isset($counts[$app['status_class']])) {
            $counts[$app['status_class']]++;
        }

        // Commission — type from $CARD_CONFIG, rate from partner fd_ranges or flat
        $cardType          = ($CARD_CONFIG[$app['productid']] ?? $CARD_CONFIG['default'])['type'];
        $fdAmount          = isset($app['fd_amount']) && $app['fd_amount'] !== '' ? (float)$app['fd_amount'] : null;
        $commission        = computeCommission($brand['commission'], $cardType, $fdAmount);
        $app['commission'] = $commission;
        if (in_array($app['status_class'], ['new', 'progress', 'kyc_pending'])) {
            $earnings['potential'] += $commission;
        } elseif ($app['status_class'] === 'approved') {
            $earnings['earned'] += $commission;
        }
    }
    unset($app);

    echo $twig->load('cc_admin.twig.html')->render([
        'brand'        => $brand,
        'cid'          => $cid,
        'aid'          => $aid,
        'applications' => $applications,
        'counts'       => $counts,
        'earnings'     => $earnings,
    ]);

} catch (Exception $e) {
    error_log('[cc_admin] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch applications']);
}
