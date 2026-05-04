<?php
/**
 * utils/wa_utils.php
 *
 * WhatsApp messaging utilities for credit card tracking.
 */

/**
 * Resolve the direct apply link for a card using the same substitution
 * logic as redirect.php ({agentid} and {clickid} placeholders).
 *
 * Falls back to the partner landing page when findipaylink is absent.
 */
function resolveApplyLink(array $card, string $aid, string $clickid, array $brand): string
{
    $template = $card['findipaylink'] ?? '';
    if ($template) {
        return str_replace(['{agentid}', '{clickid}'], [$aid, $clickid], $template);
    }
    return 'https://fintra.co.in/' . ($brand['landing_url'] ?? '');
}

/**
 * Build a WhatsApp click-to-chat URL for a given lead.
 *
 * Message text varies by lead status; the apply link is resolved from
 * the card's findipaylink (same as redirect.php), with the lead's own
 * findipay_leads id used as the clickid.
 *
 * @param  array  $lead   Row from findipay_leads / cc_applications.
 * @param  array  $card   Card record from CreditCardDAO::getByID().
 * @param  string $aid    Agent ID.
 * @param  string $cid    Partner/brand ID.
 * @param  array  $brand  Resolved brand config from getBrand().
 * @return string         wa.me URL or '#' when no phone is available.
 */
function buildWhatsAppLink(array $lead, array $card, string $aid, string $cid, array $brand): string
{
    $phone = preg_replace('/\D/', '', $lead['phone'] ?? '');
    if (!$phone) {
        return '#';
    }

    $name       = $lead['name']      ?? 'there';
    $card_name  = $card['title']     ?? 'credit card';
    $clickid    = (string)($lead['id'] ?? '');
    $class      = $lead['class']     ?? 'new';

    $apply_link   = resolveApplyLink($card, $aid, $clickid, $brand);
    $track_link   = "https://fintra.co.in/cc_tracking?cid={$cid}&aid={$aid}";

    switch ($class) {
        case 'new':
            $msg = "Hi {$name}, you started a {$card_name} credit card application but haven't completed it yet. Complete your application here: {$apply_link}";
            break;
        case 'progress':
            $msg = "Hi {$name}, your {$card_name} credit card application is under review. We'll update you soon! Track your status: {$track_link}";
            break;
        case 'kyc_pending':
            $msg = "Hi {$name}, your {$card_name} application is almost done — just complete your KYC to proceed. Complete KYC here: {$apply_link}";
            break;
        case 'approved':
            $msg = "Hi {$name}, great news! Your {$card_name} credit card has been approved. Thank you for applying through us!";
            break;
        case 'rejected':
            $msg = "Hi {$name}, unfortunately your {$card_name} application was not approved this time. You may be eligible for other cards — explore options here: {$apply_link}";
            break;
        default:
            $msg = "Hi {$name}, regarding your {$card_name} credit card application. For any queries, feel free to reply here.";
    }

    return 'https://wa.me/91' . $phone . '?text=' . urlencode($msg);
}
