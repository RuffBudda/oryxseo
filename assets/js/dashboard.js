/**
 * SEO dashboard: "Analyse all content". The analysis itself is analysis.js, the same file that the editor panel uses,
 * so the scores are the same as after a save in the editor.
 * For each item: GET oryxseo/v1/bulk/<id> (rendered HTML, resolved SEO title and description, keyphrase, ...),
 * analyse in the browser, POST oryxseo/v1/scores. One item at a time. Cancel stops after the current item.
 * A new run takes only the items that have no scores, or scores from older rules (SCORE_VERSION in analysis.js).
 *
 * @package OryxSEO
 */
(function (A, wp) {
	'use strict';
	const box = document.querySelector('[data-oryxseo-analyse]');
	if (!box || !A || !wp || !wp.apiFetch) {
		return;
	}
	const __ = wp.i18n.__;
	const sprintf = wp.i18n.sprintf;
	const apiFetch = wp.apiFetch;
	const start = box.querySelector('[data-start]');
	const cancel = box.querySelector('[data-cancel]');
	const all = box.querySelector('[data-all]');
	const bar = box.querySelector('progress');
	const status = box.querySelector('[data-status]');
	const summary = box.querySelector('[data-summary]');
	const home = box.getAttribute('data-home') || '/';
	let stop = false;

	function say(text) {
		status.textContent = text;
	}

	function analyse(input) {
		const parsed = A.parseHtml(input.html || '');
		const base = {
			keyphrase: input.keyphrase || '',
			synonyms: input.synonyms || '',
			title: input.title || '',
			titleForWidth: typeof input.titleForWidth === 'string' ? input.titleForWidth : (input.title || ''),
			description: input.description || '',
			slug: input.slug || '',
			parsed: parsed,
			siteUrl: home,
			permalink: input.permalink || home,
			isFrontPage: !!input.isFrontPage,
			cornerstone: !!input.cornerstone,
			previouslyUsed: input.previouslyUsed || null,
		};
		return { seo: A.analyzeSeo(base).score, readability: A.analyzeReadability({ parsed: parsed, cornerstone: !!input.cornerstone }).score };
	}

	async function run() {
		stop = false;
		start.disabled = true;
		all.disabled = true;
		cancel.hidden = false;
		cancel.disabled = false;
		say(__('Finding the items ...', 'oryxseo'));
		let list;
		try {
			list = await apiFetch({ path: '/oryxseo/v1/bulk' + (all.checked ? '?all=1' : '') });
		} catch (e) {
			say(sprintf(/* translators: %s: error message. */ __('The list of items did not load: %s.', 'oryxseo'), e && e.message ? e.message : __('unknown error', 'oryxseo')));
			finish();
			return;
		}
		const ids = list.ids || [];
		bar.max = Math.max(1, ids.length);
		bar.value = 0;
		bar.hidden = false;
		let done = 0;
		let failed = 0;
		for (let i = 0; i < ids.length; i++) {
			if (stop) {
				break;
			}
			say(sprintf(/* translators: 1: item number, 2: number of items. */ __('Analysing item %1$d of %2$d ...', 'oryxseo'), i + 1, ids.length));
			try {
				const input = await apiFetch({ path: '/oryxseo/v1/bulk/' + ids[i] });
				const scores = analyse(input);
				await apiFetch({ path: '/oryxseo/v1/scores', method: 'POST', data: { id: ids[i], seo: scores.seo, readability: scores.readability, version: A.SCORE_VERSION } });
				done++;
			} catch (e) {
				failed++;
			}
			bar.value = i + 1;
		}
		const left = ids.length - done - failed;
		let text = (stop ? __('Stopped.', 'oryxseo') : __('Done.', 'oryxseo')) + ' ' + sprintf(/* translators: 1: number analysed, 2: number of items. */ __('%1$d of %2$d items analysed.', 'oryxseo'), done, ids.length);
		if (failed) {
			text += ' ' + sprintf(/* translators: %d: number of items. */ __('%d failed.', 'oryxseo'), failed);
		}
		if (left > 0) {
			text += ' ' + sprintf(/* translators: %d: number of items. */ __('%d not done: select "Analyse all content" again to continue.', 'oryxseo'), left);
		}
		say(text);
		if (done) {
			const reload = document.createElement('button');
			reload.type = 'button';
			reload.className = 'button oryxseo-action';
			reload.textContent = __('Show the new scores', 'oryxseo');
			reload.addEventListener('click', function () { window.location.reload(); });
			status.appendChild(document.createTextNode(' '));
			status.appendChild(reload);
		}
		if (summary && !stop && !failed && !all.checked) {
			summary.textContent = __('All items have scores from the current rules.', 'oryxseo');
		}
		finish();
	}

	function finish() {
		start.disabled = false;
		all.disabled = false;
		cancel.hidden = true;
	}

	start.addEventListener('click', run);
	cancel.addEventListener('click', function () {
		stop = true;
		cancel.disabled = true;
		say(__('Stopping after the current item ...', 'oryxseo'));
	});
}(window.oryxseoAnalysis, window.wp));
