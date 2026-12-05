(() => {
	'use strict';

	const labels = {
		verified: 'Verified',
		different_anchor: 'Correct destination, different anchor',
		wrong_destination: 'Correct anchor, wrong destination',
		destination_unconfirmed: 'Correct anchor, destination could not be verified',
	};

	function element(tag, text = '', className = '') {
		const node = document.createElement(tag);
		node.textContent = text;
		node.className = className;
		return node;
	}

	function webLink(url) {
		try {
			const parsed = new URL(url);
			if (['http:', 'https:'].includes(parsed.protocol) && !parsed.username && !parsed.password) {
				const link = element('a', url);
				link.href = url;
				return link;
			}
		} catch {
			// Unavailable URLs are shown as plain text.
		}
		return document.createTextNode(url || 'Unavailable');
	}

	function field(list, name, value) {
		list.append(element('dt', name));
		const detail = element('dd');
		detail.append(value);
		list.append(detail);
	}

	function card(placement, anchorSupplied) {
		const article = element('article', '', 'bpv-card');
		const status = placement.kind === 'verified' && anchorSupplied ? 'Anchor and destination verified' : labels[placement.kind];
		article.append(element('h3', status));
		if (placement.match === 'redirect') article.append(element('p', 'Reaches the expected page via a redirect.', 'bpv-note'));
		if (placement.match === 'resolved_destination') article.append(element('p', 'Links directly to the final page reached by the expected URL.', 'bpv-note'));
		const fields = element('dl');
		field(fields, 'Actual anchor text', placement.anchor || 'No visible anchor text');
		field(fields, 'Published destination URL', placement.url ? webLink(placement.url) : placement.href);
		if (placement.final_url && placement.final_url !== placement.url) field(fields, 'Final URL', webLink(placement.final_url));
		if (placement.http_status) field(fields, 'Destination HTTP status', String(placement.http_status));
		const attributeLabels = { nofollow: 'Nofollow', sponsored: 'Sponsored', ugc: 'UGC' };
		field(fields, 'Link attributes', placement.attributes.length
			? placement.attributes.map(value => attributeLabels[value]).join(' · ') : 'Follow (default)');
		if (placement.rel) field(fields, 'Published rel value', element('code', placement.rel));
		article.append(fields);
		if (placement.context) article.append(element('blockquote', placement.context));
		return article;
	}

	function render(output, data, anchorSupplied) {
		output.hidden = false;
		if (data.status === 'could_not_verify') {
			output.replaceChildren(
				element('h2', 'Could not verify'),
				element('p', 'The verifier could not read the article body.' + (data.article_http_status ? ' The article returned HTTP ' + data.article_http_status + '.' : ''))
			);
			return;
		}
		output.replaceChildren(element('h2', 'Placement results'));
		const { expected, placements } = data;
		const destination = element('p', '', 'bpv-note');
		const reached = expected.http_status >= 200 && expected.http_status < 300;
		destination.append(reached ? 'Expected destination is reachable' : 'Expected destination could not be loaded',
			expected.http_status ? ' (HTTP ' + expected.http_status + '). ' : '. ');
		if (expected.final_url && expected.final_url !== expected.url) {
			destination.append('Final URL ', webLink(expected.final_url));
		}
		output.append(destination);
		if (!placements.length && !data.plain_text) {
			output.append(element('p', 'No matching placement found in the article body.'));
		}
		for (const placement of placements) output.append(card(placement, anchorSupplied));
		if (data.plain_text) {
			const plain = element('article', '', 'bpv-card');
			plain.append(element('h3', 'Keyword found as plain text'), element('blockquote', data.plain_text));
			output.append(plain);
		}
	}

	for (const root of document.querySelectorAll('[data-bpv]')) {
		const form = root.querySelector('form');
		const button = form.querySelector('button');
		const feedback = root.querySelector('[data-feedback]');
		const output = root.querySelector('[data-report]');

		form.addEventListener('submit', async event => {
			event.preventDefault();
			const input = Object.fromEntries(new FormData(form));
			const headers = { 'Content-Type': 'application/json' };
			if (root.dataset.nonce) headers['X-WP-Nonce'] = root.dataset.nonce;
			feedback.textContent = 'Checking the article and destination…';
			output.hidden = true;
			button.disabled = true;

			try {
				const response = await fetch(root.dataset.endpoint, {
					method: 'POST',
					credentials: 'same-origin',
					cache: 'no-store',
					headers,
					body: JSON.stringify(input),
					signal: AbortSignal.timeout(22000),
				});
				const data = await response.json().catch(() => ({}));
				if (!response.ok) throw new Error(data.message || 'The check could not be completed. Please try again.');
				render(output, data, Boolean(input.anchor.trim()));
				feedback.textContent = data.status === 'checked' ? 'Check complete.' : 'Could not verify the placement.';
			} catch (error) {
				feedback.textContent = error.name === 'TimeoutError' ? 'The check timed out. Please try again.' : error.message;
			} finally {
				button.disabled = false;
			}
		});
	}
})();
