<?php
namespace Alok\BacklinkVerifier;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

final class Article {
	private const BLOCKS = array('p', 'li', 'blockquote', 'td', 'th', 'figcaption', 'div', 'section', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6');

	public static function inspect(string $html, string $page_url, string $expected_anchor): ?array {
		if (!preg_match('/<(?:html|body|article|main|div|p)\b/i', $html)) {
			return null;
		}
		$document = new DOMDocument();
		if (!@$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
			return null;
		}
		$xpath = new DOMXPath($document);
		$base = $xpath->query('(//head/base[@href])[1]')->item(0);
		$base_url = $base ? Public_Web::resolve($page_url, $base->getAttribute('href')) : '';
		$excluded = '//script|//style|//noscript|//template|//nav|//footer|//aside|//form|//header[not(ancestor::article)]' .
			'|//*[@hidden or @aria-hidden="true" or @role="navigation" or @role="complementary" or @role="contentinfo"]' .
			'|//*[contains(concat(" ",normalize-space(@class)," ")," comments-area ") or @id="comments"]';
		foreach ($xpath->query($excluded) as $node) {
			$node->parentNode->removeChild($node);
		}

		$root = self::main_content($xpath);
		if (!$root) {
			return null;
		}

		$nodes = $xpath->query('.//a[@href]', $root);
		if ($nodes->length > 7000) {
			return null;
		}
		$links = array();
		foreach ($nodes as $link) {
			$href = trim($link->getAttribute('href'));
			$url = Public_Web::resolve($base_url ?: $page_url, $href);
			$anchor = self::text($link->textContent);
			if ($anchor === '') {
				$alts = array();
				foreach ($xpath->query('.//img[@alt]', $link) as $image) {
					$alts[] = $image->getAttribute('alt');
				}
				$anchor = self::text(implode(' ', $alts));
			}
			$anchor_match = $expected_anchor !== '' && mb_convert_case($anchor, MB_CASE_FOLD) === mb_convert_case($expected_anchor, MB_CASE_FOLD);
			if (!$url && (!$anchor_match || !preg_match('/^(?:https?:|\/\/)/i', $href))) {
				continue;
			}
			$links[] = array(
				'anchor' => $anchor,
				'anchor_match' => $anchor_match,
				'url' => $url,
				'href' => $href,
				'rel' => self::text($link->getAttribute('rel')),
				'context' => $link,
			);
		}

		return array(
			'links' => $links,
			'plain_text' => $expected_anchor !== '' ? self::plain_text_match($root, $expected_anchor) : '',
		);
	}

	private static function main_content(DOMXPath $xpath): ?DOMElement {
		$classes = 'concat(" ",normalize-space(@class)," ")';
		$selectors = array(
			'//*[@itemprop="articleBody"]' .
				'|//*[contains(' . $classes . '," entry-content ") or contains(' . $classes . '," post-content ") or contains(' . $classes . '," td-post-content ")]',
			'//article',
			'//main|//*[@role="main"]',
		);
		foreach ($selectors as $selector) {
			$largest = null;
			$length = 0;
			foreach ($xpath->query($selector) as $candidate) {
				$size = strlen(self::text($candidate->textContent));
				if ($size > $length && $xpath->query('.//p|.//li|.//blockquote|.//a[@href]', $candidate)->length > 0) {
					$largest = $candidate;
					$length = $size;
				}
			}
			if ($largest) {
				return $largest;
			}
		}
		return null;
	}

	public static function text(string $value): string {
		return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
	}

	private static function plain_text_match(DOMElement $root, string $anchor): string {
		$blocks = explode("\n", self::unlinked_text($root));
		$pattern = '~(?<![\p{L}\p{N}])' . preg_quote($anchor, '~') . '(?![\p{L}\p{N}])~iu';
		foreach ($blocks as $block) {
			$block = self::text($block);
			if (preg_match($pattern, $block)) {
				return self::sentence($block, $anchor);
			}
		}
		return '';
	}

	private static function unlinked_text(DOMNode $node): string {
		if ($node instanceof DOMElement && $node->tagName === 'a' && $node->hasAttribute('href')) {
			return "\n";
		}
		if ($node->nodeType === XML_TEXT_NODE) {
			return str_replace(array("\r", "\n"), ' ', $node->nodeValue);
		}
		$value = '';
		foreach ($node->childNodes as $child) {
			$value .= self::unlinked_text($child);
		}
		if ($node instanceof DOMElement && (in_array($node->tagName, self::BLOCKS, true) || $node->tagName === 'br')) {
			return "\n" . $value . "\n";
		}
		return $value;
	}

	public static function context(DOMElement $link, string $anchor): string {
		for ($parent = $link->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
			if (in_array($parent->tagName, self::BLOCKS, true)) {
				return self::sentence(self::text($parent->textContent), $anchor);
			}
			if (in_array($parent->tagName, array('article', 'main', 'body'), true)) {
				break;
			}
		}
		return '';
	}

	private static function sentence(string $text, string $anchor): string {
		if ($anchor !== '') {
			foreach (preg_split('/(?<=[.!?。！？])\s+/u', $text) as $sentence) {
				if (mb_stripos($sentence, $anchor) !== false) {
					$text = $sentence;
					break;
				}
			}
		}
		$match = $anchor !== '' ? mb_stripos($text, $anchor) : 0;
		$start = max(0, (int) $match - 115);
		return ($start ? '…' : '') . mb_substr($text, $start, 400) . (mb_strlen($text) > $start + 400 ? '…' : '');
	}
}
