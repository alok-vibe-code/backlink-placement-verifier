<?php
namespace Alok\BacklinkVerifier;

final class Checked_Web {
	private Public_Web $web;
	private array $rules = array();

	public function __construct() {
		$this->web = new Public_Web();
	}

	public function fetch(string $url, bool $body): array {
		return $this->web->get($url, $body ? 2 * 1024 * 1024 : 0, function ($next) {
			$origin = Public_Web::origin($next);
			$this->rules[$origin] ??= Crawl_Rules::fetch($this->web, $next);
			return Crawl_Rules::allows($this->rules[$origin]['rules'], $next);
		});
	}
}

final class Verifier {
	private $fetch;

	public function __construct(callable $fetch) {
		$this->fetch = $fetch;
	}

	public static function destination_key(string $url): string {
		$url = Public_Web::url($url);
		if ($url === '') {
			return '';
		}
		$query = array_filter(explode('&', (string) parse_url($url, PHP_URL_QUERY)), static function ($pair) {
			return $pair !== '' && !preg_match('/^(?:utm_[a-z0-9_]+|gclid|fbclid|msclkid)=/i', $pair);
		});
		return Public_Web::origin($url) . parse_url($url, PHP_URL_PATH) . ($query ? '?' . implode('&', $query) : '');
	}

	public function verify(string $article_url, string $expected_url, string $expected_anchor): array {
		$article = ($this->fetch)($article_url, true);
		$mime = strtolower($article['headers']['content-type'] ?? '');
		$content = $article['status'] === 200 && ($mime === '' || preg_match('~^(?:text/html|application/xhtml\+xml)(?:\s*;|$)~', $mime))
			? Article::inspect($article['body'], $article['url'], $expected_anchor)
			: null;
		if (!$content) {
			return array('status' => 'could_not_verify', 'article_http_status' => $article['status']);
		}

		$expected = ($this->fetch)($expected_url, false);
		$expected_key = self::destination_key($expected_url);
		$effective_key = self::available($expected) ? self::destination_key($expected['url']) : '';
		$checks = array();
		$matches = array();

		foreach ($content['links'] as $link) {
			$url = $link['url'];
			$key = self::destination_key($url);
			$match = $key === $expected_key ? 'direct' : '';
			$final_url = $match && $effective_key !== '' && $expected['url'] !== $expected_url ? $expected['url'] : '';
			$http_status = $match ? $expected['status'] : 0;
			$candidate_inconclusive = false;

			if ($match === '' && $effective_key !== '' && $key === $effective_key) {
				$match = 'resolved_destination';
				$final_url = $expected['url'];
				$http_status = $expected['status'];
			}
			if ($match === '' && $link['anchor_match'] && $key !== '' && $effective_key !== '') {
				if (!isset($checks[$url]) && count($checks) < 3) {
					$checks[$url] = ($this->fetch)($url, false);
				}
				if (isset($checks[$url])) {
					$checked = $checks[$url];
					$http_status = $checked['status'];
					$final_url = $checked['url'] !== $url ? $checked['url'] : '';
					$candidate_inconclusive = !self::available($checked);
					if (!$candidate_inconclusive && self::destination_key($checked['url']) === $effective_key) {
						$match = 'redirect';
					}
				} else {
					$candidate_inconclusive = true;
				}
			}
			if ($match === '' && !$link['anchor_match']) {
				continue;
			}

			$kind = match (true) {
				$match !== '' && ($expected_anchor === '' || $link['anchor_match']) => 'verified',
				$match !== '' => 'different_anchor',
				$candidate_inconclusive => 'destination_unconfirmed',
				default => 'wrong_destination',
			};
			$tokens = preg_split('/[\s,]+/', strtolower($link['rel']), -1, PREG_SPLIT_NO_EMPTY);
			$attributes = array_values(array_intersect(array('nofollow', 'sponsored', 'ugc'), $tokens));
			$matches[] = array(
				'kind' => $kind,
				'match' => $match,
				'anchor' => mb_substr($link['anchor'], 0, 300),
				'url' => $url,
				'href' => mb_substr($link['href'], 0, 2048),
				'final_url' => $final_url,
				'http_status' => $http_status,
				'attributes' => $attributes,
				'rel' => mb_substr($link['rel'], 0, 300),
				'context' => Article::context($link['context'], $link['anchor']),
			);
		}

		return array(
			'status' => 'checked',
			'article_url' => $article['url'],
			'expected' => array(
				'url' => $expected_url,
				'final_url' => $expected['url'],
				'http_status' => $expected['status'],
			),
			'placements' => $matches,
			'plain_text' => $content['plain_text'],
		);
	}

	private static function available(array $response): bool {
		return $response['status'] >= 200 && $response['status'] < 300;
	}
}
