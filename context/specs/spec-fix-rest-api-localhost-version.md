# Fix REST API Localhost Version

## Intro

When browsing via BrowserSync (`localhost`), the pattern menu REST payload still uses the canonical site host, so `withHideThings` drops every link (origin mismatch). Fix that for proxy browsing—including WordPress subdirectory installs—and ship as 3.2.1. Leave the Edit link’s `data-href-rev` behavior alone (it intentionally keeps the real admin URL).

## Acceptance Criteria

1. Localize a relative REST path for the menu script (e.g. `wp_make_link_relative( rest_url( … ) )`) so `fetch` hits the current browsing host (BrowserSync proxy or real site), including subdirectory installs.
2. When building pattern option hrefs from REST `link`, rebase onto `window.location.origin` using the URL’s pathname + search + hash (do not require origin equality; do not drop the install subdirectory).
3. Do not change the Edit link `data-href-rev` reverse/un-reverse behavior.
4. Bump version to **3.2.1** in the plugin header, `AQUA_PATTERNS_VERSION`, and README (`Stable tag` + changelog entry for this fix).

## Follow-Ups
