#!/bin/bash
# Run On Console - safe deploy (Deploy 245, owner rule).
#
#   bash ~/roc-deploy.sh ROC-Deploy-NN.zip          check, then put live
#   bash ~/roc-deploy.sh --rollback ~/roc-deploy-backup-YYYYMMDD-HHMMSS
#
# 1. The zip is unpacked into a staging folder, not into the site.
# 2. Every PHP file in it is checked with php -l. If even one fails, nothing is copied,
#    the zip stays where it is and the script stops (exit 1).
# 3. Files the zip replaces are copied to ~/roc-deploy-backup-<time>/ first.
# 4. The files are copied into place, then the zip is deleted.
# 5. The home page, one /can-i-run/ page and one guide must answer 200; otherwise the
#    script prints FAIL and the rollback command (exit 2).
# 6. The sitemap scan is marked as changed and /sitemap.xml is built once (sitemap-render.php).

set -u
HOME_DIR=${ROC_HOME:-/home2/runoncon}   # ROC_HOME and ROC_SITE are only for testing
SITE=${ROC_SITE:-https://runonconsole.com}
cd "$HOME_DIR" || exit 1

if [ "${1:-}" = "--rollback" ]; then
  B="${2:-}"
  [ -d "$B" ] || { echo "STOP: backup folder not found: $B"; exit 1; }
  if [ -d "$B/files" ]; then (cd "$B/files" && cp -a . "$HOME_DIR/"); fi
  if [ -f "$B/new-files.txt" ]; then
    while IFS= read -r f; do [ -n "$f" ] && rm -f -- "$HOME_DIR/$f"; done < "$B/new-files.txt"
  fi
  touch "$HOME_DIR/roc-cms-cache/site-changed" 2>/dev/null
  echo "Rolled back from $B. Now: Cloudflare Purge Everything."
  exit 0
fi

ZIP="${1:-}"
[ -n "$ZIP" ] && [ -f "$ZIP" ] || { echo "Usage: bash ~/roc-deploy.sh ROC-Deploy-NN.zip"; exit 1; }
STAMP=$(date +%Y%m%d-%H%M%S)
STAGE="$HOME_DIR/roc-deploy-stage-$STAMP"
mkdir -p "$STAGE" || exit 1
unzip -q -o "$ZIP" -d "$STAGE" || { echo "STOP: the zip could not be unpacked. Nothing changed."; rm -rf "$STAGE"; exit 1; }

# 2. php -l on every PHP file in the zip.
echo "PHP check ($(php -r 'echo PHP_VERSION;')):"
FAIL=0; N=0
# Deploy 249: a list file, not "< <(find ...)": this host has no /dev/fd, so that loop read nothing ("all 0 PHP file(s) OK").
LIST="$STAGE.php-list"
find "$STAGE" -type f -name '*.php' -print0 > "$LIST"
while IFS= read -r -d '' f; do
  N=$((N+1))
  OUT=$(php -l "$f" 2>&1); RC=$?
  # Some hosts run php-cgi, which can answer 0 even for a broken file: the text decides too.
  if [ $RC -ne 0 ] || ! printf '%s' "$OUT" | grep -q 'No syntax errors detected' || printf '%s' "$OUT" | grep -qi 'parse error\|errors parsing'; then FAIL=$((FAIL+1)); echo "  FAIL ${f#$STAGE/}"; echo "$OUT" | grep -v '^Errors parsing' | sed 's/^/       /'; fi
done < "$LIST"
rm -f "$LIST"
# The zip has PHP files but none was checked: stop rather than copy unchecked code.
ZIPPHP=$(find "$STAGE" -type f -name '*.php' | wc -l)
if [ "$ZIPPHP" -gt 0 ] && [ $N -eq 0 ]; then
  rm -rf "$STAGE"
  echo "STOP: the zip has $ZIPPHP PHP file(s) but none could be checked. Nothing was copied to the site; $ZIP is kept."
  exit 1
fi
if [ $FAIL -gt 0 ]; then
  rm -rf "$STAGE"
  echo "STOP: $FAIL of $N PHP file(s) failed. Nothing was copied to the site; $ZIP is kept."
  exit 1
fi
echo "  all $N PHP file(s) OK"

# 3. Backup of the files the zip replaces, and a list of the new ones.
BK="$HOME_DIR/roc-deploy-backup-$STAMP"
mkdir -p "$BK/files"
: > "$BK/new-files.txt"
(cd "$STAGE" && find . -type f -print) | sed 's#^\./##' | while IFS= read -r f; do
  if [ -e "$HOME_DIR/$f" ]; then mkdir -p "$BK/files/$(dirname "$f")" && cp -a "$HOME_DIR/$f" "$BK/files/$f"; else echo "$f" >> "$BK/new-files.txt"; fi
done

# 4. Into place.
(cd "$STAGE" && cp -a . "$HOME_DIR/") || { echo "STOP: copy failed. Roll back: bash ~/roc-deploy.sh --rollback $BK"; exit 2; }
rm -rf "$STAGE"
rm -f -- "$ZIP"
mkdir -p "$HOME_DIR/roc-cms-cache" && touch "$HOME_DIR/roc-cms-cache/site-changed"
# Keep the 5 newest backups (the hosting disk is 1 GB).
ls -dt "$HOME_DIR"/roc-deploy-backup-* 2>/dev/null | tail -n +6 | xargs -r rm -rf
echo "Copied $(cd "$BK" && wc -l < new-files.txt) new and $(find "$BK/files" -type f | wc -l) replaced file(s). Backup: $BK"

# 5. Pages must answer 200 (the ?deploy= address skips the page caches).
GUIDE=$(curl -s "$SITE/sitemaps/guides-sitemap.xml" | grep -o '<loc>[^<]*' | sed 's/<loc>//' | grep '/guides/.' | head -1)
BAD=0
for U in "$SITE/" "$SITE/can-i-run/cyberpunk-2077/" "${GUIDE:-$SITE/guides/}"; do
  C=$(curl -s -o /dev/null -w '%{http_code}' --max-time 60 "$U?deploy=$STAMP")
  echo "  $C  $U"
  [ "$C" = "200" ] || BAD=$((BAD+1))
done
curl -s -o /dev/null --max-time 90 "$SITE/sitemap.xml?deploy=$STAMP"
if [ $BAD -gt 0 ]; then
  echo "FAIL: $BAD page(s) did not answer 200. Roll back: bash ~/roc-deploy.sh --rollback $BK"
  exit 2
fi
echo "OK: deploy is live. Now run the deploy's own scripts (if any), then Cloudflare Purge Everything."
