<?php
/**
 * GP Dark Mode — two frozen sites whose printed front-end CSS is kept in
 * tests/fixtures/golden-*.css (1.14.0). tests/smoke.php compares against
 * them: when what visitors get changes, the test fails until the fixture is
 * regenerated (UPDATE_GOLDEN=1 php tests/smoke.php), as a reminder to add the
 * change to OGM_GP_Dark_Mode::visible_changes() so updated sites hear of it.
 *
 * Needs smoke.php's WordPress stubs (wp_options, inline_css, filter_override,
 * no_gp_style) and a reset_settings_cache() helper.
 */

/** The scenarios: name => [ generate_settings, settings row, generated CSS, AI CSS, on GeneratePress? ]. */
function gpdm_golden_scenarios() {
	$gp_colors = array(
		array( 'name' => 'Contrast', 'slug' => 'contrast', 'color' => '#222222' ),
		array( 'name' => 'Base 3', 'slug' => 'base-3', 'color' => '#ffffff' ),
		array( 'name' => 'Accent', 'slug' => 'accent', 'color' => '#1e73be' ),
	);
	return array(
		'gp'    => array(
			array(
				'global_colors'               => $gp_colors,
				'header_background_color'     => 'var(--base-3)',
				'navigation_background_color' => 'var(--base-3)',
				'footer_background_color'     => '#fafafa',
				'link_color'                  => '#1e73be',
			),
			array(
				'default_theme'     => 'light',
				'accent_nav'        => 0,
				'enable_generated'  => 0,
				'enable_ai_css'     => 1,
				'enable_custom_css' => 1,
				'modules'           => array( 'gp-chrome' => 1, 'revcontent' => 1 ),
				'custom_css'        => 'html[data-theme="dark"] .golden-manual { color: #fff; }',
			),
			'',
			"html[data-theme=\"dark\"] .golden-ai {\n\tcolor: #eee;\n}",
			true,
		),
		'plain' => array(
			array(
				'global_colors' => $gp_colors,
				'link_color'    => '#1e73be',
			),
			array(
				'default_theme'     => 'dark',
				'accent_nav'        => 1,
				'enable_generated'  => 1,
				'enable_ai_css'     => 1,
				'enable_custom_css' => 1,
				'modules'           => array( 'gp-chrome' => 1, 'revcontent' => 1, 'ad-inserter' => 1, 'givewp' => 1, 'forminator' => 1, 'core-blocks' => 1, 'adsense' => 1, 'wp-popular-posts' => 1, 'contact-form-7' => 1 ),
				'custom_css'        => '.golden-manual-plain { border-color: #333; }',
			),
			"html[data-theme=\"dark\"] {\n\t--base-3: #121212;\n\t--contrast: #eeeeee;\n}",
			'.golden-ai-plain { color: #ddd; }',
			false,
		),
	);
}

/** Every inline stylesheet the front end prints for one scenario, minified as on a live site. */
function gpdm_golden_css( $plugin, $name ) {
	$sc   = gpdm_golden_scenarios()[ $name ];
	$keep = array(
		'generate_settings' => array_key_exists( 'generate_settings', $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options']['generate_settings'] : null,
		'ogm_gpdm_settings' => array_key_exists( 'ogm_gpdm_settings', $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options']['ogm_gpdm_settings'] : null,
		'ogm_gpdm_generated_css' => array_key_exists( 'ogm_gpdm_generated_css', $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options']['ogm_gpdm_generated_css'] : null,
		'ogm_gpdm_ai_css'   => array_key_exists( 'ogm_gpdm_ai_css', $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options']['ogm_gpdm_ai_css'] : null,
	);
	$GLOBALS['wp_options']['generate_settings']      = $sc[0];
	$GLOBALS['wp_options']['ogm_gpdm_settings']      = $sc[1];
	$GLOBALS['wp_options']['ogm_gpdm_generated_css'] = $sc[2];
	$GLOBALS['wp_options']['ogm_gpdm_ai_css']        = $sc[3];
	$GLOBALS['filter_override']                      = array( 'ogm_gpdm_minify_css' => true );
	$GLOBALS['no_gp_style']                          = ! $sc[4];
	reset_settings_cache( $plugin );
	$GLOBALS['inline_css'] = array();
	$plugin->enqueue_front_assets();
	$out = '';
	foreach ( $GLOBALS['inline_css'] as $entry ) {
		$out .= '/* inline on ' . $entry[0] . " */\n" . $entry[1] . "\n";
	}
	foreach ( $keep as $k => $v ) {
		if ( null === $v ) {
			unset( $GLOBALS['wp_options'][ $k ] );
		} else {
			$GLOBALS['wp_options'][ $k ] = $v;
		}
	}
	$GLOBALS['filter_override'] = array();
	$GLOBALS['no_gp_style']     = false;
	reset_settings_cache( $plugin );
	return $out;
}
