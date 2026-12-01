#!/usr/bin/env python3
"""Run against an isolated WP site with this plugin active; acquire its Solo lock first.

Usage: python3 tests/smoke.py /path/to/wordpress http://site.test
Creates three posts and one uniquely named mu-plugin; restores options in finally.
Requires WP-CLI, pretty permalinks, and HTTP access. Never run on production.
"""
import json
import pathlib
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from cleanup import cleanup_site

site = pathlib.Path(sys.argv[1]).resolve()
base = sys.argv[2].rstrip('/')
root = pathlib.Path(__file__).resolve().parent.parent
fixture = site / 'wp-content/mu-plugins/ssr-release-smoke.php'
failures = []
checks = 0


def wp(*args):
    return subprocess.check_output(['wp', '--path=' + str(site), *args], text=True).strip()


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


client = urllib.request.build_opener(NoRedirect)


def request(path):
    try:
        response = client.open(base + path, timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        return (response.status, response.headers.get('Location', ''),
                response.read().decode('utf-8', errors='replace'),
                urllib.parse.unquote(response.headers.get('X-SSR-Smoke-Term', '')))


def check(name, actual, expected):
    global checks
    checks += 1
    if actual != expected:
        failures.append(f'{name}: expected {expected!r}, got {actual!r}')
        print('FAIL', failures[-1])
    else:
        print('PASS', name)


def no_redirect(name, path, status=200, term=None):
    actual, location, _, actual_term = request(path)
    check(name, (actual, location), (status, ''))
    if term is not None:
        check(name + ' term', actual_term, term)


if fixture.exists():
    raise SystemExit('Refusing to overwrite an existing smoke-test fixture')
options = ['permalink_structure', 'rewrite_rules', 'posts_per_page']
snapshot = {key: json.loads(wp('option', 'get', key, '--format=json')) for key in options}
posts = []
fixture_php = """<?php
add_action( 'template_redirect', function () {
    if ( is_search() ) {
        header( 'X-SSR-Smoke-Term: ' . rawurlencode( get_search_query( false ) ) );
    }
}, 0 );
"""
try:
    fixture.parent.mkdir(exist_ok=True)
    fixture.write_text(fixture_php)
    # Keep notifications out of fixture creation; these are ordinary published posts.
    wp('option', 'update', 'posts_per_page', '1')
    wp('rewrite', 'structure', '/%postname%/')
    for index in range(3):
        posts.append(wp('post', 'create', '--post_type=post', '--post_status=publish',
                        '--post_title=ssrreleasefixture ' + str(index), '--porcelain'))
    for term in ['', ' ', '   ', '\t\r\n', '\u00a0', '\u2003']:
        no_redirect('empty/whitespace ' + repr(term), '/?s=' + urllib.parse.quote(term))
    for term, encoded in [('legacy review', 'legacy+review'), ('a+b', 'a%2Bb'),
                          ('café 東京', 'caf%C3%A9+%E6%9D%B1%E4%BA%AC'),
                          ('part/section', 'part/section'), ('100%', '100%25'),
                          ('v1.2/section', 'v1.2/section'), ('a..b', 'a..b'),
                          ('%2e%2e', '%252e%252e'),
                          ('a%2Fb', 'a%252Fb'), ('0', '0')]:
        path = '/?s=' + urllib.parse.quote(term, safe='')
        status, location, _, _ = request(path)
        check('302 ' + term, status, 302)
        check('encoding ' + term, location, base + '/search/' + encoded + '/')
        no_redirect('destination ' + term, '/search/' + encoded + '/', term=term)
    for term in ['/', '//', '/term', 'term/', 'term/feed', 'term/feed/rss2', 'term/page/2', 'term//section']:
        no_redirect('ambiguous slash ' + term, '/?s=' + urllib.parse.quote(term, safe=''), term=term)
    for term in ['.', '..', 'term/../other', 'term/./other', 'term/..']:
        no_redirect('dot segment ' + term, '/?s=' + urllib.parse.quote(term, safe=''), term=term)
    for term in ['term/embed', 'term/embed/section', 'term/page2', 'term/page/2/section']:
        no_redirect('reserved route ' + term, '/?s=' + urllib.parse.quote(term, safe=''), term=term)
    no_redirect('search filters', '/?s=ssrreleasefixture&post_type=post')
    no_redirect('query page 2', '/?s=ssrreleasefixture&paged=2')
    no_redirect('query page 2 reversed', '/?paged=2&s=ssrreleasefixture')
    status, location, body, _ = request('/search/ssrreleasefixture/page/2/')
    check('pretty page 2', (status, location), (200, ''))
    check('pretty page 2 has a fixture', 'ssrreleasefixture' in body, True)
    status, location, body, _ = request('/?s=ssrreleasefixture&feed=rss2')
    check('query feed', (status, location, '<rss' in body), (200, '', True))
    status, location, body, _ = request('/search/ssrreleasefixture/feed/')
    check('pretty feed', (status, location, '<rss' in body), (200, '', True))
    no_redirect('REST search', '/?rest_route=/wp/v2/search&search=ssrreleasefixture')
    status, location, _, _ = request('/wp-admin/?s=ssrreleasefixture')
    check('admin never redirected to search', '/search/' in location, False)
    no_redirect('AJAX search', '/wp-admin/admin-ajax.php?s=ssrreleasefixture', 400)
    fixture.parent.mkdir(exist_ok=True)
    fixture.write_text(fixture_php + "add_action( 'init', function () { global $wp_rewrite; $wp_rewrite->search_base = 'find'; } );\n")
    wp('rewrite', 'flush')
    status, location, _, _ = request('/?s=legacy%20review')
    check('configured base redirect', (status, location), (302, base + '/find/legacy+review/'))
    no_redirect('configured base destination', '/find/legacy+review/')
    fixture.write_text(fixture_php + "add_action( 'init', function () { global $wp_rewrite; $wp_rewrite->pagination_base = 'seite'; } );\n")
    wp('rewrite', 'flush')
    for term in ['term/seite/2', 'term/seite2', 'term/seite/2/section']:
        no_redirect('custom pagination route ' + term, '/?s=' + urllib.parse.quote(term, safe=''), term=term)
    no_redirect('real custom pagination', '/search/ssrreleasefixture/seite/2/')
    wp('rewrite', 'structure', '')
    no_redirect('plain permalinks', '/?s=legacy%20review')
    output = wp('eval-file', str(root / 'tests/contexts.php'))
    print(output)
    check('context assertions', 'CONTEXT CHECKS PASSED' in output, True)
finally:
    cleanup_errors = cleanup_site(fixture, posts, snapshot, wp)
    for error in cleanup_errors:
        check('cleanup operation', error, None)
    restored = {key: json.loads(wp('option', 'get', key, '--format=json')) for key in options}
    check('all site options restored', restored, snapshot)

print(f'{checks} HTTP/cleanup checks; {len(failures)} failures')
if failures:
    raise SystemExit(1)
