/**
 * OryxSEO analysis: pure functions, no DOM. The block editor panel (editor.js), the classic editor box (classic.js)
 * and the bulk analysis (dashboard.js) use them in the browser as `window.oryxseoAnalysis`; the unit tests (tests/)
 * load them in Node with require(). The feedback texts use wp.i18n when it is there (the browser), else English.
 *
 * The checks follow the published rules of the Yoast SEO analysis (the `yoastseo` package, GPL-3.0; free version,
 * English), so that a page gets the same red, orange or green result. The feedback texts and some word lists are
 * taken from that package (see NOTICE). The boundaries of each check are in docs/scoring.md.
 *
 * Text model (the same as Yoast SEO uses):
 * - The HTML is read into a tree. Text runs inside block elements become "implicit" paragraphs. Paragraphs and headings
 *   are split into sentences. Quotes, code, forms, scripts and similar elements do not count.
 * - Words are separated by spaces and dashes. Punctuation at the start and end of a word is ignored.
 * - Keyphrase words: function words ("the", "in", "for", ...) are ignored. A keyphrase word matches the same word in
 *   the text and its English word forms (plural, -ing, -ed: "lamp" also matches "lamps"), but never a part of a word.
 *
 * Points per check (as in Yoast SEO): 8-9 good (green), 5-7 OK (orange), 4 or less bad (red); 0 is a note (grey).
 * SEO score: the sum of the points as a percentage of 9 points per check. Readability score: penalty points
 * (red 3, orange 2), more than 6 = 30, more than 4 = 60, else 90. Bands: 71-100 good, 41-70 OK, 0-40 bad.
 */
(function (root, factory) {
	if (typeof module === 'object' && module.exports) {
		module.exports = factory(null);
	} else {
		root.oryxseoAnalysis = factory(root.wp && root.wp.i18n);
	}
}(typeof self !== 'undefined' ? self : this, function (i18n) {
	'use strict';

	/* ============================================================ translations */

	/** Translated text (wp.i18n in the browser; English in Node). The second argument is the text domain. */
	function __(text) {
		return i18n ? i18n.__(text, 'oryxseo') : text;
	}

	/** Singular or plural, translated. */
	function _n(single, plural, n) {
		return i18n ? i18n._n(single, plural, n, 'oryxseo') : (n === 1 ? single : plural);
	}

	/** Replace %s, %d and %1$s ... in a text. */
	function sprintf(format) {
		const args = Array.prototype.slice.call(arguments, 1);
		let next = 0;
		return String(format).replace(/%(?:(\d+)\$)?([sd%])/g, function (m, pos, type) {
			if (type === '%') {
				return '%';
			}
			const v = args[pos ? parseInt(pos, 10) - 1 : next++];
			return type === 'd' ? String(parseInt(v, 10)) : String(v);
		});
	}

	/** Version of the scoring rules. Stored with each score; a lower stored version means "computed with older rules". */
	const SCORE_VERSION = 2;

	/* ============================================================ word lists */

	const list = function (s) { return s.trim().split(/\s+/); };

	/*
	 * English function words: they do not count as keyphrase words. Grouped by kind. The list was checked against the
	 * Yoast SEO analysis.
	 */
	const FUNCTION_WORDS = new Set([].concat(
		// articles, demonstratives, quantifiers, determiners
		list('a an the this that these those all any both each either every few fewer least less little lot lots many more most much ' +
			'neither no none other others own same several some such enough plenty another certain'),
		// pronouns and possessives
		list('i me my mine myself you your yours yourself yourselves he him his himself she her hers herself it its itself we us our ours ' +
			'ourselves they them their theirs themselves one ones oneself someone somebody something anyone anybody anything everyone ' +
			'everybody everything nobody nothing noone whoever whatever whichever whomever who whom whose which what'),
		// prepositions
		list('about above across adjacent after against ahead along alongside amid among amongst around as at away back before behind below ' +
			'beneath beside besides between beyond by concerning despite down during except for from in into like near notwithstanding of off ' +
			'on onto opposite out over past per pre since than through throughout till to toward towards under underneath unlike until up ' +
			'upon versus via with within without'),
		// conjunctions and linking adverbs
		list('and but or nor so yet because although though while whilst whereas if unless whether once when whenever where wherever why how ' +
			'then also however therefore thus hence and/or e.g i.e accordingly additionally afterwards altogether furthermore further indeed ' +
			'likewise nevertheless otherwise overall similarly thereby howsoever elsewhere everywhere instead'),
		// auxiliary and modal verbs, with contractions
		list('am is are was were be been being have has had having do does did doing done can could may might must shall should will would ' +
			'ought need dare isn\'t aren\'t wasn\'t weren\'t haven\'t hasn\'t hadn\'t don\'t doesn\'t didn\'t can\'t cannot couldn\'t ' +
			'mustn\'t shan\'t shouldn\'t won\'t wouldn\'t i\'m you\'re he\'s she\'s it\'s we\'re they\'re i\'ve you\'ve we\'ve they\'ve ' +
			'i\'d you\'d he\'d she\'d we\'d they\'d i\'ll you\'ll he\'ll she\'ll we\'ll they\'ll that\'s there\'s here\'s what\'s let\'s'),
		// verbs with little meaning of their own
		list('get gets got gotten getting go goes going gone went make makes made making take takes took taken put puts putting setting including ' +
			'come comes came coming keep keeps kept keeping let lets letting seem seems seemed say says said saying use used using want ' +
			'need needs try tries tried trying become becomes became becoming remain remains remained remaining stay stays appear appears ' +
			'turn turned add adds added adding contain contains contained ensure ensures ensured ask asked think tells explain explains ' +
			'stated called showing shown mean means meant'),
		// adverbs and adjectives with a general meaning
		list('very really just only even still already almost quite rather too again ever never always often sometimes usually here there ' +
			'now today tomorrow yesterday soon later early ago well new old good great big small high low long short easy hard best better ' +
			'worst worse first last next previous same different important possible real sure able actually probably perhaps maybe else ' +
			'anyway available beautiful nice bad large larger largest bigger biggest smaller smallest tiny young top bottom lower lowest ' +
			'longer highest highly fast far busy main major similar simple simpler easier complete entire multiple specific particular special ' +
			'necessary regular usual current recent latest actual following provided based ' +
			'easily fully completely clearly directly simply truly certainly currently recently previously initially finally immediately ' +
			'instantly naturally positively significantly particularly especially generally commonly ordinarily expressly relatively ' +
			'extremely nearly equally regularly continually constantly occasionally shortly simultaneously thirdly regardless wow'),
		// numbers and time words
		list('zero one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen ' +
			'nineteen twenty thirty forty fifty sixty seventy eighty ninety hundred hundreds thousand thousands million millions billion ' +
			'first second third fourth fifth sixth seventh eighth ninth tenth once twice quarter ' +
			'second seconds minute minutes hour hours hr day days week weeks month months year years times'),
		// vague nouns, interjections and other words
		list('thing things way ways case kind kinds part parts bit stuff matter theme themes aspect aspects detail details item items ' +
			'piece pieces factor factors idea difference person ' +
			'oh ah yes no not okay ok hey hi please etc mr mrs ms dr jr')
	));

	/* Stop words for the prominent words (Insights, link suggestions). The same list as oryxseo_function_words() in links.php. */
	const PROMINENT_STOP_WORDS = new Set(list('a about above after again against all am an and any are as at be because been before being below between both but by ' +
		'can could did do does doing down during each few for from further had has have having he her here hers herself him himself his how i if in into is ' +
		'it its itself just me more most my myself no nor not now of off on once only or other our ours ourselves out over own same she should so some such ' +
		'than that the their theirs them themselves then there these they this those through to too under until up very was we were what when where which ' +
		'while who whom why will with you your yours yourself yourselves also get got may might must shall would per via its it\'s let us one'));

	/* Single-word and multi-word transition words. */
	const TRANSITION_WORDS = list('accordingly additionally afterward afterwards albeit also although altogether another basically because ' +
		'before besides briefly but certainly chiefly comparatively concurrently consequently contrarily conversely correspondingly ' +
		'despite doubtedly during e.g. earlier emphatically equally especially eventually evidently explicitly finally firstly ' +
		'following formerly forthwith fourthly further furthermore generally hence henceforth however i.e. identically if indeed ' +
		'initially instead intermittently last lastly later lest likewise markedly meanwhile moreover nevertheless nonetheless nor ' +
		'notwithstanding obviously occasionally otherwise overall particularly presently previously rather regardless secondly ' +
		'shortly significantly similarly simultaneously since so soon specifically still straightaway subsequently surely ' +
		'surprisingly than then thereafter therefore thereupon thirdly though thus till undeniably undoubtedly unless ' +
		'unlike unquestionably until when whenever whereas while').concat([
		'above all', 'after all', 'after that', 'all in all', 'all of a sudden', 'all things considered', 'along with', 'analogous to',
		'another key point', 'as a matter of fact', 'as a result', 'as an illustration', 'as can be seen', 'as has been noted', 'as long as',
		'as much as', 'as soon as', 'as well as', 'at any rate', 'at first', 'at last', 'at least', 'at length', 'at the present time',
		'at the same time', 'at this instant', 'at this point', 'at this time', 'balanced against', 'be that as it may', 'because of',
		'by all means', 'by and large', 'by comparison', 'by the same token', 'by the time', 'compared to', 'compared with',
		'coupled with', 'different from', 'due to', 'each time', 'even if', 'even more', 'even so', 'even though', 'first of all',
		'for example', 'for instance', 'for one thing', 'for that reason', 'for the most part', 'for the purpose of', 'for this purpose',
		'for this reason', 'from time to time', 'given that', 'given these points', 'important to realize', 'in a word', 'in addition',
		'in another case', 'in any case', 'in any event', 'in brief', 'in case', 'in conclusion', 'in contrast', 'in detail', 'in due time',
		'in effect', 'in either case', 'in essence', 'in fact', 'in general', 'in light of', 'in like fashion', 'in like manner',
		'in order that', 'in order to', 'in other words', 'in particular', 'in reality', 'in short', 'in similar fashion', 'in spite of',
		'in sum', 'in summary', 'in that case', 'in the end', 'in the event that', 'in the first place', 'in the long run',
		'in the meantime', 'in the same fashion', 'in the same way', 'in this case', 'in time', 'in view of', 'including',
		'it is important to realize', 'it should be noted', 'last but not least', 'most compelling evidence',
		'must be remembered', 'not only', 'not to mention', 'note that', 'now that', 'of course', 'on account of', 'on balance', 'on condition that',
		'on the contrary', 'on the negative side', 'on the other hand', 'on the positive side', 'on the whole', 'on top of that',
		'only if', 'owing to', 'point often overlooked', 'prior to', 'provided that', 'rather than', 'seeing that', 'so as to',
		'so far', 'so long as', 'so that', 'sooner or later', 'such as', 'that is', 'that is to say', 'then again',
		'to be sure', 'to begin with', 'to clarify', 'to conclude', 'to demonstrate', 'to emphasize', 'to enumerate', 'to explain',
		'to illustrate', 'to list', 'to point out', 'to put it another way', 'to put it differently', 'to repeat', 'to rephrase it',
		'to say nothing of', 'to sum up', 'to summarize', 'to that end', 'to the end that', 'to this end', 'together with', 'under those circumstances',
		'until now', 'up against', 'up to the present time', 'vis a vis', 'what\'s more', 'while it may be true', 'while this may be true',
		'with attention to', 'with the result that', 'with this in mind', 'with this intention', 'with this purpose in mind',
		'without a doubt', 'without delay', 'without doubt', 'without reservation']).map(function (w) { return w.split(' '); });
	const TWO_PART_TRANSITIONS = [['both', 'and'], ['if', 'then'], ['not only', 'but also'], ['neither', 'nor'], ['either', 'or'],
		['not', 'but'], ['whether', 'or'], ['no sooner', 'than']].map(function (p) { return [p[0].split(' '), p[1].split(' ')]; });

	/* A sentence that starts with one of these words is compared on its first two words ("The garden" vs "The glass"). */
	const FIRST_WORD_EXCEPTIONS = new Set(list('a an the one two three four five six seven eight nine ten this that these those'));

	/* Passive voice: forms of "be" and "get", the words that start a new clause, participles and exceptions. */
	const AUXILIARIES = list('am is are was were be been being get gets got gotten getting having isn\'t aren\'t wasn\'t weren\'t ' +
		'i\'m you\'re he\'s she\'s it\'s we\'re they\'re that\'s what\'s');
	/* Words and phrases that start a new clause: conjunctions, relative words, subordinators and "to". */
	const CLAUSE_WORDS = list('and but or which who whom whose that what why to after although as because before if once since than though till ' +
		'unless until when whenever where whereas wherever whether while lest provided supposing do does \u2013').concat(['even if', 'even though',
		'so that', 'in order that', 'by the time', 'no matter how']);
	const IRREGULAR_PARTICIPLES = new Set(list('arisen awoken beaten become begun bent bet bid bidden bitten bled blown bound broken bred brought ' +
		'built burnt bought caught chosen clung come cost crept cut dealt done drawn dreamt driven drunk dug eaten fallen fed felt fought ' +
		'fit found fled flung flown forbidden forecast foreseen forgotten forgiven forsaken frozen given gone ground grown had hung heard hidden ' +
		'hit held hurt kept knelt knit known laid led leant leapt learnt left lent let lain lit lost made meant met mown paid proven put ' +
		'quit read rid ridden rung risen run sawn said seen sought sold sent set sewn shaken shaven shorn shed shone shod shot shown ' +
		'shrunk shut sung sunk sat slain slept slid slung slit smelt sown spoken sped spelt spent spilt spun spat split spoilt spread ' +
		'sprung stood stolen stuck stung stunk strewn stridden struck strung striven sworn swept swollen swum swung taken taught torn ' +
		'told thought thrived thrown thrust trodden undertaken understood unstuck upheld upset woken worn woven wed wept won wound withdrawn withheld ' +
		'withstood wrung written'));
	/* Words ending in -ed that are adjectives or nouns here, not passive participles. */
	const NOT_PARTICIPLES = new Set(list('accompanied aforementioned aged ahead based bed bedded beloved bled bloodshed blessed bred breed certified ' +
		'creed crooked cursed curated deed denied dogged embed embedded exceed excited feed fled flowerbed forehead greed hotbed hundred indeed ' +
		'infrared instead jagged kindred led located louvered louvred motorised motorized multifaceted naked need notified overhead oversized ' +
		'proceed qualified ragged red redhead reed related remedied riverbed rugged sacred seabed seed shed shred sled sofabed specified speed ' +
		'sped stead steed succeed sunbed talented themed uncluttered unencumbered unexpired unincorporated unobstructed unparalleled unwed ' +
		'verified watershed wed weed wicked'));
	/* A word after an article or a preposition is not a participle here: "is in the closed position". */
	const NO_DIRECT_BEFORE_PARTICIPLE = new Set(list('a an the having more most less least about above across after against along alongside amid among around as at atop before ' +
		'behind below beneath beside between beyond by down during except for from in inside into like near of off on onto opposite out ' +
		'outside over past per since through throughout to toward towards under underneath until up upon via with within without'));
	/*
	 * A modal, a form of "have" or "do", or a linking or reporting verb between "be/get" and the participle: no passive
	 * ("is able to say", "is what we have built").
	 */
	const NO_BETWEEN_AUX_AND_PARTICIPLE = new Set(list('can cannot can\'t could couldn\'t could\'ve may might must shall shan\'t should shouldn\'t ' +
		'will won\'t would wouldn\'t would\'ve ought need needs needn\'t dare dares dared do don\'t does doesn\'t did didn\'t done have haven\'t ' +
		'has hasn\'t had hadn\'t i\'ve you\'ve we\'ve they\'ve i\'d you\'d he\'d she\'d it\'d we\'d they\'d i\'ll you\'ll he\'ll she\'ll ' +
		'it\'ll we\'ll they\'ll there\'s there\'re there\'ll here\'s here\'re appear appears appeared become becomes became come comes came ' +
		'keep keeps kept remain remains remained stay stays stayed turn turns turned say says said ask asks asked think thinks thought ' +
		'tell tells told explain explains explained state states stated claim claims claimed seem seems seemed let lets let\'s make makes made ' +
		'want wants go goes went gone take takes took taken put puts use uses used try tries tried mean means meant call calls called ' +
		'base bases based add adds added contain contains contained consist consists consisted ensure ensures ensured show shows showed shown ' +
		'suggest suggests suggested discuss discusses discussed announce announces announced understand understands understood talk talks talked'));

	/* Titles and similar abbreviations that do not end a sentence. */
	const ABBREVIATIONS = list('a.d. adm. adv. b.c. br. brig. capt. cmdr. col. cpl. cpt. dr. esq. fr. gen. gov. hon. jr. lt. maj. mr. mrs. ' +
		'ms. msgr. mt. mx. no. prof. pvt. rep. rev. sen. sgt. sr. st. supt. vs. i.e. e.g. viz.');

	/* Alt text: phrases that say nothing about the image, and redundant openings ("Image of ..."). */
	const NON_DESCRIPTIVE_ALT = /^(?:(?:(?:a|an|the)\s+)?(?:(?:product|gallery|featured|hero|main|banner|background|header)\s+)?(?:image|img|picture|pic|photo|photograph|screenshot)|(?:(?:a|an|the)\s+)?(?:product|gallery|banner|header|background)|untitled(?:\s+design)?|unnamed|file|file\s*name|download|placeholder|default|none|n\/a|null|undefined|todo|alt|alt\s+text|add\s+alt\s+text|alternative\s+text|(?:image\s+|picture\s+)?description|insert\s+description\s+here|no\s+image(?:\s+available)?|image\s+not\s+found|coming\s+soon|thumbnail|logo|icon|profile\s+(?:picture|photo))$/i;
	const REDUNDANT_ALT_START = /^(?:(?:(?:a|an)\s+)?(?:image|picture|photo|photograph)\s+(?:of|showing|that\s+shows|which\s+shows|depicting|that\s+depicts|portraying)|(?:the|this)\s+(?:image|picture|photo|photograph)\s+(?:shows|depicts|portrays))(?![\p{L}\p{N}_])/iu;

	/* ============================================================ characters */

	const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00a0', rsquo: '’', lsquo: '‘', rdquo: '”', ldquo: '“',
		ndash: '–', mdash: '—', hellip: '…', laquo: '«', raquo: '»', copy: '©', reg: '®', trade: '™', middot: '·', bull: '•', times: '×',
		eacute: 'é', egrave: 'è', aacute: 'á', agrave: 'à', ouml: 'ö', uuml: 'ü', auml: 'ä', szlig: 'ß', deg: '°', frac12: '½', sup2: '²',
		shy: '\u00ad', thinsp: '\u2009', ensp: '\u2002', emsp: '\u2003', zwj: '\u200d', zwnj: '\u200c', lrm: '\u200e', rlm: '\u200f',
		rarr: '→', larr: '←', uarr: '↑', darr: '↓', harr: '↔', rArr: '⇒', lArr: '⇐', hArr: '⇔', starf: '★', star: '☆', check: '✓', cross: '✗',
		euro: '€', pound: '£', yen: '¥', cent: '¢', dollar: '$', sect: '§', para: '¶', plusmn: '±', divide: '÷', frac14: '¼', frac34: '¾',
		sup1: '¹', sup3: '³', micro: 'µ', iexcl: '¡', iquest: '¿', ordf: 'ª', ordm: 'º', not: '¬', acute: '´', cedil: '¸', sbquo: '‚', bdquo: '„',
		dagger: '†', Dagger: '‡', permil: '‰', lsaquo: '‹', rsaquo: '›', prime: '′', Prime: '″', minus: '−', infin: '∞', asymp: '≈', ne: '≠',
		le: '≤', ge: '≥', equiv: '≡', hearts: '♥', ccedil: 'ç', Ccedil: 'Ç', ntilde: 'ñ', Ntilde: 'Ñ', oacute: 'ó', uacute: 'ú', iacute: 'í',
		Eacute: 'É', ecirc: 'ê', acirc: 'â', ocirc: 'ô', icirc: 'î', ucirc: 'û', euml: 'ë', iuml: 'ï', aring: 'å', atilde: 'ã', otilde: 'õ',
		oslash: 'ø', aelig: 'æ', igrave: 'ì', ograve: 'ò', ugrave: 'ù', yacute: 'ý', Ouml: 'Ö', Uuml: 'Ü', Auml: 'Ä', colon: ':', comma: ',',
		period: '.', excl: '!', quest: '?', lpar: '(', rpar: ')', sol: '/', bsol: '\\', num: '#', percnt: '%', ast: '*', plus: '+', equals: '=',
		semi: ';', commat: '@', lowbar: '_', verbar: '|', vert: '|', tilde: '\u02dc', circ: '\u02c6' };

	/*
	 * Named entities that Yoast SEO keeps as they are while it splits sentences and words: "page.&nbsp;Next" is one
	 * sentence and "2&ndash;4" one word. We keep them as private-use characters and change them back afterwards.
	 */
	const KEPT_ENTITIES = list('amp lt gt quot apos ndash mdash copy reg trade pound yen euro dollar deg asymp ne nbsp');
	const KEPT_CHAR = {};
	const KEPT_VALUE = {};
	KEPT_ENTITIES.forEach(function (e, n) {
		const ch = String.fromCharCode(0xe000 + n);
		KEPT_CHAR[e] = ch;
		KEPT_VALUE[ch] = e === 'nbsp' ? '\u00a0' : ENTITIES[e];
	});
	const KEPT_RE = /[\ue000-\ue011]/g;

	/** Change the kept entities back to their characters. */
	function unkeep(s) {
		return String(s).replace(KEPT_RE, function (ch) { return KEPT_VALUE[ch]; });
	}

	/** Decode entities, but keep the entities in KEPT_ENTITIES as private-use characters. */
	function decodeKeeping(s) {
		return decodeEntities(String(s || '').replace(/&([a-z]+);/gi, function (m, e) {
			const k = e.toLowerCase();
			return KEPT_CHAR[k] !== undefined ? KEPT_CHAR[k] : m;
		}));
	}

	/* Punctuation that is cut from the start and end of a word. Some of these are full-width (CJK) forms. */
	const PUNCTUATION = '–-()_[]’‘“”〝〞〟‟„"\'.?!:;,¿¡«»‹›—×+&\u06d4\u061f\u060c\u061b。｡！‼？⁇⁉⁈‥…・ー、〃〄〆〇〈〉《》「」『』【】' +
		'〒〓〔〕〖〗〘〙〚〛〜〠〶〼〽｛｝｜～｟｠｢｣､［］･￥＄％＠＆＇（）＊／：；＜＞＼<>';
	const PUNCT_CLASS = '[' + PUNCTUATION.replace(/[\]\\^-]/g, '\\$&') + ']';
	const PUNCT_START = new RegExp('^' + PUNCT_CLASS + '+');
	const PUNCT_END = new RegExp(PUNCT_CLASS + '+$');

	/* Characters around a whole word (for word matching). */
	const BOUNDARY = ' \\u00a0\\u2014\\u06d4\\u061f\\u060c\\u061b\\n\\r\\t.,()”“〝〞〟‟„"+\\-;!¡?¿:/»«‹›<>';
	const QUOTE_CHARS = "'‘’‛`";

	function decodeEntities(s) {
		return String(s || '').replace(/&(#x[0-9a-f]+|#\d+|[a-z][a-z0-9]*);/gi, function (m, e) {
			if (e[0] === '#') {
				const code = e[1] === 'x' || e[1] === 'X' ? parseInt(e.slice(2), 16) : parseInt(e.slice(1), 10);
				return code > 0 && code < 0x110000 ? String.fromCodePoint(code) : m;
			}
			const v = ENTITIES[e] !== undefined ? ENTITIES[e] : ENTITIES[e.toLowerCase()];
			return v === undefined ? m : v;
		});
	}

	function normalizeQuotes(s) {
		return String(s).replace(/['‘’‛`‹›]/g, "'").replace(/[“”〝〞〟‟„『』«»]/g, '"');
	}

	function unifySpaces(s) {
		return String(s).replace(/[\u00a0\u1680\u2000-\u200a\u202f\u205f\u3000]/g, ' ');
	}

	function removeDiacritics(s) {
		return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ß/g, 'ss').replace(/æ/g, 'ae').replace(/ø/g, 'o');
	}

	function escapeRegExp(s) {
		return String(s).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
	}

	/** Remove punctuation at the start and end of a word. */
	function trimPunctuation(token) {
		return String(token).replace(/\u00a0/g, ' ').replace(/\\/g, '').replace(PUNCT_START, '').replace(PUNCT_END, '');
	}

	/** Split a sentence into tokens: words, single spaces and dashes, and punctuation marks cut from the words. */
	function tokenize(text) {
		if (!text) {
			return [];
		}
		const out = [];
		String(text).split(/([\s\u00a0\u2013\u2014\-[\]\ue011])/).forEach(function (raw) {
			if (raw === '') {
				return;
			}
			const pre = [];
			const post = [];
			let t = raw;
			while (t && PUNCT_START.test(t)) {
				pre.push(t[0]);
				t = t.slice(1);
			}
			while (t && PUNCT_END.test(t) && ABBREVIATIONS.indexOf(t.toLowerCase()) === -1) {
				post.unshift(t[t.length - 1]);
				t = t.slice(0, -1);
			}
			pre.concat([t], post).forEach(function (x) {
				if (x !== '') {
					out.push(unkeep(x));
				}
			});
		});
		return out;
	}

	/**
	 * Words of a token list. With joinHyphens, "record-breaking" is one word (sentence and paragraph length);
	 * without it, two words (keyphrase density).
	 */
	function wordsFromTokens(tokens, joinHyphens) {
		let w = tokens.slice();
		if (joinHyphens) {
			let i = w.indexOf('-');
			while (i !== -1) {
				if (i === 0 || i === w.length - 1) {
					w.splice(i, 1);
				} else {
					w.splice(i - 1, 3, w[i - 1] + '-' + w[i + 1]);
				}
				i = w.indexOf('-');
			}
		}
		return w.map(trimPunctuation).filter(function (x) { return x.trim() !== ''; });
	}

	/** Words of a plain text: split on white space, punctuation removed (text length, subheading sections). */
	function plainWords(text) {
		const t = unifySpaces(String(text || '').replace(/<[^>]*>/g, ' ')).replace(/\s{2,}/g, ' ').trim();
		if (!t) {
			return [];
		}
		return t.split(/\s/).map(trimPunctuation).filter(function (x) { return x.trim() !== ''; });
	}

	/** Lower-case words of a text (hyphens and dashes separate words). For keyphrases and word lists. */
	function words(text) {
		const t = unifySpaces(String(text || '').replace(/<[^>]*>/g, ' ')).toLowerCase();
		return t.split(/[\s–\-]+/).map(trimPunctuation).filter(function (x) { return x.trim() !== ''; });
	}

	function countWords(text) {
		return plainWords(text).length;
	}

	function stripTags(html) {
		return decodeEntities(String(html || '').replace(/<[^>]*>/g, ' ')).replace(/\s+/g, ' ').trim();
	}

	/* ============================================================ word forms */

	const UNDOUBLE = /([bdgmnprt])\1$/;

	/** A small English stemmer: plural -s/-es/-ies, -ing, -ed and a final -e are removed. Used to find word forms. */
	function stem(word) {
		let w = String(word || '').toLowerCase().replace(/[’‘`]/g, "'");
		w = w.replace(/'s$/, '').replace(/'$/, '');
		if (w.length <= 3 || /\d/.test(w)) {
			return w;
		}
		if (/ies$/.test(w) && w.length > 4) {
			w = w.slice(0, -3) + 'y';
		} else if (/sses$/.test(w)) {
			w = w.slice(0, -2);
		} else if (/(?:xes|ches|shes|zes)$/.test(w)) {
			w = w.slice(0, -2);
		} else if (/s$/.test(w) && !/(?:ss|us|is)$/.test(w)) {
			w = w.slice(0, -1);
		}
		if (/ing$/.test(w) && w.length > 5) {
			w = w.slice(0, -3);
			if (UNDOUBLE.test(w)) {
				w = w.slice(0, -1);
			}
		} else if (/ied$/.test(w) && w.length > 4) {
			w = w.slice(0, -3) + 'y';
		} else if (/ed$/.test(w) && w.length > 4) {
			w = w.slice(0, -2);
			if (UNDOUBLE.test(w)) {
				w = w.slice(0, -1);
			}
		}
		if (/e$/.test(w) && w.length > 3) {
			w = w.slice(0, -1);
		}
		if (/y$/.test(w) && w.length > 3) {
			w = w.slice(0, -1) + 'i';
		}
		return w;
	}

	/* ============================================================ HTML */

	const VOID_TAGS = new Set(list('area base br col embed hr img input keygen link meta param source track wbr'));
	const RAW_TEXT_TAGS = new Set(list('script style textarea title xmp noembed noframes'));
	const CLOSES_P = new Set(list('address article aside blockquote center details dialog dir div dl fieldset figcaption figure footer form ' +
		'h1 h2 h3 h4 h5 h6 header hgroup hr li main menu nav ol p pre section table ul'));
	const P_SCOPE_STOP = new Set(list('button table td th caption object template marquee applet html'));
	/* Inline (phrasing) elements: runs of these inside a block element form an implicit paragraph. */
	const PHRASING = new Set(list('b big i small tt abbr acronym cite code dfn em kbd strong samp time var a bdo br img map object q script ' +
		'span sub sup button input label select textarea'));
	/* Elements whose text never counts. EMPTIED: removed before the sentences are made. REMOVED: removed afterwards. */
	const EMPTIED = new Set(list('code kbd math q samp script var #comment cite form map noscript output'));
	const REMOVED = new Set(list('base blockquote canvas code head iframe input kbd link math meta meter noscript object portal pre progress ' +
		'q samp script slot style svg template textarea title var #comment cite form map output'));
	const REMOVED_CLASSES = list('yoast-table-of-contents yoast-reading-time__wrapper yoast-ai-summarize');
	/* Elements left out of the "filtered HTML" (text length, subheading sections, links, passive voice). */
	const IGNORED_TAGS = new Set(list('script style code pre blockquote textarea'));
	/* Block elements: they separate sentences in the filtered HTML. */
	const BLOCK_TAGS = new Set(list('address article aside blockquote canvas dd div dl fieldset figcaption figure footer form h1 h2 h3 h4 h5 h6 ' +
		'header hgroup hr li main nav noscript ol output p pre section table tfoot ul video'));

	function parseAttrs(s) {
		const out = {};
		const re = /([^\s"'>/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
		let m;
		while ((m = re.exec(s || '')) !== null) {
			const v = m[2] !== undefined ? m[2] : (m[3] !== undefined ? m[3] : (m[4] !== undefined ? m[4] : ''));
			const k = m[1].toLowerCase();
			if (!(k in out)) {
				out[k] = decodeEntities(v);
			}
		}
		return out;
	}

	/** A tolerant HTML parser: elements, text and comments. Closes <p> and <li> the way a browser does. */
	function parseDom(html) {
		const root = { name: '#root', attrs: {}, children: [] };
		const stack = [root];
		const top = function () { return stack[stack.length - 1]; };
		const add = function (node) { top().children.push(node); };
		const text = function (t) {
			if (t) {
				add({ name: '#text', value: decodeKeeping(t) });
			}
		};
		const closeUntil = function (name, stops) {
			for (let i = stack.length - 1; i > 0; i--) {
				if (stack[i].name === name) {
					stack.length = i;
					return true;
				}
				if (stops && stops.has(stack[i].name)) {
					return false;
				}
			}
			return false;
		};
		const s = String(html || '');
		const re = /<!--([\s\S]*?)(?:-->|$)|<![^>]*>|<\?[^>]*>|<\/([a-zA-Z][\w:-]*)[^>]*>|<([a-zA-Z][\w:-]*)((?:\s+[^\s"'>/=]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>/g;
		let last = 0;
		let m;
		while ((m = re.exec(s)) !== null) {
			text(s.slice(last, m.index));
			last = re.lastIndex;
			if (m[0].startsWith('<!--')) {
				add({ name: '#comment', value: m[1] || '' });
			} else if (m[2]) {
				const name = m[2].toLowerCase();
				if (name === 'br') {
					add({ name: 'br', attrs: {}, children: [] });
				} else {
					closeUntil(name, null);
				}
			} else if (m[3]) {
				const name = m[3].toLowerCase();
				if (name === 'li') {
					closeUntil('li', new Set(['ul', 'ol', 'menu']));
				} else if (name === 'dt' || name === 'dd') {
					closeUntil('dt', new Set(['dl'])) || closeUntil('dd', new Set(['dl']));
				} else if (name === 'tr') {
					closeUntil('tr', new Set(['table', 'tbody', 'thead', 'tfoot']));
				} else if (name === 'td' || name === 'th') {
					closeUntil('td', new Set(['tr', 'table'])) || closeUntil('th', new Set(['tr', 'table']));
				} else if (name === 'option') {
					closeUntil('option', new Set(['select', 'datalist']));
				}
				if (CLOSES_P.has(name)) {
					closeUntil('p', P_SCOPE_STOP);
				}
				if (/^h[1-6]$/.test(name) && /^h[1-6]$/.test(top().name)) {
					stack.pop();
				}
				const node = { name: name, attrs: parseAttrs(m[4]), children: [] };
				add(node);
				const inForeign = stack.some(function (n) { return n.name === 'svg' || n.name === 'math'; });
				if (RAW_TEXT_TAGS.has(name)) {
					const end = new RegExp('</' + name + '\\s*>', 'i');
					const rest = s.slice(last);
					const e = end.exec(rest);
					const raw = e ? rest.slice(0, e.index) : rest;
					if (raw) {
						node.children.push({ name: '#text', value: name === 'script' || name === 'style' ? raw : decodeKeeping(raw) });
					}
					last = re.lastIndex = e ? last + e.index + e[0].length : s.length;
				} else if (!VOID_TAGS.has(name) && !(m[5] && inForeign)) {
					stack.push(node);
				}
			}
		}
		text(s.slice(last));
		return root;
	}

	function isPhrasing(name) {
		return name === '#text' || PHRASING.has(name);
	}

	function isHeadingName(name) {
		return /^h[1-6]$/.test(name);
	}

	function isWhitespaceText(node) {
		return node.name === '#text' && /^[\n\s]+$/.test(node.value);
	}

	/** Group runs of inline nodes into implicit paragraphs. White space and a double line break end a run. */
	function groupInline(nodes) {
		const out = [];
		let run = null;
		nodes.forEach(function (n, i) {
			const prev = nodes[i - 1];
			const next = nodes[i + 1];
			const doubleBreak = n.name === 'br' && ((prev && prev.name === 'br') || (next && next.name === 'br'));
			if (isPhrasing(n.name) && !isWhitespaceText(n) && !doubleBreak) {
				if (!run) {
					run = { name: 'p', implicit: true, attrs: {}, children: [] };
				}
				run.children.push(n);
			} else {
				if (run) {
					out.push(run);
					run = null;
				}
				out.push(n);
			}
		});
		if (run) {
			out.push(run);
		}
		return out;
	}

	function adapt(node) {
		if (node.name === '#text' || node.name === '#comment') {
			return { name: node.name, value: node.value };
		}
		let children = (node.children || []).map(adapt);
		const block = !(node.name === 'p' || isPhrasing(node.name) || isHeadingName(node.name));
		let name = node.name;
		if (block) {
			children = groupInline(children);
		}
		if (name === 'p' && children.some(function (c, i) { return c.name === 'br' && children[i + 1] && children[i + 1].name === 'br'; })) {
			name = 'p-overarching';
			children = groupInline(children);
		}
		return { name: name, attrs: node.attrs || {}, children: children, implicit: !!node.implicit };
	}

	function innerText(node) {
		let t = '';
		(node.children || []).forEach(function (c) {
			if (c.name === '#text') {
				t += c.value;
			} else if (c.name === 'br') {
				t += '\n';
			} else {
				t += innerText(c);
			}
		});
		return t;
	}

	function hasRemovedClass(node) {
		const cls = (node.attrs && node.attrs.class ? node.attrs.class : '').split(/\s+/);
		return REMOVED_CLASSES.some(function (c) { return cls.indexOf(c) !== -1; }) || (node.attrs && node.attrs.id === 'breadcrumbs');
	}

	/** Empty the elements whose text never counts, then make sentences for paragraphs and headings. */
	function prepare(node) {
		if (EMPTIED.has(node.name)) {
			node.children = [];
		}
		if (node.children) {
			node.children.forEach(prepare);
		}
		if ((node.name === 'p' || isHeadingName(node.name)) && node.children) {
			node.sentences = splitIntoSentences(innerText(node)).map(function (t) {
				return { text: unkeep(t), tokens: tokenize(t) };
			});
		}
		return node;
	}

	function filterTree(node) {
		if (node.name !== '#text' && (REMOVED.has(node.name) || hasRemovedClass(node))) {
			return null;
		}
		if (node.children) {
			node.children = node.children.map(filterTree).filter(Boolean);
			if (node.implicit && !node.children.length) {
				return null;
			}
		}
		return node;
	}

	function findAll(node, test, out, parent) {
		out = out || [];
		(node.children || []).forEach(function (c) {
			c.parent = node;
			if (test(c)) {
				out.push(c);
			}
			findAll(c, test, out, node);
		});
		return out;
	}

	/** The HTML without the ignored elements; text decoded, attributes rewritten. */
	function filteredHtml(dom) {
		const out = [];
		const walk = function (n) {
			(n.children || []).forEach(function (c) {
				if (c.name === '#text') {
					out.push(unkeep(c.value));
					return;
				}
				if (c.name === '#comment') {
					return;
				}
				const cls = c.attrs && c.attrs.class ? c.attrs.class.split(' ') : [];
				if (IGNORED_TAGS.has(c.name) || cls.some(function (x) { return REMOVED_CLASSES.indexOf(x) !== -1; })) {
					return;
				}
				out.push('<' + c.name + Object.keys(c.attrs || {}).map(function (k) { return ' ' + k + '=\'' + c.attrs[k] + '\''; }).join('') + '>');
				walk(c);
				out.push('</' + c.name + '>');
			});
		};
		walk(dom);
		return out.join('');
	}

	/**
	 * Read the HTML of a page (rendered post content) into everything that the checks need.
	 * text: the plain text (paragraphs and headings, one per line).
	 */
	function parseHtml(html) {
		const dom = parseDom(html);
		const tree = filterTree(prepare(adapt(dom))) || { name: '#root', children: [] };
		const units = findAll(tree, function (n) { return !!n.sentences; });
		const headings = units.filter(function (n) { return isHeadingName(n.name); }).map(function (n) {
			return { level: Number(n.name[1]), text: unkeep(innerText(n)).replace(/\s+/g, ' ').trim(), node: n };
		});
		const fhtml = filteredHtml(dom);
		const anchors = (fhtml.match(/<a[\s]+(?:[^>]+)>[\s\S]*?<\/a>/gi) || []).map(function (a) {
			const href = /href=(["'])([^"']+)\1/i.exec(a);
			const rel = /\srel='([^']*)'/i.exec(a);
			return { href: href ? href[2] : '', rel: rel ? rel[1].toLowerCase() : '', text: stripTags(a) };
		});
		const sentences = [];
		units.forEach(function (u) { u.sentences.forEach(function (s) { sentences.push(s); }); });
		return {
			tree: tree,
			units: units,
			sentences: sentences,
			headings: headings,
			paragraphs: units.filter(function (n) { return n.name === 'p'; }),
			images: findAll(tree, function (n) { return n.name === 'img'; }).map(function (n) {
				return { src: n.attrs.src || '', alt: n.attrs.alt === undefined ? null : n.attrs.alt };
			}),
			treeAnchors: findAll(tree, function (n) { return n.name === 'a'; }).map(function (n) {
				// raw: with the kept entities as placeholders (Yoast SEO compares link texts in that form).
				return { href: n.attrs.href || '', text: unkeep(innerText(n)), raw: innerText(n) };
			}),
			links: anchors,
			filtered: fhtml,
			hasText: String(html || '') !== '',
			text: units.map(function (u) { return unkeep(innerText(u)).replace(/\s+/g, ' ').trim(); }).filter(Boolean).join('\n'),
			wordCount: countWords(fhtml),
		};
	}

	/* ============================================================ sentences */

	const WRAPPER_TAGS = new Set(list('p div h1 h2 h3 h4 h5 h6 span li main'));
	const DELIMITERS = '”〞〟„』›»’‛`"?!…\u06d4\u061f';

	function isQuote(ch) {
		const n = normalizeQuotes(ch || '');
		return n === "'" || n === '"';
	}

	function isSentenceStartChar(ch) {
		if (!ch) {
			return false;
		}
		return ch !== ch.toLocaleLowerCase() || /^[\u0590-\u05fe\u0600-\u06ff\ufb8a\u067e\u0686\u06af]$/.test(ch) || !isNaN(parseInt(ch, 10)) ||
			isQuote(ch) || ch === '¿' || ch === '¡' || ch === '<';
	}

	/** Cut a text (with or without inline HTML tags) into tokens for the sentence splitter. */
	function sentenceTokens(text, withTags) {
		const out = [];
		const s = String(text);
		let i = 0;
		while (i < s.length) {
			const ch = s[i];
			if (withTags && ch === '<') {
				const end = s.indexOf('>', i);
				if (end !== -1 && /^<\/?[^\s<>]/.test(s.slice(i, end + 1))) {
					const tag = s.slice(i, end + 1);
					out.push({ type: tag[1] === '/' ? 'html-end' : 'html-start', src: tag });
					i = end + 1;
					continue;
				}
			}
			if (ch === '.') {
				out.push({ type: 'full-stop', src: '.' });
				i++;
				continue;
			}
			if (DELIMITERS.indexOf(ch) !== -1) {
				out.push({ type: 'delimiter', src: ch });
				i++;
				continue;
			}
			const bracket = /^\s*([[({]|[\])}])\s*/.exec(s.slice(i));
			const prevType = out.length ? out[out.length - 1].type : null;
			if (bracket && (bracket[0][0] === bracket[1] || prevType !== 'sentence')) {
				out.push({ type: '([{'.indexOf(bracket[1]) !== -1 ? 'block-start' : 'block-end', src: bracket[0] });
				i += bracket[0].length;
				continue;
			}
			let j = i;
			while (j < s.length && s[j] !== '.' && DELIMITERS.indexOf(s[j]) === -1 && '()[]{}'.indexOf(s[j]) === -1 && !(withTags && s[j] === '<')) {
				j++;
			}
			if (j === i) {
				j = i + 1;
			}
			out.push({ type: 'sentence', src: s.slice(i, j) });
			i = j;
		}
		return out;
	}

	function endsWithAbbreviation(sentence) {
		const lower = sentence.toLowerCase();
		return ABBREVIATIONS.some(function (a) {
			if (!lower.endsWith(a)) {
				return false;
			}
			const before = lower.charAt(lower.length - a.length - 1);
			return before === '' || new RegExp('[' + BOUNDARY + "']").test(before);
		});
	}

	/**
	 * Split a text into sentences. A full stop ends a sentence when a space and a capital letter, a number or a quote
	 * follow, and not after a title such as "Dr."; "?" and "!" end a sentence when a space follows.
	 */
	function splitIntoSentences(text, withTags) {
		let tokens = sentenceTokens(text, withTags);
		// A sentence wrapped in one element (<p>, <div>, <span>, <li>, ...): the outer tags are not part of it.
		let sliced = true;
		while (withTags && sliced && tokens.length > 1) {
			sliced = false;
			const f = tokens[0];
			const l = tokens[tokens.length - 1];
			if (f.type === 'html-start' && l.type === 'html-end') {
				const a = /^<\/?([^\s>]+)/.exec(f.src)[1].toLowerCase();
				if (a === /^<\/?([^\s>]+)/.exec(l.src)[1].toLowerCase() && WRAPPER_TAGS.has(a)) {
					tokens = tokens.slice(1, -1);
					sliced = true;
				}
			}
		}
		const out = [];
		let cur = '';
		const isStart = function (t) { return !!t && (t.type === 'html-start' || t.type === 'html-end' || t.type === 'block-start'); };
		const isEnding = function (t) { return !!t && (t.type === 'full-stop' || t.type === 'delimiter'); };
		const nextChars = function (i) {
			return ((tokens[i + 1] ? tokens[i + 1].src : '') + (tokens[i + 2] ? tokens[i + 2].src : '')).replace(/\s+/, ' ');
		};
		const valid = function (i) {
			const n = nextChars(i);
			if ((n.length >= 2 && isSentenceStartChar(n[1]) && /\s/.test(n[0])) || isStart(tokens[i + 1])) {
				out.push(cur);
				cur = '';
			}
		};
		tokens.forEach(function (t, i) {
			const next = tokens[i + 1];
			const prev = tokens[i - 1];
			switch (t.type) {
				case 'html-start':
				case 'html-end':
					if (/^<\/?br/i.test(t.src)) {
						out.push(cur);
						cur = '';
					} else {
						cur += t.src;
					}
					break;
				case 'sentence':
				case 'block-start':
					cur += t.src;
					break;
				case 'delimiter':
					cur += t.src;
					if (next && next.type !== 'block-end' && next.type !== 'delimiter' && /\s/.test(next.src[0])) {
						if (isQuote(t.src) && prev && prev.src !== '.') {
							break;
						}
						if (isQuote(t.src) || t.src === '…') {
							valid(i);
						} else {
							out.push(cur);
							cur = '';
						}
					}
					break;
				case 'full-stop': {
					cur += '.';
					const n = nextChars(i);
					if (endsWithAbbreviation(cur) || (n.length >= 2 && !isNaN(parseInt(n[0], 10)))) {
						break;
					}
					const second = tokens[i + 2];
					if (prev && prev.type === 'sentence' && new RegExp('(^|[' + BOUNDARY + "'])[A-Za-z]$").test(prev.src) && next &&
						next.type === 'sentence' && next.src.trim().length === 1 && second && second.type === 'full-stop') {
						break; // initials: "J. R. Smith"
					}
					valid(i);
					break;
				}
				case 'block-end': {
					cur += t.src;
					const n = nextChars(i);
					const start = n.length >= 2 ? n[0] : '';
					if ((n.length >= 2 && !isNaN(parseInt(n[0], 10))) || (isEnding(prev) && !(isSentenceStartChar(start) || isStart(next)))) {
						break;
					}
					if (isEnding(prev) && (isStart(next) || isSentenceStartChar(start))) {
						out.push(cur);
						cur = '';
					}
					break;
				}
			}
		});
		if (cur !== '') {
			out.push(cur);
		}
		if (out.length && /^\s+$/.test(out[out.length - 1])) {
			out.pop();
		}
		return out;
	}

	/** Sentences of a plain text (trimmed, without empty ones). Line breaks end a sentence. */
	function splitSentences(text) {
		const out = [];
		String(text || '').split(/\n\r|\n|\r/).forEach(function (line) {
			splitIntoSentences(line).forEach(function (s) {
				if (s.trim()) {
					out.push(s.trim());
				}
			});
		});
		return out;
	}

	/** Sentences of HTML: block elements and line breaks separate them; tags are removed from the result. */
	function htmlSentences(html) {
		const blocks = [];
		let cur = '';
		// As in Yoast SEO, a tag counts as a block tag when its name starts with a block name ("<path>" is read as "<p>").
		const blockTag = new RegExp('^</?(?:' + Array.from(BLOCK_TAGS).join('|') + ')', 'i');
		String(html || '').replace(/<!--[\s\S]*?-->/g, '').replace(/<img(?:[^>]+)?>(?:<\/img>)*/gi, '').split(/(<\/?[a-zA-Z][^>]*>)/).forEach(function (part) {
			if (/^<\/?[a-zA-Z]/.test(part) && blockTag.test(part)) {
				blocks.push(cur);
				cur = '';
			} else {
				cur += part;
			}
		});
		blocks.push(cur);
		const out = [];
		blocks.forEach(function (b) {
			b.split(/\n\r|\n|\r/).forEach(function (line) {
				if (!line.trim()) {
					return;
				}
				splitIntoSentences(line, true).forEach(function (s) {
					const t = s.trim();
					if (t) {
						out.push(t);
					}
				});
			});
		});
		return out;
	}

	/* ============================================================ matching */

	function boundaryRegex(word) {
		return new RegExp('(^|[' + BOUNDARY + QUOTE_CHARS + '])' + escapeRegExp(word) + '($|[' + BOUNDARY + ']|[' + QUOTE_CHARS + '][' + BOUNDARY + '])', 'gi');
	}

	/** How often a word (or phrase) occurs in a text as a whole word. Quotes are the same; "café" also finds "cafe". */
	function countWord(text, word) {
		const t = normalizeQuotes(unifySpaces(text));
		const w = normalizeQuotes(word);
		if (!w) {
			return { count: 0, position: -1 };
		}
		const re = boundaryRegex(w);
		const first = t.match(re) || [];
		const rest = t.replace(re, '');
		const second = rest.match(boundaryRegex(removeDiacritics(w))) || [];
		const m = new RegExp(re.source, 'i').exec(t);
		return { count: first.length + second.length, position: m ? m.index + (m[1] ? m[1].length : 0) : -1 };
	}

	/** Does a token (one word of a sentence) match a word form? */
	function tokenMatches(token, form) {
		if (!form) {
			return false;
		}
		token = normalizeQuotes(token);
		form = normalizeQuotes(form);
		const re = boundaryRegex(form);
		if (re.test(token)) {
			return true;
		}
		const plain = removeDiacritics(form);
		return plain !== form && boundaryRegex(plain).test(token);
	}

	/** Keyphrase words: lower case, split on spaces and hyphens, function words dropped (unless there are only function words). */
	function keyphraseWords(keyphrase) {
		const all = words(keyphrase);
		const content = all.filter(function (w) { return !FUNCTION_WORDS.has(w); });
		return content.length ? content : all;
	}

	function isExactRequest(keyphrase) {
		const k = String(keyphrase || '').trim();
		return k.length > 2 && /^["“”„]/.test(k) && /["“”„]$/.test(k);
	}

	/**
	 * The forms of each keyphrase word: the word itself and the words in the text (and title, description, slug) with
	 * the same stem. paperWords: lower-case words of the page.
	 */
	function topicForms(keyphrase, synonyms, paperWords) {
		const byStem = {};
		(paperWords || []).forEach(function (w) {
			const s = stem(w);
			if (!byStem[s]) {
				byStem[s] = new Set();
			}
			byStem[s].add(normalizeQuotes(w));
		});
		const one = function (phrase) {
			const p = String(phrase || '').trim().toLowerCase();
			if (!p) {
				return [];
			}
			if (isExactRequest(p)) {
				return [[p.slice(1, -1).trim()]];
			}
			return keyphraseWords(p).map(function (w) {
				const original = normalizeQuotes(w);
				const forms = new Set([original]);
				(byStem[stem(original)] || []).forEach(function (f) {
					if (!FUNCTION_WORDS.has(f) || FUNCTION_WORDS.has(original)) {
						forms.add(f);
					}
				});
				return Array.from(forms);
			});
		};
		return {
			keyphrase: String(keyphrase || '').trim(),
			exact: isExactRequest(keyphrase),
			keyphraseForms: one(keyphrase),
			synonymsForms: String(synonyms || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean).map(one)
				.filter(function (f) { return f.length; }),
		};
	}

	/** Share (0-100) of the keyphrase words found in a text (keyphrase or the best synonym). */
	function findTopic(forms, text, useSynonyms) {
		const one = function (wordForms) {
			if (!wordForms.length) {
				return { percent: 0, position: -1 };
			}
			let found = 0;
			let position = -1;
			wordForms.forEach(function (fs) {
				let n = 0;
				Array.from(new Set(fs)).forEach(function (f) {
					const r = countWord(text, f);
					n += r.count;
					if (r.position >= 0 && (position < 0 || r.position < position)) {
						position = r.position;
					}
				});
				if (n > 0) {
					found++;
				}
			});
			return { percent: Math.round(found / wordForms.length * 100), position: position };
		};
		let best = one(forms.keyphraseForms);
		best.synonym = false;
		if (best.percent === 100 || !useSynonyms || !forms.synonymsForms.length) {
			return best;
		}
		forms.synonymsForms.forEach(function (sf) {
			const r = one(sf);
			if (r.percent > best.percent) {
				best = r;
				best.synonym = true;
			}
		});
		return best;
	}

	/** Matches of each keyphrase word in the tokens of one sentence: the number of tokens per word. */
	function tokenCounts(tokens, wordForms, exact) {
		if (exact) {
			return wordForms.map(function (fs) { return phraseCount(tokens, fs[0]); });
		}
		return wordForms.map(function (fs) {
			let n = 0;
			tokens.forEach(function (t) {
				if (fs.some(function (f) { return tokenMatches(t, f); })) {
					n++;
				}
			});
			return n;
		});
	}

	/** Exact match (keyphrase in double quotes): how often the tokens of the phrase occur in a row. */
	function phraseCount(tokens, phrase) {
		const kt = tokenize(phrase).map(function (t) { return t.toLowerCase(); });
		let k = 0;
		let count = 0;
		tokens.forEach(function (t) {
			if (kt[k] !== undefined && tokenMatches(t.toLowerCase(), kt[k])) {
				k++;
			} else {
				k = 0;
			}
			if (kt.length && k === kt.length) {
				count++;
				k = 0;
			}
		});
		return count;
	}

	/* Old helpers, kept for other code and the tests. */
	function keyphraseStems(keyphrase) {
		return keyphraseWords(keyphrase).map(stem);
	}

	function keyphraseForms(keyphrase, synonyms) {
		return [keyphrase].concat(String(synonyms || '').split(',')).map(function (k) { return k.trim(); })
			.filter(Boolean).map(keyphraseStems).filter(function (s) { return s.length; });
	}

	/** How often all keyphrase stems occur in a text (the smallest count of one stem). */
	function occurrences(text, stems) {
		const counts = {};
		words(text).forEach(function (w) {
			const s = stem(w);
			counts[s] = (counts[s] || 0) + 1;
		});
		let min = Infinity;
		stems.forEach(function (s) {
			min = Math.min(min, counts[s] || 0);
		});
		return stems.length ? min : 0;
	}

	function containsAll(text, stems) {
		return occurrences(text, stems) > 0;
	}

	/* ============================================================ title width, variables, Flesch */

	/* Arial advance widths (1/1000 em). Google shows titles in 20 px Arial; 600 px is the visible width. */
	const ARIAL = { ' ': 278, '!': 278, '"': 355, '#': 556, $: 556, '%': 889, '&': 667, "'": 191, '(': 333, ')': 333, '*': 389, '+': 584, ',': 278, '-': 333,
		'.': 278, '/': 278, ':': 278, ';': 278, '<': 584, '=': 584, '>': 584, '?': 556, '@': 1015, '[': 278, '\\': 278, ']': 278, '^': 469, _: 556, '`': 333,
		'{': 334, '|': 260, '}': 334, '~': 584, '–': 556, '—': 1000, '’': 222, '‘': 222, '“': 333, '”': 333, '…': 1000, '·': 278, '•': 350, '»': 556, '«': 556,
		A: 667, B: 667, C: 722, D: 722, E: 667, F: 611, G: 778, H: 722, I: 278, J: 500, K: 667, L: 556, M: 833, N: 722, O: 778, P: 667, Q: 778, R: 722, S: 667,
		T: 611, U: 722, V: 667, W: 944, X: 667, Y: 667, Z: 611, a: 556, b: 556, c: 500, d: 556, e: 556, f: 278, g: 556, h: 556, i: 222, j: 222, k: 500, l: 222,
		m: 833, n: 556, o: 556, p: 556, q: 556, r: 333, s: 500, t: 278, u: 556, v: 500, w: 722, x: 500, y: 500, z: 500 };

	/** Width of a title in pixels at 20 px Arial (approximate, the same in the browser and in Node). */
	function titleWidth(title) {
		let units = 0;
		Array.from(String(title || '')).forEach(function (ch) {
			const base = ch.normalize('NFD')[0];
			units += ARIAL[ch] !== undefined ? ARIAL[ch] : (ARIAL[base] !== undefined ? ARIAL[base] : 556);
		});
		return Math.round(units * 20 / 1000);
	}

	/** Replace %%variables%% for the preview (the server does the same for the real page). */
	function replaceVars(template, vars, sep) {
		const s = sep || '|';
		let out = String(template || '').replace(/%%([a-z_]+)%%/g, function (m, name) {
			if (name === 'sep') {
				return s;
			}
			return vars && vars[name] !== undefined && vars[name] !== null ? String(vars[name]) : '';
		});
		out = out.replace(/\s+/g, ' ').trim();
		const q = s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		out = out.replace(new RegExp('(?:' + q + '\\s*){2,}', 'g'), s + ' ');
		out = out.replace(new RegExp('^(?:' + q + '\\s*)+|(?:\\s*' + q + ')+$', 'g'), '');
		return out.replace(/\s+/g, ' ').trim();
	}

	/** The SEO title that Yoast SEO measures for the width check: the template without %%sitename%% and %%sep%%. */
	function titleForWidth(template, vars, sep) {
		return replaceVars(String(template || '').replace(/%%(?:sitename|sep)%%/g, ' '), vars, sep);
	}

	function countSyllables(word) {
		let w = String(word || '').toLowerCase().replace(/[^a-z]/g, '');
		if (!w) {
			return 0;
		}
		if (w.length <= 3) {
			return 1;
		}
		w = w.replace(/(?:[^laeiouy]es|[^laeiouy]ed|[^laeiouy]e)$/, function (m) { return m[0]; }).replace(/^y/, '');
		const groups = w.match(/[aeiouy]{1,2}/g);
		return Math.max(1, groups ? groups.length : 1);
	}

	/** Flesch reading ease (English), one decimal. null for a text without words. Shown in Insights only, not scored. */
	function fleschReadingEase(text) {
		const sentences = splitSentences(text);
		const list2 = words(text);
		if (!list2.length || !sentences.length) {
			return null;
		}
		const syllables = list2.reduce(function (sum, w) { return sum + countSyllables(w); }, 0);
		const score = 206.835 - 1.015 * (list2.length / sentences.length) - 84.6 * (syllables / list2.length);
		return Math.round(score * 10) / 10;
	}

	/* ============================================================ results and scores */

	/** Rating of the points of one check. */
	function rate(points) {
		if (points === 0) {
			return 'feedback';
		}
		return points <= 4 ? 'bad' : (points <= 7 ? 'ok' : 'good');
	}

	/** Points that the old 3-level code used (kept for compatibility). */
	const POINTS = { good: 9, ok: 6, bad: 3 };

	function result(id, title, points, text) {
		return { id: id, title: title, score: points, rating: rate(points), text: text };
	}

	function ratingFromScore(score) {
		if (score === null || score === undefined || score === '' || isNaN(score)) {
			return 'na';
		}
		return score > 70 ? 'good' : (score > 40 ? 'ok' : 'bad');
	}

	/** SEO score: the sum of the points as a percentage of 9 points per check (0-100). */
	function seoTotal(results) {
		if (!results.length) {
			return null;
		}
		const sum = results.reduce(function (a, r) { return a + r.score; }, 0);
		return Math.max(0, Math.min(100, Math.round(sum * 100 / (results.length * 9)) || 0));
	}

	/** Readability score: red = 3 penalty points, orange = 2. More than 6 points: 30; more than 4: 60; else 90. */
	function readabilityTotal(results) {
		const scored = results.filter(function (r) { return r.rating !== 'feedback'; });
		if (scored.length <= 1) {
			return null;
		}
		const penalty = scored.reduce(function (a, r) { return a + (r.rating === 'bad' ? 3 : (r.rating === 'ok' ? 2 : 0)); }, 0);
		return penalty > 6 ? 30 : (penalty > 4 ? 60 : 90);
	}

	function sortResults(results) {
		const order = { bad: 0, ok: 1, feedback: 2, good: 3 };
		return results.slice().sort(function (a, b) { return order[a.rating] - order[b.rating]; });
	}

	function round1(n) {
		return Math.round(n * 10) / 10;
	}

	/** Link type: internal, external or other (mailto:, tel:, #anchor). siteUrl: the permalink or home URL. */
	function linkType(href, siteUrl) {
		const h = String(href || '');
		const proto = /^([a-z][a-z0-9+.-]*:)/i.exec(h);
		if ((proto && !/^https?:$/i.test(proto[1])) || h.indexOf('#') === 0) {
			return 'other';
		}
		if (h.indexOf('//') === -1 && h.indexOf('/') === 0) {
			return 'internal';
		}
		const host = /^(?:[a-z][a-z0-9+.-]*:)?\/\/([^/?#:]+)/i.exec(h);
		if (!host) {
			return 'internal';
		}
		const site = /^(?:[a-z][a-z0-9+.-]*:)?\/\/([^/?#:]+)/i.exec(String(siteUrl || ''));
		return site && site[1].toLowerCase() === host[1].toLowerCase() ? 'internal' : 'external';
	}

	/** Old name: true = internal, false = external, null = not a page link. */
	function isInternal(href, siteUrl) {
		const t = linkType(href, siteUrl);
		return t === 'other' ? null : t === 'internal';
	}

	/* ------------------------------------------------------------ SEO checks */

	function keyphraseLengthCheck(forms, related) {
		const title = __('Keyphrase length', 'oryxseo');
		const n = forms.keyphraseForms.length;
		if (!forms.keyphrase) {
			return result('keyphraseLength', title, -999, related ? __('Set a keyphrase in order to calculate your score.', 'oryxseo')
				: __('No focus keyphrase was set for this page. Set a focus keyphrase in order to calculate your SEO score.', 'oryxseo'));
		}
		if (n <= 4) {
			return result('keyphraseLength', title, 9, __('Good job!', 'oryxseo'));
		}
		const exact = isExactRequest(forms.keyphrase);
		if (n <= 8) {
			return result('keyphraseLength', title, 6, sprintf(exact
				? /* translators: %d: number of words. */ __('The keyphrase contains %d words. That\'s more than the recommended maximum of 4 words. Make it shorter!', 'oryxseo')
				: /* translators: %d: number of words. */ __('The keyphrase contains %d content words. That\'s more than the recommended maximum of 4 content words. Make it shorter!', 'oryxseo'), n));
		}
		return result('keyphraseLength', title, 3, sprintf(exact
			? /* translators: %d: number of words. */ __('The keyphrase contains %d words. That\'s way more than the recommended maximum of 4 words. Make it shorter!', 'oryxseo')
			: /* translators: %d: number of words. */ __('The keyphrase contains %d content words. That\'s way more than the recommended maximum of 4 content words. Make it shorter!', 'oryxseo'), n));
	}

	function functionWordsCheck(forms) {
		const all = words(forms.keyphrase);
		if (!forms.keyphrase || isExactRequest(forms.keyphrase) || !all.length || !all.every(function (w) { return FUNCTION_WORDS.has(w); })) {
			return null;
		}
		return result('functionWordsInKeyphrase', __('Function words in keyphrase', 'oryxseo'), 0, sprintf(/* translators: %s: the keyphrase. */ __('Your keyphrase "%s" contains function words only. Use words that describe the topic.', 'oryxseo'), forms.keyphrase));
	}

	/** The first paragraph: the first paragraph with text, not only a link, not an image caption. */
	function firstParagraph(parsed) {
		return parsed.paragraphs.find(function (p) {
			if (!p.sentences.length || p.children.every(function (c) { return c.name === 'a'; })) {
				return false;
			}
			return !(p.implicit && p.parent && p.parent.name === 'figcaption');
		});
	}

	function introductionCheck(parsed, forms) {
		const title = __('Keyphrase in introduction', 'oryxseo');
		const p = firstParagraph(parsed);
		if (p) {
			if (p.sentences.some(function (s) { return findTopic(forms, s.text, true).percent === 100; })) {
				return result('introductionKeyword', title, 9, __('Well done!', 'oryxseo'));
			}
			if (findTopic(forms, innerText(p), true).percent === 100) {
				return result('introductionKeyword', title, 6, __('Your keyphrase or its synonyms appear in the first paragraph of the copy, but not within one sentence. Fix that!', 'oryxseo'));
			}
		}
		return result('introductionKeyword', title, 3, __('Your keyphrase or its synonyms do not appear in the first paragraph. Make sure the topic is clear immediately.', 'oryxseo'));
	}

	/** Keyphrase count: per sentence, the smallest number of matches of one keyphrase word (0 if a word is missing). */
	function keyphraseCount(parsed, forms) {
		let count = 0;
		if (!forms.keyphraseForms.length) {
			return 0;
		}
		parsed.sentences.forEach(function (s) {
			const c = tokenCounts(s.tokens, forms.keyphraseForms, forms.exact);
			if (c.every(function (x) { return x > 0; })) {
				count += Math.min.apply(null, c);
			}
		});
		return count;
	}

	function treeWordCount(parsed) {
		return parsed.sentences.reduce(function (a, s) { return a + wordsFromTokens(s.tokens, false).length; }, 0);
	}

	function densityCheck(parsed, forms) {
		const title = __('Keyphrase density', 'oryxseo');
		const textLength = treeWordCount(parsed);
		if (!textLength) {
			return result('keyphraseDensity', title, -50, __('Please add both a keyphrase and some text containing the keyphrase.', 'oryxseo'));
		}
		const count = keyphraseCount(parsed, forms);
		const found = sprintf(/* translators: %d: number of times. */ _n('The keyphrase was found %d time.', 'The keyphrase was found %d times.', count), count);
		let points;
		let min;
		let max;
		if (textLength < 100) {
			min = 1;
			max = textLength > 50 ? 2 : 1;
			points = count === 0 ? 4 : (count >= min && count <= max ? 9 : (count === max + 1 ? -10 : -50));
		} else {
			const factor = 0.7 + forms.keyphraseForms.length / 3;
			const density = count / textLength * 100 * factor;
			const recommended = function (d, up) {
				const x = d * textLength / (100 * factor);
				return x < 2 ? 2 : (up ? Math.floor(x) : Math.ceil(x));
			};
			min = recommended(0.5, false);
			max = recommended(3, true);
			if (count === 0 || density < 0.5 || count === 1) {
				points = 4;
			} else if ((density >= 0.5 && density <= 3) || (count === 2 && min <= 2)) {
				points = 9;
			} else if (density > 3 && density <= 4) {
				points = -10;
			} else {
				points = -50;
			}
		}
		let text;
		if (points === 9) {
			text = found + ' ' + __('This is great!', 'oryxseo');
		} else if (points === 4) {
			text = found + ' ' + sprintf(/* translators: %d: number of times. */ _n('That\'s less than the recommended minimum of %d time for a text of this length. Focus on your keyphrase!', 'That\'s less than the recommended minimum of %d times for a text of this length. Focus on your keyphrase!', min), min);
		} else if (points === -50) {
			text = found + ' ' + sprintf(/* translators: %d: number of times. */ _n('That\'s way more than the recommended maximum of %d time for a text of this length. Don\'t overoptimize!', 'That\'s way more than the recommended maximum of %d times for a text of this length. Don\'t overoptimize!', max), max);
		} else {
			text = found + ' ' + sprintf(/* translators: %d: number of times. */ _n('That\'s more than the recommended maximum of %d time for a text of this length. Don\'t overoptimize!', 'That\'s more than the recommended maximum of %d times for a text of this length. Don\'t overoptimize!', max), max);
		}
		return Object.assign(result('keyphraseDensity', title, points, text), { count: count, textLength: textLength });
	}

	function metaDescriptionKeyphraseCheck(description, forms) {
		const title = __('Keyphrase in meta description', 'oryxseo');
		if (!String(description || '').trim()) {
			return result('metaDescriptionKeyword', title, 3, __('Please add both a keyphrase and a meta description containing the keyphrase.', 'oryxseo'));
		}
		let total = 0;
		htmlSentences(description).forEach(function (s) {
			let text = s;
			const per = function (wordForms) {
				const counts = wordForms.map(function (fs) {
					return Array.from(new Set(fs)).reduce(function (a, f) { return a + countWord(text, f).count; }, 0);
				});
				const n = Math.min.apply(null, counts);
				wordForms.forEach(function (fs) {
					fs.forEach(function (f) {
						for (let k = 0; k < n; k++) {
							text = text.replace(boundaryRegex(f), ' ');
						}
					});
				});
				return n;
			};
			total += per(forms.keyphraseForms);
			forms.synonymsForms.forEach(function (sf) { total += per(sf); });
		});
		if (total === 0) {
			return result('metaDescriptionKeyword', title, 3, __('The meta description has been specified, but it does not contain the keyphrase. Fix that!', 'oryxseo'));
		}
		if (total > 2) {
			return result('metaDescriptionKeyword', title, 3, sprintf(/* translators: %d: number of times. */ __('The meta description contains the keyphrase %d times, which is over the advised maximum of 2 times. Limit that!', 'oryxseo'), total));
		}
		return result('metaDescriptionKeyword', title, 9, __('Keyphrase or synonym appear in the meta description. Well done!', 'oryxseo'));
	}

	function subheadingsKeyphraseCheck(parsed, forms, cornerstone) {
		const title = __('Keyphrase in subheading', 'oryxseo');
		if (!forms.keyphrase || parsed.hasText === false) {
			return result('subheadingsKeyword', title, 1, __('Please add both a keyphrase and some text to receive relevant feedback.', 'oryxseo'));
		}
		const subs = parsed.headings.filter(function (h) { return (h.level === 2 || h.level === 3) && h.node.sentences.length; });
		const maxLength = cornerstone ? 250 : 300;
		if (!subs.length) {
			return treeWordCount(parsed) >= maxLength
				? result('subheadingsKeyword', title, 2, __('You are not using any higher-level subheadings containing the keyphrase or its synonyms. Fix that!', 'oryxseo'))
				: result('subheadingsKeyword', title, 9, __('You are not using any higher-level subheadings containing the keyphrase or its synonyms, but your text is short enough and probably doesn\'t need them.', 'oryxseo'));
		}
		const reflects = function (h) {
			const pct = function (wordForms) {
				const found = new Set();
				h.node.sentences.forEach(function (s) {
					tokenCounts(s.tokens, wordForms, forms.exact).forEach(function (c, i) {
						if (c > 0) {
							found.add(i);
						}
					});
				});
				return wordForms.length ? Math.round(found.size / wordForms.length * 100) : 0;
			};
			let best = pct(forms.keyphraseForms);
			if (best < 100) {
				forms.synonymsForms.forEach(function (sf) { best = Math.max(best, pct(sf)); });
			}
			return best > 50;
		};
		const n = subs.filter(reflects).length;
		const min = Math.ceil(subs.length * 0.3);
		const max = Math.floor(subs.length * 0.75);
		if (n > 0 && n < min) {
			return result('subheadingsKeyword', title, 3, __('Use more keyphrases or synonyms in your higher-level subheadings!', 'oryxseo'));
		}
		if (subs.length > 1 && n > max) {
			return result('subheadingsKeyword', title, 3, __('More than 75% of your higher-level subheadings reflect the topic of your copy. That\'s too much. Don\'t over-optimize!', 'oryxseo'));
		}
		if ((subs.length === 1 && n === 1) || (n >= min && n <= max && n > 0)) {
			return result('subheadingsKeyword', title, 9, n === 1 && subs.length === 1 ? __('Your higher-level subheading reflects the topic of your copy. Good job!', 'oryxseo')
				: sprintf(/* translators: %d: number of subheadings. */ __('%d of your higher-level subheadings reflect the topic of your copy. Good job!', 'oryxseo'), n));
		}
		return result('subheadingsKeyword', title, 3, __('Use more keyphrases or synonyms in your higher-level subheadings!', 'oryxseo'));
	}

	function competingLinksCheck(parsed, forms, permalink) {
		const title = __('Competing links', 'oryxseo');
		const self = String(permalink || '').split('#')[0].split('?')[0].replace(/\/$/, '') + '/';
		const flat = [[].concat.apply([], forms.keyphraseForms)].concat(forms.synonymsForms.map(function (sf) { return [].concat.apply([], sf); }));
		const n = parsed.treeAnchors.filter(function (a) {
			if (a.href) {
				const h = a.href.split('#')[0].split('?')[0].replace(/\/$/, '') + '/';
				if (a.href.indexOf('#') === 0 || (permalink && h === self)) {
					return false;
				}
			}
			const text = a.raw !== undefined ? a.raw : a.text;
			if (findTopic(forms, text, true).percent !== 100) {
				return false;
			}
			let aw = Array.from(new Set(words(text)));
			const content = aw.filter(function (w) { return !FUNCTION_WORDS.has(w); });
			if (content.length) {
				aw = content;
			}
			return flat.some(function (topic) {
				return aw.every(function (w) { return topic.some(function (f) { return countWord(w, f).count > 0; }); });
			});
		}).length;
		return n === 0 ? result('textCompetingLinks', title, 8, __('There are no links which use your keyphrase or synonym as their anchor text. Nice!', 'oryxseo'))
			: result('textCompetingLinks', title, 2, sprintf(/* translators: %d: number of links. */ _n('You have a link which uses your keyphrase or synonym as anchor text. Fix that!', 'You have %d links which use your keyphrase or synonym as anchor text. Fix that!', n), n));
	}

	function titleKeyphraseCheck(title, forms) {
		const name = __('Keyphrase in SEO title', 'oryxseo');
		const t = String(title || '');
		if (!t.trim()) {
			return result('keyphraseInSEOTitle', name, 2, __('Please add both a keyphrase and an SEO title beginning with the keyphrase.', 'oryxseo'));
		}
		const exactRequested = isExactRequest(forms.keyphrase);
		const kp = exactRequested ? forms.keyphrase.slice(1, -1).trim() : forms.keyphrase;
		const exact = countWord(t, kp);
		if (exact.count > 0) {
			let pos = exact.position;
			if (pos > 0 && words(t.slice(0, pos)).every(function (w) { return FUNCTION_WORDS.has(w); })) {
				pos = 0;
			}
			return pos === 0 ? result('keyphraseInSEOTitle', name, 9, __('The exact match of the focus keyphrase appears at the beginning of the SEO title. Good job!', 'oryxseo'))
				: result('keyphraseInSEOTitle', name, 6, __('The exact match of the focus keyphrase appears in the SEO title, but not at the beginning. Move it to the beginning for the best results.', 'oryxseo'));
		}
		if (!exactRequested && findTopic({ keyphraseForms: forms.keyphraseForms, synonymsForms: [] }, t, false).percent === 100) {
			return result('keyphraseInSEOTitle', name, 6, __('Does not contain the exact match. Try to write the exact match of your keyphrase in the SEO title and put it at the beginning of the title.', 'oryxseo'));
		}
		if (exactRequested) {
			return result('keyphraseInSEOTitle', name, 2, __('Does not contain the exact match. Try to write the exact match of your keyphrase in the SEO title and put it at the beginning of the title.', 'oryxseo'));
		}
		return result('keyphraseInSEOTitle', name, 2, sprintf(/* translators: %s: the keyphrase. */ __('Not all the words from your keyphrase "%s" appear in the SEO title. For the best SEO results write the exact match of your keyphrase in the SEO title, and put the keyphrase at the beginning of the title.', 'oryxseo'), forms.keyphrase));
	}

	function slugCheck(slug, forms, cornerstone) {
		const title = __('Keyphrase in slug', 'oryxseo');
		if (!String(slug || '').trim()) {
			return result('slugKeyword', title, 3, __('Please add both a keyphrase and a slug containing the keyphrase.', 'oryxseo'));
		}
		const pct = findTopic({ keyphraseForms: forms.keyphraseForms, synonymsForms: [] }, String(slug).replace(/[-_]/g, ' '), false).percent;
		const good = forms.keyphraseForms.length < 3 ? pct === 100 : pct > 50;
		if (good) {
			return result('slugKeyword', title, 9, forms.keyphraseForms.length < 3 ? __('Great work!', 'oryxseo') : __('More than half of your keyphrase appears in the slug. That\'s great!', 'oryxseo'));
		}
		return result('slugKeyword', title, cornerstone ? 3 : 6, __('(Part of) your keyphrase does not appear in the slug. Change that!', 'oryxseo'));
	}

	/* Alt text checks: they give a result only when there is a problem (as in Yoast SEO). */
	function altTextChecks(parsed, forms) {
		const out = [];
		const imgs = parsed.images;
		const alts = imgs.map(function (i) { return { src: i.src, alt: String(i.alt || '').replace(/\s{2,}/g, ' ').trim() }; })
			.filter(function (i) { return i.alt !== ''; });
		const short = alts.filter(function (i) { return i.alt.length <= 10; }).length;
		const long = alts.filter(function (i) { return i.alt.length >= 200; }).length;
		if (short || long) {
			const n = short + long;
			let text;
			if (short && long) {
				text = sprintf(/* translators: %d: number of images. */ _n('%d of your images has very short or very long alt text. Make the alt text longer than 10 and shorter than 200 characters.', '%d of your images have very short or very long alt text. Make the alt text longer than 10 and shorter than 200 characters.', n), n);
			} else if (short) {
				text = sprintf(/* translators: %d: number of images. */ _n('%d of your images has very short alt text. Make the alt text longer than 10 characters.', '%d of your images have very short alt text. Make the alt text longer than 10 characters.', n), n);
			} else {
				text = sprintf(/* translators: %d: number of images. */ _n('%d of your images has very long alt text. Make the alt text shorter than 200 characters.', '%d of your images have very long alt text. Make the alt text shorter than 200 characters.', n), n);
			}
			out.push(result('altTextLength', __('Alt text length', 'oryxseo'), 6, text));
		}
		const byAlt = {};
		alts.forEach(function (i, n) {
			const k = i.alt.toLowerCase();
			(byAlt[k] = byAlt[k] || new Set()).add(i.src || ('#' + n));
		});
		const dup = Object.keys(byAlt).reduce(function (a, k) { return a + (byAlt[k].size > 1 ? byAlt[k].size : 0); }, 0);
		if (dup) {
			out.push(result('duplicateAltText', __('Duplicate alt text', 'oryxseo'), 6, sprintf(/* translators: %d: number of images. */ __('%d of your images don\'t have unique alt text. Give each image its own alt text.', 'oryxseo'), dup)));
		}
		const redundant = alts.filter(function (i) { return REDUNDANT_ALT_START.test(splitSentences(i.alt)[0] || ''); }).length;
		if (redundant) {
			out.push(result('redundantPhraseInAltText', __('Redundant phrase in alt text', 'oryxseo'), 6, sprintf(/* translators: %d: number of images. */ _n('%d of your images has alt text that starts with a phrase like "Image of". Remove it: screen readers already say that it is an image.', '%d of your images have alt text that starts with a phrase like "Image of". Remove it: screen readers already say that it is an image.', redundant), redundant)));
		}
		const nonDescriptive = alts.filter(function (i) {
			const a = i.alt.replace(/[\u200e\u200f\u061c\u202a-\u202e\u2066-\u2069]/g, '').trim();
			const file = decodeURIComponentSafe(String(i.src).split(/[?#]/)[0].split('/').pop() || '').toLowerCase();
			const noExt = file.replace(/\.[^.]+$/, '');
			const noSize = noExt.replace(/(?:-(?:scaled|edited(?:-\d+)?|e\d{10,}))*(?:[-_](?:\d+x\d*|x\d+))?$/, '');
			const base = a.replace(/[\s\p{P}]*\(?\d+\)?[\s\p{P}]*$/u, '').trim();
			return /^[\p{N}\p{P}\p{S}\s]+$/u.test(a) || /\.(?:jpe?g|png|gif|webp|avif|svg|heic|heif|bmp|tiff?)$/i.test(a) ||
				/^(?:img|dscn?|pxl|dji|gopr|mvimg)[_-]?\d[\d_-]*(?:\s*\(\d+\))?$/i.test(a) || /^(?:screenshot|screen\s+shot)\b.*\d/i.test(a) ||
				/^whatsapp\s+(?:image|video)\s+\d/i.test(a) || [file, noExt, noSize].indexOf(a.toLowerCase()) !== -1 || NON_DESCRIPTIVE_ALT.test(base || a);
		}).length;
		if (nonDescriptive) {
			out.push(result('nonDescriptiveAltText', __('Non-descriptive alt text', 'oryxseo'), 3, sprintf(/* translators: %d: number of images. */ _n('%d of your images has alt text that doesn\'t describe the image. Describe what the image shows, or leave the alt text empty if the image is decorative.', '%d of your images have alt text that doesn\'t describe the image. Describe what the image shows, or leave the alt text empty if the image is decorative.', nonDescriptive), nonDescriptive)));
		}
		if (forms && forms.keyphraseForms.length) {
			let twice = 0;
			let more = 0;
			alts.forEach(function (i) {
				let n = 0;
				splitSentences(i.alt).forEach(function (s) {
					const used = new Set();
					const toks = tokenize(s);
					[forms.keyphraseForms].concat(forms.synonymsForms).forEach(function (wf) {
						if (wf.length === 1 && wf[0].length === 1 && tokenize(wf[0][0]).length > 1) {
							// A phrase (exact match): count it in a row, each token once.
							const pt = tokenize(wf[0][0]);
							for (let a = 0; a + pt.length <= toks.length; a++) {
								let ok = true;
								for (let b = 0; b < pt.length; b++) {
									if (used.has(a + b) || !tokenMatches(toks[a + b].toLowerCase(), pt[b].toLowerCase())) {
										ok = false;
										break;
									}
								}
								if (ok) {
									for (let b = 0; b < pt.length; b++) {
										used.add(a + b);
									}
									n++;
									a += pt.length - 1;
								}
							}
							return;
						}
						const per = wf.map(function (fs) {
							const idx = [];
							toks.forEach(function (t, k) {
								if (!used.has(k) && fs.some(function (f) { return tokenMatches(t, f); })) {
									idx.push(k);
								}
							});
							return idx;
						});
						const c = Math.min.apply(null, per.map(function (x) { return x.length; }));
						per.forEach(function (x) { x.slice(0, c).forEach(function (k) { used.add(k); }); });
						n += c;
					});
				});
				if (n > 2) {
					more++;
				} else if (n === 2) {
					twice++;
				}
			});
			if (more || twice) {
				const k = more + twice;
				let text;
				if (more && twice) {
					text = sprintf(/* translators: %d: number of images. */ _n('%d of your images has alt text that uses the keyphrase or its synonym twice or more. Do not overuse the keyphrase!', '%d of your images have alt text that uses the keyphrase or its synonym twice or more. Do not overuse the keyphrase!', k), k);
				} else if (more) {
					text = sprintf(/* translators: %d: number of images. */ _n('%d of your images has alt text that uses the keyphrase or its synonym more than twice. Do not overuse the keyphrase!', '%d of your images have alt text that uses the keyphrase or its synonym more than twice. Do not overuse the keyphrase!', k), k);
				} else {
					text = sprintf(/* translators: %d: number of images. */ _n('%d of your images has alt text that uses the keyphrase or its synonym twice. Do not overuse the keyphrase!', '%d of your images have alt text that uses the keyphrase or its synonym twice. Do not overuse the keyphrase!', k), k);
				}
				out.push(result('keyphraseStuffingInAltText', __('Keyphrase stuffing in alt text', 'oryxseo'), more ? 3 : 6, text));
			}
		}
		return out;
	}

	function decodeURIComponentSafe(s) {
		try {
			return decodeURIComponent(s);
		} catch (e) {
			return s;
		}
	}

	/** Lower-case words of the page for the word forms of the keyphrase. */
	function pageWords(parsed, i) {
		const out = [];
		parsed.sentences.forEach(function (s) { wordsFromTokens(s.tokens, false).forEach(function (w) { out.push(w.toLowerCase()); }); });
		[i.title, i.description, String(i.slug || '').replace(/[-_]/g, ' ')].forEach(function (t) { words(t).forEach(function (w) { out.push(w); }); });
		return out;
	}

	/**
	 * Full SEO analysis.
	 * input: keyphrase, synonyms, title (resolved SEO title), titleForWidth (the title without site name and separator;
	 *        default: title), description, slug, html or parsed, siteUrl, permalink, cornerstone (bool),
	 *        isFrontPage (bool: no slug check), previouslyUsed (null = unknown, else {count}).
	 */
	function analyzeSeo(input) {
		const i = input || {};
		const parsed = i.parsed || parseHtml(i.html);
		const out = [];
		const push = function (r) {
			if (r) {
				out.push(r);
			}
		};
		const keyphrase = String(i.keyphrase || '').trim();
		const forms = topicForms(keyphrase, i.synonyms, pageWords(parsed, i));
		const cornerstone = !!i.cornerstone;
		const site = i.permalink || i.siteUrl || '';

		// Without a keyphrase the keyphrase checks ask for one (as in Yoast SEO); the SEO score is then "not available".
		const ask = function (id, title, points, text) {
			return result(id, title, points, text);
		};
		push(keyphrase && parsed.hasText !== false ? introductionCheck(parsed, forms) : ask('introductionKeyword', __('Keyphrase in introduction', 'oryxseo'), 3, __('Please add both a keyphrase and an introduction containing the keyphrase.', 'oryxseo')));
		push(keyphraseLengthCheck(forms, false));
		push(keyphrase ? densityCheck(parsed, forms) : ask('keyphraseDensity', __('Keyphrase density', 'oryxseo'), -50, __('Please add both a keyphrase and some text containing the keyphrase.', 'oryxseo')));
		push(keyphrase ? metaDescriptionKeyphraseCheck(i.description, forms) : ask('metaDescriptionKeyword', __('Keyphrase in meta description', 'oryxseo'), 3, __('Please add both a keyphrase and a meta description containing the keyphrase.', 'oryxseo')));

		// Meta description length.
		const dlen = String(i.description || '').length;
		const descTitle = __('Meta description length', 'oryxseo');
		if (!String(i.description || '').trim()) {
			push(result('metaDescriptionLength', descTitle, 1, __('No meta description has been specified. Search engines will display copy from the page instead. Make sure to write one!', 'oryxseo')));
		} else if (dlen <= 120) {
			push(result('metaDescriptionLength', descTitle, cornerstone ? 3 : 6, __('The meta description is too short (under 120 characters). Up to 156 characters are available. Use the space!', 'oryxseo')));
		} else if (dlen > 156) {
			push(result('metaDescriptionLength', descTitle, cornerstone ? 3 : 6, __('The meta description is over 156 characters. To ensure the entire description will be visible, you should reduce its length!', 'oryxseo')));
		} else {
			push(result('metaDescriptionLength', descTitle, 9, __('Well done!', 'oryxseo')));
		}

		push(subheadingsKeyphraseCheck(parsed, forms, cornerstone));
		push(keyphrase ? competingLinksCheck(parsed, forms, i.permalink) : result('textCompetingLinks', __('Competing links', 'oryxseo'), 8, __('There are no links which use your keyphrase or synonym as their anchor text. Nice!', 'oryxseo')));

		// Images and their alt text.
		push(parsed.images.length ? result('images', __('Images', 'oryxseo'), 9, __('Good job!', 'oryxseo')) : result('images', __('Images', 'oryxseo'), 3, __('No images appear on this page. Add some!', 'oryxseo')));
		altTextChecks(parsed, keyphrase ? forms : null).forEach(push);

		// Text length (cornerstone content needs more).
		const wordCount = parsed.wordCount;
		const tl = __('Text length', 'oryxseo');
		const goodMin = cornerstone ? 900 : 300;
		if (wordCount >= goodMin) {
			push(result('textLength', tl, 9, sprintf(/* translators: %d: number of words. */ __('The text contains %d words. Good job!', 'oryxseo'), wordCount)));
		} else if (cornerstone) {
			push(wordCount >= 400
				? result('textLength', tl, 6, sprintf(/* translators: %d: number of words. */ __('The text contains %d words. This is below the recommended minimum of 900 words. Add more content.', 'oryxseo'), wordCount))
				: result('textLength', tl, -20, sprintf(/* translators: %d: number of words. */ _n('The text contains %d word. This is far below the recommended minimum of 900 words. Add more content.', 'The text contains %d words. This is far below the recommended minimum of 900 words. Add more content.', wordCount), wordCount)));
		} else if (wordCount >= 250) {
			push(result('textLength', tl, 6, sprintf(/* translators: %d: number of words. */ __('The text contains %d words. This is slightly below the recommended minimum of 300 words. Add a bit more copy.', 'oryxseo'), wordCount)));
		} else if (wordCount >= 200) {
			push(result('textLength', tl, 3, sprintf(/* translators: %d: number of words. */ __('The text contains %d words. This is below the recommended minimum of 300 words. Add more content.', 'oryxseo'), wordCount)));
		} else {
			push(result('textLength', tl, wordCount >= 100 ? -10 : -20, sprintf(/* translators: %d: number of words. */ _n('The text contains %d word. This is far below the recommended minimum of 300 words. Add more content.', 'The text contains %d words. This is far below the recommended minimum of 300 words. Add more content.', wordCount), wordCount)));
		}

		// Links.
		const stats = { internal: [0, 0], external: [0, 0] };
		parsed.links.forEach(function (l) {
			const t = linkType(l.href, site);
			if (stats[t]) {
				stats[t][/(^|\s)nofollow(\s|$)/.test(l.rel) ? 1 : 0]++;
			}
		});
		const linkResult = function (id, title, s, none, onlyNo, mixed, good) {
			if (!s[0] && !s[1]) {
				return result(id, title, 3, none);
			}
			if (!s[0]) {
				return result(id, title, 7, onlyNo);
			}
			return s[1] ? result(id, title, 8, mixed) : result(id, title, 9, good);
		};
		push(linkResult('externalLinks', __('Outbound links', 'oryxseo'), stats.external, __('No outbound links appear in this page. Add some!', 'oryxseo'),
			__('All outbound links on this page are nofollowed. Add some normal links.', 'oryxseo'), __('There are both nofollowed and normal outbound links on this page. Good job!', 'oryxseo'), __('Good job!', 'oryxseo')));

		push(keyphrase ? titleKeyphraseCheck(i.title, forms) : ask('keyphraseInSEOTitle', __('Keyphrase in SEO title', 'oryxseo'), 2, __('Please add both a keyphrase and an SEO title beginning with the keyphrase.', 'oryxseo')));
		push(linkResult('internalLinks', __('Internal links', 'oryxseo'), stats.internal, __('No internal links appear in this page, make sure to add some!', 'oryxseo'),
			__('The internal links in this page are all nofollowed. Add some good internal links.', 'oryxseo'), __('There are both nofollowed and normal internal links on this page. Good job!', 'oryxseo'), __('You have enough internal links. Good job!', 'oryxseo')));

		// SEO title width (without the site name and the separator).
		const widthTitle = i.titleForWidth !== undefined && i.titleForWidth !== null ? i.titleForWidth : i.title;
		const width = titleWidth(widthTitle);
		if (!String(widthTitle || '').trim()) {
			push(result('titleWidth', __('SEO title width', 'oryxseo'), 1, __('Please create an SEO title.', 'oryxseo')));
		} else if (width > 600) {
			push(result('titleWidth', __('SEO title width', 'oryxseo'), 3, __('The SEO title is wider than the viewable limit. Try to make it shorter.', 'oryxseo')));
		} else {
			push(result('titleWidth', __('SEO title width', 'oryxseo'), 9, __('Good job!', 'oryxseo')));
		}

		if (!i.isFrontPage) {
			push(keyphrase ? slugCheck(i.slug, forms, cornerstone) : ask('slugKeyword', __('Keyphrase in slug', 'oryxseo'), 3, __('Please add both a keyphrase and a slug containing the keyphrase.', 'oryxseo')));
		}
		if (keyphrase) {
			push(functionWordsCheck(forms));
		}

		// Single H1.
		const h1 = parsed.headings.filter(function (h) { return h.level === 1 && h.node.children.some(function c(n) { return n.name === '#text' ? n.value !== '' : (n.children || []).some(c); }); }).length;
		push(h1 > 1 ? result('singleH1', __('Single title', 'oryxseo'), 1, __('H1s should only be used as your main title. Find all H1s in your copy that aren\'t your main title and change them to a lower heading level!', 'oryxseo'))
			: result('singleH1', __('Single title', 'oryxseo'), 8, __('You don\'t have multiple H1 headings, well done!', 'oryxseo')));

		if (keyphrase && i.previouslyUsed && typeof i.previouslyUsed.count === 'number') {
			const n = i.previouslyUsed.count;
			push(n === 0 ? result('previouslyUsedKeywords', __('Previously used keyphrase', 'oryxseo'), 9, __('You\'ve not used this keyphrase before, very good.', 'oryxseo'))
				: result('previouslyUsedKeywords', __('Previously used keyphrase', 'oryxseo'), n === 1 ? 6 : 1, sprintf(/* translators: %d: number of times. */ _n('You\'ve used this keyphrase once before. Do not use your keyphrase more than once.', 'You\'ve used this keyphrase %d times before. Do not use your keyphrase more than once.', n), n)));
		}

		const results = sortResults(out);
		const score = keyphrase ? seoTotal(out) : null;
		const internal = stats.internal[0] + stats.internal[1];
		const external = stats.external[0] + stats.external[1];
		return { score: score, rating: keyphrase ? ratingFromScore(score) : 'na', results: results, wordCount: wordCount,
			internalLinks: internal, outboundLinks: external, version: SCORE_VERSION };
	}

	/** Analysis for one related keyphrase (the checks that Yoast SEO runs for related keyphrases). */
	function analyzeRelated(input, related) {
		const i = input || {};
		const parsed = i.parsed || parseHtml(i.html);
		const kp = String((related && related.keyphrase) || '').trim();
		const forms = topicForms(kp, related && related.synonyms, pageWords(parsed, i));
		const out = [];
		const push = function (r) {
			if (r) {
				out.push(r);
			}
		};
		if (kp) {
			push(introductionCheck(parsed, forms));
		}
		push(keyphraseLengthCheck(forms, true));
		if (kp) {
			push(densityCheck(parsed, forms));
			push(metaDescriptionKeyphraseCheck(i.description, forms));
			push(functionWordsCheck(forms));
			push(competingLinksCheck(parsed, forms, i.permalink));
			altTextChecks(parsed, forms).filter(function (r) { return r.id === 'keyphraseStuffingInAltText'; }).forEach(push);
		}
		const score = kp ? seoTotal(out) : null;
		return { keyphrase: kp, score: score, rating: kp ? ratingFromScore(score) : 'na', results: sortResults(out) };
	}

	/* ------------------------------------------------------------ readability checks */

	function wordIndices(sentence, wordList) {
		const out = [];
		wordList.forEach(function (w) {
			const re = new RegExp('(^|[' + BOUNDARY + '])' + escapeRegExp(w) + '(?=$|[' + BOUNDARY + '])', 'gi');
			let m;
			while ((m = re.exec(sentence)) !== null) {
				out.push({ index: m.index + m[1].length, match: w });
				re.lastIndex = m.index + m[0].length;
			}
		});
		return out;
	}

	/**
	 * Is a sentence in the passive voice? The sentence is cut into clauses at forms of "be" and "get", at clause words
	 * ("and", "which", ...), at commas and colons and at words ending in -ing. A clause that starts with a form of "be"
	 * or "get" and contains a past participle ("installed", "built") is passive.
	 */
	function passiveSentence(sentence) {
		const s = normalizeQuotes(stripTags(sentence).toLowerCase());
		const aux = wordIndices(s, AUXILIARIES);
		if (!aux.length) {
			return false;
		}
		let breaks = aux.concat(wordIndices(s, CLAUSE_WORDS));
		const stopChars = /([:,]|('ll)|('ve))(?=[ \n\r\t'"+\-»«‹›<>])/g;
		let m;
		while ((m = stopChars.exec(s)) !== null) {
			breaks.push({ index: m.index, match: m[0] });
		}
		const ing = /\w+ing(?=$|[ \n\r\t.,'()"+\-;!?:/»«‹›<>])/g;
		while ((m = ing.exec(s)) !== null) {
			if (['king', 'cling', 'ring', 'being', 'thing', 'something', 'anything'].indexOf(m[0]) === -1) {
				breaks.push({ index: m.index, match: m[0] });
			}
		}
		const seen = new Set();
		breaks = breaks.filter(function (b) {
			if (seen.has(b.index)) {
				return false;
			}
			seen.add(b.index);
			return true;
		}).sort(function (a, b) { return a.index - b.index; });
		return breaks.some(function (b, k) {
			const clause = s.slice(b.index, k + 1 < breaks.length ? breaks[k + 1].index : s.length).replace(/\s{2,}/g, ' ').trim();
			const cw = clause.split(/\s/).map(trimPunctuation).filter(Boolean);
			if (!wordIndices(clause, AUXILIARIES).length) {
				return false;
			}
			return cw.some(function (w) {
				const idx = cw.indexOf(w);
				const participle = (/\w+ed($|[ \n\r\t.,'()"+\-;!?:/»«‹›<>])/.test(w) || IRREGULAR_PARTICIPLES.has(w)) && !NOT_PARTICIPLES.has(w);
				if (!participle || (w === 'rid' && cw.some(function (x) { return /^(get|gets|getting|got|gotten)$/.test(x); }))) {
					return false;
				}
				if (idx > 0 && NO_DIRECT_BEFORE_PARTICIPLE.has(cw[idx - 1])) {
					return false;
				}
				return !cw.slice(0, idx).some(function (x) { return NO_BETWEEN_AUX_AND_PARTICIPLE.has(x); });
			});
		});
	}

	/** Does a sentence (text or its tokens) contain a transition word? */
	function hasTransition(tokens) {
		if (typeof tokens === 'string') {
			tokens = tokenize(tokens);
		}
		const t = tokens.filter(function (x) { return x !== ' '; }).map(function (x) { return normalizeQuotes(x.toLowerCase()); });
		const has = function (seq) {
			for (let a = 0; a + seq.length <= t.length; a++) {
				let ok = true;
				for (let b = 0; b < seq.length; b++) {
					if (t[a + b] !== seq[b]) {
						ok = false;
						break;
					}
				}
				if (ok) {
					return true;
				}
			}
			return false;
		};
		if (TWO_PART_TRANSITIONS.some(function (p) { return has(p[0]) && has(p[1]); })) {
			return true;
		}
		return TRANSITION_WORDS.some(has);
	}

	/** Readability analysis. input: html (or parsed), cornerstone (bool). */
	function analyzeReadability(input) {
		const i = input || {};
		const parsed = i.parsed || parseHtml(i.html);
		const cornerstone = !!i.cornerstone;
		const out = [];
		const textLength = parsed.wordCount;

		// Subheading distribution (on the filtered HTML; a heading must be on one line).
		const fh = parsed.filtered;
		const heads = [];
		const hre = /<h([1-6])(?:[^>]+)?>(.*?)<\/h\1>/ig;
		let m;
		while ((m = hre.exec(fh)) !== null) {
			heads.push({ index: m.index, length: m[0].length });
		}
		const limit = cornerstone ? 250 : 300;
		const far = cornerstone ? 300 : 350;
		const st = __('Subheading distribution', 'oryxseo');
		if (textLength > limit) {
			if (!heads.length) {
				out.push(result('subheadingsTooLong', st, 2, __('You are not using any subheadings, although your text is rather long. Try and add some subheadings.', 'oryxseo')));
			} else {
				const sections = heads.map(function (h, k) {
					return countWords(fh.slice(h.index + h.length, k + 1 < heads.length ? heads[k + 1].index : fh.length));
				});
				const before = countWords(fh.slice(0, heads[0].index));
				if (before > 0) {
					sections.unshift(before);
				}
				const tooLong = sections.filter(function (n) { return n > limit; }).length;
				const longest = Math.max.apply(null, sections);
				const beforeLong = before > limit && before <= far;
				const beforeVeryLong = before > far;
				let points;
				if (beforeLong && tooLong < 2) {
					points = 6;
				} else if (beforeVeryLong && tooLong < 2) {
					points = 3;
				} else if (longest <= limit) {
					points = 9;
				} else {
					points = longest <= far ? 6 : 3;
				}
				out.push(points === 9 ? result('subheadingsTooLong', st, 9, __('Great job!', 'oryxseo'))
					: result('subheadingsTooLong', st, points, (beforeLong || beforeVeryLong) && tooLong < 2
						? sprintf(/* translators: %d: number of words. */ __('The beginning of your text is longer than %d words and is not separated by any subheadings. Add subheadings to improve readability.', 'oryxseo'), limit)
						: sprintf(/* translators: 1: number of sections, 2: number of words. */ _n('%1$d section of your text is longer than %2$d words and is not separated by any subheadings. Add subheadings to improve readability.', '%1$d sections of your text are longer than %2$d words and are not separated by any subheadings. Add subheadings to improve readability.', tooLong), tooLong, limit)));
			}
		} else {
			out.push(result('subheadingsTooLong', st, 9, heads.length ? __('Great job!', 'oryxseo') : __('You are not using any subheadings, but your text is short enough and probably doesn\'t need them.', 'oryxseo')));
		}

		// Paragraph length.
		const lengths = parsed.paragraphs.map(function (p) {
			return p.sentences.reduce(function (a, s) { return a + wordsFromTokens(s.tokens, true).length; }, 0);
		}).filter(function (n) { return n > 0; });
		const tooLongParas = lengths.filter(function (n) { return n > 150; }).length;
		const longestPara = lengths.length ? Math.max.apply(null, lengths) : 0;
		out.push(longestPara <= 150 ? result('textParagraphTooLong', __('Paragraph length', 'oryxseo'), 9, __('There are no paragraphs that are too long. Great job!', 'oryxseo'))
			: result('textParagraphTooLong', __('Paragraph length', 'oryxseo'), longestPara <= 200 ? 6 : 3, sprintf(/* translators: %d: number of paragraphs. */ _n('%d of the paragraphs contains more than the recommended maximum of 150 words. Shorten your paragraphs!', '%d of the paragraphs contain more than the recommended maximum of 150 words. Shorten your paragraphs!', tooLongParas), tooLongParas)));

		// Sentence length.
		const sentenceLengths = parsed.sentences.map(function (s) { return wordsFromTokens(s.tokens, true).length; }).filter(function (n) { return n > 0; });
		const longPct = sentenceLengths.length ? round1(sentenceLengths.filter(function (n) { return n > 20; }).length / sentenceLengths.length * 100) : 0;
		const okMax = cornerstone ? 20 : 25;
		const badMax = cornerstone ? 25 : 30;
		out.push(longPct <= okMax ? result('textSentenceLength', __('Sentence length', 'oryxseo'), 9, __('Great!', 'oryxseo'))
			: result('textSentenceLength', __('Sentence length', 'oryxseo'), longPct <= badMax ? 6 : 3, sprintf(/* translators: 1: percentage, 2: maximum percentage. */ __('%1$s%% of the sentences contain more than 20 words, which is more than the recommended maximum of %2$s%%. Try to shorten the sentences.', 'oryxseo'), longPct, okMax)));

		// Transition words (only for texts of 200 words or more).
		const total = parsed.sentences.length;
		const withTw = parsed.sentences.filter(function (s) { return hasTransition(s.tokens); }).length;
		const twPct = total && withTw ? round1(withTw / total * 100) : 0;
		const treeWords = treeWordCount(parsed);
		if (treeWords < 200) {
			out.push(result('textTransitionWords', __('Transition words', 'oryxseo'), 9, twPct > 0 ? __('Well done!', 'oryxseo') : __('You are not using any transition words, but your text is short enough and probably doesn\'t need them.', 'oryxseo')));
		} else if (twPct >= 30) {
			out.push(result('textTransitionWords', __('Transition words', 'oryxseo'), 9, __('Well done!', 'oryxseo')));
		} else {
			out.push(result('textTransitionWords', __('Transition words', 'oryxseo'), twPct >= 20 ? 6 : 3, twPct === 0 ? __('None of the sentences contain transition words. Use some.', 'oryxseo')
				: sprintf(/* translators: %s: percentage. */ __('Only %s%% of the sentences contain transition words, which is not enough. Use more of them.', 'oryxseo'), twPct)));
		}

		// Passive voice (sentences of the filtered HTML).
		const ps = htmlSentences(fh);
		const passives = ps.filter(passiveSentence).length;
		const pPct = ps.length ? round1(passives / ps.length * 100) : 0;
		out.push(pPct <= 10 ? result('passiveVoice', __('Passive voice', 'oryxseo'), 9, __('You\'re using enough active voice. That\'s great!', 'oryxseo'))
			: result('passiveVoice', __('Passive voice', 'oryxseo'), pPct <= 15 ? 6 : 3, sprintf(/* translators: %s: percentage. */ __('%s%% of the sentences contain passive voice, which is more than the recommended maximum of 10%%. Try to use their active counterparts.', 'oryxseo'), pPct)));

		// Not enough content.
		if (stripTags(fh).length < 50) {
			out.push(result('textPresence', __('Not enough content', 'oryxseo'), 3, __('Please add some content to enable a good analysis.', 'oryxseo')));
		}

		// Consecutive sentences (lists and tables do not count).
		const beginnings = [];
		const walk = function (n) {
			(n.children || []).forEach(function (c) {
				const cls = c.attrs && c.attrs.class ? c.attrs.class.split(/\s+/) : [];
				if (c.name === 'ol' || c.name === 'ul' || c.name === 'table' || cls.indexOf('wp-block-table') !== -1) {
					return;
				}
				if (c.sentences) {
					c.sentences.forEach(function (s) {
						if (!s.tokens.length) {
							return;
						}
						const w = wordsFromTokens(s.tokens, true).filter(function (x) { return x.replace(/\s{2,}/g, ' ') !== ' '; });
						let b = w.length ? w[0].toLowerCase() : '';
						if (w.length > 1 && FIRST_WORD_EXCEPTIONS.has(b)) {
							b += ' ' + w[1].toLowerCase();
						}
						beginnings.push(b);
					});
				}
				walk(c);
			});
		};
		walk(parsed.tree);
		let groups = 0;
		let run = 0;
		let longestRun = 0;
		beginnings.forEach(function (b, k) {
			run++;
			if (b && b !== beginnings[k + 1]) {
				if (run > 2) {
					groups++;
					longestRun = Math.max(longestRun, run);
				}
				run = 0;
			}
		});
		out.push(!groups ? result('sentenceBeginnings', __('Consecutive sentences', 'oryxseo'), 9, __('There is enough variety in your sentences. That\'s great!', 'oryxseo'))
			: result('sentenceBeginnings', __('Consecutive sentences', 'oryxseo'), 3, sprintf(/* translators: %d: number of sentences. */ __('The text contains %d consecutive sentences starting with the same word. Try to mix things up!', 'oryxseo'), longestRun)));

		const results = sortResults(out);
		const score = readabilityTotal(out);
		return { score: score, rating: ratingFromScore(score), results: results, flesch: fleschReadingEase(parsed.text), wordCount: textLength,
			sentences: total, version: SCORE_VERSION };
	}

	/** The most frequent content words (stem, a sample word form, count), for insights and link suggestions. */
	function prominentWords(text, limit) {
		const map = {};
		// Words as in seo-links.php: letters, digits and apostrophes.
		(String(text || '').toLowerCase().replace(/[’‘`]/g, "'").match(/[\p{L}\p{N}]+(?:'[\p{L}\p{N}]+)*/gu) || []).forEach(function (w) {
			if (w.length < 3 || PROMINENT_STOP_WORDS.has(w) || /^\d+$/.test(w)) {
				return;
			}
			const s = stem(w);
			if (!map[s]) {
				map[s] = { stem: s, word: w, count: 0 };
			}
			map[s].count++;
		});
		return Object.keys(map).map(function (k) { return map[k]; }).filter(function (x) { return x.count >= 2; })
			.sort(function (a, b) { return b.count - a.count || (a.stem < b.stem ? -1 : 1); }).slice(0, limit || 20);
	}

	return {
		SCORE_VERSION: SCORE_VERSION,
		FUNCTION_WORDS: FUNCTION_WORDS,
		TRANSITION_WORDS: TRANSITION_WORDS,
		decodeEntities: decodeEntities,
		stripTags: stripTags,
		parseHtml: parseHtml,
		words: words,
		countWords: countWords,
		tokenize: tokenize,
		wordsFromTokens: wordsFromTokens,
		stem: stem,
		keyphraseWords: keyphraseWords,
		keyphraseStems: keyphraseStems,
		keyphraseForms: keyphraseForms,
		topicForms: topicForms,
		findTopic: findTopic,
		countWord: countWord,
		occurrences: occurrences,
		containsAll: containsAll,
		splitSentences: splitSentences,
		splitIntoSentences: splitIntoSentences,
		htmlSentences: htmlSentences,
		countSyllables: countSyllables,
		fleschReadingEase: fleschReadingEase,
		titleWidth: titleWidth,
		titleForWidth: titleForWidth,
		replaceVars: replaceVars,
		linkType: linkType,
		isInternal: isInternal,
		passiveSentence: passiveSentence,
		hasTransition: hasTransition,
		analyzeSeo: analyzeSeo,
		analyzeRelated: analyzeRelated,
		analyzeReadability: analyzeReadability,
		prominentWords: prominentWords,
		ratingFromScore: ratingFromScore,
		rate: rate,
		seoTotal: seoTotal,
		readabilityTotal: readabilityTotal,
		POINTS: POINTS,
	};
}));
