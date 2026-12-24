<?php
/**
 * Run On Console — spam checks shared by the website forms (messages.php) and the mailbox pipe (cron/mail-in.php).
 * Deploy 232 (owner, 2026-12-24): a phishing mail ("password expiry notice" in Chinese) kept arriving from
 * addresses @solutionmarket.org.
 *
 * - Blocked domains: mail and form messages from these sender domains are not saved and send no email.
 *   Add a domain here only when it has sent spam; never a free mail service (gmail.com, outlook.com, ...).
 * - Foreign script: the site is English only. Text that is mostly Chinese, Japanese, Korean, Cyrillic, Arabic,
 *   Thai and similar scripts is still saved, but with status "spam" (CMS > Messages > Spam) and no notification.
 *   Nothing is deleted, so a real message can be found and answered there.
 */

const ROC_SPAM_BLOCKED_DOMAINS = ['solutionmarket.org'];

/** True when the sender's domain (or a parent domain) is on the block list. */
function rocSpamBlocked(string $email): bool {
    $d = strtolower((string)substr((string)strrchr(trim($email), '@'), 1));
    if ($d === '') return false;
    foreach (ROC_SPAM_BLOCKED_DOMAINS as $b) {
        if ($d === $b || substr($d, -strlen('.' . $b)) === '.' . $b) return true;
    }
    return false;
}

/** True when at least 30% of the letters (and at least 10 of them) are not Latin. */
function rocSpamForeign(string $text): bool {
    $all = preg_match_all('/\p{L}/u', $text);
    if (!$all) return false;
    $other = preg_match_all('/[^\P{L}\p{Latin}]/u', $text);
    return $other >= 10 && $other / $all >= 0.3;
}
