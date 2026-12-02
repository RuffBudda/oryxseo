# How OryxSEO calculates the scores

The analysis is JavaScript (`assets/js/analysis.js`). It runs in the browser: in the block editor, in the classic editor box and in **SEO → Dashboard → Analyse all content**. It runs 0.8 seconds after the last change. The checks, their limits and their points are the same as in the analysis of Yoast SEO (free version, English).

## 1 How the analysis reads the text

- **The text.** The server renders the blocks (dynamic blocks too) and the shortcodes. The analysis reads that HTML. It does not read the header, the footer or the menus.
- **Paragraphs and sentences.** Each `<p>` is a paragraph. Text that is not in a `<p>` (a line in a `<div>`, a list item) is also a paragraph. A heading is not a paragraph. A full stop ends a sentence when a space and a capital letter, a number or a quote follow. A full stop after a title such as "Dr." or after "e.g." does not end a sentence. "?" and "!" end a sentence when a space follows. `&nbsp;` after a full stop does not end a sentence.
- **Words.** Spaces and dashes separate words. Punctuation at the start and at the end of a word is not part of it. "&" and "–" alone are not words. For the sentence length and the paragraph length, "record-breaking" is one word. For the keyphrase density, it is two words.
- **Text that does not count.** Quotes (`<blockquote>`, `<q>`), code (`<code>`, `<pre>`), forms, scripts, styles and SVG images.
- **Keyphrase words.** Upper and lower case do not matter. Function words ("the", "for", "in", "way", "new" and numbers in words) do not count. When the keyphrase has only function words, all its words count. A hyphen separates keyphrase words. A keyphrase in double quotes (`"solar lamps"`) must be found exactly, with its words in the same sequence.
- **Word forms.** A keyphrase word also finds the words with the same English stem: "lamp" finds "lamps", "sliding" finds "slide". A keyphrase word never finds a part of a word: "lamp" does not find "lamplight".
- **Synonyms.** The checks marked "synonyms" in the table accept a synonym where they accept the keyphrase.

## 2 SEO checks

Each check gives points. 8 or 9 points is good (green), 5 to 7 is OK (orange), 4 or less needs improvement (red). 0 points is a note (grey). Some checks give negative points: they make the score lower.

| Check | Good (points) | OK (points) | Needs improvement (points) |
|---|---|---|---|
| Keyphrase length | 1 to 4 content words (9) | 5 to 8 (6) | More than 8 (3). No keyphrase (−999) |
| Function words in keyphrase | – | – | Only function words: a note (0) |
| Keyphrase in introduction (synonyms) | All keyphrase words in one sentence of the first paragraph (9) | All words in the first paragraph, not in one sentence (6) | Not in the first paragraph (3) |
| Keyphrase density, 100 words or more | Density 0.5 to 3 (9) | – | Found 0 or 1 time, or density under 0.5 (4). Density over 3 to 4 (−10). Over 4 (−50) |
| Keyphrase density, 51 to 99 words | Found 1 or 2 times (9) | – | 0 times (4). 3 times (−10). 4 times or more (−50) |
| Keyphrase density, 50 words or less | Found 1 time (9) | – | 0 times (4). 2 times (−10). 3 times or more (−50) |
| Keyphrase in meta description (synonyms) | Found 1 or 2 times (9) | – | 0 times, more than 2 times, or no description (3) |
| Meta description length | 121 to 156 characters (9) | 120 or less, or 157 or more (6; cornerstone: 3) | Empty (1) |
| Keyphrase in subheading (H2, H3; synonyms) | 30 % to 75 % of the subheadings, or the only subheading (9). No subheadings and under 300 words (cornerstone: 250) (9) | – | Under 30 % or over 75 % (3). No subheadings, 300 words or more (2) |
| Competing links (synonyms) | No link text is only the keyphrase (8) | – | A link to another page has only the keyphrase as its text (2) |
| Images | 1 or more images (9) | – | No image (3) |
| Alt text length | No result when all alt texts are 11 to 199 characters | Alt texts of 10 characters or less, or 200 or more (6) | – |
| Duplicate alt text | No result | Two different images with the same alt text (6) | – |
| Redundant phrase in alt text | No result | Alt text that starts with "Image of" or similar (6) | – |
| Non-descriptive alt text | No result | – | Alt text such as "image", "IMG_1234" or the file name (3) |
| Keyphrase stuffing in alt text (synonyms) | No result | An alt text with the keyphrase 2 times (6) | An alt text with the keyphrase more than 2 times (3) |
| Text length | 300 words or more (9) | 250 to 299 (6) | 200 to 249 (3). 100 to 199 (−10). Under 100 (−20) |
| Text length, cornerstone | 900 words or more (9) | 400 to 899 (6) | Under 400 (−20) |
| Outbound links | Only followed links (9). Followed and nofollow links (8) | Only nofollow links (7) | No outbound links (3) |
| Keyphrase in SEO title | Exact match at the start, or after function words only (9) | Exact match later, or all words but not in sequence (6) | Not all words, or the exact match in double quotes not found (2) |
| Internal links | Only followed links (9). Followed and nofollow links (8) | Only nofollow links (7) | No internal links (3) |
| SEO title width | 1 to 600 pixels (9) | – | More than 600 pixels (3). No title (1) |
| Keyphrase in slug | 1 or 2 keyphrase words: all in the slug. 3 or more: more than half (9) | Fewer (6; cornerstone: 3) | No slug (3) |
| Single title | 0 or 1 H1 in the text (8) | – | 2 or more H1 (1) |
| Previously used keyphrase | Not used on other content (9) | Used 1 time (6) | Used 2 times or more (1) |

Notes:

- **Density** = (keyphrase count ÷ words) × 100 × (0.7 + content words of the keyphrase ÷ 3). The keyphrase counts when all its words are in one sentence. Thus a longer keyphrase needs fewer matches. The density check does not use synonyms.
- **Alt text checks** give a result only when they find a problem.
- **SEO title width** uses the SEO title without `%%sitename%%` and `%%sep%%`. A title that you type as text counts as it is. The width comes from the character widths of 20 px Arial.
- **Links.** A link is internal when it goes to the same host name as the page. `www.` is a different host name. Links to `mailto:`, `tel:` and `#` do not count. Links in a quote or in code do not count.
- **Keyphrase in slug** is not checked on the front page.
- **Related keyphrases** get these checks: keyphrase length, function words, introduction, density, meta description, competing links and keyphrase stuffing in alt text.

**SEO score** = (sum of the points ÷ (number of results × 9)) × 100, rounded. The score is not less than 0. 71 to 100 is good, 41 to 70 is OK, 0 to 40 needs improvement. Without a focus keyphrase, the SEO score is "not available".

## 3 Readability checks

| Check | Good (9) | OK (6) | Needs improvement |
|---|---|---|---|
| Subheading distribution | Text of 300 words or less (cornerstone: 250). Each part between subheadings is 300 words or less (cornerstone: 250) | The longest part is 301 to 350 words (cornerstone: 251 to 300), or the text before the first subheading is that long | Longer (3). No subheadings in a longer text (2) |
| Paragraph length | No paragraph of more than 150 words | The longest paragraph is 151 to 200 words | Longer (3) |
| Sentence length (more than 20 words) | 25 % of the sentences or less (cornerstone: 20 %) | Over 25 % to 30 % (cornerstone: over 20 % to 25 %) | More (3) |
| Transition words | 30 % of the sentences or more. Texts under 200 words are always good | 20 % to under 30 % | Under 20 % (3) |
| Passive voice | 10 % of the sentences or less | Over 10 % to 15 % | More (3) |
| Consecutive sentences | No 3 sentences in sequence start with the same word | – | 3 or more do (3) |
| Not enough content | No result when the text has 50 characters or more | – | Under 50 characters (3) |

Notes:

- Percentages are rounded to one decimal.
- **Subheading distribution** uses all headings H1 to H6. A heading counts only when it is on one line of the HTML.
- **Consecutive sentences.** Sentences in lists and tables do not count. When the first word is "the", "a", "this", "one" or a similar word, the analysis compares the first two words.
- **Passive voice.** The analysis cuts each sentence into clauses at forms of "be" and "get", at words such as "and", "which", "that" and "to", at commas and at words that end in -ing. A clause that starts with "be" or "get" and has a past participle ("installed", "built") is passive. Words such as "based", "located" and "talented" are not participles here. The check can make errors.
- **Flesch reading ease** is not a check. It shows under **Insights** only.

**Readability score.** Each red result gives 3 penalty points, each orange result 2. More than 6 penalty points: 30 (needs improvement). 5 or 6: 60 (OK). 4 or less: 90 (good). With one result or fewer, the score is "not available".

## 4 Rules version

The rules have a version: `SCORE_VERSION` in `assets/js/analysis.js` and `ORYXSEO_SCORE_VERSION` in `includes/data.php`. Each saved score keeps the version (post meta `oryxseo_score_version`). When the rules change, increase both numbers. The dashboard then shows "Older rules: analyse again", and the editor calculates the scores again when you open an item.

## 5 Known differences from Yoast SEO

- The analysis is in English only.
- A keyphrase also finds its English word forms (as in Yoast SEO Premium). Thus a keyphrase check can be green here and orange or red in the free Yoast SEO.
- There are no Premium-only checks (keyphrase distribution, word complexity, text alignment).
- The title width comes from Arial character widths. It is not measured in the browser.

The unit tests (`tests/unit/analysis-cases.js`) hold the boundary cases of each check. The expected points were checked against the `yoastseo` package outside this repository.
