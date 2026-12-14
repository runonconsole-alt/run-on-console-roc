"""
Run On Console - news agent helper (Deploy 206; runs on the owner's PC, standard Python only).

Claude writes the news (the "ROC news writer" scheduled task in the Claude app); this script
only talks to the website.

    python roc_news_agent.py recent             -> the last 40 news stories (JSON), to skip repeats
    python roc_news_agent.py post story.json    -> publishes one story, prints the result

The token is the blog agent token (CMS > Blog agent > Make a token), read from
    %USERPROFILE%\\.roc-blog-agent-token
(one line). It never goes into this folder or into git.

story.json:
    {"title", "focus_keyword", "meta_title", "meta_description", "excerpt", "content_html",
     "image_prompt", "image_alt", "sources": [{"title", "link", "src", "official"}]}
    At least 2 sources from 2 different sites.
"""
import json, os, sys, urllib.request, urllib.error

API = 'https://runonconsole.com/api/v1/news-agent.php'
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


def call(method, body=None):
    data = json.dumps(body).encode('utf-8') if body is not None else None
    req = urllib.request.Request(API, data=data, method=method, headers={
        'X-ROC-Agent-Token': token(), 'Content-Type': 'application/json', 'Accept': 'application/json',
        'User-Agent': 'ROC-News-Agent/1.0 (+https://runonconsole.com)'})
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            return r.read().decode('utf-8')
    except urllib.error.HTTPError as e:
        return e.read().decode('utf-8', 'replace')


if __name__ == '__main__':
    if len(sys.argv) >= 2 and sys.argv[1] == 'recent':
        print(call('GET'))
    elif len(sys.argv) >= 3 and sys.argv[1] == 'post':
        print(call('POST', json.load(open(sys.argv[2], encoding='utf-8'))))
    else:
        print(__doc__)
        sys.exit(1)
