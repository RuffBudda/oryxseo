// Unit tests for the SEO analysis functions. Run: node --test tests/unit/ (or node tests/unit/analysis.test.js)
// The boundary cases are in analysis-cases.js (checked against the Yoast SEO analysis, see that file).
'use strict';
const { test } = require('node:test');
const assert = require('node:assert');
const path = require('path');
const A = require(path.join(__dirname, '../../assets/js/analysis.js'));
const C = require(path.join(__dirname, 'analysis-cases.js'));

const byId = (res, id) => res.results.find((r) => r.id === id);
const points = (res, id) => (byId(res, id) ? byId(res, id).score : null);

/* ------------------------------------------------------------ text model */

test('tokens and words: punctuation, hyphens and dashes', () => {
	assert.deepStrictEqual(A.tokenize('Gates, (slim) frames.'), ['Gates', ',', ' ', '(', 'slim', ')', ' ', 'frames', '.']);
	assert.deepStrictEqual(A.wordsFromTokens(A.tokenize('A record-breaking gate – fast.'), true), ['A', 'record-breaking', 'gate', 'fast']);
	assert.deepStrictEqual(A.wordsFromTokens(A.tokenize('A record-breaking gate – fast.'), false), ['A', 'record', 'breaking', 'gate', 'fast']);
	assert.strictEqual(A.parseHtml('<p>Gates &amp; lamps – 24/7 | ok</p>').wordCount, 5); // "&" and "–" are not words
});
test('sentences: full stops, titles, numbers, question marks', () => {
	assert.deepStrictEqual(A.splitSentences('We met Dr. Smith. The glass is 1.5 m wide! is it big? yes.'), ['We met Dr. Smith.', 'The glass is 1.5 m wide!', 'is it big?', 'yes.']);
	assert.deepStrictEqual(A.splitSentences('It works, e.g. Sliding gates.'), ['It works, e.g. Sliding gates.']);
	assert.deepStrictEqual(A.splitSentences('a gate. another gate.'), ['a gate. another gate.']); // no capital letter after the full stop
	assert.deepStrictEqual(A.splitSentences('One line\nNext line'), ['One line', 'Next line']);
});
test('entities that Yoast SEO keeps: no sentence break after "&nbsp;", "2&ndash;4" is one word', () => {
	const p = A.parseHtml('<p>Visit our page.&nbsp;Open the map. Ready in 2&ndash;4 weeks.</p>');
	assert.deepStrictEqual(p.sentences.map((s) => s.text.trim()), ['Visit our page.\u00a0Open the map.', 'Ready in 2–4 weeks.']);
	assert.deepStrictEqual(A.wordsFromTokens(p.sentences[1].tokens, true), ['Ready', 'in', '2–4', 'weeks']);
});
test('parseHtml: implicit paragraphs, headings, images, links; quotes and code do not count', () => {
	const html = '<div><span>Case study</span></div><p>Intro &amp; more.</p><h2>Part one</h2><blockquote><p>Quoted.</p></blockquote>' +
		'<p>A <a href="/contact/">link</a> and <a href="https://example.com" rel="nofollow">out</a>.<code>x()</code></p><figure><img src="a.webp" alt="Gate"></figure><script>bad()</script>';
	const p = A.parseHtml(html);
	assert.deepStrictEqual(p.units.map((u) => u.name + (u.implicit ? '*' : '')), ['p*', 'p', 'h2', 'p', 'p*']); // the last one: the image
	assert.deepStrictEqual(p.headings.map((h) => [h.level, h.text]), [[2, 'Part one']]);
	assert.deepStrictEqual(p.images, [{ src: 'a.webp', alt: 'Gate' }]);
	assert.deepStrictEqual(p.links.map((l) => [l.href, l.rel]), [['/contact/', ''], ['https://example.com', 'nofollow']]);
	assert.ok(!/Quoted|bad|x\(\)/.test(p.text));
	assert.strictEqual(p.wordCount, 10); // Case study / Intro & more. / Part one / A link and out. ("Quoted." and code are ignored)
});
test('HTML sentences (passive voice): blocks and line breaks separate sentences', () => {
	assert.deepStrictEqual(A.htmlSentences('<div><p>One. Two</p><span></span><a href="/y"></a></div><p>Three.</p>'), ['One.', 'Two', '<span></span><a href="/y"></a>', 'Three.']);
});

/* ------------------------------------------------------------ word forms and matching */

test('stem: plurals, -ing, -ed, final e (the same as oryxseo_stem() in includes/links.php)', () => {
	assert.strictEqual(A.stem('gates'), A.stem('gate'));
	assert.strictEqual(A.stem('sliding'), A.stem('slide'));
	assert.strictEqual(A.stem('lamps'), 'lamp');
	assert.strictEqual(A.stem('glasses'), A.stem('glass'));
	assert.strictEqual(A.stem('fitted'), A.stem('fit'));
	assert.strictEqual(A.stem('companies'), A.stem('company'));
	assert.strictEqual(A.stem("Nova's"), 'nova');
});
test('keyphrase words: function words are dropped, hyphens split', () => {
	assert.deepStrictEqual(A.keyphraseWords('gates for the villa'), ['gates', 'villa']);
	assert.deepStrictEqual(A.keyphraseWords('a world record-breaking installation'), ['world', 'record', 'breaking', 'installation']);
	assert.deepStrictEqual(A.keyphraseWords('about us'), ['about', 'us']);
	assert.deepStrictEqual(A.keyphraseWords('case studies'), ['studies']);
});
test('word matching: whole words only, quotes are the same, word forms from the page', () => {
	assert.strictEqual(A.countWord('Gates, gates and tailgates', 'gates').count, 2);
	assert.strictEqual(A.countWord('The gate’s frame', 'gate').count, 0); // a possessive is another word
	assert.strictEqual(A.countWord('Porto’s towers', "porto's").count, 1);
	assert.strictEqual(A.countWord('A cafe here', 'café').count, 1);
	const forms = A.topicForms('sliding gate', '', ['slide', 'gates', 'lamp']);
	assert.deepStrictEqual(forms.keyphraseForms, [['sliding', 'slide'], ['gate', 'gates']]);
	assert.strictEqual(A.findTopic(forms, 'We slide the gates open.', false).percent, 100);
	assert.strictEqual(A.findTopic(forms, 'We open the gates.', false).percent, 50);
});

/* ------------------------------------------------------------ boundary cases (verified against Yoast SEO) */

C.seo.forEach((c) => {
	test('SEO: ' + c.name, () => {
		assert.strictEqual(points(A.analyzeSeo(c.input), c.id), c.points);
	});
});
C.read.forEach((c) => {
	test('Readability: ' + c.name, () => {
		assert.strictEqual(points(A.analyzeReadability(c.input), c.id), c.points);
	});
});
test('previously used keyphrase: 0, 1, 2 times', () => {
	assert.strictEqual(points(A.analyzeSeo({ keyphrase: 'pergola', previouslyUsed: { count: 0 } }), 'previouslyUsedKeywords'), 9);
	assert.strictEqual(points(A.analyzeSeo({ keyphrase: 'pergola', previouslyUsed: { count: 1 } }), 'previouslyUsedKeywords'), 6);
	assert.strictEqual(points(A.analyzeSeo({ keyphrase: 'pergola', previouslyUsed: { count: 2 } }), 'previouslyUsedKeywords'), 1);
	assert.strictEqual(points(A.analyzeSeo({ keyphrase: 'pergola', previouslyUsed: null }), 'previouslyUsedKeywords'), null);
});

/* ------------------------------------------------------------ scores */

test('ratings of points: 8-9 good, 5-7 OK, 4 or less bad, 0 a note', () => {
	assert.deepStrictEqual([9, 8, 7, 5, 4, 1, -50, 0].map(A.rate), ['good', 'good', 'ok', 'ok', 'bad', 'bad', 'bad', 'feedback']);
});
test('SEO score: points as a percentage of 9 per check, not below 0', () => {
	const r = (p) => ({ score: p, rating: A.rate(p) });
	assert.strictEqual(A.seoTotal([r(9), r(6), r(3)]), 67);
	assert.strictEqual(A.seoTotal([r(9), r(0)]), 50); // a note counts as 0 points
	assert.strictEqual(A.seoTotal([r(-50), r(3)]), 0);
	assert.strictEqual(A.seoTotal([]), null);
});
test('readability score: penalty points (red 3, orange 2): >6 = 30, >4 = 60, else 90', () => {
	const r = (rating) => ({ rating: rating });
	assert.strictEqual(A.readabilityTotal([r('bad'), r('good')]), 90);
	assert.strictEqual(A.readabilityTotal([r('ok'), r('ok')]), 90);
	assert.strictEqual(A.readabilityTotal([r('bad'), r('ok')]), 60);
	assert.strictEqual(A.readabilityTotal([r('bad'), r('bad')]), 60);
	assert.strictEqual(A.readabilityTotal([r('ok'), r('ok'), r('ok')]), 60);
	assert.strictEqual(A.readabilityTotal([r('bad'), r('ok'), r('ok')]), 30);
	assert.strictEqual(A.readabilityTotal([r('bad')]), null); // one check only: not available
});
test('overall bands: 71-100 good, 41-70 OK, 0-40 bad', () => {
	assert.deepStrictEqual([100, 71, 70, 41, 40, 0, null].map(A.ratingFromScore), ['good', 'good', 'ok', 'ok', 'bad', 'bad', 'na']);
});
test('no focus keyphrase: SEO score not available', () => {
	const r = A.analyzeSeo({ keyphrase: '', html: '<p>Text.</p>' });
	assert.strictEqual(r.score, null);
	assert.strictEqual(r.rating, 'na');
	assert.strictEqual(points(r, 'keyphraseLength'), -999);
});
test('score version is sent with the results', () => {
	assert.ok(Number.isInteger(A.SCORE_VERSION) && A.SCORE_VERSION >= 2);
	assert.strictEqual(A.analyzeSeo({ keyphrase: 'x' }).version, A.SCORE_VERSION);
	assert.strictEqual(A.analyzeReadability({ html: '' }).version, A.SCORE_VERSION);
});
C.docs.forEach((d) => {
	test('document "' + d.name + '": the same scores as Yoast SEO', () => {
		const s = A.analyzeSeo(d.input);
		const r = A.analyzeReadability(d.input);
		assert.strictEqual(s.score, d.seo);
		assert.strictEqual(s.rating, d.seoBand);
		assert.strictEqual(r.score, d.read);
		assert.strictEqual(r.rating, d.readBand);
	});
});

/* ------------------------------------------------------------ other functions */

test('title width in pixels, and the title without site name and separator', () => {
	assert.strictEqual(A.titleWidth(''), 0);
	assert.strictEqual(A.titleWidth('iiii'), 18); // 4 x 222 x 20 / 1000
	assert.strictEqual(A.titleWidth('é'), A.titleWidth('e'));
	assert.strictEqual(A.titleForWidth('%%title%% %%sep%% %%sitename%%', { title: 'Gates', sitename: 'Acme' }, '|'), 'Gates');
});
test('replaceVars removes doubled and edge separators', () => {
	assert.strictEqual(A.replaceVars('%%title%% %%page%% %%sep%% %%sitename%%', { title: 'Gates', sitename: 'Acme' }, '|'), 'Gates | Acme');
	assert.strictEqual(A.replaceVars('%%sep%% %%unknown%% %%title%%', { title: 'X' }, '-'), 'X');
});
test('link types', () => {
	assert.strictEqual(A.linkType('/shop/', 'https://example.com/x/'), 'internal');
	assert.strictEqual(A.linkType('https://example.com/x', 'https://example.com/'), 'internal');
	assert.strictEqual(A.linkType('https://www.example.com/x', 'https://example.com/'), 'external');
	assert.strictEqual(A.linkType('//evil.com/x', 'https://example.com/'), 'external');
	assert.strictEqual(A.linkType('mailto:a@b.c', 'https://example.com/'), 'other');
	assert.strictEqual(A.linkType('#top', 'https://example.com/'), 'other');
});
test('transition words and passive voice', () => {
	assert.ok(A.hasTransition('However, the gate is fine.'));
	assert.ok(A.hasTransition('For example, in Porto.'));
	assert.ok(A.hasTransition('Both the frame and the glass.')); // two-part
	assert.ok(!A.hasTransition('The gate is white.'));
	assert.ok(A.passiveSentence('The gates were installed by our team.'));
	assert.ok(A.passiveSentence('The frame is not built of steel.'));
	assert.ok(!A.passiveSentence('Our team installed the gates.'));
	assert.ok(!A.passiveSentence('The showroom is located in the old town.')); // "located" is an adjective here
});
test('Flesch reading ease (Insights only)', () => {
	assert.strictEqual(A.fleschReadingEase('The cat sat on the mat.'), 116.1);
	assert.strictEqual(A.fleschReadingEase(''), null);
});
test('related keyphrase: the checks of Yoast SEO for related keyphrases', () => {
	const r = A.analyzeRelated({ html: '<p>Our folding gates open wide in summer.</p>', description: 'Folding gates by Acme.' }, { keyphrase: 'folding gates', synonyms: 'bifold gates' });
	assert.deepStrictEqual(r.results.map((x) => x.id).sort(), ['introductionKeyword', 'keyphraseDensity', 'keyphraseLength', 'metaDescriptionKeyword', 'textCompetingLinks']);
	assert.strictEqual(A.analyzeRelated({}, { keyphrase: '' }).rating, 'na');
});
test('prominent words (the same words and stop words as includes/links.php)', () => {
	const pw = A.prominentWords('Sliding gates. Slide gate. The gates and the lamps and a lamp.');
	assert.strictEqual(pw[0].stem, A.stem('gate'));
	assert.strictEqual(pw[0].count, 3);
	assert.ok(pw.some((x) => x.stem === 'lamp'));
	assert.ok(!pw.some((x) => x.stem === 'the'));
});

