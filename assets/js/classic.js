/**
 * The SEO box of the classic editor: search result preview, SEO analysis and readability analysis. It uses the same
 * analysis as the block editor (analysis.js). The content is rendered on the server (oryxseo/v1/render) 0.8 s after
 * the last change. On save, the two scores go into hidden fields of the box, and PHP saves them with the post.
 * Config: window.oryxseoConfig (includes/editor.php).
 *
 * @package OryxSEO
 */
(function (A, wp, cfg) {
	'use strict';
	const box = document.querySelector('.oryxseo-classic');
	if (!box || !A || !wp || !wp.apiFetch || !cfg) {
		return;
	}
	const __ = wp.i18n.__;
	const sprintf = wp.i18n.sprintf;
	const field = function (name) { return box.querySelector('[data-oryxseo-field="' + name + '"]'); };
	const LABEL = {
		good: __('Good', 'oryxseo'),
		ok: __('OK', 'oryxseo'),
		bad: __('Needs improvement', 'oryxseo'),
		na: __('Not available', 'oryxseo'),
		feedback: __('Note', 'oryxseo'),
	};
	const SHAPES = {
		good: '<circle cx="8" cy="8" r="7"/><path d="M4.5 8.2l2.3 2.3 4.7-4.9" fill="none" stroke="#fff" stroke-width="1.8"/>',
		ok: '<path d="M8 1l7 13H1z"/><path d="M8 5.5v4M8 11.2v1.2" stroke="#fff" stroke-width="1.6"/>',
		bad: '<rect x="1.5" y="1.5" width="13" height="13" rx="1"/><path d="M5 5l6 6M11 5l-6 6" stroke="#fff" stroke-width="1.8"/>',
		na: '<circle cx="8" cy="8" r="6.2" fill="none" stroke-width="1.6"/>',
	};
	let html = null;
	let previous = null;
	let scores = null;
	let timer = null;
	let counter = 0;

	function dot(rating) {
		const r = rating === 'feedback' ? 'na' : (SHAPES[rating] ? rating : 'na');
		const span = document.createElement('span');
		span.innerHTML = '<svg class="oryxseo-dot is-' + r + '" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false">' + SHAPES[r] + '</svg>';
		return span.firstChild;
	}

	function text(tag, value, className) {
		const node = document.createElement(tag);
		node.textContent = value;
		if (className) {
			node.className = className;
		}
		return node;
	}

	function content() {
		const editor = window.tinymce && window.tinymce.get('content');
		if (editor && !editor.isHidden()) {
			return editor.getContent();
		}
		const area = document.getElementById('content');
		return area ? area.value : '';
	}

	function postTitle() {
		const t = document.getElementById('title');
		return t ? t.value : '';
	}

	function slug() {
		const full = document.getElementById('editable-post-name-full');
		const input = document.getElementById('post_name');
		return (full && full.textContent) || (input && input.value) || '';
	}

	function resolved(plainText) {
		const vars = {
			title: postTitle(),
			sitename: cfg.siteName,
			sitedesc: cfg.siteDesc,
			excerpt: (document.getElementById('excerpt') || {}).value || String(plainText || '').slice(0, 155),
			pt_single: cfg.typeSingular,
			pt_plural: cfg.typePlural,
			parent_title: cfg.parentTitle,
			name: cfg.authorName,
			currentyear: String(new Date().getFullYear()),
			category: cfg.categories,
		};
		const titleTpl = field('title').value || cfg.template;
		return {
			title: A.replaceVars(titleTpl, vars, cfg.sep),
			titleForWidth: A.titleForWidth(titleTpl, vars, cfg.sep),
			description: A.replaceVars(field('description').value || cfg.descTemplate || '', vars, cfg.sep),
		};
	}

	function scoreLine(label, res) {
		const rating = res ? res.rating : 'na';
		const p = document.createElement('p');
		p.className = 'oryxseo-scoreline';
		p.appendChild(dot(rating));
		p.appendChild(text('span', label + ': '));
		p.appendChild(text('strong', LABEL[rating] || LABEL.na));
		if (res && res.score !== null && res.score !== undefined) {
			p.appendChild(text('span', ' (' + res.score + '/100)', 'oryxseo-muted'));
		}
		return p;
	}

	function results(target, list) {
		target.textContent = '';
		const groups = [['bad', __('Problems', 'oryxseo')], ['ok', __('Improvements', 'oryxseo')], ['feedback', __('Notes', 'oryxseo')], ['good', __('Good results', 'oryxseo')]];
		const wrap = document.createElement('div');
		wrap.className = 'oryxseo-results';
		groups.forEach(function (g) {
			const items = list.filter(function (r) { return r.rating === g[0]; });
			if (!items.length) {
				return;
			}
			wrap.appendChild(text('h4', g[1] + ' (' + items.length + ')', 'oryxseo-group'));
			const ul = document.createElement('ul');
			items.forEach(function (r) {
				const li = document.createElement('li');
				li.appendChild(dot(r.rating));
				const span = document.createElement('span');
				span.appendChild(text('span', LABEL[r.rating] + ': ', 'screen-reader-text'));
				span.appendChild(text('strong', r.title + ': '));
				span.appendChild(document.createTextNode(r.text));
				li.appendChild(span);
				ul.appendChild(li);
			});
			wrap.appendChild(ul);
		});
		target.appendChild(wrap);
	}

	function preview(r, plainText) {
		const serp = box.querySelector('[data-oryxseo-serp]');
		const url = (document.getElementById('sample-permalink') || {}).textContent || cfg.homeUrl;
		serp.textContent = '';
		const site = document.createElement('div');
		site.className = 'oryxseo-serp__site';
		site.appendChild(text('span', (cfg.siteName || 'W').charAt(0), 'oryxseo-serp__icon'));
		const names = document.createElement('span');
		names.appendChild(text('span', cfg.siteName, 'oryxseo-serp__name'));
		names.appendChild(text('span', String(url).replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '').split('/').join(' › '), 'oryxseo-serp__url'));
		site.appendChild(names);
		serp.appendChild(site);
		serp.appendChild(text('div', r.title, 'oryxseo-serp__title'));
		const desc = r.description || String(plainText || '').slice(0, 156);
		serp.appendChild(text('div', desc.length > 156 ? desc.slice(0, 156) + ' ...' : desc, 'oryxseo-serp__desc'));
		const width = A.titleWidth(r.title);
		const dlen = (r.description || '').length;
		box.querySelector('[data-oryxseo-lengths]').textContent = sprintf(/* translators: 1: title width in pixels, 2: number of characters. */ __('Title width: %1$d of 600 pixels. Description length: %2$d of 156 characters.', 'oryxseo'), width, dlen);
	}

	function analyse() {
		if (html === null) {
			return;
		}
		const parsed = A.parseHtml(html);
		const r = resolved(parsed.text);
		const cornerstone = !!(field('cornerstone') && field('cornerstone').checked);
		const base = {
			keyphrase: field('focuskw').value || '',
			synonyms: field('synonyms').value || '',
			title: r.title,
			titleForWidth: r.titleForWidth,
			description: r.description,
			slug: slug(),
			parsed: parsed,
			siteUrl: cfg.homeUrl,
			permalink: (document.getElementById('sample-permalink') || {}).textContent || cfg.homeUrl,
			isFrontPage: !!cfg.isFrontPage,
			cornerstone: cornerstone,
			previouslyUsed: previous,
		};
		const seo = A.analyzeSeo(base);
		const read = A.analyzeReadability({ parsed: parsed, cornerstone: cornerstone });
		scores = { seo: seo.score, readability: read.score };
		preview(r, parsed.text);
		const head = box.querySelector('[data-oryxseo-scores]');
		head.textContent = '';
		head.appendChild(scoreLine(__('SEO analysis', 'oryxseo'), seo));
		head.appendChild(scoreLine(__('Readability analysis', 'oryxseo'), read));
		results(box.querySelector('[data-oryxseo-seo]'), seo.results);
		results(box.querySelector('[data-oryxseo-readability]'), read.results);
		box.querySelector('[data-oryxseo-score="seo"]').value = scores.seo === null ? '' : String(scores.seo);
		box.querySelector('[data-oryxseo-score="readability"]').value = scores.readability === null ? '' : String(scores.readability);
	}

	function render() {
		const n = ++counter;
		const raw = content();
		wp.apiFetch({ path: '/oryxseo/v1/render', method: 'POST', data: { id: cfg.postId, content: raw } })
			.then(function (r) { if (n === counter) { html = r && typeof r.html === 'string' ? r.html : raw; analyse(); } })
			.catch(function () { if (n === counter) { html = raw; analyse(); } });
		const kw = (field('focuskw').value || '').trim();
		if (kw) {
			wp.apiFetch({ path: wp.url.addQueryArgs('/oryxseo/v1/keyphrase', { keyphrase: kw, exclude_id: cfg.postId }) })
				.then(function (r) { previous = r; analyse(); })
				.catch(function () { previous = null; });
		} else {
			previous = null;
		}
	}

	function later() {
		clearTimeout(timer);
		timer = setTimeout(render, 800);
	}

	box.addEventListener('input', later);
	box.addEventListener('change', later);
	['title', 'content', 'excerpt'].forEach(function (id) {
		const node = document.getElementById(id);
		if (node) {
			node.addEventListener('input', later);
		}
	});
	document.addEventListener('tinymce-editor-init', function (event, editor) {
		if (editor && editor.on) {
			editor.on('keyup change', later);
		}
	});
	if (window.jQuery) {
		window.jQuery(document).on('tinymce-editor-init', function (event, editor) {
			if (editor && editor.id === 'content') {
				editor.on('keyup change', later);
			}
		});
	}
	render();
}(window.oryxseoAnalysis, window.wp, window.oryxseoConfig));
