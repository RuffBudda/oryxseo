// Boundary cases for the SEO and readability checks (tests/unit/analysis.test.js runs them).
// Each case: the input of analyzeSeo() / analyzeReadability(), the check id and the expected points (null = no result).
// The expected points are the points that the Yoast SEO analysis gives for the same input: the cases were checked
// with the yoastseo package (version 3.7.0, the analysis of Yoast SEO 28.9) outside this repository.
'use strict';

const POOL = 'garden villa terrace marble frame steel breeze shade canopy courtyard'.split(' ');

/** A sentence of n words (no function words, no keyphrase words), capital first letter, full stop. */
function sentence(n, offset) {
	const w = [];
	for (let i = 0; i < n; i++) {
		w.push(POOL[(i + (offset || 0)) % POOL.length]);
	}
	const s = w.join(' ');
	return s.charAt(0).toUpperCase() + s.slice(1) + '.';
}

/** Paragraphs of 9-word sentences (one per paragraph) with exactly n words in total. */
function filler(n) {
	const out = [];
	let left = n;
	let k = 0;
	while (left > 0) {
		const take = Math.min(9, left);
		out.push('<p>' + sentence(take, k++) + '</p>');
		left -= take;
	}
	return out.join('');
}

/** A text of `total` words in which `times` sentences contain the keyphrase once (3 words each with one keyphrase word). */
function withKeyphrase(keyphrase, times, total) {
	const kpWords = keyphrase.split(' ').length;
	const one = '<p>' + keyphrase.charAt(0).toUpperCase() + keyphrase.slice(1) + ' garden terrace.</p>';
	return one.repeat(times) + filler(total - times * (kpWords + 2));
}

/** A description of exactly n characters. */
function chars(n) {
	const base = 'Acme designs and builds gates and lamps for villas and restaurants in Porto and Lagos Bay and Braga again and again. ';
	let s = '';
	while (s.length < n) {
		s += base;
	}
	return s.slice(0, n - 1) + 'x';
}

/** One paragraph of n words made of 10-word sentences. */
function paragraph(n) {
	const out = [];
	let left = n;
	let k = 0;
	while (left > 0) {
		const take = Math.min(10, left);
		out.push(sentence(take, k++));
		left -= take;
	}
	return '<p>' + out.join(' ') + '</p>';
}

/** n sentences, one paragraph each; the first k sentences are of the special kind. */
function sentences(n, k, special, normal) {
	const out = [];
	for (let i = 0; i < n; i++) {
		out.push('<p>' + (i < k ? special(i) : normal(i)) + '</p>');
	}
	return out.join('');
}

const kp = { keyphrase: 'pergola', title: 'Pergola - Acme', slug: 'pergola', permalink: 'https://acme.test/pergola/' };
const seo = [];
const add = function (name, input, id, points) {
	seo.push({ name: name, input: Object.assign({}, kp, input), id: id, points: points });
};

/* Keyphrase length: content words (function words do not count). */
add('keyphrase length 4 words', { keyphrase: 'aluminium pergola garden shade' }, 'keyphraseLength', 9);
add('keyphrase length 5 words', { keyphrase: 'aluminium pergola garden shade canopy' }, 'keyphraseLength', 6);
add('keyphrase length 8 words', { keyphrase: 'aluminium pergola garden shade canopy villa terrace marble' }, 'keyphraseLength', 6);
add('keyphrase length 9 words', { keyphrase: 'aluminium pergola garden shade canopy villa terrace marble frame' }, 'keyphraseLength', 3);
add('keyphrase length: function words do not count', { keyphrase: 'a pergola for the garden in the villa' }, 'keyphraseLength', 9);
add('only function words: a note (0 points)', { keyphrase: 'about us' }, 'functionWordsInKeyphrase', 0);
add('function words check absent for a normal keyphrase', {}, 'functionWordsInKeyphrase', null);

/* Keyphrase density. 100+ words: density = count / words x 100 x (0.7 + keyphrase words / 3). */
add('density 300 words, found 1 time', { html: withKeyphrase('pergola', 1, 300) }, 'keyphraseDensity', 4);
add('density 300 words, found 2 times', { html: withKeyphrase('pergola', 2, 300) }, 'keyphraseDensity', 9);
add('density 300 words, found 8 times (2.76)', { html: withKeyphrase('pergola', 8, 300) }, 'keyphraseDensity', 9);
add('density 300 words, found 9 times (3.1)', { html: withKeyphrase('pergola', 9, 300) }, 'keyphraseDensity', -10);
add('density 300 words, found 11 times (3.79)', { html: withKeyphrase('pergola', 11, 300) }, 'keyphraseDensity', -10);
add('density 300 words, found 12 times (4.13)', { html: withKeyphrase('pergola', 12, 300) }, 'keyphraseDensity', -50);
add('density 600 words, found 2 times (0.34)', { html: withKeyphrase('pergola', 2, 600) }, 'keyphraseDensity', 4);
add('density 1000 words, found 4 times (0.41)', { html: withKeyphrase('pergola', 4, 1000) }, 'keyphraseDensity', 4);
add('density 1000 words, found 5 times (0.52)', { html: withKeyphrase('pergola', 5, 1000) }, 'keyphraseDensity', 9);
add('density 2-word keyphrase, 300 words, 6 times (2.73)', { keyphrase: 'pergola canopy', html: withKeyphrase('pergola canopy', 6, 300) }, 'keyphraseDensity', 9);
add('density 2-word keyphrase, 300 words, 7 times (3.19)', { keyphrase: 'pergola canopy', html: withKeyphrase('pergola canopy', 7, 300) }, 'keyphraseDensity', -10);
add('density 60 words, found 0 times', { html: withKeyphrase('pergola', 0, 60) }, 'keyphraseDensity', 4);
add('density 60 words, found 2 times', { html: withKeyphrase('pergola', 2, 60) }, 'keyphraseDensity', 9);
add('density 60 words, found 3 times', { html: withKeyphrase('pergola', 3, 60) }, 'keyphraseDensity', -10);
add('density 60 words, found 4 times', { html: withKeyphrase('pergola', 4, 60) }, 'keyphraseDensity', -50);
add('density 40 words, found 1 time', { html: withKeyphrase('pergola', 1, 40) }, 'keyphraseDensity', 9);
add('density 40 words, found 2 times', { html: withKeyphrase('pergola', 2, 40) }, 'keyphraseDensity', -10);
add('density 40 words, found 3 times', { html: withKeyphrase('pergola', 3, 40) }, 'keyphraseDensity', -50);
add('density: the keyphrase must be in one sentence', { keyphrase: 'pergola canopy', html: '<p>Pergola garden.</p><p>Canopy terrace.</p>' + filler(40) }, 'keyphraseDensity', 4);
add('density: exact match in double quotes', { keyphrase: '"pergola canopy"', html: '<p>Canopy and pergola here.</p><p>Pergola canopy here.</p>' + filler(80) }, 'keyphraseDensity', 9);

/* Keyphrase in introduction. */
add('introduction: in one sentence', { html: '<p>Our pergola keeps the terrace cool.</p>' + filler(40) }, 'introductionKeyword', 9);
add('introduction: words in two sentences', { keyphrase: 'pergola canopy', html: '<p>The pergola is new. The canopy is old.</p>' + filler(40) }, 'introductionKeyword', 6);
add('introduction: not in the first paragraph', { html: '<p>The terrace is cool.</p><p>Our pergola is new.</p>' }, 'introductionKeyword', 3);
add('introduction: text in a div is a paragraph too', { html: '<div><span>Case study</span></div><p>Our pergola keeps the terrace cool.</p>' }, 'introductionKeyword', 3);
add('introduction: a paragraph that is only a link does not count', { html: '<p><a href="/x/">Read more</a></p><p>Our pergola keeps the terrace cool.</p>' }, 'introductionKeyword', 9);
add('introduction: a synonym counts', { synonyms: 'shade canopy', html: '<p>The shade canopy keeps the terrace cool.</p>' }, 'introductionKeyword', 9);

/* Keyphrase in meta description. */
add('meta description: no description', { description: '' }, 'metaDescriptionKeyword', 3);
add('meta description: keyphrase 0 times', { description: 'Gates and lamps for villas in Porto.' }, 'metaDescriptionKeyword', 3);
add('meta description: keyphrase 1 time', { description: 'A pergola for villas in Porto.' }, 'metaDescriptionKeyword', 9);
add('meta description: keyphrase 2 times', { description: 'A pergola for villas. A pergola for terraces.' }, 'metaDescriptionKeyword', 9);
add('meta description: keyphrase 3 times', { description: 'A pergola, a pergola and a pergola for villas.' }, 'metaDescriptionKeyword', 3);

/* Meta description length (characters). */
add('meta description length 0', { description: '' }, 'metaDescriptionLength', 1);
add('meta description length 120', { description: chars(120) }, 'metaDescriptionLength', 6);
add('meta description length 121', { description: chars(121) }, 'metaDescriptionLength', 9);
add('meta description length 156', { description: chars(156) }, 'metaDescriptionLength', 9);
add('meta description length 157', { description: chars(157) }, 'metaDescriptionLength', 6);
add('meta description length 120, cornerstone', { description: chars(120), cornerstone: true }, 'metaDescriptionLength', 3);
add('meta description length 157, cornerstone', { description: chars(157), cornerstone: true }, 'metaDescriptionLength', 3);

/* Keyphrase in SEO title. */
add('title: exact match at the start', { title: 'Pergola - Acme' }, 'keyphraseInSEOTitle', 9);
add('title: only function words before it', { keyphrase: 'pergola canopy', title: 'The Pergola Canopy - Acme' }, 'keyphraseInSEOTitle', 9);
add('title: exact match not at the start', { title: 'Acme Pergola' }, 'keyphraseInSEOTitle', 6);
add('title: all words, not in a row', { keyphrase: 'pergola canopy', title: 'Canopy and Pergola' }, 'keyphraseInSEOTitle', 6);
add('title: a word is missing', { keyphrase: 'pergola canopy', title: 'Pergola - Acme' }, 'keyphraseInSEOTitle', 2);
add('title: exact match requested, not found', { keyphrase: '"pergola canopy"', title: 'Canopy and Pergola' }, 'keyphraseInSEOTitle', 2);

/* SEO title width (pixels at 20 px Arial; without the site name and separator). */
add('title width: 585 px', { title: 'W'.repeat(31), titleForWidth: 'W'.repeat(31) }, 'titleWidth', 9);
add('title width: 604 px', { title: 'W'.repeat(32), titleForWidth: 'W'.repeat(32) }, 'titleWidth', 3);
add('title width: short titles are good', { title: 'Pergola', titleForWidth: 'Pergola' }, 'titleWidth', 9);
add('title width: no title', { title: '', titleForWidth: '' }, 'titleWidth', 1);

/* Keyphrase in slug. */
add('slug: 1-2 words, all in the slug', { keyphrase: 'pergola canopy', slug: 'pergola-canopy-porto' }, 'slugKeyword', 9);
add('slug: 1-2 words, one missing', { keyphrase: 'pergola canopy', slug: 'pergola-porto' }, 'slugKeyword', 6);
add('slug: one missing, cornerstone', { keyphrase: 'pergola canopy', slug: 'pergola-porto', cornerstone: true }, 'slugKeyword', 3);
add('slug: 3 words, 2 in the slug (67%)', { keyphrase: 'pergola canopy shade', slug: 'pergola-canopy' }, 'slugKeyword', 9);
add('slug: 3 words, 1 in the slug (33%)', { keyphrase: 'pergola canopy shade', slug: 'pergola' }, 'slugKeyword', 6);
add('slug: not checked on the front page', { isFrontPage: true }, 'slugKeyword', null);

/* Keyphrase in subheadings (H2 and H3). */
const h2 = function (t) { return '<h2>' + t + '</h2><p>' + sentence(9) + '</p>'; };
add('subheadings: none, text under 300 words', { html: filler(290) }, 'subheadingsKeyword', 9);
add('subheadings: none, text of 300 words', { html: filler(300) }, 'subheadingsKeyword', 2);
add('subheadings: none, 260 words, cornerstone', { html: filler(260), cornerstone: true }, 'subheadingsKeyword', 2);
add('subheadings: 1 of 1', { html: h2('Pergola styles') }, 'subheadingsKeyword', 9);
add('subheadings: 0 of 2', { html: h2('Styles') + h2('Prices') }, 'subheadingsKeyword', 3);
add('subheadings: 1 of 4 (under 30%)', { html: h2('Pergola styles') + h2('Prices') + h2('Colours') + h2('Contact') }, 'subheadingsKeyword', 3);
add('subheadings: 2 of 4', { html: h2('Pergola styles') + h2('Pergola prices') + h2('Colours') + h2('Contact') }, 'subheadingsKeyword', 9);
add('subheadings: 3 of 4 (75%)', { html: h2('Pergola styles') + h2('Pergola prices') + h2('Pergola colours') + h2('Contact') }, 'subheadingsKeyword', 9);
add('subheadings: 4 of 4 (over 75%)', { html: h2('Pergola styles') + h2('Pergola prices') + h2('Pergola colours') + h2('Pergola contact') }, 'subheadingsKeyword', 3);
add('subheadings: half of a 2-word keyphrase is not enough', { keyphrase: 'pergola canopy', html: h2('Pergola styles') }, 'subheadingsKeyword', 3);

/* Competing links. */
add('competing links: none', { html: '<p>See <a href="/x/">our work</a>.</p>' }, 'textCompetingLinks', 8);
add('competing links: a link with the keyphrase as its text', { html: '<p>See <a href="/x/">pergola</a>.</p>' }, 'textCompetingLinks', 2);
add('competing links: more words than the keyphrase', { html: '<p>See <a href="/x/">pergola garden</a>.</p>' }, 'textCompetingLinks', 8);
add('competing links: a link to the page itself', { html: '<p>See <a href="https://acme.test/pergola/">pergola</a>.</p>' }, 'textCompetingLinks', 8);

/* Images and alt text. */
add('images: none', { html: filler(20) }, 'images', 3);
add('images: one', { html: '<p><img src="a.jpg" alt=""></p>' }, 'images', 9);
add('alt text: 10 characters is short', { html: '<p><img src="a.jpg" alt="Abcdefghij"></p>' }, 'altTextLength', 6);
add('alt text: 11 characters is fine', { html: '<p><img src="a.jpg" alt="Abcdefghijk"></p>' }, 'altTextLength', null);
add('alt text: 200 characters is long', { html: '<p><img src="a.jpg" alt="' + 'a'.repeat(200) + '"></p>' }, 'altTextLength', 6);
add('alt text: empty alt is not checked', { html: '<p><img src="a.jpg" alt=""></p>' }, 'altTextLength', null);
add('alt text: duplicates', { html: '<p><img src="a.jpg" alt="Garden terrace view"><img src="b.jpg" alt="garden terrace view"></p>' }, 'duplicateAltText', 6);
add('alt text: the same image twice is not a duplicate', { html: '<p><img src="a.jpg" alt="Garden terrace view"><img src="a.jpg" alt="Garden terrace view"></p>' }, 'duplicateAltText', null);
add('alt text: "Image of ..."', { html: '<p><img src="a.jpg" alt="Image of a garden terrace"></p>' }, 'redundantPhraseInAltText', 6);
add('alt text: a camera file name', { html: '<p><img src="a.jpg" alt="IMG_2041"></p>' }, 'nonDescriptiveAltText', 3);
add('alt text: "image"', { html: '<p><img src="a.jpg" alt="image"></p>' }, 'nonDescriptiveAltText', 3);
add('alt text: the file name of the image', { html: '<p><img src="https://x.test/garden-terrace-view.jpg" alt="garden-terrace-view"></p>' }, 'nonDescriptiveAltText', 3);
add('alt text: a real description', { html: '<p><img src="a.jpg" alt="A pergola over a garden terrace"></p>' }, 'nonDescriptiveAltText', null);
add('alt text: keyphrase once', { html: '<p><img src="a.jpg" alt="A pergola over a garden terrace"></p>' }, 'keyphraseStuffingInAltText', null);
add('alt text: keyphrase twice', { html: '<p><img src="a.jpg" alt="A pergola and a pergola over a terrace"></p>' }, 'keyphraseStuffingInAltText', 6);
add('alt text: keyphrase three times', { html: '<p><img src="a.jpg" alt="Pergola, pergola and pergola over a terrace"></p>' }, 'keyphraseStuffingInAltText', 3);

/* Text length (words). */
[[99, -20], [100, -10], [199, -10], [200, 3], [249, 3], [250, 6], [299, 6], [300, 9]].forEach(function (c) {
	add('text length ' + c[0] + ' words', { html: filler(c[0]) }, 'textLength', c[1]);
});
[[299, -20], [399, -20], [400, 6], [899, 6], [900, 9]].forEach(function (c) {
	add('text length ' + c[0] + ' words, cornerstone', { html: filler(c[0]), cornerstone: true }, 'textLength', c[1]);
});

/* Links. Internal: the same host name as the page (www counts as another host, as in Yoast SEO). */
add('internal links: none', { html: '<p>' + sentence(5) + '</p>' }, 'internalLinks', 3);
add('internal links: only nofollow', { html: '<p><a href="/x/" rel="nofollow">x</a></p>' }, 'internalLinks', 7);
add('internal links: followed and nofollow', { html: '<p><a href="/x/" rel="nofollow">x</a> <a href="/y/">y</a></p>' }, 'internalLinks', 8);
add('internal links: followed', { html: '<p><a href="/x/">x</a> <a href="https://acme.test/y/">y</a></p>' }, 'internalLinks', 9);
add('internal links: mailto and #anchor do not count', { html: '<p><a href="mailto:a@b.test">mail</a> <a href="#top">top</a></p>' }, 'internalLinks', 3);
add('outbound links: none', { html: '<p><a href="/x/">x</a></p>' }, 'externalLinks', 3);
add('outbound links: only nofollow', { html: '<p><a href="https://example.com/" rel="nofollow sponsored">x</a></p>' }, 'externalLinks', 7);
add('outbound links: followed and nofollow', { html: '<p><a href="https://example.com/" rel="nofollow">x</a> <a href="https://example.org/">y</a></p>' }, 'externalLinks', 8);
add('outbound links: followed', { html: '<p><a href="https://example.com/">x</a></p>' }, 'externalLinks', 9);
add('outbound links: www is another host', { html: '<p><a href="https://www.acme.test/x/">x</a></p>' }, 'externalLinks', 9);
add('outbound links: a link in a blockquote does not count', { html: '<blockquote><p><a href="https://example.com/">x</a></p></blockquote>' }, 'externalLinks', 3);

/* Single H1. */
add('single H1: one', { html: '<h1>Pergola</h1><p>' + sentence(5) + '</p>' }, 'singleH1', 8);
add('single H1: two', { html: '<h1>Pergola</h1><h1>Canopy</h1>' }, 'singleH1', 1);

/* Readability. */
const read = [];
const addR = function (name, input, id, points) {
	read.push({ name: name, input: input, id: id, points: points });
};
const words20 = function () { return sentence(5); };
const long21 = function () { return sentence(21); };
addR('sentence length: 25% long', { html: sentences(20, 5, long21, words20) }, 'textSentenceLength', 9);
addR('sentence length: 30% long', { html: sentences(20, 6, long21, words20) }, 'textSentenceLength', 6);
addR('sentence length: 35% long', { html: sentences(20, 7, long21, words20) }, 'textSentenceLength', 3);
addR('sentence length: 20% long, cornerstone', { html: sentences(20, 4, long21, words20), cornerstone: true }, 'textSentenceLength', 9);
addR('sentence length: 25% long, cornerstone', { html: sentences(20, 5, long21, words20), cornerstone: true }, 'textSentenceLength', 6);
addR('sentence length: 30% long, cornerstone', { html: sentences(20, 6, long21, words20), cornerstone: true }, 'textSentenceLength', 3);
addR('sentence length: 20 words is not long', { html: sentences(4, 4, function () { return sentence(20); }, words20) }, 'textSentenceLength', 9);

addR('paragraph length: 150 words', { html: paragraph(150) }, 'textParagraphTooLong', 9);
addR('paragraph length: 151 words', { html: paragraph(151) }, 'textParagraphTooLong', 6);
addR('paragraph length: 200 words', { html: paragraph(200) }, 'textParagraphTooLong', 6);
addR('paragraph length: 201 words', { html: paragraph(201) }, 'textParagraphTooLong', 3);

const tw = function () { return 'However, ' + sentence(11).toLowerCase(); };
const plain12 = function (i) { return sentence(12, i); };
addR('transition words: text under 200 words', { html: sentences(10, 0, tw, plain12) }, 'textTransitionWords', 9);
addR('transition words: 15%', { html: sentences(20, 3, tw, plain12) }, 'textTransitionWords', 3);
addR('transition words: 20%', { html: sentences(20, 4, tw, plain12) }, 'textTransitionWords', 6);
addR('transition words: 25%', { html: sentences(20, 5, tw, plain12) }, 'textTransitionWords', 6);
addR('transition words: 30%', { html: sentences(20, 6, tw, plain12) }, 'textTransitionWords', 9);
addR('transition words: phrase "for example"', { html: sentences(20, 6, function () { return 'For example, ' + sentence(10).toLowerCase(); }, plain12) }, 'textTransitionWords', 9);

const passive = function () { return 'The garden frame was installed in May.'; };
const active = function (i) { return 'Our team ' + ['planned', 'cleaned', 'checked', 'painted'][i % 4] + ' the garden frame.'; };
addR('passive voice: 10%', { html: sentences(20, 2, passive, active) }, 'passiveVoice', 9);
addR('passive voice: 15%', { html: sentences(20, 3, passive, active) }, 'passiveVoice', 6);
addR('passive voice: 20%', { html: sentences(20, 4, passive, active) }, 'passiveVoice', 3);
addR('passive voice: irregular participle', { html: sentences(5, 1, function () { return 'The frame was built in May.'; }, active) }, 'passiveVoice', 3);
addR('passive voice: "is based in" is not passive', { html: sentences(5, 1, function () { return 'The team is based in Porto.'; }, active) }, 'passiveVoice', 9);

const sec = function (n) { return filler(n); };
addR('subheadings: short text, none', { html: filler(300) }, 'subheadingsTooLong', 9);
addR('subheadings: long text, none', { html: filler(301) }, 'subheadingsTooLong', 2);
addR('subheadings: section of 300 words', { html: '<h2>Part one</h2>' + sec(300) + '<h2>Part two</h2>' + sec(50) }, 'subheadingsTooLong', 9);
addR('subheadings: section of 301 words', { html: '<h2>Part one</h2>' + sec(301) + '<h2>Part two</h2>' + sec(50) }, 'subheadingsTooLong', 6);
addR('subheadings: section of 350 words', { html: '<h2>Part one</h2>' + sec(350) + '<h2>Part two</h2>' + sec(50) }, 'subheadingsTooLong', 6);
addR('subheadings: section of 351 words', { html: '<h2>Part one</h2>' + sec(351) + '<h2>Part two</h2>' + sec(50) }, 'subheadingsTooLong', 3);
addR('subheadings: 320 words before the first one', { html: sec(320) + '<h2>Part two</h2>' + sec(50) }, 'subheadingsTooLong', 6);
addR('subheadings: 360 words before the first one', { html: sec(360) + '<h2>Part two</h2>' + sec(50) }, 'subheadingsTooLong', 3);
addR('subheadings: section of 251 words, cornerstone', { html: '<h2>Part one</h2>' + sec(251) + '<h2>Part two</h2>' + sec(50), cornerstone: true }, 'subheadingsTooLong', 6);
addR('subheadings: section of 301 words, cornerstone', { html: '<h2>Part one</h2>' + sec(301) + '<h2>Part two</h2>' + sec(50), cornerstone: true }, 'subheadingsTooLong', 3);

addR('consecutive sentences: 3 with the same first word', { html: '<p>Acme fits gates. Acme fits lamps. Acme fits screens.</p>' }, 'sentenceBeginnings', 3);
addR('consecutive sentences: 2 with the same first word', { html: '<p>Acme fits gates. Acme fits lamps. Our team fits screens.</p>' }, 'sentenceBeginnings', 9);
addR('consecutive sentences: "The" + next word', { html: '<p>The gate is red. The glass is clear. The frame is thin.</p>' }, 'sentenceBeginnings', 9);
addR('consecutive sentences: lists do not count', { html: '<ul><li>Acme fits gates.</li><li>Acme fits lamps.</li><li>Acme fits screens.</li></ul>' }, 'sentenceBeginnings', 9);

addR('not enough content: under 50 characters', { html: '<p>Short text here.</p>' }, 'textPresence', 3);
addR('not enough content: 50 characters or more', { html: '<p>' + sentence(9) + '</p>' }, 'textPresence', null);

/* Whole documents. The bands and scores are those of the Yoast SEO analysis for the same input. */
const page = function (o) { return Object.assign({ permalink: 'https://acme.test/pergola/', slug: 'aluminium-pergola' }, o); };
const goodBody = '<h1>Aluminium pergola</h1><p>An aluminium pergola from Acme shades your terrace all year. However, the louvres also open to let in the winter sun.</p>' +
	'<figure><img src="https://acme.test/pergola-terrace.jpg" alt="An aluminium pergola over a villa terrace in Porto"></figure>' +
	'<h2>Why an aluminium pergola</h2>' + filler(90) + '<p>For example, see <a href="/case-studies/">our case studies</a> and the <a href="https://www.example.org/">Renson range</a>.</p>' +
	'<h2>Sizes and colours</h2>' + filler(90) + '<p>The aluminium pergola comes in many colours. Also, we fit lights and screens.</p>' +
	'<h2>Installation</h2>' + filler(90) + '<p>Therefore, ask for a visit. Our team measures the terrace first.</p>';
const docs = [
	{ name: 'good product page', input: page({ keyphrase: 'aluminium pergola', title: 'Aluminium Pergola - Acme Garden & Patio', titleForWidth: 'Aluminium Pergola - Acme Garden & Patio',
		description: 'An aluminium pergola from Acme shades your terrace in Porto, Lagos Bay and Bragas. Louvres open and close at the touch of a button.', html: goodBody }),
	seo: 99, seoBand: 'good', read: 90, readBand: 'good' },
	{ name: 'thin page', input: page({ keyphrase: 'aluminium pergola', title: 'Pergolas', titleForWidth: 'Pergolas', description: '', html: '<p>We make pergolas.</p>' + filler(60) }),
		seo: 40, seoBand: 'bad', read: 90, readBand: 'good' },
	{ name: 'long text without subheadings', input: page({ keyphrase: 'aluminium pergola', title: 'Aluminium Pergola', titleForWidth: 'Aluminium Pergola',
		description: '', html: '<p>The aluminium pergola was designed for hot summers.</p>' + sentences(30, 12, function () { return 'The terrace was covered by a frame that was installed and painted by the team in the cool month of May.'; }, function (i) { return sentence(8, i); }) }),
	seo: 66, seoBand: 'ok', read: 30, readBand: 'bad' },
	{ name: 'cornerstone page of 500 words', input: page({ keyphrase: 'aluminium pergola', title: 'Aluminium Pergola - Acme Garden & Patio', titleForWidth: 'Aluminium Pergola - Acme Garden & Patio',
		description: 'An aluminium pergola from Acme shades your terrace in Porto, Lagos Bay and Bragas. Louvres open and close at the touch of a button.', html: goodBody + filler(200), cornerstone: true }),
	seo: 96, seoBand: 'good', read: 60, readBand: 'ok' },
];

module.exports = { seo: seo, read: read, docs: docs, helpers: { sentence: sentence, filler: filler, withKeyphrase: withKeyphrase, chars: chars, paragraph: paragraph } };
