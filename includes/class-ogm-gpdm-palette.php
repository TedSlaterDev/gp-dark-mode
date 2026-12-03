<?php
/**
 * GP Dark Mode — Layer 2: generated dark palette.
 *
 * Reads GeneratePress's Global Colors from the database and derives dark
 * counterparts deterministically (no AI): luminance inverted, hue preserved,
 * with a WCAG contrast floor for text colors. The output redefines GP's own
 * CSS variables under html[data-theme="dark"], so everything GP (and
 * GenerateBlocks) paints with those variables flips wholesale.
 *
 * Opt-in by design: enabling it changes rendering wherever GP variables are
 * used, so the admin generates, reviews, then enables.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OGM_GPDM_Palette {

	/** Reference dark surface used for contrast checks (framework --bg). */
	const DARK_REF = '#0f0f12';

	/**
	 * The framework's built-in accent (--dm-accent in gp-dark-mode.css). Its
	 * companions there — toggle hover #0056ff / #122666, dark link #9ad,
	 * dark alternate surface #17284f — were hand-tuned for this accent on the
	 * reference site, so a site whose accent IS this color keeps that set
	 * instead of close-but-not-identical derivations.
	 */
	const BUILTIN_ACCENT = '#1d428a';

	/** The framework's dark --surface-2 / --bg-2: form fields' background until a palette replaces it. */
	const DARK_SURFACE_2 = '#17284f';

	/**
	 * The framework's dark --field-border (1.12.2). A text field's border is
	 * what identifies the control, so it needs 3:1 against the field and the
	 * page (WCAG 1.4.11). It clears 3:1 against the brightest surfaces the
	 * generator could emit before 1.12.2 (ramp ranks 1-4, the accent-tinted
	 * --bg-2), so stored palettes pass without a regenerate.
	 */
	const FIELD_BORDER = '#9a9aa6';

	/** WCAG 1.4.11 non-text contrast floor for a form-field border. */
	const FIELD_BORDER_MIN = 3.0;

	/* ---------------------------------------------------------------------
	 * Generation
	 * ------------------------------------------------------------------- */

	/**
	 * Build the generated-palette CSS from the site's GP Global Colors.
	 * Returns '' when there is nothing usable to generate from.
	 */
	public static function generate() {
		$colors = self::global_colors();
		if ( empty( $colors ) ) {
			return '';
		}

		$palette = self::derive_palette( $colors, self::usage_roles( $colors ) );
		$tokens  = self::derive_tokens( $palette, self::find_accent( $colors, (array) get_option( 'generate_settings', array() ) ) );

		if ( empty( $palette['map'] ) && empty( $tokens['root'] ) && empty( $tokens['dark'] ) ) {
			return '';
		}

		$css  = "/* Generated dark palette (Layer 2) — derived from the GeneratePress Global\n";
		$css .= "   Colors. Regenerate from Settings → GP Dark Mode after changing them. */\n";

		if ( ! empty( $palette['map'] ) ) {
			$lines = array();
			foreach ( $palette['map'] as $slug => $entry ) {
				$lines[] = "\t--" . $slug . ': ' . $entry['dark'] . '; /* from ' . $entry['from'] . ' (' . $entry['class'] . ') */';
			}
			$css .= "html[data-theme=\"dark\"] {\n" . implode( "\n", $lines ) . "\n}\n";
		}

		if ( ! empty( $tokens['root'] ) || ! empty( $tokens['dark'] ) ) {
			$css .= "/* The plugin's own colors (toggle, dark links, alternate surfaces), derived\n";
			$css .= "   from the same palette instead of the framework's built-in blues. */\n";
			foreach ( array( ':root' => $tokens['root'], 'html[data-theme="dark"]' => $tokens['dark'] ) as $selector => $set ) {
				if ( empty( $set ) ) {
					continue;
				}
				$lines = array();
				foreach ( $set as $name => $entry ) {
					$lines[] = "\t" . $name . ': ' . $entry[0] . '; /* ' . $entry[1] . ' */';
				}
				$css .= $selector . " {\n" . implode( "\n", $lines ) . "\n}\n";
			}
		}
		foreach ( $tokens['notes'] as $note ) {
			$css .= '/* ' . $note . " */\n";
		}

		if ( ! empty( $palette['kept'] ) ) {
			$css .= '/* Left unchanged (already dark-mode-appropriate as-is): ' . implode( ', ', $palette['kept'] ) . " */\n";
		}
		if ( ! empty( $palette['unclassified'] ) ) {
			$css .= '/* Left unchanged (could not classify — review these manually in dark mode): ' . implode( ', ', $palette['unclassified'] ) . " */\n";
		}
		if ( ! empty( $palette['unparseable'] ) ) {
			$css .= '/* Skipped (unsupported color format): ' . implode( ', ', $palette['unparseable'] ) . " */\n";
		}

		return $css;
	}

	/**
	 * Derive dark counterparts for a set of Global Colors AS A SET.
	 *
	 * Naive per-color lightness inversion collapses GP's near-white surface
	 * ramp (base #f0f0f0 / base-2 #f7f8f9 / base-3 #ffffff) into one
	 * indistinguishable near-black, and does the same to the text tiers — so
	 * surfaces and texts are RANKED and assigned spaced dark lightness values
	 * that preserve each ramp's (inverted) ordering.
	 *
	 * @param array $colors GP global colors: [{slug, color}, …].
	 * @param array $usage  Optional usage_roles() result: slug => roles. How a
	 *                      color is actually used overrides its slug name.
	 * @return array {map: slug => {dark, from, class}, surfaces: slugs in rank order, kept: [], unclassified: [], unparseable: []}
	 */
	public static function derive_palette( array $colors, array $usage = array() ) {
		$out = array(
			'map'          => array(),
			'surfaces'     => array(),
			'kept'         => array(),
			'unclassified' => array(),
			'unparseable'  => array(),
		);

		$surfaces = array();
		$texts    = array();

		foreach ( $colors as $color ) {
			$slug  = isset( $color['slug'] ) ? (string) $color['slug'] : '';
			$value = isset( $color['color'] ) ? (string) $color['color'] : '';
			if ( '' === $slug ) {
				continue;
			}

			$rgb = self::parse_color( $value );
			if ( null === $rgb ) {
				if ( '' !== trim( $value ) ) {
					$out['unparseable'][] = '--' . $slug . ' (' . trim( $value ) . ')';
				}
				continue;
			}

			$hex   = sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
			$class = self::classify( $hex, $slug );
			$hsl   = self::hex_to_hsl( $hex );

			// How the site actually USES a color beats what its slug is named
			// (live case: --contrast, a "text" slug, painting the site header's
			// background — inverting it as text turned the header light in dark
			// mode). Utility and brand classes are exempt: white/black anchors
			// must not flip, and graying a saturated accent into the surface
			// ramp would destroy it.
			if ( 'utility' !== $class && 'brand' !== $class ) {
				$used_surface = in_array( 'surface', isset( $usage[ strtolower( $slug ) ] ) ? $usage[ strtolower( $slug ) ] : array(), true );
				$used_text    = in_array( 'text', isset( $usage[ strtolower( $slug ) ] ) ? $usage[ strtolower( $slug ) ] : array(), true );
				if ( $used_surface && $used_text ) {
					$out['kept'][] = '--' . $slug . ' (' . $hex . ', used as both background and text - left unchanged; the framework\'s own tokens keep dark-mode text readable)';
					continue;
				} elseif ( $used_surface ) {
					$class = 'surface';
				} elseif ( $used_text ) {
					$class = 'text';
				}
			}

			if ( 'utility' === $class ) {
				$out['kept'][] = '--' . $slug . ' (' . $hex . ', utility color)';
			} elseif ( 'surface' === $class ) {
				// The mirror of the already-light-text rule below: a surface
				// that is ALREADY dark in light mode (dark headers/footers are
				// a common light-mode design) is dark-mode-appropriate as it
				// stands — the inversion ramp would LIGHTEN it.
				if ( $hsl[2] <= 0.32 ) {
					$out['kept'][] = '--' . $slug . ' (' . $hex . ', already dark)';
				} else {
					$surfaces[] = array( 'slug' => $slug, 'hex' => $hex, 'hsl' => $hsl );
				}
			} elseif ( 'text' === $class ) {
				// A text color that is ALREADY light is dark-mode-appropriate
				// as it stands (e.g. white button text, GP's tertiary gray) —
				// darkening it would break exactly the places it's used.
				if ( $hsl[2] >= 0.65 && self::contrast_ratio( $hex, self::DARK_REF ) >= 4.5 ) {
					$out['kept'][] = '--' . $slug . ' (' . $hex . ', already readable on dark)';
				} else {
					$texts[] = array( 'slug' => $slug, 'hex' => $hex, 'hsl' => $hsl );
				}
			} elseif ( 'brand' === $class ) {
				if ( self::contrast_ratio( $hex, self::DARK_REF ) >= 3 ) {
					$out['kept'][] = '--' . $slug . ' (' . $hex . ')';
				} else {
					$dark = self::derive_dark( $hex, $slug );
					if ( null !== $dark ) {
						$out['map'][ $slug ] = array( 'dark' => $dark, 'from' => $hex, 'class' => 'brand, lightened to >= 3:1' );
					} else {
						$out['kept'][] = '--' . $slug . ' (' . $hex . ')';
					}
				}
			} else {
				$out['unclassified'][] = '--' . $slug . ' (' . $hex . ')';
			}
		}

		// Surfaces: lightest light-mode surface becomes the darkest dark
		// surface; each rank is spaced so the ramp stays visually distinct.
		usort( $surfaces, function ( $a, $b ) {
			return $b['hsl'][2] <=> $a['hsl'][2];
		} );
		foreach ( $surfaces as $i => $surface ) {
			$l = min( 0.35, 0.07 + 0.045 * $i );
			$out['map'][ $surface['slug'] ] = array(
				'dark'  => self::hsl_to_hex( $surface['hsl'][0], min( $surface['hsl'][1], 0.30 ), $l ),
				'from'  => $surface['hex'],
				'class' => 'surface, rank ' . ( $i + 1 ),
			);
			$out['surfaces'][] = $surface['slug'];
		}

		// Texts: darkest light-mode text (the primary color) becomes the
		// lightest dark text; ranks step down but keep WCAG floors
		// (4.5:1 for the primary, 3:1 for secondary/muted tiers).
		usort( $texts, function ( $a, $b ) {
			return $a['hsl'][2] <=> $b['hsl'][2];
		} );
		$prev_l = null;
		foreach ( $texts as $i => $text ) {
			$l = max( 0.55, 0.92 - 0.10 * $i );
			if ( null !== $prev_l ) {
				$l = min( $l, $prev_l - 0.04 ); // Never collide with the tier above.
			}
			// Neutral text tiers stay muted, but a DELIBERATELY colored text
			// slot (e.g. a brand red living in contrast-2) keeps its hue
			// strength — desaturating it to 0.20 turns red into muddy pink.
			$s     = min( $text['hsl'][1], $text['hsl'][1] >= 0.40 ? 0.55 : 0.20 );
			$floor = ( 0 === $i ) ? 4.5 : 3.0;
			$dark  = self::hsl_to_hex( $text['hsl'][0], $s, $l );
			$guard = 0;
			while ( self::contrast_ratio( $dark, self::DARK_REF ) < $floor && $l < 0.98 && $guard < 25 ) {
				$l    += 0.02;
				$dark  = self::hsl_to_hex( $text['hsl'][0], $s, $l );
				$guard++;
			}
			$prev_l = $l;

			$out['map'][ $text['slug'] ] = array(
				'dark'  => $dark,
				'from'  => $text['hex'],
				'class' => 'text, rank ' . ( $i + 1 ),
			);
		}

		return $out;
	}

	/**
	 * The site's accent: the color its links (else its buttons) are painted
	 * with in the GeneratePress settings, else a Global Color whose slug
	 * names it (accent / primary / brand). Neutral candidates — grays,
	 * near-black, near-white — are skipped: a site with black links has no
	 * accent to derive the toggle from.
	 *
	 * @param array $colors   GP global colors: [{slug, color}, …].
	 * @param array $settings The generate_settings option.
	 * @return array|null {hex, from} or null when the site has no accent.
	 */
	public static function find_accent( array $colors, array $settings ) {
		$by_slug = array();
		foreach ( $colors as $color ) {
			$rgb = self::parse_color( isset( $color['color'] ) ? $color['color'] : '' );
			if ( ! empty( $color['slug'] ) && null !== $rgb ) {
				$by_slug[ strtolower( (string) $color['slug'] ) ] = sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
			}
		}

		$candidates = array();
		foreach ( array( 'link_color' => 'the link color', 'form_button_background_color' => 'the button color' ) as $key => $label ) {
			if ( ! empty( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
				$candidates[] = array( $settings[ $key ], $label );
			}
		}
		foreach ( array_keys( $by_slug ) as $slug ) {
			if ( preg_match( '~accent|primary|brand~', $slug ) ) {
				$candidates[] = array( 'var(--' . $slug . ')', 'its slug' );
			}
		}

		foreach ( $candidates as $candidate ) {
			list( $value, $label ) = $candidate;
			if ( preg_match( '~^\s*var\(\s*--([a-z0-9_-]+)~i', $value, $m ) ) {
				$slug = strtolower( $m[1] );
				if ( ! isset( $by_slug[ $slug ] ) ) {
					continue;
				}
				$hex  = $by_slug[ $slug ];
				$from = '--' . $slug . ', by ' . $label;
			} else {
				$rgb = self::parse_color( $value );
				if ( null === $rgb ) {
					continue;
				}
				$hex  = sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
				$from = $label;
			}
			$hsl = self::hex_to_hsl( $hex );
			if ( $hsl[1] < 0.25 || $hsl[2] < 0.12 || $hsl[2] > 0.88 ) {
				continue;
			}
			return array( 'hex' => $hex, 'from' => $from );
		}

		return null;
	}

	/**
	 * The plugin's OWN tokens, derived from the site palette — so the toggle,
	 * dark-mode links and alternate surfaces stop carrying the framework's
	 * built-in blues on sites with other colors.
	 *
	 * - --dm-accent (toggle track): the accent itself.
	 * - --dm-glow (toggle hover): light mode, the accent's hue more saturated
	 *   and lighter, kept dark enough for the white icons (3:1); dark mode,
	 *   the accent's hue deep.
	 * - --bg-2 / --surface-2, dark (current menu item, form fields, author
	 *   box): the second-ranked dark surface; without one, a dark tint of
	 *   the accent.
	 * - --link, dark: the accent's hue, lightened to 4.5:1 against every dark
	 *   surface it can sit on.
	 * - --field-border, dark (1.12.2): emitted only when the framework's
	 *   value falls under 3:1 against this palette's dark surfaces or the
	 *   field background; then it is lightened until it doesn't. Otherwise a
	 *   note records the lowest ratio.
	 *
	 * @param array      $palette derive_palette() result.
	 * @param array|null $accent  find_accent() result.
	 * @return array {root: name => [value, note], dark: name => [value, note], notes: string[]}
	 */
	public static function derive_tokens( array $palette, $accent ) {
		$out = array(
			'root'  => array(),
			'dark'  => array(),
			'notes' => array(),
		);

		// Every dark surface a form field can sit on: the framework's page
		// color and each of the palette's ranked surfaces.
		$surfaces   = isset( $palette['surfaces'] ) ? $palette['surfaces'] : array();
		$field_refs = array( self::DARK_REF );
		foreach ( $surfaces as $slug ) {
			if ( isset( $palette['map'][ $slug ] ) ) {
				$field_refs[] = $palette['map'][ $slug ]['dark'];
			}
		}

		if ( null !== $accent && self::BUILTIN_ACCENT === self::normalize_hex( $accent['hex'] ) ) {
			$out['notes'][] = 'Plugin colors: the site accent (' . $accent['from'] . ', ' . $accent['hex'] . ') is the framework\'s built-in accent — its hand-tuned toggle, dark link and alternate-surface colors are kept.';
			// The fields keep the framework's --surface-2.
			self::field_border_token( $out, array_merge( $field_refs, array( self::DARK_SURFACE_2 ) ) );
			return $out;
		}

		// The dark surfaces derived colors must read against.
		$refs = array( self::DARK_REF );
		if ( isset( $surfaces[0], $palette['map'][ $surfaces[0] ] ) ) {
			$refs[] = $palette['map'][ $surfaces[0] ]['dark'];
		}

		$alt = null;
		if ( isset( $surfaces[1], $palette['map'][ $surfaces[1] ] ) ) {
			$alt  = $palette['map'][ $surfaces[1] ]['dark'];
			$note = 'from --' . $surfaces[1] . ' (surface, rank 2)';
		} elseif ( null !== $accent ) {
			$hsl  = self::hex_to_hsl( $accent['hex'] );
			$alt  = self::hsl_to_hex( $hsl[0], min( $hsl[1], 0.55 ), 0.20 );
			$note = 'accent hue, dark (the palette has no second surface)';
		}
		if ( null !== $alt ) {
			$out['dark']['--bg-2']      = array( $alt, $note );
			$out['dark']['--surface-2'] = array( $alt, $note );
			$refs[]                     = $alt;
		}

		// Form fields are painted --surface-2: the derived one, else the framework's.
		self::field_border_token( $out, array_merge( $field_refs, array( null !== $alt ? $alt : self::DARK_SURFACE_2 ) ) );

		if ( null === $accent ) {
			$out['notes'][] = 'Plugin colors: no accent found (a colored link or button setting, or a Global Color named accent, primary or brand) — the toggle and dark links keep the framework\'s built-in colors.';
			return $out;
		}

		list( $h, $s, $l ) = self::hex_to_hsl( $accent['hex'] );

		$out['root']['--dm-accent'] = array( $accent['hex'], 'toggle track: the site accent (' . $accent['from'] . ')' );

		$gs    = min( 1.0, $s + 0.35 );
		$gl    = max( 0.50, $l + 0.12 );
		$glow  = self::hsl_to_hex( $h, $gs, $gl );
		$guard = 0;
		while ( self::contrast_ratio( '#ffffff', $glow ) < 3 && $gl > 0.20 && $guard < 40 ) {
			$gl  -= 0.01;
			$glow = self::hsl_to_hex( $h, $gs, $gl );
			$guard++;
		}
		$out['root']['--dm-glow'] = array( $glow, 'toggle hover: accent hue, brighter, white icons >= 3:1' );
		$out['dark']['--dm-glow'] = array( self::hsl_to_hex( $h, min( $s, 0.70 ), 0.235 ), 'toggle hover in dark mode: accent hue, deep' );

		$ls    = min( $s, 0.55 );
		$ll    = max( 0.72, $l );
		$link  = self::hsl_to_hex( $h, $ls, $ll );
		$worst = function ( $hex ) use ( $refs ) {
			return min( array_map( function ( $ref ) use ( $hex ) {
				return self::contrast_ratio( $hex, $ref );
			}, $refs ) );
		};
		$guard = 0;
		while ( $worst( $link ) < 4.5 && $ll < 0.98 && $guard < 20 ) {
			$ll  += 0.02;
			$link = self::hsl_to_hex( $h, $ls, $ll );
			$guard++;
		}
		$out['dark']['--link'] = array( $link, 'links: accent hue, lightened to >= 4.5:1 on the dark surfaces' );

		return $out;
	}

	/**
	 * The dark form-field border for a set of dark surfaces (1.12.2): the
	 * framework's --field-border, lightened in its own hue until it reaches
	 * 3:1 against every one of them (WCAG 1.4.11).
	 *
	 * @param string[] $refs Dark surfaces: the field background and what surrounds it.
	 * @return array [hex, lowest contrast ratio against $refs]
	 */
	public static function field_border( array $refs ) {
		$lowest = function ( $hex ) use ( $refs ) {
			return min( array_map( function ( $ref ) use ( $hex ) {
				return self::contrast_ratio( $hex, $ref );
			}, $refs ) );
		};

		$hex               = self::FIELD_BORDER;
		list( $h, $s, $l ) = self::hex_to_hsl( $hex );
		$guard             = 0;
		while ( $lowest( $hex ) < self::FIELD_BORDER_MIN && $l < 0.98 && $guard < 60 ) {
			$l   = min( 0.98, $l + 0.01 );
			$hex = self::hsl_to_hex( $h, $s, $l );
			$guard++;
		}
		return array( $hex, $lowest( $hex ) );
	}

	/** Adds --field-border to derive_tokens() output when the framework's value is too faint here, else a note. */
	private static function field_border_token( array &$out, array $refs ) {
		list( $hex, $ratio ) = self::field_border( $refs );
		// Rounded down, so a note never claims more than was measured.
		$shown = number_format( floor( $ratio * 10 ) / 10, 1 );
		if ( self::FIELD_BORDER === $hex ) {
			$out['notes'][] = 'Form-field borders: the framework\'s --field-border (' . $hex . ') reaches ' . $shown . ':1 or more against the fields and every dark surface here (WCAG 1.4.11 asks 3:1), so it is kept.';
			return;
		}
		$out['dark']['--field-border'] = array( $hex, 'form-field borders: lightened to >= 3:1 against the fields and every dark surface (WCAG 1.4.11; lowest ' . $shown . ':1)' );
	}

	/**
	 * Where each global color is actually USED on this site — slug names lie
	 * (live-verified: a site painted its header background with var(--contrast),
	 * a "text"-named color; inverting it as text turned the dark header light
	 * in dark mode). Sources, strongest first:
	 *
	 * 1. GP settings values: a background-ish key holding var(--slug) or the
	 *    color's literal hex marks a SURFACE role; text/title/link keys mark
	 *    a TEXT role.
	 * 2. Hand-written CSS (Customizer Additional CSS + child style.css):
	 *    background*: var(--slug) → surface; color: var(--slug) → text.
	 *
	 * @param array $colors GP global colors.
	 * @return array slug => string[] roles ('surface'/'text').
	 */
	public static function usage_roles( array $colors ) {
		$roles = array();
		$note  = function ( $slug, $role ) use ( &$roles ) {
			$slug = strtolower( (string) $slug );
			if ( ! isset( $roles[ $slug ] ) ) {
				$roles[ $slug ] = array();
			}
			if ( ! in_array( $role, $roles[ $slug ], true ) ) {
				$roles[ $slug ][] = $role;
			}
		};

		$hex_to_slug = array();
		foreach ( $colors as $color ) {
			if ( ! empty( $color['slug'] ) && ! empty( $color['color'] ) && null !== self::parse_color( $color['color'] ) ) {
				$rgb = self::parse_color( $color['color'] );
				$hex_to_slug[ sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] ) ] = strtolower( (string) $color['slug'] );
			}
		}

		// 1) GP settings.
		foreach ( array( get_option( 'generate_settings', array() ), get_option( 'generate_background_settings', array() ) ) as $set ) {
			if ( ! is_array( $set ) ) {
				continue;
			}
			foreach ( $set as $key => $value ) {
				if ( ! is_string( $value ) || '' === $value ) {
					continue;
				}
				if ( false !== stripos( (string) $key, 'background' ) ) {
					$role = 'surface';
				} elseif ( preg_match( '~text|title|link~i', (string) $key ) ) {
					$role = 'text';
				} else {
					continue;
				}
				if ( preg_match( '~var\(\s*--([a-z0-9_-]+)~i', $value, $m ) ) {
					$note( $m[1], $role );
				} else {
					$rgb = self::parse_color( $value );
					if ( null !== $rgb ) {
						$hex = sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
						if ( isset( $hex_to_slug[ $hex ] ) ) {
							$note( $hex_to_slug[ $hex ], $role );
						}
					}
				}
			}
		}

		// 2) Hand-written CSS.
		$css = function_exists( 'wp_get_custom_css' ) ? (string) wp_get_custom_css() : '';
		$file = get_stylesheet_directory() . '/style.css';
		if ( is_readable( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
			$css .= "\n" . file_get_contents( $file );
		}
		if ( '' !== trim( $css ) ) {
			foreach ( $colors as $color ) {
				if ( empty( $color['slug'] ) ) {
					continue;
				}
				$slug = preg_quote( strtolower( (string) $color['slug'] ), '~' );
				if ( preg_match( '~background[a-z-]*\s*:\s*[^;{}]*var\(\s*--' . $slug . '\s*[),]~i', $css ) ) {
					$note( $color['slug'], 'surface' );
				}
				if ( preg_match( '~(?<![a-z-])color\s*:\s*[^;{}]*var\(\s*--' . $slug . '\s*[),]~i', $css ) ) {
					$note( $color['slug'], 'text' );
				}
			}
		}

		return $roles;
	}

	/* ---------------------------------------------------------------------
	 * GeneratePress's own surfaces (1.11.0)
	 * ------------------------------------------------------------------- */

	/**
	 * GP color settings that paint a surface, the selectors GP prints them on
	 * (inc/css-output.php), and the plugin token that replaces them in dark
	 * mode. Defaults: every one is var(--base-3) or var(--base) — white or
	 * near-white — so on an untouched GP site they all stay light in dark mode.
	 */
	const GP_SURFACES = array(
		'top_bar_background_color'        => array( '.top-bar', 'var(--surface)' ),
		// A GP Premium Header Element set to "Merge with content" wraps the
		// header in .header-wrap and makes it transparent over the page hero:
		// leave that one alone. :where() adds no specificity, so the owner's
		// Manual CSS still overrides this rule exactly as before (1.13.3).
		'header_background_color'         => array( '.site-header:not(:where(.header-wrap .site-header))', 'var(--surface)' ),
		'navigation_background_color'     => array( '.main-navigation, .main-navigation .menu-toggle', 'var(--surface)' ),
		'subnavigation_background_color'  => array( '.main-navigation ul ul', 'var(--surface-2)' ),
		'content_background_color'        => array( '.separate-containers .inside-article, .separate-containers .comments-area, .separate-containers .page-header, .one-container .container, .separate-containers .paging-navigation, .inside-page-header', 'var(--surface)' ),
		'footer_widget_background_color'  => array( '.footer-widgets', 'var(--surface)' ),
		'footer_background_color'         => array( '.site-info', 'var(--surface)' ),
	);

	/** A surface at or above this relative luminance counts as light. */
	const LIGHT_SURFACE = 0.5;

	/**
	 * Dark-mode rules for the GeneratePress surfaces that are LIGHT in the
	 * site's color settings (Customize → Colors), so an untouched GP site
	 * doesn't keep a white header, comments box and footer with light text on
	 * them. Surfaces that are already dark or brand-colored are left alone,
	 * and so is anything the enabled generated palette already remaps (a
	 * var(--slug) it redefines). Also darkens GP's search modal variables.
	 *
	 * @param array|null $settings GP settings merged with GP's defaults (null = read them).
	 * @param array|null $colors   GP Global Colors (null = read them).
	 * @param string[]   $handled  Global Color slugs the enabled generated palette redefines.
	 * @return string CSS ('' when nothing is light, or GP isn't there).
	 */
	public static function gp_surfaces_css( $settings = null, $colors = null, array $handled = array() ) {
		if ( null === $settings ) {
			$saved    = get_option( 'generate_settings', array() );
			$defaults = function_exists( 'generate_get_color_defaults' ) ? (array) generate_get_color_defaults() : array();
			$settings = array_merge( $defaults, is_array( $saved ) ? $saved : array() );
		}
		if ( null === $colors ) {
			$colors = self::global_colors();
		}
		if ( empty( $settings ) ) {
			return '';
		}

		$by_slug = array();
		foreach ( (array) $colors as $c ) {
			if ( is_array( $c ) && isset( $c['slug'], $c['color'] ) ) {
				$by_slug[ strtolower( (string) $c['slug'] ) ] = (string) $c['color'];
			}
		}
		$handled = array_map( 'strtolower', $handled );

		$rules = '';
		foreach ( self::GP_SURFACES as $key => $target ) {
			if ( ! self::gp_surface_is_light( isset( $settings[ $key ] ) ? $settings[ $key ] : '', $by_slug, $handled ) ) {
				continue;
			}
			$selectors = array_map(
				function ( $sel ) {
					return 'html[data-theme="dark"] ' . trim( $sel );
				},
				explode( ',', $target[0] )
			);
			$rules .= implode( ",\n", $selectors ) . " {\n\tbackground-color: " . $target[1] . ";\n\tcolor: var(--text);\n}\n";
		}

		// GP's search modal (3.1+) reads two variables.
		if ( self::gp_surface_is_light( isset( $settings['search_modal_bg_color'] ) ? $settings['search_modal_bg_color'] : '', $by_slug, $handled ) ) {
			$rules .= "html[data-theme=\"dark\"] {\n\t--gp-search-modal-bg-color: var(--surface);\n\t--gp-search-modal-text-color: var(--text);\n}\n";
		}

		if ( '' === $rules ) {
			return '';
		}
		return "\n/* GeneratePress surfaces that are light in Customize → Colors, darkened.\n"
			. "   Computed from this site's settings: areas already dark or brand-colored\n"
			. "   are left alone, as is anything the generated palette remaps. */\n" . $rules;
	}

	/**
	 * Is a GP color setting a light surface this function should darken?
	 * var(--slug) resolves through the Global Colors; a slug the enabled
	 * palette redefines is the palette's job; anything unparseable is left alone.
	 */
	private static function gp_surface_is_light( $value, array $by_slug, array $handled ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return false;
		}
		if ( preg_match( '~^var\(\s*--([\w-]+)\s*(?:,[^)]*)?\)$~i', $value, $m ) ) {
			$slug = strtolower( $m[1] );
			if ( in_array( $slug, $handled, true ) || ! isset( $by_slug[ $slug ] ) ) {
				return false;
			}
			$value = $by_slug[ $slug ];
		}
		// See-through isn't a surface: parse_color() drops alpha, and painting
		// rgba(255,255,255,0) solid would hide what's behind it (1.13.3).
		if ( self::alpha_below_one( $value ) ) {
			return false;
		}
		$rgb = self::parse_color( $value );
		if ( null === $rgb ) {
			return false;
		}
		return self::relative_luminance( sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] ) ) >= self::LIGHT_SURFACE;
	}

	/** Whether an rgb()/rgba()/hsl()/hsla() value has an alpha below 1. */
	private static function alpha_below_one( $value ) {
		if ( ! preg_match( '~^(?:rgb|hsl)a?\((.*)\)$~i', trim( (string) $value ), $m ) ) {
			return false;
		}
		$parts = preg_split( '~\s*[,/]\s*|\s+~', trim( $m[1] ) );
		if ( count( $parts ) < 4 ) {
			return false;
		}
		$alpha = '%' === substr( $parts[3], -1 ) ? (float) $parts[3] / 100 : (float) $parts[3];
		return $alpha < 1;
	}

	/**
	 * Global Color slugs a generated palette's CSS redefines (its
	 * `--slug: #hex` declarations), for gp_surfaces_css()'s $handled.
	 */
	public static function palette_slugs( $generated_css ) {
		$slugs = array();
		if ( preg_match_all( '~(?<![\w-])--([\w-]+)\s*:~', (string) $generated_css, $m ) ) {
			$slugs = array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
		}
		return $slugs;
	}

	/** GP Global Colors as array of {name, slug, color}. */
	private static function global_colors() {
		if ( function_exists( 'generate_get_global_colors' ) ) {
			$colors = generate_get_global_colors();
			if ( is_array( $colors ) && ! empty( $colors ) ) {
				return $colors;
			}
		}
		$settings = get_option( 'generate_settings', array() );
		if ( is_array( $settings ) && ! empty( $settings['global_colors'] ) && is_array( $settings['global_colors'] ) ) {
			return $settings['global_colors'];
		}
		return array();
	}

	/* ---------------------------------------------------------------------
	 * Derivation
	 * ------------------------------------------------------------------- */

	/**
	 * Classify a global color by its slug (GP's semantic naming), falling
	 * back to lightness for custom slugs.
	 */
	public static function classify( $hex, $slug ) {
		$slug = strtolower( (string) $slug );

		// Utility colors: intent is "this exact color", not a themed role —
		// inverting a color literally named "white" breaks its usages.
		if ( preg_match( '~^(?:white|black)$~', $slug ) ) {
			return 'utility';
		}

		if ( preg_match( '~contrast|text~', $slug ) ) {
			return 'text';
		}
		if ( preg_match( '~base|background|bg|surface~', $slug ) ) {
			return 'surface';
		}
		if ( preg_match( '~accent|primary|brand|link|button~', $slug ) ) {
			return 'brand';
		}

		$hsl = self::hex_to_hsl( $hex );
		if ( null === $hsl ) {
			return 'unknown';
		}
		// Clearly chromatic colors are brand colors regardless of lightness —
		// a dark saturated red named "dominant" must NOT be flattened into a
		// desaturated text gray by the lightness fallback below.
		if ( $hsl[1] >= 0.40 ) {
			return 'brand';
		}
		if ( $hsl[2] >= 0.80 ) {
			return 'surface';
		}
		if ( $hsl[2] <= 0.30 ) {
			return 'text';
		}
		return 'unknown';
	}

	/**
	 * Derive the dark-mode counterpart of ONE color in isolation.
	 * Returns a hex string, or null when the color should be left unchanged.
	 *
	 * NOTE: for a full palette, use derive_palette() — deriving each color
	 * independently collapses GP's surface/text ramps into indistinguishable
	 * values; the palette-level method spaces the ranks.
	 */
	public static function derive_dark( $hex, $slug ) {
		$hsl = self::hex_to_hsl( $hex );
		if ( null === $hsl ) {
			return null;
		}

		list( $h, $s, $l ) = $hsl;
		$class = self::classify( $hex, $slug );

		if ( 'surface' === $class ) {
			// Already-dark surfaces are dark-mode-appropriate as-is.
			if ( $l <= 0.32 ) {
				return null;
			}
			// Invert lightness so the surface ramp keeps its ordering
			// (lightest surface becomes darkest), clamped away from pure black.
			$l = max( 0.05, min( 0.90, 1 - $l ) );
			// Near-white surfaces carry meaningless hue; keep them neutral-ish.
			$s = min( $s, 0.30 );
			return self::hsl_to_hex( $h, $s, $l );
		}

		if ( 'text' === $class ) {
			// Already-light text is dark-mode-appropriate as-is.
			if ( $l >= 0.65 && self::contrast_ratio( $hex, self::DARK_REF ) >= 4.5 ) {
				return null;
			}
			$l   = max( 0.70, min( 0.95, 1 - $l ) );
			$s   = min( $s, $s >= 0.40 ? 0.55 : 0.20 ); // Colored text keeps its hue strength.
			$out = self::hsl_to_hex( $h, $s, $l );
			// WCAG floor: body text must reach 4.5:1 against the dark surface.
			$guard = 0;
			while ( self::contrast_ratio( $out, self::DARK_REF ) < 4.5 && $l < 0.98 && $guard < 20 ) {
				$l  += 0.02;
				$out = self::hsl_to_hex( $h, $s, $l );
				$guard++;
			}
			return $out;
		}

		if ( 'brand' === $class ) {
			// Brand colors keep their identity. Only lighten ones too dark to
			// register on a dark page (3:1 is the large-text/UI floor).
			if ( self::contrast_ratio( $hex, self::DARK_REF ) >= 3 ) {
				return null; // Readable as-is — leave the brand color alone.
			}
			$out   = $hex;
			$guard = 0;
			while ( self::contrast_ratio( $out, self::DARK_REF ) < 3 && $l < 0.75 && $guard < 30 ) {
				$l  += 0.02;
				$out = self::hsl_to_hex( $h, $s, $l );
				$guard++;
			}
			return strtolower( $out ) === strtolower( self::normalize_hex( $hex ) ) ? null : $out;
		}

		return null; // Unknown mid-range color: safer untouched.
	}

	/* ---------------------------------------------------------------------
	 * Color math
	 * ------------------------------------------------------------------- */

	/**
	 * Parse a CSS color value into [r,g,b]: hex, rgb(), or rgba() — GP allows
	 * rgb()/rgba() in Global Colors, and silently skipping one can leave a
	 * light surface un-darkened under flipped light text. Alpha is dropped
	 * (composited output would depend on what's behind); anything else
	 * (hsl(), gradients, keywords) returns null and is reported as skipped.
	 */
	public static function parse_color( $value ) {
		$value = trim( (string) $value );

		$rgb = self::hex_to_rgb( $value );
		if ( null !== $rgb ) {
			return $rgb;
		}

		if ( preg_match( '~^rgba?\(\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*[, ]\s*(\d{1,3})~i', $value, $m ) ) {
			$r = (int) $m[1];
			$g = (int) $m[2];
			$b = (int) $m[3];
			if ( $r <= 255 && $g <= 255 && $b <= 255 ) {
				return array( $r, $g, $b );
			}
		}

		return null;
	}

	/** '#abc' / '#aabbcc' → [r,g,b] 0-255, or null. */
	public static function hex_to_rgb( $hex ) {
		$hex = ltrim( trim( (string) $hex ), '#' );
		if ( preg_match( '~^[0-9a-f]{3}$~i', $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '~^[0-9a-f]{6}$~i', $hex ) ) {
			return null;
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/** Lowercase 6-digit '#rrggbb' form of a hex color (input assumed valid). */
	public static function normalize_hex( $hex ) {
		$rgb = self::hex_to_rgb( $hex );
		if ( null === $rgb ) {
			return strtolower( (string) $hex );
		}
		return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
	}

	/** Hex → [h 0-1, s 0-1, l 0-1], or null. */
	public static function hex_to_hsl( $hex ) {
		$rgb = self::hex_to_rgb( $hex );
		if ( null === $rgb ) {
			return null;
		}

		$r = $rgb[0] / 255;
		$g = $rgb[1] / 255;
		$b = $rgb[2] / 255;

		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;

		if ( $max === $min ) {
			return array( 0.0, 0.0, $l );
		}

		$d = $max - $min;
		$s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );

		if ( $max === $r ) {
			$h = ( $g - $b ) / $d + ( $g < $b ? 6 : 0 );
		} elseif ( $max === $g ) {
			$h = ( $b - $r ) / $d + 2;
		} else {
			$h = ( $r - $g ) / $d + 4;
		}

		return array( $h / 6, $s, $l );
	}

	/** [h,s,l] 0-1 → '#rrggbb'. */
	public static function hsl_to_hex( $h, $s, $l ) {
		if ( 0.0 === (float) $s ) {
			$v = (int) round( $l * 255 );
			return sprintf( '#%02x%02x%02x', $v, $v, $v );
		}

		$q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
		$p = 2 * $l - $q;

		$to_rgb = function ( $t ) use ( $p, $q ) {
			if ( $t < 0 ) {
				$t += 1;
			}
			if ( $t > 1 ) {
				$t -= 1;
			}
			if ( $t < 1 / 6 ) {
				return $p + ( $q - $p ) * 6 * $t;
			}
			if ( $t < 1 / 2 ) {
				return $q;
			}
			if ( $t < 2 / 3 ) {
				return $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
			}
			return $p;
		};

		return sprintf(
			'#%02x%02x%02x',
			(int) round( $to_rgb( $h + 1 / 3 ) * 255 ),
			(int) round( $to_rgb( $h ) * 255 ),
			(int) round( $to_rgb( $h - 1 / 3 ) * 255 )
		);
	}

	/** WCAG relative luminance of a hex color. */
	public static function relative_luminance( $hex ) {
		$rgb = self::hex_to_rgb( $hex );
		if ( null === $rgb ) {
			return 0.0;
		}
		$chan = array();
		foreach ( $rgb as $c ) {
			$c      = $c / 255;
			$chan[] = ( $c <= 0.03928 ) ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $chan[0] + 0.7152 * $chan[1] + 0.0722 * $chan[2];
	}

	/** WCAG contrast ratio between two hex colors (1–21). */
	public static function contrast_ratio( $hex_a, $hex_b ) {
		$la = self::relative_luminance( $hex_a );
		$lb = self::relative_luminance( $hex_b );
		$lighter = max( $la, $lb );
		$darker  = min( $la, $lb );
		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}
}
