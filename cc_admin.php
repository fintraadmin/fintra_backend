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
$cid = trim($_REQUEST['cid'] ?? 'default');

$brand = getBrand($cid, $aid);

// ── Status → normalised class ──────────────────────────────────────
$STATUS_LABELS = [
    'new'         => 'New',
    'progress'    => 'In Progress',
    'kyc_pending' => 'KYC Pending',
    'approved'    => 'Approved',
    'rejected'    => 'Rejected',
    'dispatched'  => 'Dispatched',
];

try {
    $appDao = new CCApplicationDAO();
    $cDao   = new CreditCardDAO();

    $result       = $appDao->getApplicationsByComp($cid);
    $applications = $result['applications'];

    $counts   = ['total' => 0, 'new' => 0, 'progress' => 0, 'kyc_pending' => 0, 'approved' => 0, 'rejected' => 0];
    $earnings = ['potential' => 0, 'earned' => 0];

    foreach ($applications as &$app) {
        if (empty($app['lead_status'])) {
            $app['lead_status'] = 'New';
        }
        $app['status_class'] = strtolower(str_replace([' ', '_'], ['', '_'], $app['lead_status']));
        if ($app['status_class'] === 'kycpending') {
            $app['status_class'] = 'kyc_pending';
        }
        $app['status_label'] = $STATUS_LABELS[$app['status_class']] ?? ucfirst($app['status_class']);

        // Enrich with card name and commission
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

        $commission          = $CARD_COMMISSION[$app['productid']] ?? $CARD_COMMISSION['default'];
        $app['commission']   = $commission;

        // Counts
        $counts['total']++;
        if (isset($counts[$app['status_class']])) {
            $counts[$app['status_class']]++;
        }

        // Earnings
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
