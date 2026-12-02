<?php
/**
 * The SEO box of the classic editor. The block editor has its own panel (editor.php and assets/js/editor.js), so
 * this box shows only on the classic edit screen (`__back_compat_meta_box`).
 *
 * The box has the main fields, a Google preview, and the SEO and readability analysis (assets/js/classic.js runs
 * the same analysis as the block editor). The fields save with the post, with a nonce and capability checks.
 *
 * @package OryxSEO
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes',
	static function ( $post_type, $post = null ) {
		if ( ! in_array( $post_type, oryxseo_post_types(), true ) || ! oryxseo_can( 'edit' ) ) {
			return;
		}
		add_meta_box(
			'oryxseo-box',
			__( 'SEO', 'oryxseo' ),
			'oryxseo_classic_box',
			$post_type,
			'normal',
			'high',
			array( '__back_compat_meta_box' => true )
		);
	},
	10,
	2
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		$post   = get_post();
		if ( ! $screen || ! $post || ! in_array( $screen->post_type, oryxseo_post_types(), true ) || ! oryxseo_can( 'edit' ) ) {
			return;
		}
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}
		oryxseo_register_assets();
		wp_enqueue_style( 'oryxseo-admin' );
		wp_enqueue_script( 'oryxseo-classic' );
		wp_add_inline_script( 'oryxseo-classic', 'window.oryxseoConfig = ' . wp_json_encode( oryxseo_editor_config( $post ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ';', 'before' );
	}
);

/**
 * One text field of the box.
 *
 * @param int    $post_id Post ID.
 * @param string $name    Field name without the prefix.
 * @param string $label   Label.
 * @param array  $o       textarea (bool), help, placeholder, type.
 */
function oryxseo_classic_field( $post_id, $name, $label, array $o = array() ) {
	$key   = 'oryxseo_' . $name;
	$id    = 'oryxseo-f-' . str_replace( '_', '-', $name );
	$value = (string) oryxseo_get( $post_id, $key );
	$help  = isset( $o['help'] ) ? $id . '-help' : '';
	echo '<p class="oryxseo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br>';
	if ( ! empty( $o['textarea'] ) ) {
		echo '<textarea id="' . esc_attr( $id ) . '" name="oryxseo[' . esc_attr( $name ) . ']" rows="3" class="large-text" data-oryxseo-field="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $o['placeholder'] ?? '' ) . '"' . ( $help ? ' aria-describedby="' . esc_attr( $help ) . '"' : '' ) . '>' . esc_textarea( $value ) . '</textarea>';
	} else {
		echo '<input type="' . esc_attr( $o['type'] ?? 'text' ) . '" id="' . esc_attr( $id ) . '" name="oryxseo[' . esc_attr( $name ) . ']" class="large-text" data-oryxseo-field="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $o['placeholder'] ?? '' ) . '"' . ( $help ? ' aria-describedby="' . esc_attr( $help ) . '"' : '' ) . '>';
	}
	echo '</p>';
	if ( $help ) {
		echo '<p class="description" id="' . esc_attr( $help ) . '">' . esc_html( $o['help'] ) . '</p>';
	}
}

/**
 * The SEO box.
 *
 * @param WP_Post $post The post.
 */
function oryxseo_classic_box( $post ) {
	wp_nonce_field( 'oryxseo_classic_' . $post->ID, 'oryxseo_classic_nonce' );
	$type = get_post_type_object( $post->post_type );
	echo '<div class="oryxseo-classic">';
	echo '<div class="oryxseo-classic__scores" data-oryxseo-scores aria-live="polite"></div>';

	echo '<h3 class="oryxseo-group">' . esc_html__( 'Keyphrase', 'oryxseo' ) . '</h3>';
	oryxseo_classic_field( $post->ID, 'focuskw', __( 'Focus keyphrase', 'oryxseo' ), array( 'help' => __( 'The search phrase this item must rank for.', 'oryxseo' ) ) );
	oryxseo_classic_field( $post->ID, 'synonyms', __( 'Synonyms (separate them with commas)', 'oryxseo' ) );

	echo '<h3 class="oryxseo-group">' . esc_html__( 'Search result preview', 'oryxseo' ) . '</h3>';
	echo '<div class="oryxseo-serp is-desktop" data-oryxseo-serp role="group" aria-label="' . esc_attr__( 'Search result preview', 'oryxseo' ) . '"></div>';
	oryxseo_classic_field(
		$post->ID,
		'title',
		__( 'SEO title', 'oryxseo' ),
		array(
			'placeholder' => oryxseo_template( $post->post_type, 'title' ),
			'help'        => __( 'Empty: the template of the content type. Variables such as %%title%% and %%sep%% work here.', 'oryxseo' ),
		)
	);
	oryxseo_classic_field(
		$post->ID,
		'description',
		__( 'Meta description', 'oryxseo' ),
		array(
			'textarea'    => true,
			'placeholder' => oryxseo_template( $post->post_type, 'desc' ),
			'help'        => __( 'Write 120 to 156 characters.', 'oryxseo' ),
		)
	);
	echo '<p class="oryxseo-muted" data-oryxseo-lengths></p>';

	echo '<p><label><input type="checkbox" name="oryxseo[cornerstone]" value="1" data-oryxseo-field="cornerstone"' . checked( (bool) oryxseo_get( $post->ID, 'oryxseo_cornerstone' ), true, false ) . '> ' . esc_html__( 'Mark as cornerstone content (stricter analysis)', 'oryxseo' ) . '</label></p>';

	echo '<h3 class="oryxseo-group">' . esc_html__( 'SEO analysis', 'oryxseo' ) . '</h3><div data-oryxseo-seo></div>';
	echo '<h3 class="oryxseo-group">' . esc_html__( 'Readability analysis', 'oryxseo' ) . '</h3><div data-oryxseo-readability></div>';
	echo '<noscript><p>' . esc_html__( 'The analysis needs JavaScript.', 'oryxseo' ) . '</p></noscript>';
	echo '<input type="hidden" name="oryxseo_scores[seo]" value="" data-oryxseo-score="seo"><input type="hidden" name="oryxseo_scores[readability]" value="" data-oryxseo-score="readability">';

	echo '<details class="oryxseo-details"><summary>' . esc_html__( 'Social appearance', 'oryxseo' ) . '</summary>';
	oryxseo_classic_field( $post->ID, 'og_title', __( 'Social title (Facebook, LinkedIn)', 'oryxseo' ) );
	oryxseo_classic_field( $post->ID, 'og_description', __( 'Social description', 'oryxseo' ), array( 'textarea' => true ) );
	oryxseo_classic_field(
		$post->ID,
		'og_image',
		__( 'Social image URL', 'oryxseo' ),
		array(
			'type' => 'url',
			'help' => __( 'Empty: the featured image, else the default image of the site.', 'oryxseo' ),
		)
	);
	oryxseo_classic_field( $post->ID, 'tw_title', __( 'X title', 'oryxseo' ) );
	oryxseo_classic_field( $post->ID, 'tw_description', __( 'X description', 'oryxseo' ), array( 'textarea' => true ) );
	oryxseo_classic_field( $post->ID, 'tw_image', __( 'X image URL', 'oryxseo' ), array( 'type' => 'url' ) );
	echo '</details>';

	echo '<details class="oryxseo-details"><summary>' . esc_html__( 'Advanced', 'oryxseo' ) . '</summary>';
	if ( oryxseo_can( 'advanced' ) ) {
		$noindex = (string) oryxseo_get( $post->ID, 'oryxseo_noindex' );
		$default = oryxseo_template( $post->post_type, 'noindex' ) ? __( 'No', 'oryxseo' ) : __( 'Yes', 'oryxseo' );
		echo '<p><label for="oryxseo-f-noindex">' . esc_html__( 'Show this item in search results?', 'oryxseo' ) . '</label><br><select id="oryxseo-f-noindex" name="oryxseo[noindex]">';
		$options = array(
			/* translators: 1: content type, 2: Yes or No. */
			''        => sprintf( __( 'Default for %1$s (%2$s)', 'oryxseo' ), $type ? $type->labels->name : $post->post_type, $default ),
			'index'   => __( 'Yes', 'oryxseo' ),
			'noindex' => __( 'No', 'oryxseo' ),
		);
		foreach ( $options as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $noindex, $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label><input type="checkbox" name="oryxseo[nofollow]" value="1"' . checked( (bool) oryxseo_get( $post->ID, 'oryxseo_nofollow' ), true, false ) . '> ' . esc_html__( 'Search engines must not follow the links on this item (nofollow)', 'oryxseo' ) . '</label></p>';
		$adv = explode( ',', (string) oryxseo_get( $post->ID, 'oryxseo_robots_adv' ) );
		echo '<fieldset><legend>' . esc_html__( 'Meta robots advanced', 'oryxseo' ) . '</legend>';
		foreach ( ORYXSEO_ROBOTS_ADV as $flag ) {
			echo '<label style="margin-right:1em"><input type="checkbox" name="oryxseo[robots_adv][]" value="' . esc_attr( $flag ) . '"' . checked( in_array( $flag, $adv, true ), true, false ) . '> ' . esc_html( $flag ) . '</label>';
		}
		echo '</fieldset>';
		oryxseo_classic_field(
			$post->ID,
			'canonical',
			__( 'Canonical URL', 'oryxseo' ),
			array(
				'type' => 'url',
				'help' => __( 'Empty: the URL of this item.', 'oryxseo' ),
			)
		);
	} else {
		echo '<p class="oryxseo-muted">' . esc_html__( 'Only editors and administrators can change the robots and canonical settings.', 'oryxseo' ) . '</p>';
	}
	oryxseo_classic_field( $post->ID, 'bctitle', __( 'Breadcrumbs title', 'oryxseo' ) );
	echo '</details>';
	echo '</div>';
}

add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( ! isset( $_POST['oryxseo_classic_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['oryxseo_classic_nonce'] ) ), 'oryxseo_classic_' . $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof WP_Post || ! in_array( $post->post_type, oryxseo_post_types(), true ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! oryxseo_can( 'edit' ) ) {
			return;
		}
		$in = isset( $_POST['oryxseo'] ) && is_array( $_POST['oryxseo'] ) ? map_deep( wp_unslash( $_POST['oryxseo'] ), 'strval' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized by oryxseo_sanitize_field() below.
		$text = array( 'focuskw', 'synonyms', 'title', 'description', 'og_title', 'og_description', 'og_image', 'tw_title', 'tw_description', 'tw_image', 'bctitle' );
		$bool = array( 'cornerstone' );
		if ( oryxseo_can( 'advanced' ) ) {
			$text[] = 'canonical';
			$text[] = 'noindex';
			$bool[] = 'nofollow';
			$adv    = isset( $in['robots_adv'] ) && is_array( $in['robots_adv'] ) ? implode( ',', $in['robots_adv'] ) : '';
			oryxseo_classic_store( $post_id, 'oryxseo_robots_adv', $adv );
		}
		foreach ( $text as $name ) {
			if ( array_key_exists( $name, $in ) && is_string( $in[ $name ] ) ) {
				oryxseo_classic_store( $post_id, 'oryxseo_' . $name, $in[ $name ] );
			}
		}
		foreach ( $bool as $name ) {
			oryxseo_classic_store( $post_id, 'oryxseo_' . $name, ! empty( $in[ $name ] ) );
		}
		// The social image IDs follow the URLs: a URL typed here has no media ID.
		foreach ( array( 'og', 'tw' ) as $net ) {
			if ( isset( $in[ $net . '_image' ] ) && (string) $in[ $net . '_image' ] !== (string) get_post_meta( $post_id, 'oryxseo_' . $net . '_image', true ) ) {
				delete_post_meta( $post_id, 'oryxseo_' . $net . '_image_id' );
			}
		}
		$scores = isset( $_POST['oryxseo_scores'] ) && is_array( $_POST['oryxseo_scores'] ) ? map_deep( wp_unslash( $_POST['oryxseo_scores'] ), 'sanitize_text_field' ) : array();
		if ( isset( $scores['readability'] ) && '' !== $scores['readability'] ) {
			oryxseo_save_scores(
				$post_id,
				'' === ( $scores['seo'] ?? '' ) ? null : (int) $scores['seo'],
				(int) $scores['readability'],
				ORYXSEO_SCORE_VERSION
			);
		}
	},
	10,
	2
);

/**
 * Store one field of the classic box. An empty value deletes the field, but stays as an empty value when Yoast SEO
 * has a value (else the lazy read brings the Yoast SEO value back).
 *
 * @param int    $post_id Post ID.
 * @param string $key     Meta key.
 * @param mixed  $raw     Raw value.
 */
function oryxseo_classic_store( $post_id, $key, $raw ) {
	$value = oryxseo_sanitize_field( $key, $raw );
	$keys  = oryxseo_yoast_post_keys();
	$empty = '' === $value || false === $value;
	if ( $empty && ! ( isset( $keys[ $key ] ) && '' !== (string) get_post_meta( $post_id, $keys[ $key ], true ) ) ) {
		delete_post_meta( $post_id, $key );
		return;
	}
	update_post_meta( $post_id, $key, is_bool( $value ) ? (int) $value : $value );
}
