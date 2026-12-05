# Backlink Placement Verifier

Check one published article against an expected destination URL and optional anchor text. The verifier lists the links it found in the article body, their actual anchors and destinations, and any link attributes. It reports destination availability and checks redirects for up to three distinct URLs attached to the expected anchor.

## Install

Requires WordPress 6.5 or newer and PHP 8.2 or newer with cURL, DOM, mbstring, and DNS. MySQL or MariaDB must support named locks.

1. Install and activate the plugin ZIP.
2. Create a draft page and insert the shortcode `[alok_backlink_placement_verifier]`. Preview it while signed in as an administrator.
3. Publish the page and enable **Allow visitors to verify placements** under **Settings → Backlink Placement Verifier**.

The verifier reads public HTML and follows site crawl rules. Links that need client-side JavaScript or a login may be unavailable. The plugin uses no paid API.

## Test

Run `php tests/verifier.php` with DOM and mbstring enabled. The fixtures exercise the parser and redirect decisions without sending any network requests.

The public URL fetcher builds on the [Internal Link Opportunity Finder](https://github.com/alok-vibe-code/internal-link-opportunity-finder), also licensed under GPL-2.0-or-later.
