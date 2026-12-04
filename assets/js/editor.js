/**
 * OryxSEO panel for the block editor (no build step: plain JS on the wp.* globals, no JSX).
 * - Sidebar "SEO" with the tabs SEO, Readability and Social, and a summary panel in the post settings.
 * - The analysis (analysis.js) runs in the browser on the rendered post content, 0.8 s after the last change.
 * - The SEO fields are post meta (oryxseo_*): they save with the post. The two scores save to the REST route
 *   oryxseo/v1/scores after each successful save, so a score never makes the post "dirty". They carry the rules
 *   version (SCORE_VERSION); scores of an older version are computed again and saved when the post opens.
 * Config: window.oryxseoConfig (includes/editor.php).
 *
 * @package OryxSEO
 */
(function (wp, A, cfg) {
	'use strict';
	if (!wp || !wp.plugins || !A || !cfg) {
		return;
	}
	const __ = wp.i18n.__;
	const _n = wp.i18n._n;
	const sprintf = wp.i18n.sprintf;
	const el = wp.element.createElement;
	const Fragment = wp.element.Fragment;
	const useState = wp.element.useState;
	const useEffect = wp.element.useEffect;
	const useRef = wp.element.useRef;
	const useSelect = wp.data.useSelect;
	const useDispatch = wp.data.useDispatch;
	const C = wp.components;
	const pkg = Object.assign({}, wp.editPost || {}, wp.editor || {});
	const PluginSidebar = pkg.PluginSidebar;
	const PluginSidebarMoreMenuItem = pkg.PluginSidebarMoreMenuItem;
	/* The oryx head of the admin menu (includes/dashboard.php), in the colour of the editor toolbar. */
	const ICON = el('svg', { xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 20 20', width: 24, height: 24, 'aria-hidden': true, focusable: false },
		el('path', { fill: 'currentColor', d: 'M4.1.2L8.5 8.3h3L15.9.2l.4.2-3.6 8.5c.3.2.5.5.7.8 1-.5 2.3-.9 3.3-.9.2 0 .3.3.1.4-.8.8-2 1.6-3.2 2.1l-1.2 6.6c-.2 1.2-1.4 1.9-2.4 1.9s-2.2-.7-2.4-1.9L6.4 11.3C5.2 10.8 4 10 3.2 9.2c-.2-.1-.1-.4.1-.4 1 0 2.3.4 3.3.9.2-.3.4-.6.7-.8L3.7.4l.4-.2z' }));
	const PluginDocumentSettingPanel = pkg.PluginDocumentSettingPanel;
	const MediaUpload = wp.blockEditor && wp.blockEditor.MediaUpload;
	const MediaUploadCheck = (wp.blockEditor && wp.blockEditor.MediaUploadCheck) || Fragment;
	const apiFetch = wp.apiFetch;
	const SIDEBAR = 'oryxseo/oryxseo-sidebar';
	const LABEL = {
		good: __('Good', 'oryxseo'),
		ok: __('OK', 'oryxseo'),
		bad: __('Needs improvement', 'oryxseo'),
		na: __('Not available', 'oryxseo'),
		feedback: __('Note', 'oryxseo'),
	};
	const META = 'oryxseo_';
	const locale = cfg.locale || undefined;

	/* ------------------------------------------------------------ store */

	const STORE = 'oryxseo/editor';
	if (!wp.data.select(STORE)) {
		wp.data.register(wp.data.createReduxStore(STORE, {
			reducer: function (state, action) {
				state = state || { html: null, seo: null, readability: null, related: [], prominent: [], previous: null, rendered: false };
				return action.type === 'SET' ? Object.assign({}, state, action.values) : state;
			},
			actions: { set: function (values) { return { type: 'SET', values: values }; } },
			selectors: { all: function (state) { return state; } },
		}));
	}

	/* ----------------------------------------------------------- helpers */

	function useDebounced(value, ms) {
		const pair = useState(value);
		useEffect(function () {
			const t = setTimeout(function () { pair[1](value); }, ms);
			return function () { clearTimeout(t); };
		}, [value, ms]);
		return pair[0];
	}

	function parseRelated(json) {
		try {
			const list = JSON.parse(json || '[]');
			return Array.isArray(list) ? list.slice(0, 4).map(function (r) { return { keyphrase: String(r.keyphrase || ''), synonyms: String(r.synonyms || '') }; }) : [];
		} catch (e) {
			return [];
		}
	}

	function truncateToWidth(text, px) {
		if (A.titleWidth(text) <= px) {
			return text;
		}
		let s = text;
		while (s && A.titleWidth(s + ' ...') > px) {
			s = s.slice(0, -1);
		}
		return s.trim() + ' ...';
	}

	function truncateChars(text, n) {
		return text.length <= n ? text : text.slice(0, n).replace(/\s+\S*$/, '') + ' ...';
	}

	function formatDate(value, month) {
		try {
			return new Date(value).toLocaleDateString(locale, { day: 'numeric', month: month, year: 'numeric' });
		} catch (e) {
			return '';
		}
	}

	/** Values of the post as edited now. */
	function usePostValues() {
		return useSelect(function (select) {
			const ed = select('core/editor');
			const meta = ed.getEditedPostAttribute('meta') || {};
			const title = ed.getEditedPostAttribute('title') || '';
			const slug = ed.getEditedPostAttribute('slug') || (wp.url && wp.url.cleanForSlug ? wp.url.cleanForSlug(title) : '');
			return {
				id: ed.getCurrentPostId(),
				meta: meta,
				title: title,
				slug: slug,
				excerpt: ed.getEditedPostAttribute('excerpt') || '',
				date: ed.getEditedPostAttribute('date'),
				link: ed.getPermalink ? ed.getPermalink() : '',
				parts: ed.getPermalinkParts ? ed.getPermalinkParts() : null,
				featured: ed.getEditedPostAttribute('featured_media') || 0,
			};
		}, []);
	}

	/** Title and description as search engines show them (variables replaced). */
	function resolved(post, plainText) {
		const m = post.meta;
		const vars = {
			title: post.title,
			sitename: cfg.siteName,
			sitedesc: cfg.siteDesc,
			excerpt: post.excerpt || truncateChars(plainText || '', 155),
			pt_single: cfg.typeSingular,
			pt_plural: cfg.typePlural,
			parent_title: cfg.parentTitle,
			name: cfg.authorName,
			currentyear: String(new Date().getFullYear()),
			currentmonth: new Date().toLocaleString(locale, { month: 'long' }),
			date: post.date ? formatDate(post.date, 'long') : '',
			category: cfg.categories,
		};
		return {
			title: A.replaceVars(m[META + 'title'] || cfg.template, vars, cfg.sep),
			titleForWidth: A.titleForWidth(m[META + 'title'] || cfg.template, vars, cfg.sep),
			description: A.replaceVars(m[META + 'description'] || cfg.descTemplate || '', vars, cfg.sep),
			vars: vars,
		};
	}

	/* ----------------------------------------------- analysis runner (headless) */

	function Runner() {
		const post = usePostValues();
		const content = useSelect(function (select) { return select('core/editor').getEditedPostContent(); }, []);
		const set = useDispatch(STORE).set;
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const debouncedContent = useDebounced(content, 800);
		const counter = useRef(0);

		// Render the blocks on the server (dynamic blocks included). Fall back to the saved block HTML.
		useEffect(function () {
			const n = ++counter.current;
			apiFetch({ path: '/oryxseo/v1/render', method: 'POST', data: { id: post.id, content: debouncedContent } })
				.then(function (r) {
					if (n === counter.current) {
						set({ html: r && typeof r.html === 'string' ? r.html : debouncedContent, rendered: true });
					}
				})
				.catch(function () {
					if (n === counter.current) {
						set({ html: debouncedContent, rendered: false });
					}
				});
		}, [debouncedContent]);

		const m = post.meta;
		const keyphrase = (m[META + 'focuskw'] || '').trim();
		const debouncedKeyphrase = useDebounced(keyphrase, 700);

		// Previously used keyphrase.
		useEffect(function () {
			if (!debouncedKeyphrase) {
				set({ previous: null });
				return;
			}
			apiFetch({ path: wp.url.addQueryArgs('/oryxseo/v1/keyphrase', { keyphrase: debouncedKeyphrase, exclude_id: post.id }) })
				.then(function (r) { set({ previous: r }); })
				.catch(function () { set({ previous: null }); });
		}, [debouncedKeyphrase]);

		// The analysis itself.
		const inputs = useDebounced(JSON.stringify([state.html, m[META + 'focuskw'], m[META + 'synonyms'], m[META + 'related'], m[META + 'title'],
			m[META + 'description'], m[META + 'cornerstone'], post.title, post.slug, post.excerpt, post.link, state.previous]), 250);
		useEffect(function () {
			if (state.html === null) {
				return;
			}
			const parsed = A.parseHtml(state.html);
			const r = resolved(post, parsed.text);
			const base = {
				keyphrase: m[META + 'focuskw'] || '',
				synonyms: m[META + 'synonyms'] || '',
				title: r.title,
				titleForWidth: r.titleForWidth,
				description: r.description,
				slug: post.slug,
				parsed: parsed,
				siteUrl: cfg.homeUrl,
				permalink: post.link || cfg.homeUrl,
				isFrontPage: !!cfg.isFrontPage,
				cornerstone: !!m[META + 'cornerstone'],
				previouslyUsed: state.previous,
			};
			set({
				seo: A.analyzeSeo(base),
				readability: A.analyzeReadability({ parsed: parsed, cornerstone: !!m[META + 'cornerstone'] }),
				related: parseRelated(m[META + 'related']).map(function (rel) { return A.analyzeRelated(base, rel); }),
				prominent: A.prominentWords(parsed.text, 20),
				plainText: parsed.text,
				links: parsed.links,
			});
		}, [inputs]);

		// Save the scores after each successful save, and once when the post has no score yet or its scores were
		// computed with older rules (cfg.hasScore is false then).
		const scoresRef = useRef(null);
		scoresRef.current = state.seo && state.readability ? { seo: state.seo.score, readability: state.readability.score } : null;
		const saveScores = function () {
			if (!scoresRef.current) {
				return;
			}
			apiFetch({ path: '/oryxseo/v1/scores', method: 'POST', data: { id: post.id, seo: scoresRef.current.seo, readability: scoresRef.current.readability, version: A.SCORE_VERSION } }).catch(function () {});
		};
		const first = useRef(!cfg.hasScore);
		useEffect(function () {
			if (first.current && scoresRef.current && state.rendered) {
				first.current = false;
				saveScores();
			}
		}, [state.seo, state.readability]);
		const saving = useSelect(function (select) {
			const ed = select('core/editor');
			return ed.isSavingPost() && !ed.isAutosavingPost();
		}, []);
		const wasSaving = useRef(false);
		useEffect(function () {
			if (wasSaving.current && !saving && wp.data.select('core/editor').didPostSaveRequestSucceed()) {
				saveScores();
			}
			wasSaving.current = saving;
		}, [saving]);
		return null;
	}

	/* -------------------------------------------------------------- UI bits */

	/** Score icon: colour and shape (circle with a tick, triangle with "!", square with "x"). A text label is next to it. */
	function Dot(props) {
		const r = props.rating === 'feedback' ? 'na' : (props.rating || 'na');
		const shapes = {
			good: [el('circle', { key: 'c', cx: 8, cy: 8, r: 7 }), el('path', { key: 'p', d: 'M4.5 8.2l2.3 2.3 4.7-4.9', fill: 'none', stroke: '#fff', strokeWidth: 1.8 })],
			ok: [el('path', { key: 'c', d: 'M8 1l7 13H1z' }), el('path', { key: 'p', d: 'M8 5.5v4M8 11.2v1.2', stroke: '#fff', strokeWidth: 1.6 })],
			bad: [el('rect', { key: 'c', x: 1.5, y: 1.5, width: 13, height: 13, rx: 1 }), el('path', { key: 'p', d: 'M5 5l6 6M11 5l-6 6', stroke: '#fff', strokeWidth: 1.8 })],
			na: [el('circle', { key: 'c', cx: 8, cy: 8, r: 6.2, fill: 'none', strokeWidth: 1.6 })],
		};
		return el('svg', { className: 'oryxseo-dot is-' + r, viewBox: '0 0 16 16', width: 16, height: 16, 'aria-hidden': true, focusable: false }, shapes[r] || shapes.na);
	}

	function ScoreLine(props) {
		const rating = props.result ? props.result.rating : 'na';
		return el('p', { className: 'oryxseo-scoreline' }, el(Dot, { rating: rating }), el('span', null, props.label + ': '), el('strong', null, LABEL[rating] || LABEL.na),
			props.result && props.result.score !== null && props.result.score !== undefined ? el('span', { className: 'oryxseo-muted' }, ' (' + props.result.score + '/100)') : null);
	}

	function Results(props) {
		const results = props.results || [];
		const groups = [['bad', __('Problems', 'oryxseo')], ['ok', __('Improvements', 'oryxseo')], ['feedback', __('Notes', 'oryxseo')], ['good', __('Good results', 'oryxseo')]];
		if (!results.length) {
			return el('p', { className: 'oryxseo-muted' }, props.empty || __('The analysis starts when the content loads.', 'oryxseo'));
		}
		return el('div', { className: 'oryxseo-results' }, groups.map(function (g) {
			const list = results.filter(function (r) { return r.rating === g[0]; });
			if (!list.length) {
				return null;
			}
			return el(Fragment, { key: g[0] },
				el('h3', { className: 'oryxseo-group' }, g[1] + ' (' + list.length + ')'),
				el('ul', null, list.map(function (r) {
					return el('li', { key: r.id }, el(Dot, { rating: r.rating }),
						el('span', null, el('span', { className: 'screen-reader-text' }, LABEL[r.rating] + ': '), el('strong', null, r.title + ': '), r.text));
				})));
		}));
	}

	/** A length bar with its value as text (the colour is not the only signal). */
	function Bar(props) {
		const pct = Math.max(0, Math.min(100, Math.round(props.value / props.max * 100)));
		const rating = props.value === 0 ? 'bad' : (props.value < props.min || props.value > props.max ? 'ok' : 'good');
		return el('div', { className: 'oryxseo-bar-wrap' },
			el('div', { className: 'oryxseo-bar', 'aria-hidden': true },
				el('span', { className: 'is-' + rating, style: { width: pct + '%' } })),
			el('p', { className: 'oryxseo-muted' }, el(Dot, { rating: rating }), ' ' + props.label));
	}

	function MetaText(props) {
		const editPost = useDispatch('core/editor').editPost;
		const post = usePostValues();
		const value = post.meta[META + props.name];
		const Control = props.textarea ? C.TextareaControl : C.TextControl;
		return el(Control, {
			label: props.label,
			help: props.help,
			value: value === undefined || value === null ? '' : String(value),
			placeholder: props.placeholder,
			type: props.type,
			rows: props.textarea ? 3 : undefined,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: !props.textarea,
			onChange: function (v) {
				const meta = {};
				meta[META + props.name] = v;
				editPost({ meta: meta });
			},
		});
	}

	function setMeta(editPost, name, value) {
		const meta = {};
		meta[META + name] = value;
		editPost({ meta: meta });
	}

	/* ---------------------------------------------------------- search preview */

	function SearchPreview() {
		const post = usePostValues();
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const editPost = useDispatch('core/editor').editPost;
		const mode = useState('desktop');
		const r = resolved(post, state.plainText || '');
		const url = post.parts && post.parts.prefix ? post.parts.prefix + (post.slug || post.parts.postName || '') + (post.parts.suffix || '') : (post.link || cfg.homeUrl);
		const crumbs = url.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '').split('/');
		const desc = r.description || truncateChars(state.plainText || '', 156);
		const width = A.titleWidth(r.title);
		const dlen = (r.description || '').length;
		const date = cfg.showDate && post.date ? formatDate(post.date, 'short') + ' — ' : '';
		return el('div', { className: 'oryxseo-google' },
			el(C.RadioControl, {
				label: __('Preview as:', 'oryxseo'),
				className: 'oryxseo-inline-radio',
				selected: mode[0],
				options: [{ label: __('Mobile result', 'oryxseo'), value: 'mobile' }, { label: __('Desktop result', 'oryxseo'), value: 'desktop' }],
				onChange: mode[1],
			}),
			el('div', { className: 'oryxseo-serp is-' + mode[0], role: 'group', 'aria-label': __('Search result preview', 'oryxseo') },
				el('div', { className: 'oryxseo-serp__site' },
					el('span', { className: 'oryxseo-serp__icon', 'aria-hidden': true }, (cfg.siteName || 'W').charAt(0)),
					el('span', null, el('span', { className: 'oryxseo-serp__name' }, cfg.siteName), el('span', { className: 'oryxseo-serp__url' }, crumbs.join(' › ')))),
				el('div', { className: 'oryxseo-serp__title' }, mode[0] === 'desktop' ? truncateToWidth(r.title, 600) : r.title),
				el('div', { className: 'oryxseo-serp__desc' }, date ? el('span', { className: 'oryxseo-muted' }, date) : null, truncateChars(desc, mode[0] === 'desktop' ? 156 : 120))),
			!r.description ? el('p', { className: 'oryxseo-muted' }, __('No meta description: search engines show text from the page.', 'oryxseo')) : null,
			el(MetaText, { name: 'title', label: __('SEO title', 'oryxseo'), placeholder: cfg.template, help: __('Variables: %%title%%, %%sep%%, %%sitename%%, %%page%% and more (SEO → Settings). Empty: the template of the content type.', 'oryxseo') }),
			el(Bar, { value: width, min: 400, max: 600, label: sprintf(/* translators: %d: width in pixels. */ __('Title width: %d of 600 pixels', 'oryxseo'), width) }),
			el(C.TextControl, {
				label: __('Slug', 'oryxseo'),
				value: post.slug,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				onChange: function (v) { editPost({ slug: v }); },
				help: __('The last part of the URL. When you change it on a published item, the old URL redirects to the new one.', 'oryxseo'),
			}),
			el(MetaText, { name: 'description', label: __('Meta description', 'oryxseo'), textarea: true, placeholder: cfg.descTemplate || __('Write a description of 120 to 156 characters.', 'oryxseo') }),
			el(Bar, { value: dlen, min: 121, max: 156, label: sprintf(/* translators: %d: number of characters. */ __('Description length: %d of 156 characters', 'oryxseo'), dlen) }));
	}

	/* ---------------------------------------------------- related keyphrases */

	function RelatedKeyphrases() {
		const post = usePostValues();
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const editPost = useDispatch('core/editor').editPost;
		const list = parseRelated(post.meta[META + 'related']);
		const save = function (next) {
			setMeta(editPost, 'related', next.length ? JSON.stringify(next) : '');
		};
		return el('div', null,
			el('p', { className: 'oryxseo-muted' }, __('Up to 4 other phrases this item can rank for. Each one gets a short analysis.', 'oryxseo')),
			list.map(function (row, i) {
				const res = state.related[i];
				return el('div', { key: i, className: 'oryxseo-related' },
					el(C.TextControl, { label: sprintf(/* translators: %d: number of the related keyphrase. */ __('Related keyphrase %d', 'oryxseo'), i + 1), value: row.keyphrase, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
						onChange: function (v) { const n = list.slice(); n[i] = Object.assign({}, row, { keyphrase: v }); save(n); } }),
					el(C.TextControl, { label: __('Synonyms (separate them with commas)', 'oryxseo'), value: row.synonyms, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
						onChange: function (v) { const n = list.slice(); n[i] = Object.assign({}, row, { synonyms: v }); save(n); } }),
					res ? el(ScoreLine, { label: __('Analysis', 'oryxseo'), result: res }) : null,
					res ? el(Results, { results: res.results }) : null,
					el(C.Button, { variant: 'secondary', isDestructive: true, onClick: function () { const n = list.slice(); n.splice(i, 1); save(n); } }, __('Remove', 'oryxseo')));
			}),
			el(C.Button, { variant: 'secondary', disabled: list.length >= 4, onClick: function () { save(list.concat([{ keyphrase: '', synonyms: '' }])); } },
				list.length >= 4 ? __('Maximum of 4 related keyphrases', 'oryxseo') : __('Add related keyphrase', 'oryxseo')));
	}

	/* ----------------------------------------------------------- advanced */

	function Advanced() {
		const post = usePostValues();
		const editPost = useDispatch('core/editor').editPost;
		const m = post.meta;
		const adv = String(m[META + 'robots_adv'] || '').split(',').filter(Boolean);
		const toggleAdv = function (flag, on) {
			const next = adv.filter(function (x) { return x !== flag; });
			if (on) {
				next.push(flag);
			}
			setMeta(editPost, 'robots_adv', next.join(','));
		};
		const bc = el(MetaText, { name: 'bctitle', label: __('Breadcrumbs title', 'oryxseo'), placeholder: post.title });
		if (!cfg.canAdvanced) {
			return el('div', { className: 'oryxseo-stack' },
				el('p', { className: 'oryxseo-muted' }, __('Only editors and administrators can change the robots and canonical settings.', 'oryxseo')), bc);
		}
		return el('div', { className: 'oryxseo-stack' },
			el(C.SelectControl, {
				label: __('Show this item in search results?', 'oryxseo'),
				value: m[META + 'noindex'] || '',
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				options: [
					{ label: sprintf(/* translators: 1: content type, 2: Yes or No. */ __('Default for %1$s (%2$s)', 'oryxseo'), cfg.typePlural, cfg.typeNoindex ? __('No', 'oryxseo') : __('Yes', 'oryxseo')), value: '' },
					{ label: __('Yes', 'oryxseo'), value: 'index' },
					{ label: __('No', 'oryxseo'), value: 'noindex' },
				],
				onChange: function (v) { setMeta(editPost, 'noindex', v); },
			}),
			el(C.RadioControl, {
				label: __('Can search engines follow the links on this item?', 'oryxseo'),
				selected: m[META + 'nofollow'] ? 'no' : 'yes',
				options: [{ label: __('Yes', 'oryxseo'), value: 'yes' }, { label: __('No', 'oryxseo'), value: 'no' }],
				onChange: function (v) { setMeta(editPost, 'nofollow', v === 'no'); },
			}),
			el(C.BaseControl, { id: 'oryxseo-adv', label: __('Meta robots advanced', 'oryxseo'), __nextHasNoMarginBottom: true },
				[['noarchive', __('No archive', 'oryxseo')], ['nosnippet', __('No snippet', 'oryxseo')], ['noimageindex', __('No image index', 'oryxseo')]].map(function (f) {
					return el(C.CheckboxControl, { key: f[0], label: f[1] + ' (' + f[0] + ')', checked: adv.indexOf(f[0]) !== -1, __nextHasNoMarginBottom: true,
						onChange: function (on) { toggleAdv(f[0], on); } });
				})),
			bc,
			el(MetaText, { name: 'canonical', label: __('Canonical URL', 'oryxseo'), type: 'url', placeholder: post.link, help: __('Leave it empty to use the URL of this item.', 'oryxseo') }));
	}

	/* ---------------------------------------------------------- suggestions */

	function Suggestions() {
		const post = usePostValues();
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const data = useState(null);
		const busy = useState(false);
		const copied = useState('');
		const load = function () {
			busy[1](true);
			apiFetch({ path: '/oryxseo/v1/suggestions', method: 'POST', data: { id: post.id, words: (state.prominent || []).map(function (w) { return w.stem + ':' + w.count; }) } })
				.then(function (r) { data[1](r); })
				.catch(function () { data[1]({ items: [], error: true }); })
				.finally(function () { busy[1](false); });
		};
		const linked = (state.links || []).map(function (l) { return (l.href || '').replace(/^https?:\/\/[^/]+/, '').replace(/\/?$/, '/'); });
		const copy = function (url) {
			const done = function () { copied[1](url); setTimeout(function () { copied[1](''); }, 2000); };
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(url).then(done, function () {});
			}
		};
		return el('div', null,
			el('p', { className: 'oryxseo-muted' }, __('Other items about the same words as this one. Link to them where it helps the reader.', 'oryxseo')),
			el(C.Button, { variant: 'secondary', isBusy: busy[0], disabled: busy[0], onClick: load }, data[0] ? __('Refresh suggestions', 'oryxseo') : __('Get suggestions', 'oryxseo')),
			el('div', { 'aria-live': 'polite' },
				data[0] && data[0].error ? el('p', null, __('The suggestions could not load.', 'oryxseo')) : null,
				data[0] && !data[0].error && !data[0].items.length ? el('p', null, __('No suggestions yet. Add more text, or rebuild the link index (SEO → Dashboard).', 'oryxseo')) : null,
				data[0] && data[0].items.length ? el('ul', { className: 'oryxseo-suggest' }, data[0].items.map(function (it) {
					const path = it.url.replace(/^https?:\/\/[^/]+/, '').replace(/\/?$/, '/');
					const isLinked = linked.indexOf(path) !== -1;
					return el('li', { key: it.id },
						el('a', { href: it.url, target: '_blank', rel: 'noopener noreferrer' }, it.title),
						el('span', { className: 'oryxseo-muted' }, ' ' + it.type + (isLinked ? ' · ' + __('already linked', 'oryxseo') : '')),
						it.cornerstone ? el('span', { className: 'oryxseo-badge' }, __('Cornerstone', 'oryxseo')) : null,
						el(C.Button, { variant: 'link', onClick: function () { copy(it.url); } }, copied[0] === it.url ? __('Copied', 'oryxseo') : __('Copy link', 'oryxseo')));
				})) : null));
	}

	/* ------------------------------------------------------------- social */

	function ImagePicker(props) {
		const post = usePostValues();
		const editPost = useDispatch('core/editor').editPost;
		const id = post.meta[META + props.network + '_image_id'] || 0;
		const url = post.meta[META + props.network + '_image'] || '';
		const setImage = function (media) {
			const meta = {};
			meta[META + props.network + '_image_id'] = media ? media.id : 0;
			meta[META + props.network + '_image'] = media ? media.url : '';
			editPost({ meta: meta });
		};
		if (!MediaUpload) {
			return el(MetaText, { name: props.network + '_image', label: props.label, type: 'url' });
		}
		return el(C.BaseControl, { id: 'oryxseo-img-' + props.network, label: props.label, __nextHasNoMarginBottom: true },
			el(MediaUploadCheck, null, el(MediaUpload, {
				allowedTypes: ['image'],
				value: id,
				onSelect: setImage,
				render: function (o) {
					return el('div', { className: 'oryxseo-row' },
						el(C.Button, { variant: 'secondary', onClick: o.open }, url ? __('Replace image', 'oryxseo') : __('Select image', 'oryxseo')),
						url ? el(C.Button, { variant: 'link', isDestructive: true, onClick: function () { setImage(null); } }, __('Remove image', 'oryxseo')) : null);
				},
			})),
			el('p', { className: 'oryxseo-muted' }, url ? sprintf(/* translators: %s: file name. */ __('Selected: %s', 'oryxseo'), url.split('/').pop()) : props.fallbackText));
	}

	function SocialCard(props) {
		return el('div', { className: 'oryxseo-card is-' + props.network, role: 'group', 'aria-label': props.network === 'og' ? __('Facebook preview', 'oryxseo') : __('X preview', 'oryxseo') },
			props.image ? el('img', { src: props.image, alt: '' }) : el('div', { className: 'oryxseo-card__noimg' }, __('No image', 'oryxseo')),
			el('div', { className: 'oryxseo-card__body' },
				el('div', { className: 'oryxseo-card__host' }, cfg.host),
				el('div', { className: 'oryxseo-card__title' }, props.title),
				props.network === 'og' ? el('div', { className: 'oryxseo-card__desc' }, truncateChars(props.description || '', 110)) : null));
	}

	function Social() {
		const post = usePostValues();
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const featured = useSelect(function (select) {
			return post.featured ? select('core').getEntityRecord('postType', 'attachment', post.featured) : null;
		}, [post.featured]);
		const r = resolved(post, state.plainText || '');
		const m = post.meta;
		const featuredUrl = featured && featured.source_url ? featured.source_url : '';
		const ogTitle = A.replaceVars(m[META + 'og_title'] || '', r.vars, cfg.sep) || r.title;
		const ogDesc = A.replaceVars(m[META + 'og_description'] || '', r.vars, cfg.sep) || r.description;
		const ogImage = m[META + 'og_image'] || featuredUrl || cfg.defaultImage;
		const twTitle = A.replaceVars(m[META + 'tw_title'] || '', r.vars, cfg.sep) || ogTitle;
		const twDesc = A.replaceVars(m[META + 'tw_description'] || '', r.vars, cfg.sep) || ogDesc;
		const twImage = m[META + 'tw_image'] || ogImage;
		return el('div', { className: 'oryxseo-stack' },
			el('h3', { className: 'oryxseo-group' }, __('Facebook appearance', 'oryxseo')),
			el(SocialCard, { network: 'og', image: ogImage, title: ogTitle, description: ogDesc }),
			el(ImagePicker, { network: 'og', label: __('Social image', 'oryxseo'), fallbackText: featuredUrl ? __('Empty: the featured image is used.', 'oryxseo') : __('Empty: the default image (SEO → Settings) is used.', 'oryxseo') }),
			el(MetaText, { name: 'og_title', label: __('Social title', 'oryxseo'), placeholder: r.title }),
			el(MetaText, { name: 'og_description', label: __('Social description', 'oryxseo'), textarea: true, placeholder: r.description }),
			el('h3', { className: 'oryxseo-group' }, __('X appearance', 'oryxseo')),
			el(SocialCard, { network: 'tw', image: twImage, title: twTitle, description: twDesc }),
			el(ImagePicker, { network: 'tw', label: __('X image', 'oryxseo'), fallbackText: __('Empty: the Facebook image is used.', 'oryxseo') }),
			el(MetaText, { name: 'tw_title', label: __('X title', 'oryxseo'), placeholder: ogTitle }),
			el(MetaText, { name: 'tw_description', label: __('X description', 'oryxseo'), textarea: true, placeholder: ogDesc }));
	}

	/* ------------------------------------------------------------- tabs */

	function SeoTab() {
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const editPost = useDispatch('core/editor').editPost;
		const post = usePostValues();
		const m = post.meta;
		return el(Fragment, null,
			el(C.PanelBody, { title: __('Focus keyphrase', 'oryxseo'), initialOpen: true },
				el(MetaText, { name: 'focuskw', label: __('Focus keyphrase', 'oryxseo'), help: __('The search phrase this item must rank for.', 'oryxseo') }),
				el(MetaText, { name: 'synonyms', label: __('Synonyms (separate them with commas)', 'oryxseo') }),
				el(ScoreLine, { label: __('SEO analysis', 'oryxseo'), result: state.seo })),
			el(C.PanelBody, { title: __('Search result preview', 'oryxseo'), initialOpen: true }, el(SearchPreview)),
			el(C.PanelBody, { title: __('SEO analysis', 'oryxseo'), initialOpen: true },
				el(Results, { results: state.seo ? state.seo.results : [] })),
			el(C.PanelBody, { title: __('Related keyphrases', 'oryxseo'), initialOpen: false }, el(RelatedKeyphrases)),
			el(C.PanelBody, { title: __('Cornerstone content', 'oryxseo'), initialOpen: false },
				el(C.ToggleControl, {
					label: __('Mark as cornerstone content', 'oryxseo'),
					help: __('Cornerstone content is the most important content of the site. The analysis is stricter, and the SEO dashboard shows it when it is more than 6 months old.', 'oryxseo'),
					checked: !!m[META + 'cornerstone'],
					__nextHasNoMarginBottom: true,
					onChange: function (v) { setMeta(editPost, 'cornerstone', v); },
				})),
			cfg.suggestions ? el(C.PanelBody, { title: __('Internal linking suggestions', 'oryxseo'), initialOpen: false }, el(Suggestions)) : null,
			el(C.PanelBody, { title: __('Insights', 'oryxseo'), initialOpen: false }, el(Insights)),
			el(C.PanelBody, { title: __('Advanced', 'oryxseo'), initialOpen: false }, el(Advanced)));
	}

	function Insights() {
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const words = state.readability ? state.readability.wordCount : 0;
		const fre = state.readability ? state.readability.flesch : null;
		const minutes = Math.max(1, Math.round(words / 200));
		return el('div', null,
			el('p', null, el('strong', null, __('Word count:', 'oryxseo') + ' '), String(words)),
			el('p', null, el('strong', null, __('Reading time:', 'oryxseo') + ' '), sprintf(/* translators: %d: number of minutes. */ _n('%d minute', '%d minutes', minutes, 'oryxseo'), minutes)),
			el('p', null, el('strong', null, __('Flesch reading ease:', 'oryxseo') + ' '), fre === null ? __('not available', 'oryxseo') : String(fre)),
			el('p', null, el('strong', null, __('Prominent words:', 'oryxseo') + ' '), (state.prominent || []).slice(0, 10).map(function (w) { return w.word + ' (' + w.count + ')'; }).join(', ') || __('none yet', 'oryxseo')),
			el(InboundLinks));
	}

	/** Links to this item, from the link index (the same numbers as SEO → Dashboard). */
	function InboundLinks() {
		const c = cfg.links;
		const label = el('strong', null, __('Links to this item:', 'oryxseo') + ' ');
		if (!c) {
			return el('p', null, label, __('not counted yet. Publish it, then rebuild the link index (SEO → Dashboard).', 'oryxseo'));
		}
		const from = [];
		if (c.listing) {
			from.push(sprintf(/* translators: %d: number of listings. */ __('%d from listings and cards', 'oryxseo'), c.listing));
		}
		if (c.archive) {
			from.push(sprintf(/* translators: %d: number of archive pages. */ __('%d from archive pages', 'oryxseo'), c.archive));
		}
		if (c.menu) {
			from.push(__('the header or footer menu', 'oryxseo'));
		}
		const text = sprintf(/* translators: 1: number of in-text links, 2: number of all links. */ __('%1$d in the text of other items, %2$d in total.', 'oryxseo'), c.text, c.total);
		return el('p', null, label, text + (from.length ? ' (' + from.join(', ') + ')' : ''),
			cfg.linksBuilt ? null : el('span', { className: 'oryxseo-muted' }, ' ' + __('Rebuild the link index to count listings and menus.', 'oryxseo')));
	}

	function Sidebar() {
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		return el(Fragment, null,
			PluginSidebarMoreMenuItem ? el(PluginSidebarMoreMenuItem, { target: 'oryxseo-sidebar', icon: ICON }, __('SEO', 'oryxseo')) : null,
			el(PluginSidebar, { name: 'oryxseo-sidebar', title: __('SEO', 'oryxseo'), icon: ICON, className: 'oryxseo-sidebar' },
				el(C.TabPanel, {
					className: 'oryxseo-tabs',
					tabs: [{ name: 'seo', title: __('SEO', 'oryxseo') }, { name: 'readability', title: __('Readability', 'oryxseo') }, { name: 'social', title: __('Social', 'oryxseo') }],
				}, function (tab) {
					if (tab.name === 'readability') {
						return el(C.PanelBody, { title: __('Readability analysis', 'oryxseo'), initialOpen: true },
							el(ScoreLine, { label: __('Readability', 'oryxseo'), result: state.readability }),
							el(Results, { results: state.readability ? state.readability.results : [] }));
					}
					if (tab.name === 'social') {
						return el(C.PanelBody, { title: __('Social appearance', 'oryxseo'), initialOpen: true }, el(Social));
					}
					return el(SeoTab);
				})));
	}

	function Summary() {
		const state = useSelect(function (select) { return select(STORE).all(); }, []);
		const open = function () {
			const d = wp.data.dispatch;
			if (d('core/interface') && d('core/interface').enableComplementaryArea) {
				d('core/interface').enableComplementaryArea('core', SIDEBAR);
				d('core/interface').enableComplementaryArea('core/edit-post', SIDEBAR);
			} else if (d('core/edit-post')) {
				d('core/edit-post').openGeneralSidebar(SIDEBAR);
			}
		};
		return el(PluginDocumentSettingPanel, { name: 'oryxseo-summary', title: __('SEO', 'oryxseo'), className: 'oryxseo-summary' },
			el(ScoreLine, { label: __('SEO analysis', 'oryxseo'), result: state.seo }),
			el(ScoreLine, { label: __('Readability analysis', 'oryxseo'), result: state.readability }),
			el(MetaText, { name: 'focuskw', label: __('Focus keyphrase', 'oryxseo') }),
			el('p', null, el(C.Button, { variant: 'secondary', onClick: open }, __('Open the SEO panel', 'oryxseo'))));
	}

	wp.plugins.registerPlugin('oryxseo', {
		icon: ICON,
		render: function () {
			return el(Fragment, null, el(Runner), el(Sidebar), PluginDocumentSettingPanel ? el(Summary) : null);
		},
	});
}(window.wp, window.oryxseoAnalysis, window.oryxseoConfig));
