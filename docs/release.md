# Simple Search Rewrite 1.0.2

Prepared for [issue #1](https://github.com/craigsimps/simple-search-rewrite/issues/1) on branch `release/1.0.2`, based on `master` (`be102dc`). Do not merge or publish until Craig reviews it.

## Version reconciliation

The public WordPress.org SVN checkout at revision 3838649 contains version **1.0.0** in trunk, stable tag 1.0.0, and no historical release tags. GitHub master contains **1.0.1**. Comparing their actual PHP files confirms two executable changes that never reached WordPress.org: namespace `D2\SimpleSearchRewrite` became `SimpleSearchRewrite`, and `wp_redirect()` became `wp_safe_redirect()`. GitHub also changes author information, the readme stable tag/changelog and tested-up-to from 4.4 to 4.7.2. WordPress.org has an additional no-op `index.php`.

Version **1.0.2** starts from GitHub, preserves the safe redirect and current namespace, adds empty-search/direct-access/context guards, and retains the published no-op index file. No namespace alias is added: the namespaced functions are internal callbacks, not a documented extension API. Integrations that called the old namespace directly must update their calls.

Redirects remain **302**, because activation/deactivation controls optional presentation behaviour and a permanently cached redirect would outlive that choice. Searches containing `&` retain the original query URL, preserving filters, pagination and feeds. The legacy Yoast callback remains unchanged; its literal replacement still assumes `/search/` and pretty permalinks. A live Yoast installation was not tested.

The compatibility floor is now WordPress 6.3 and PHP 8.1: a bounded modern support baseline, with CI testing the declared WordPress minimum as well as current WordPress. The readme reports Tested up to **7.1**, following passing local tests on **7.1.5**.

## Verification

Local environment: WordPress **7.1.5**, PHP **8.4.19**, Plugin Check **2.2.0**. PHP 8.1 syntax check also passes.

| Check | Before | After |
| --- | --- | --- |
| Plugin Check | 2 errors, 0 warnings: outdated tested-up-to and missing direct-access protection | Release package: **0 errors, 0 warnings**, both default static checks and runtime-enabled checks |
| WordPress Coding Standards (`composer lint`) | 0 errors/warnings | 0 errors/warnings, both runtime PHP files |
| Empty searches | Empty, spaces and ASCII whitespace redirected; Unicode-only whitespace also failed the first guarded implementation | All remain 200 on the query URL |
| Integration script | Four empty/ASCII whitespace HTTP regressions; missing URI context assertion failed | **102 HTTP/cleanup checks, 12 context assertions and one cleanup-failure unit test pass** |

The HTTP checks cover spaces, literal plus, accented and CJK text, slash, percent, already encoded text and literal zero, including exact destination search-term assertions and no redirect loops. Complete dot segments, leading/trailing/repeated slashes, and reserved feed/embed/pagination segments stay on the query URL to avoid browser normalization and core route collisions; ordinary internal slashes still redirect. They also cover a configured `find` search base, populated page-two results (both query argument orders and pretty pagination), filters, query/pretty RSS feeds, admin/REST/AJAX URLs and plain permalinks. Context assertions cover missing REQUEST_URI, admin/REST/AJAX/feed flags, subdirectory home URL generation and redirects when the home directory is named `search`, self-targeting search_link filters, safe 302 fallback for an external `search_link` filter, and the retained Yoast callback.

The shared site was tested under Solo project 23 lock `formguardwp-test-site`. Another worker briefly used a lock in another scope; its remaining helper was inspected and its custom-base flag was confirmed absent for the final test run. That helper only suppressed mail and added a search footer marker, neither of which affects these assertions. The smoke script restored the exact permalink structure, rewrite rules and posts-per-page option, and removed all its posts and mu-plugin. The original inactive Plugin Check state was restored; the test plugin was deactivated and its own symlink removed. FormGuard and other workers' files/content were preserved. No site debug.log was available, so no claim is made about log-based deprecation coverage.

After shared-site cleanup, independent review identified a subdirectory/base collision, self-targeting search-link loops, ambiguous slash routes and fail-fast cleanup. Each was reproduced with a failing regression and fixed. Final expanded tests ran on a separate temporary WordPress 7.1.5 installation/database, with no other workers' helpers. Cleanup attempts every removal and option restoration independently; a unit test injects both file-removal and post-deletion errors to prove later restorations still run.

A follow-up independent review ([6140811275](https://github.com/craigsimps/simple-search-rewrite/pull/2#pullrequestreview-6140811275)) identified complete dot segments and additional reserved routes. The expanded HTTP suite first failed 12 regressions for `.`, `..`, embedded dot segments, embed segments, optional-slash `page2`, and configured `seite/2` / `seite2` routes. Both guards now operate on encoded segments; the pagination check uses `$wp_rewrite->pagination_base`. Searches keep their exact original term on the query URL. Ordinary dotted terms and literal percent-encoded text continue to round-trip through pretty URLs; real pagination using the custom base still works.

The CI/local PHP development-server router preserves encoded REQUEST_URI and clears decoded PATH_INFO. WP-CLI's default server router left decoded PATH_INFO in place, which made a literal plus become a space and invalidated the routing comparison with nginx. The committed router corrects the test environment rather than changing production encoding.

GitHub Actions runs PHPCS, the cleanup unit test and the integration script on PHP 8.1 / WordPress 6.3, PHP 8.1 / current WordPress, and PHP 8.4 / current WordPress. Current-WordPress jobs run Plugin Check on the built distribution. PHP tests exercise WordPress itself rather than mocked versions of its URL encoder or routing. [Initial hosted CI run 46751590121](https://github.com/craigsimps/simple-search-rewrite/actions/runs/46751590121) passed all three jobs, including integration tests and packaged runtime Plugin Check on current WordPress. Two earlier setup/test-harness failures were corrected: explicit WP-CLI installation and isolation from its redirect-blocking hook; neither required another change to the release PHP.

The development checkout contains CI and test tools that are excluded from the release. Checking the whole development directory reports packaging findings for those files; `tools/build_release.py` creates the exact five-file release used for Plugin Check and SVN. There are **no remaining release-package warnings** to justify.

Limits: no full multisite network or live Yoast installation test. Subdirectory generation and redirect policy are tested with a home_url filter, not a separate subdirectory installation. The smoke script requires an isolated test site or a held coordination lock and must never run against production.

## Repeat the checks

```sh
composer install --no-interaction
composer lint
python3 -m unittest discover -s tests -p 'test_*.py'
php -l simple-search-rewrite.php
php -l index.php
# Against an isolated WordPress install with this plugin active:
python3 tests/smoke.py /path/to/wordpress http://site.test
python3 tools/build_release.py /tmp/ssr-release
wp --path=/path/to/wordpress plugin check /tmp/ssr-release/simple-search-rewrite
wp --path=/path/to/wordpress --require=/path/to/wordpress/wp-content/plugins/plugin-check/cli.php plugin check /tmp/ssr-release/simple-search-rewrite
```

For the shared local site, acquire the Solo `formguardwp-test-site` lock in **project 23** before activation, symlink creation or running the script. Release it only after restoring the plugin activation state and removing your own symlink. Never change another worker's fixtures.

## WordPress.org preparation

Public read-only checkout:

```sh
svn checkout https://plugins.svn.wordpress.org/simple-search-rewrite/ /Users/craig/Sites/wp-legacy-plugins/svn/simple-search-rewrite/ --non-interactive
```

Only `Licence`, `Readme.md`, `Readme.txt`, `index.php` and `simple-search-rewrite.php` were copied into `trunk/`. The historical no-op index file is retained with a package comment. `svn cp trunk tags/1.0.2` has already been performed locally. No credentials were supplied and **no SVN commit was made**.

Expected `svn status` (paths relative to the checkout):

```text
A  +    tags/1.0.2
M  +    tags/1.0.2/Readme.md
M  +    tags/1.0.2/Readme.txt
M  +    tags/1.0.2/index.php
M  +    tags/1.0.2/simple-search-rewrite.php
M       trunk/Readme.md
M       trunk/Readme.txt
M       trunk/index.php
M       trunk/simple-search-rewrite.php
```

After reviewing/merging the GitHub PR and checking the working copy, Craig runs exactly:

```sh
svn ci /Users/craig/Sites/wp-legacy-plugins/svn/simple-search-rewrite -m "Release Simple Search Rewrite 1.0.2"
```

Craig enters his own credentials if prompted. This commits the prepared trunk updates and tag together. Do not rerun the tag-copy command unless preparing a fresh checkout.
