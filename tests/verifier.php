<?php
use Alok\BacklinkVerifier\Article;
use Alok\BacklinkVerifier\Crawl_Rules;
use Alok\BacklinkVerifier\Public_Web;
use Alok\BacklinkVerifier\Verifier;

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/../includes/class-public-web.php';
require __DIR__ . '/../includes/class-article.php';
require __DIR__ . '/../includes/class-verifier.php';

function check($condition, $description) {
	if (!$condition) {
		throw new RuntimeException($description);
	}
}

$article = 'https://publisher.example/blog/article/';
$target = 'https://courses.example/seo/';
$anchor = 'SEO course';
$wrong = 'https://courses.example/marketing/';
$short = 'https://publisher.example/go/seo';
$partial = 'https://publisher.example/go/unavailable';
$fetches = array();
$current_html = '';
$checked = new Verifier(static function ($url, $body) use ($article, $target, $short, $partial, $wrong, &$current_html, &$fetches) {
	$fetches[] = array($url, $body);
	$status = $url === $partial ? 403 : 200;
	return array(
		'status' => $status,
		'url' => $url === $short ? $target : $url,
		'headers' => array('content-type' => 'text/html; charset=UTF-8'),
		'body' => $url === $article ? $current_html : '',
	);
});
$template = static fn($copy) => '<html><body><nav><a href="' . $target . '">SEO course</a></nav><main><article>' . $copy .
	'<nav><a href="' . $target . '">SEO course</a></nav><footer><a href="' . $target . '">SEO course</a></footer></article></main></body></html>';
$current_html = $template('<p>Read the guide. For more detail, take our <a href="' . $target . '?utm_campaign=reader#intro" rel="Sponsored, NOFOLLOW noopener"> SEO <b>course</b> </a> online. Book a place.</p>');
$result = $checked->verify($article, $target, $anchor);
check($result['status'] === 'checked' && count($result['placements']) === 1, 'One article-body link found');
$row = $result['placements'][0];
check($row['kind'] === 'verified' && $row['match'] === 'direct', 'Case, inline markup, tracking and fragments');
check($row['attributes'] === array('nofollow', 'sponsored') && $row['final_url'] === '', 'Combined attributes without an invented redirect');
check(str_starts_with($row['context'], 'For more detail,'), 'Surrounding sentence');
check($result['plain_text'] === '', 'Linked phrase is not treated as plain text');

$current_html = $template('<p>Browse our <a href="' . $target . '">learning options</a>. For now, <a href="' . $wrong . '">SEO course</a> is linked elsewhere. Learn about the SEO <i>course</i> here.</p>');
$result = $checked->verify($article, $target, $anchor);
check(array_column($result['placements'], 'kind') === array('different_anchor', 'wrong_destination'), 'Separate anchor and destination matches cannot verify a link');
check($result['plain_text'] !== '', 'Unlinked anchor detected through an inline element');
check($result['placements'][0]['attributes'] === array(), 'Normal link uses default follow');
$result = $checked->verify($article, $target, '');
check(count($result['placements']) === 1 && $result['placements'][0]['kind'] === 'verified', 'Anchor is optional');

$current_html = $template('<p>See the <a href="/go/seo" rel="ugc NOFOLLOW">SEO course</a> and the <a href="//courses.example/seo/">SEO course</a>.</p>');
$result = $checked->verify($article, $target, $anchor);
check(array_column($result['placements'], 'match') === array('redirect', 'direct'), 'Relative and protocol-relative placements');
check($result['placements'][0]['final_url'] === $target && $result['placements'][0]['attributes'] === array('nofollow', 'ugc'), 'Redirect and multiple rel tokens');

$current_html = $template('<p>Find our <a href="/go/unavailable">SEO course</a> information.</p>');
$result = $checked->verify($article, $target, $anchor);
check($result['placements'][0]['kind'] === 'destination_unconfirmed', 'Blocked redirect candidate is inconclusive');

$current_html = $template('<p>The SEO course is described here, with no placement in the article.</p>');
$result = $checked->verify($article, $target, $anchor);
check(!$result['placements'] && $result['plain_text'] !== '', 'Navigation and footer do not verify plain text');
$current_html = $template('<p>Read this guide for more information.</p>');
check(!$checked->verify($article, $target, $anchor)['placements'], 'No matching placement');
$current_html = '<html><body><div id="app"></div></body></html>';
check($checked->verify($article, $target, $anchor)['status'] === 'could_not_verify', 'Unreadable article body');
$blocked = new Verifier(static fn($url, $body) => array('status' => 403, 'headers' => array(), 'body' => ''));
check($blocked->verify($article, $target, $anchor)['status'] === 'could_not_verify', 'Blocked article');
check(Verifier::destination_key($target . '?offer=1') !== Verifier::destination_key($target . '?offer=2'), 'Content-changing query parameters are kept');
check(Public_Web::url('https://courses.example/seo//') !== $target, 'Different URL paths remain distinct');
check(Public_Web::url('https://192.0.2.1/post') === '', 'Direct IP URLs are rejected');
check(!Crawl_Rules::allows(Crawl_Rules::parse("User-agent: *\nDisallow: /private")['rules'], 'https://publisher.example/private'), 'Crawl rules respected');
echo "Verifier fixtures passed.\n";
