"""A minimal HTTP client for the lab (standard library only): one cookie jar per browser session, the CSRF token read
from the pages as a browser would, and NO automatic redirect, so every response — a redirect with its flash, a 409,
a 500 of a killed process — is observed as sent. Tabs of one browser share a Session (the same cookies)."""
import html
import http.cookiejar
import json
import os
import re
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get('W2A_CONC_HTTP_BASE', 'http://127.0.0.1:18091')
VAR = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'var')


def password():
    return open(os.path.join(VAR, 'browser-admin.pw')).read().strip()


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


class Response:
    def __init__(self, status, headers, body, ms):
        self.status, self.headers, self.body, self.ms = status, headers, body, ms

    @property
    def location(self):
        return self.headers.get('Location', '')

    def json(self):
        try:
            return json.loads(self.body)
        except Exception:
            return None

    def __repr__(self):
        return f'<{self.status} {self.location or ""} {self.ms}ms>'


class Session:
    def __init__(self, base=BASE):
        self.base = base
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        self.token = None
        self.lock = threading.Lock()

    def request(self, method, path, data=None, headers=None, json_body=None, timeout=600):
        url = path if path.startswith('http') else self.base + path
        h = {'Accept': 'text/html', **(headers or {})}
        body = None
        if json_body is not None:
            body = json.dumps(json_body).encode()
            h.update({'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'})
        elif data is not None:
            body = urllib.parse.urlencode(data, doseq=True).encode()
            h['Content-Type'] = 'application/x-www-form-urlencoded'
        req = urllib.request.Request(url, data=body, headers=h, method=method)
        t0 = time.time()
        try:
            r = self.opener.open(req, timeout=timeout)
            status, hdrs, text = r.status, dict(r.headers), r.read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            status, hdrs, text = e.code, dict(e.headers), e.read().decode('utf-8', 'replace')
        except (urllib.error.URLError, ConnectionError, TimeoutError) as e:
            status, hdrs, text = 0, {}, repr(e)
        res = Response(status, hdrs, text, round((time.time() - t0) * 1000))
        m = re.search(r'name="_token" value="([^"]+)"', text) or re.search(r'<meta name="csrf-token" content="([^"]+)"', text)
        if m:
            self.token = html.unescape(m.group(1))
        return res

    def get(self, path, **k):
        return self.request('GET', path, **k)

    def post(self, path, data=None, method='POST', **k):
        data = dict(data or {})
        data.setdefault('_token', self.token or '')
        if method != 'POST':
            data['_method'] = method
        return self.request('POST', path, data=data, **k)

    def post_json(self, path, body, **k):
        return self.request('POST', path, json_body=body, headers={'X-CSRF-TOKEN': self.token or '', **k.pop('headers', {})}, **k)

    def login(self, aid):
        self.get('/admincp')
        r = self.post('/admincp/login', {'aid': aid, 'password': password()})
        assert r.status == 302 and 'login' not in r.location, f'login {aid} failed: {r}'
        self.get('/admincp')   # a fresh token for the authenticated session
        return self

    def flash(self, path):
        """Follows one redirect target and returns its page text (the flash message is rendered there)."""
        return self.get(path).body


def parallel(*calls):
    """Runs the callables at the same moment in threads; returns their results in order."""
    out = [None] * len(calls)
    barrier = threading.Barrier(len(calls))

    def run(i, c):
        barrier.wait()
        out[i] = c()
    ts = [threading.Thread(target=run, args=(i, c)) for i, c in enumerate(calls)]
    for t in ts:
        t.start()
    for t in ts:
        t.join()
    return out


def later(delay, call):
    """Starts `call` after `delay` seconds in a thread; join it with .result()."""
    box = {}

    def run():
        time.sleep(delay)
        box['r'] = call()
    t = threading.Thread(target=run)
    t.start()

    class Handle:
        def result(self):
            t.join()
            return box.get('r')
    return Handle()
