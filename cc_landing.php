<?php
/**
 * cc_landing.php
 * Credit Card Landing Page Controller
 *
 * URL: /english/cc_landing?aid=<id>&cid=<partner>&product=cc
 */

require_once 'vendor/autoload.php';
require_once 'apis/dao/CreditCardDAO.php';
require_once 'config/brand_config.php';

$loader = new Twig_Loader_Filesystem('templates');
$twig   = new Twig_Environment($loader);

$aid     = trim($_REQUEST['aid']     ?? '');
$cid     = trim($_REQUEST['cid']     ?? 'default');
$product = trim($_REQUEST['product'] ?? 'cc');

if (empty($aid)) {
    echo $twig->load('error.twig.html')->render(['error' => 'Missing affiliate ID.']);
    return;
}

$brand = getBrand($cid, $aid);

$CARD_CATEGORIES = [
    'hdfc-infinia'        => 'lifetime-free',
    'amex-platinum'       => 'lifetime-free',
    'axis-magnus'         => 'lifetime-free',
    'hdfc-regalia-gold'   => 'fd-backed',
    'sbi-simplyclick'     => 'fd-backed',
    'icici-amazon-pay'    => 'fd-backed',
    'axis-ace'            => 'trending',
    'flipkart-axis'       => 'trending',
    'onecard'             => 'trending',
    'idfc-first-wealth'   => 'trending',
    'sbm-zet-credit-card'          => 'fd-backed',
    'yesb-bank-kwik-credit-card'   => 'lifetime-free',
];

$dao   = new CreditCardDAO();
$cards = $dao->getByAffliate($brand['affiliate']);
error_log("[cc_landing] cid={$cid} affiliate={$brand['affiliate']} cards=" . count($cards));

$lifetime_free = $fd_backed = $trending = [];
foreach ($cards as &$card) {
    $card['a_link'] = "https://fintra.co.in/leadgen?cid={$cid}&aid={$aid}&pid={$card['id']}";
    $cat = $CARD_CATEGORIES[$card['id']] ?? 'fd-backed';
    $card['category'] = $cat;
    if ($cat === 'lifetime-free') {
        $lifetime_free[]  = $card;
    } elseif ($cat === 'trending') {
        $trending[] = $card;
    } else {
        $fd_backed[]  = $card;
    }
}
unset($card);

$tpl_data = [
    'brand'         => $brand,
    'cid'           => $cid,
    'aid'           => $aid,
    'lifetime_free' => $lifetime_free,
    'fd_backed'     => $fd_backed,
    'trending'      => $trending,
    'tracking_url'  => $brand['tracking_url'],
];

if ($product === 'cc') {
    echo $twig->load('cc_landing.twig.html')->render($tpl_data);
}
if ($product === 'saving') {
    $tpl_data['a_link'] = "https://fintra.co.in/leadgen?cid={$cid}&aid={$aid}&pid=indusind-saving";
    echo $twig->load('landing.saving.twig.html')->render($tpl_data);
}
