/**
 * OryxSEO settings screens: a "Select image" button next to a media ID field opens the media library (when it is
 * loaded on the page). Without JavaScript, the person types the media ID.
 *
 * @package OryxSEO
 */
(function (wp) {
	'use strict';
	document.querySelectorAll('[data-oryxseo-media]').forEach(function (button) {
		const input = document.getElementById(button.getAttribute('data-oryxseo-media'));
		if (!input || !wp || !wp.media) {
			button.hidden = true;
			return;
		}
		let frame = null;
		button.addEventListener('click', function () {
			if (!frame) {
				frame = wp.media({ library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					const item = frame.state().get('selection').first();
					if (item) {
						input.value = item.get('id');
						input.dispatchEvent(new Event('change'));
						input.focus();
					}
				});
			}
			frame.open();
		});
	});
}(window.wp));
