"""
Run On Console - page update helper (Deploy 219; runs on the owner's PC, standard Python only).

After the traffic drop of 13 December 2026 the pages that had Google clicks get better titles,
descriptions, content and internal links. This script only talks to the website.

    python roc_page_agent.py get SLUG           -> one post (blog, news or guide) with its content
    python roc_page_agent.py update file.json   -> {"slug", "meta_title"?, "meta_description"?, "excerpt"?, "content_html"?}
    python roc_page_agent.py layer              -> current meta overrides and noindex rules
    python roc_page_agent.py meta file.json     -> {"items": {"/path/": {"title", "description"}}}
    python roc_page_agent.py noindex file.json  -> {"add": ["/path/"], "remove": ["/path/"]}

The old version of a post is kept in the CMS (post > History); meta and noindex changes are in
the CMS history for 30 days.

The token is the blog agent token (CMS > Blog agent > Make a token), read from
    %USERPROFILE%\\.roc-blog-agent-token
(one line). It never goes into this folder or into git.
"""
import json, os, sys, urllib.parse, urllib.request, urllib.error

API = 'https://runonconsole.com/api/v1/blog-agent.php'
TOKEN_FILE = os.path.join(os.path.expanduser('~'), '.roc-blog-agent-token')


def token():
    try:
        t = open(TOKEN_FILE, encoding='utf-8').read().strip()
    except OSError:
        t = ''
    if not t:
        print(json.dumps({'success': False, 'error': 'No token. Make one in CMS > Blog agent and save it in ' + TOKEN_FILE}))
        sys.exit(2)
    return t


def call(method, query='', body=None):
    data = json.dumps(body).encode('utf-8') if body is not None else None
    req = urllib.request.Request(API + query, data=data, method=method, headers={
        'X-ROC-Agent-Token': token(), 'Content-Type': 'application/json', 'Accept': 'application/json',
        'User-Agent': 'ROC-Page-Agent/1.0 (+https://runonconsole.com)'})
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            return r.read().decode('utf-8')
    except urllib.error.HTTPError as e:
        return e.read().decode('utf-8', 'replace')


def load(path, action):
    body = json.load(open(path, encoding='utf-8'))
    body['action'] = action
    return body


if __name__ == '__main__':
    a = sys.argv[1:]
    if len(a) == 2 and a[0] == 'get':
        print(call('GET', '?action=post&slug=' + urllib.parse.quote(a[1])))
    elif len(a) == 1 and a[0] == 'layer':
        print(call('GET', '?action=layer'))
    elif len(a) == 2 and a[0] in ('update', 'meta', 'noindex'):
        print(call('POST', '', load(a[1], a[0])))
    else:
        print(__doc__)
        sys.exit(1)
