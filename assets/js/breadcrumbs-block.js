/**
 * Editor side of the dynamic block oryxseo/breadcrumbs (no build step). The server renders it (includes/breadcrumbs.php).
 *
 * @package OryxSEO
 */
(function (wp) {
	'use strict';
	if (!wp || !wp.blocks || wp.blocks.getBlockType('oryxseo/breadcrumbs')) {
		return;
	}
	const __ = wp.i18n.__;
	const el = wp.element.createElement;
	wp.blocks.registerBlockType('oryxseo/breadcrumbs', {
		apiVersion: 3,
		title: __('Breadcrumbs (OryxSEO)', 'oryxseo'),
		category: 'theme',
		icon: 'arrow-right-alt2',
		supports: { html: false, className: true },
		edit: function () {
			const props = wp.blockEditor.useBlockProps();
			return el('div', props, el('nav', { className: 'oryxseo-breadcrumbs', 'aria-label': __('Breadcrumbs (preview)', 'oryxseo') },
				el('span', null, __('Home', 'oryxseo')), el('span', { 'aria-hidden': true }, ' » '), el('span', null, __('Section', 'oryxseo')), el('span', { 'aria-hidden': true }, ' » '),
				el('span', { 'aria-current': 'page' }, __('This page', 'oryxseo'))));
		},
		save: function () {
			return null;
		},
	});
}(window.wp));
