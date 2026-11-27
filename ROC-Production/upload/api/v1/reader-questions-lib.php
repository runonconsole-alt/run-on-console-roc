<?php
/**
 * Run On Console — reader questions on the page (Deploy 192).
 *
 * Owner, 2026-11-27: a question a reader sends from a blog post, guide or news story (the comment form or the ROC chat
 * form; roc_messages with meta.page) shows on that page once the owner presses "Publish on the site" in CMS >
 * Messages (cms/messages.php set_published). Shown: the first name, the date, the question and the replies sent from
 * the CMS (roc_message_replies). Never the email, phone or last name; emails, phone numbers and links in the text are
 * removed too. The forms say that a question may be shown this way.
 */

const ROC_RQ_KINDS = ['comment', 'contact', 'support', 'suggestion'];

/** Kinds that can be published as a reader question when the message came from a post page. */
function rocRqPublishable(string $kind, array $meta): bool {
    return in_array($kind, ROC_RQ_KINDS, true) && preg_match('#^/(blogs|news|guides)/[a-z0-9-]+/?$#', (string)($meta['page'] ?? ''));
}

/** Removes emails, phone numbers and links (the owner's replies keep links to this site, Daraz and Amazon). */
function rocRqClean(string $s, bool $reply = false): string {
    $s = (string)preg_replace('/[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}/i', '[email removed]', $s);
    $s = (string)preg_replace('/(?:\+?\d[\d\s().-]{7,}\d)/', '[number removed]', $s);
    $s = (string)preg_replace_callback('#https?://\S+#i', function ($m) use ($reply) {
        return $reply && preg_match('#^https://(?:[a-z0-9-]+\.)?(?:runonconsole\.com|daraz\.pk|amazon\.[a-z.]+|amzn\.to)(?:/|$)#i', $m[0]) ? $m[0] : '[link removed]';
    }, $s);
    return trim($s);
}
/** A reply as HTML: escaped text, the allowed links clickable (affiliate links marked sponsored). */
function rocRqReplyHtml(string $s): string {
    $parts = preg_split('#(https://\S+)#i', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
    $o = '';
    foreach ($parts as $i => $x) {
        if ($i % 2) { $u = rtrim($x, '.,;:)'); $tail = substr($x, strlen($u));
            $rel = preg_match('#runonconsole\.com#i', $u) ? '' : ' rel="sponsored nofollow noopener" target="_blank"';
            $o .= '<a href="' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '"' . $rel . '>' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '</a>' . htmlspecialchars($tail, ENT_QUOTES, 'UTF-8'); }
        else $o .= nl2br(htmlspecialchars($x, ENT_QUOTES, 'UTF-8'));
    }
    return $o;
}

/** The published questions of one page (its path, e.g. /blogs/slug/), oldest first. */
function rocRqForPage(?PDO $pdo, string $path): array {
    if (!$pdo) return [];
    $path = '/' . trim($path, '/') . '/';
    try {
        $in = implode(',', array_fill(0, count(ROC_RQ_KINDS), '?'));
        $st = $pdo->prepare("SELECT id, kind, name, message, meta_json, created_at FROM roc_messages WHERE kind IN ($in) AND meta_json LIKE ? ORDER BY created_at ASC LIMIT 200");
        $st->execute(array_merge(ROC_RQ_KINDS, ['%published%']));
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $r) {
        $m = json_decode((string)$r['meta_json'], true) ?: [];
        if (empty($m['published']) || '/' . trim((string)($m['page'] ?? ''), '/') . '/' !== $path) continue;
        $out[(int)$r['id']] = ['name' => ucfirst(mb_strtolower(strtok(trim((string)$r['name']) ?: 'Reader', ' '))), 'q' => rocRqClean((string)$r['message']),
                               't' => strtotime((string)$r['created_at']) ?: time(), 'a' => []];
    }
    if ($out) {
        try {
            $ids = array_keys($out);
            $st = $pdo->prepare('SELECT message_id, body, created_at FROM roc_message_replies WHERE message_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY created_at ASC');
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) if (isset($out[(int)$x['message_id']])) $out[(int)$x['message_id']]['a'][] = rocRqClean((string)$x['body'], true);
        } catch (\Throwable $e) {}
    }
    return array_values($out);
}

/** The section above the comment form ('' when the page has none). */
function rocRqSection(?PDO $pdo, string $path): string {
    $qs = rocRqForPage($pdo, $path);
    if (!$qs) return '';
    $h = function ($s) { return nl2br(htmlspecialchars($s, ENT_QUOTES, 'UTF-8')); };
    $o = '<style>.rq-box{margin-top:2.5rem}.rq-box h2{font:800 1.2rem Outfit,Inter,sans-serif;color:#064e3b;margin:0 0 .8rem}'
        . '.rq-item{border:1px solid #e2e8f0;border-radius:1rem;padding:1rem 1.1rem;margin-bottom:.8rem;background:#fff}.rq-q{font-size:.95rem;color:#0f172a}.rq-who{font-size:.78rem;color:#64748b;margin-bottom:.35rem}'
        . '.rq-a{margin-top:.7rem;border-left:3px solid #10b981;padding:.4rem 0 .4rem .8rem;font-size:.92rem;color:#334155}.rq-a b{display:block;font-size:.78rem;color:#047857;margin-bottom:.2rem}'
        . 'html.roc-dark .rq-box h2{color:#a7f3d0}html.roc-dark .rq-item{background:#0b1220;border-color:#1e293b}html.roc-dark .rq-q{color:#e2e8f0}html.roc-dark .rq-a{color:#cbd5e1}</style>'
        . '<section class="rq-box" aria-labelledby="rq-h"><h2 id="rq-h">Reader questions</h2>';
    foreach ($qs as $q) {
        $o .= '<div class="rq-item"><div class="rq-who">' . htmlspecialchars($q['name'], ENT_QUOTES, 'UTF-8') . ' asked on ' . gmdate('j M Y', $q['t']) . '</div><div class="rq-q">' . $h($q['q']) . '</div>';
        foreach ($q['a'] as $a) $o .= '<div class="rq-a"><b>Run On Console replied</b>' . rocRqReplyHtml($a) . '</div>';
        $o .= '</div>';
    }
    return $o . '</section>';
}
