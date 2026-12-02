/**
 * OryxSEO settings screens: a "Select image" button next to a media ID field opens the media library (when it is
 * loaded on the page). Without JavaScript, the person types the media ID.
 * API keys screen: the "Copy the key" button, and a question before a form that revokes, rolls or deletes a key.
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
	document.querySelectorAll('[data-oryxseo-copy]').forEach(function (button) {
		const input = document.getElementById(button.getAttribute('data-oryxseo-copy'));
		const status = document.getElementById(button.getAttribute('data-oryxseo-copy') + '-status');
		if (!input) {
			return;
		}
		const say = function (text) {
			if (status) {
				status.textContent = text;
			}
		};
		button.hidden = false;
		button.addEventListener('click', function () {
			input.focus();
			input.select();
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(input.value).then(function () {
					say(button.getAttribute('data-done'));
				}, function () {
					say(button.getAttribute('data-fail'));
				});
			} else {
				say(button.getAttribute('data-fail'));
			}
		});
	});
	document.querySelectorAll('form[data-oryxseo-confirm]').forEach(function (form) {
		form.addEventListener('submit', function (event) {
			if (!window.confirm(form.getAttribute('data-oryxseo-confirm'))) {
				event.preventDefault();
			}
		});
	});
}(window.wp));
