<?php
/**
 * Run On Console — messages from the website's forms.
 *
 * POST /api/v1/messages.php  (JSON)
 *   kind      'contact' | 'support' | 'write_for_us' | 'suggestion' | 'comment' | 'review' (/reviews/, Deploy 151)
 *             | 'fps' (a player's frame rate on a game page, Deploy 160: name may be a nickname, email optional)
 *   name, email, subject, message
 *   meta      optional object (write for us: plan, niche, title, contact)
 *   website   must stay empty (hidden field that only bots fill in)
 *
 * The message is stored in roc_messages (CMS -> Messages, where it can be answered)
 * and a notification email goes to the mailbox of that kind (ROC_MSG_INBOX) through the site's email
 * queue, with the kind in the subject ("[ROC · Suggestion] ..."); the sender gets a copy of what they sent.
 * Each mailbox forwards to the owner's Gmail (cPanel > Forwarders). Tables: api/v1/cron/cli-messages.php.
 */

require_once __DIR__ . '/error-monitor.php';   // Deploy 193
require_once __DIR__ . '/account-runtime.php';   // config, database, email queue (rocQueue / rocRespond)

const ROC_MSG_INBOX = ['contact' => 'contact@runonconsole.com', 'support' => 'support@runonconsole.com',
                       'write_for_us' => 'contact@runonconsole.com', 'suggestion' => 'suggestions@runonconsole.com',
                       'comment' => 'comments@runonconsole.com', 'review' => 'contact@runonconsole.com', 'fps' => 'contact@runonconsole.com'];
const ROC_MSG_LABEL = ['contact' => 'Contact', 'support' => 'Support', 'write_for_us' => 'Write for us',
                       'suggestion' => 'Suggestion', 'comment' => 'Comment', 'review' => 'Review', 'fps' => 'FPS report'];

// Deploy 165 (owner): the thank-you fits the form: what was sent, and what happens next.
const ROC_MSG_THANKS = [
    'contact' => ['message', 'We usually reply within 2 working days.'],
    'support' => ['support request', 'Our support team usually replies within 2 working days.'],
    'write_for_us' => ['guest post pitch', 'Our editors read every pitch and reply by email, usually within 2 working days.'],
    'suggestion' => ['suggestion', 'We read every suggestion and use them to improve the site, ROC and our guides.'],
    'comment' => ['comment', 'We read every comment and reply by email when it needs an answer.'],
    'review' => ['review', 'We check every review and publish it on runonconsole.com/reviews/ soon.'],
    'fps' => ['FPS report', 'We check every report and add it to the game page soon.'],
];

header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

function rocMsgOut(int $code, array $data): void {
    http_response_code($code);
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') rocMsgOut(405, ['success' => false, 'error' => 'POST required.']);

// Only this website's own pages may post here.
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
$host = strtolower((string)parse_url($origin, PHP_URL_HOST));
$self = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
if ($host === '' || ($host !== $self && $host !== 'runonconsole.com' && $host !== 'www.runonconsole.com')) {
    rocMsgOut(403, ['success' => false, 'error' => 'Please send the form from runonconsole.com.']);
}

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;

// The CMS calls this after queueing a reply, so it is sent now (it only sends mail that is already queued).
if (!empty($in['dispatch'])) {
    $db = getDBConnection();
    $sent = 0;
    if ($db) { while ($sent < 3 && rocDispatch($db)) $sent++; }
    rocMsgOut(200, ['success' => true, 'processed' => $sent]);
}

$clip = function ($v, int $max): string {
    $v = is_scalar($v) ? trim((string)$v) : '';
    $v = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
    return mb_substr($v, 0, $max);
};
$kind    = isset(ROC_MSG_INBOX[$in['kind'] ?? '']) ? (string)$in['kind'] : 'contact';
$name    = $clip($in['name'] ?? '', 120);
$email   = strtolower($clip($in['email'] ?? '', 150));
$subject = $clip($in['subject'] ?? '', 200);
$message = $clip($in['message'] ?? '', 5000);
$meta = [];
foreach ((is_array($in['meta'] ?? null) ? $in['meta'] : []) as $k => $v) {
    if (count($meta) >= 10 || !preg_match('/^[a-z_]{1,30}$/', (string)$k)) continue;
    $meta[$k] = $clip($v, 500);
}

// A review (Deploy 151): a 1-5 rating, and never published from the form (only from the owner's email link).
if ($kind === 'review') {
    $meta['rating'] = (string)max(1, min(5, (int)($meta['rating'] ?? 5)));
    unset($meta['published']);
}

// An FPS report (Deploy 160): checked fields, a nickname is enough and the email is optional; shown on the game page
// only after the owner presses Publish in the notification email.
if ($kind === 'fps') {
    $res = ['720p', '900p', '1080p', '1440p', '4K', 'Steam Deck'];
    $pre = ['Low', 'Medium', 'High', 'Ultra'];
    $f = ['game' => strtolower($clip($meta['game'] ?? '', 120)), 'gpu' => $clip($meta['gpu'] ?? '', 60), 'cpu' => $clip($meta['cpu'] ?? '', 60),
          'ram' => (string)(int)($meta['ram'] ?? 0), 'res' => (string)($meta['res'] ?? ''), 'preset' => (string)($meta['preset'] ?? ''), 'fps' => (string)(int)($meta['fps'] ?? 0),
          'upscale' => !empty($meta['upscale']) && $meta['upscale'] !== '0' ? '1' : '0'];
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $f['game']) || !preg_match('/^[A-Za-z0-9 .\/()+-]{2,60}$/', $f['gpu']) || !preg_match('/^[A-Za-z0-9 .\/()+-]{2,60}$/', $f['cpu'])
        || (int)$f['ram'] < 2 || (int)$f['ram'] > 128 || !in_array($f['res'], $res, true) || !in_array($f['preset'], $pre, true) || (int)$f['fps'] < 1 || (int)$f['fps'] > 500)
        rocMsgOut(422, ['success' => false, 'error' => 'Please choose your parts and settings and enter the FPS (1 to 500).']);
    $meta = $f;
    if ($name === '') $name = 'A player';
    $subject = 'FPS report: ' . $f['game'];
    $message = $f['gpu'] . ', ' . $f['cpu'] . ', ' . $f['ram'] . ' GB RAM; ' . $f['res'] . ' ' . $f['preset'] . ($f['upscale'] === '1' ? ' with upscaling (DLSS/FSR)' : '') . ': ' . $f['fps'] . ' FPS'
        . ($clip($in['message'] ?? '', 300) !== '' ? "

Note: " . $clip($in['message'] ?? '', 300) : '');
}

// The page the form was sent from (CMS > Live activity, Messages).
$from = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
if ($from !== '' && !isset($meta['page'])) $meta['page'] = $clip($from, 200);

// Bots fill in every field, including the hidden one: pretend it worked.
if ($clip($in['website'] ?? '', 200) !== '') rocMsgOut(200, ['success' => true, 'reference' => 'MSG-' . random_int(100000, 999999)]);

// Deploy 232: blocked sender domains (api/v1/spam-guard-lib.php) get the same quiet "sent" answer and nothing is
// saved or emailed. A message mostly in a non-Latin script is saved as "spam" (CMS > Messages > Spam) without emails.
require_once __DIR__ . '/spam-guard-lib.php';
if ($email !== '' && rocSpamBlocked($email)) rocMsgOut(200, ['success' => true, 'reference' => 'MSG-' . random_int(100000, 999999)]);
$isSpam = rocSpamForeign($name . ' ' . $subject . ' ' . $message);

if ($name === '' || $message === '') rocMsgOut(422, ['success' => false, 'error' => 'Please fill in your name and message.']);
if (!($kind === 'fps' && $email === '') && !filter_var($email, FILTER_VALIDATE_EMAIL)) rocMsgOut(422, ['success' => false, 'error' => 'Please enter a valid email address.']);

$db = getDBConnection();
if (!$db) rocMsgOut(503, ['success' => false, 'error' => 'The server is busy. Please try again in a minute.']);

require_once __DIR__ . '/client-ip.php';
$ip = rocClientIp();
try {
    $q = $db->prepare('SELECT COUNT(*) FROM roc_messages WHERE (ip = ? OR email = ?) AND created_at > ?');
    $q->execute([$ip, $email, date('Y-m-d H:i:s', time() - 600)]);
    if ((int)$q->fetchColumn() >= 5) rocMsgOut(429, ['success' => false, 'error' => 'Too many messages. Please wait a few minutes and try again.']);

    $q = $db->prepare('INSERT INTO roc_messages (kind, name, email, subject, message, meta_json, status, ip, user_agent, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $now = date('Y-m-d H:i:s');
    $q->execute([$kind, $name, $email, $subject, $message, $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                 $isSpam ? 'spam' : 'new', $ip, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $now, $now]);
    $id = (int)$db->lastInsertId();
} catch (\Throwable $e) {
    error_log('[ROC messages] insert failed: ' . get_class($e));
    rocMsgOut(500, ['success' => false, 'error' => 'Your message could not be saved. Please email ' . ROC_MSG_INBOX[$kind] . ' instead.']);
}

// Spam (Deploy 232): kept in the CMS, but no notification and no copy to the address that was typed in.
if ($isSpam) rocMsgOut(201, ['success' => true, 'reference' => 'MSG-' . $id,
    'message' => 'Thank you! We received your ' . ROC_MSG_THANKS[$kind][0] . '. ' . ROC_MSG_THANKS[$kind][1]]);

/* Notification to the inbox; the reply itself is written in the CMS. */
$esc = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
// A review is shown on /reviews/ only after the owner presses Publish in this email (signed links, reviews-lib.php).
$reviewBtns = '';
if (($kind === 'review' || $kind === 'fps') && is_file(__DIR__ . '/reviews-lib.php')) {
    require_once __DIR__ . '/reviews-lib.php';
    $rl = rocReviewLinks(dirname(__DIR__, 2), $id);
    $reviewBtns = '<p style="margin:0 0 8px">Not shown on the site yet. Check it is real, then:</p><p>'
        . '<a style="display:inline-block;padding:12px 20px;background:#047857;color:#fff;border-radius:8px;text-decoration:none;margin-right:8px" href="' . $esc($rl['publish']) . '">Publish this ' . ($kind === 'fps' ? 'FPS report' : 'review') . '</a>'
        . '<a style="display:inline-block;padding:12px 20px;background:#e2e8f0;color:#0f172a;border-radius:8px;text-decoration:none" href="' . $esc($rl['hide']) . '">Hide it again</a></p>';
}
$rows = ['Name' => $name, 'Email' => $email] + ($subject !== '' ? ['Subject' => $subject] : []);
foreach ($meta as $k => $v) $rows[ucfirst(str_replace('_', ' ', $k))] = $v;
$html = '<!doctype html><html><body style="background:#eef7f4;font-family:Arial,sans-serif;padding:24px"><main style="max-width:600px;margin:auto;background:#fff;padding:28px;border-radius:16px">'
      . '<h2 style="color:#047857;margin-top:0">New message: ' . $esc(ROC_MSG_LABEL[$kind]) . '</h2>'
      . '<p style="color:#64748b;font-size:13px;margin:-6px 0 14px">Sent to ' . $esc(ROC_MSG_INBOX[$kind]) . ' from the ' . $esc(ROC_MSG_LABEL[$kind]) . ' form on runonconsole.com</p>'
      . '<table style="border-collapse:collapse;width:100%">';
foreach ($rows as $k => $v) $html .= '<tr><td style="padding:6px 10px;color:#64748b;width:120px;vertical-align:top">' . $esc($k) . '</td><td style="padding:6px 10px">' . $esc($v) . '</td></tr>';
$html .= '</table><div style="white-space:pre-wrap;background:#f8fafc;border-radius:10px;padding:14px;margin:16px 0">' . $esc($message) . '</div>'
       . $reviewBtns
       . '<p><a style="display:inline-block;padding:12px 20px;background:#047857;color:#fff;border-radius:8px;text-decoration:none" href="https://runonconsole.com/cms/#messages">Reply in the CMS</a></p>'
       . '<p style="color:#64748b;font-size:12px">Message #' . $id . '</p></main></body></html>';
$job = null;
try { $job = rocQueue($db, ROC_MSG_INBOX[$kind], '[ROC · ' . ROC_MSG_LABEL[$kind] . '] ' . ($subject !== '' ? $subject : $name) . ' (' . $email . ')', $html, 5); }
catch (\Throwable $e) { error_log('[ROC messages] queue failed: ' . get_class($e)); }

/* A copy for the sender: what they sent and the reference (an FPS report may come without an email). */
if ($email !== '') try {
    $copy = '<!doctype html><html><body style="margin:0;background:#ffffff;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif">'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px">'
          . '<tr><td style="padding:0 0 22px;font-size:20px;font-weight:700;color:#047857">Run On Console</td></tr><tr><td style="font-size:15px;line-height:24px;color:#262626">'
          . '<p style="margin:0 0 14px">Hi,</p>'
          . '<p style="margin:0 0 14px">Thanks, we received your ' . $esc(ROC_MSG_THANKS[$kind][0]) . ' (reference <b>MSG-' . $id . '</b>). '
          . $esc(ROC_MSG_THANKS[$kind][1]) . '</p>'
          // Deploy 232: the copy no longer repeats what was typed in, so the form cannot be used to send
          // someone else's text from runonconsole.com to any address.
          . '<p style="margin:0 0 14px;font-size:13px;color:#64748b">Need to add something? Write to ' . $esc(ROC_MSG_INBOX[$kind]) . ' and mention MSG-' . $id . '.</p>'
          . '<p style="margin:0">Thanks,<br>Run On Console</p></td></tr></table></td></tr></table></body></html>';
    $copyJob = rocQueue($db, $email, 'Thanks for your ' . ROC_MSG_THANKS[$kind][0] . ' (MSG-' . $id . ') · Run On Console', $copy, 3);
} catch (\Throwable $e) { error_log('[ROC messages] copy failed: ' . get_class($e)); }

$data = ['success' => true, 'reference' => 'MSG-' . $id,
         'message' => 'Thank you! We received your ' . ROC_MSG_THANKS[$kind][0] . '. ' . ROC_MSG_THANKS[$kind][1]];
if (!empty($copyJob)) { try { rocDispatch($db, (int)$copyJob); } catch (\Throwable $e) {} }   // the sender's copy, now
if ($job) rocRespond(201, $data, $job);   // sends the notification right away
rocMsgOut(201, $data);
