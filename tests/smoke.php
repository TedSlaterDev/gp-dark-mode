<?php
/**
 * GP Dark Mode — bundle assembler end-to-end smoke test against a stubbed
 * WordPress (no install needed). Run: php tests/smoke.php
 */

error_reporting( E_ALL );

define( 'ABSPATH', '/tmp/' );
define( 'MINUTE_IN_SECONDS', 60 );
// The layer-order checks below locate layers by their header comments, so
// run the front-end assembly unminified (the minifier has its own tests).
define( 'SCRIPT_DEBUG', true );

$FIXTURES = __DIR__ . '/theme';

// ---- WP stubs ----
function __( $text, $domain = null ) { return $text; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr__( $text, $domain = null ) { return esc_attr( $text ); }
function sanitize_key( $key ) { return preg_replace( '~[^a-z0-9_-]~', '', strtolower( (string) $key ) ); }
function add_action( ...$a ) { $GLOBALS['actions'][] = $a; }
// sanitize_option_* filters are real (1.13.3): update_option() runs them as
// WordPress does, so a test can register the settings sanitizer the way
// register_setting() does and catch a second pass. Other filters stay no-ops.
function add_filter( $tag = '', $cb = null, $prio = 10, $args = 1 ) {
	if ( 0 === strpos( (string) $tag, 'sanitize_option_' ) ) {
		$GLOBALS['wp_filters'][ $tag ][] = $cb;
	}
	return true;
}
function remove_filter( $tag, $cb, $prio = 10 ) {
	foreach ( $GLOBALS['wp_filters'][ $tag ] ?? array() as $i => $f ) {
		if ( $f == $cb ) { // phpcs:ignore -- callable arrays compare by value.
			unset( $GLOBALS['wp_filters'][ $tag ][ $i ] );
			return true;
		}
	}
	return false;
}
function has_filter( $tag, $cb = false ) {
	foreach ( $GLOBALS['wp_filters'][ $tag ] ?? array() as $f ) {
		if ( false === $cb || $f == $cb ) { // phpcs:ignore
			return 10;
		}
	}
	return false;
}
function add_shortcode( ...$a ) {}
function register_activation_hook( ...$a ) {}
function register_deactivation_hook( ...$a ) {}
function wp_schedule_single_event( ...$a ) { return true; }
function spawn_cron( ...$a ) { return true; }
function wp_unschedule_hook( $hook = '' ) { $GLOBALS['unscheduled'][] = $hook; return 0; }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function wp_unslash( $v ) { return $v; }
function plugin_dir_path( $f ) { return rtrim( dirname( $f ), '/' ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.test/wp-content/plugins/gp-dark-mode/'; }
function plugin_basename( $f ) { return 'gp-dark-mode/gp-dark-mode.php'; }
$GLOBALS['wp_options'] = array(
	'generate_settings'            => array(
		'global_colors'     => array(
			array( 'name' => 'Accent', 'slug' => 'accent', 'color' => '#1d428a' ),
			array( 'name' => 'Contrast', 'slug' => 'contrast', 'color' => '#222222' ),
			array( 'name' => 'Base 2', 'slug' => 'base-2', 'color' => '#f7f8f9' ),
		),
		'background_color'  => '#ffffff',
		'text_color'        => '#222222',
		'link_color'        => '#1d428a',
		'container_width'   => 1200,
		'nav_dropdown_type' => 'hover',
	),
	'generate_background_settings' => array( 'nav_image' => '', 'body_color' => '#fafafa' ),
	// 'ogm_gpdm_settings' intentionally absent: never-installed/never-saved state.
);
function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options'][ $k ] : $d;
}
function update_option( $k, $v ) {
	foreach ( $GLOBALS['wp_filters'][ 'sanitize_option_' . $k ] ?? array() as $cb ) {
		$v = call_user_func( $cb, $v );
	}
	// utf8mb3 mode (1.13.3): wpdb refuses a whole write that holds a 4-byte
	// character on a utf8mb3 table, and update_option() returns false.
	if ( ! empty( $GLOBALS['utf8mb3'] ) && preg_match( '/[\xF0-\xF4][\x80-\xBF]{3}/', serialize( $v ) ) ) {
		return false;
	}
	if ( isset( $GLOBALS['refuse_option'] ) && $GLOBALS['refuse_option'] === $k ) {
		return false;
	}
	$GLOBALS['wp_options'][ $k ] = $v;
	return true;
}
function add_option( $k, $v ) {
	if ( array_key_exists( $k, $GLOBALS['wp_options'] ) ) {
		return false;
	}
	$GLOBALS['wp_options'][ $k ] = $v;
	return true;
}
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function get_bloginfo( $k ) { return 'name' === $k ? 'Example Site' : '6.8'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function get_template() { return 'generatepress'; }
function wp_get_theme() {
	return new class() {
		public function get_stylesheet() { return 'generatepress_child'; }
		public function get( $k ) { return '1.0'; }
		public function get_template() { return 'generatepress'; }
		public function parent() {
			return new class() {
				public function get_template() { return 'generatepress'; }
				public function get( $k ) { return '3.6.0'; }
			};
		}
	};
}
function generate_get_option( $k ) { return null; }
function generate_get_global_colors() {
	$s = get_option( 'generate_settings' );
	return ( is_array( $s ) && isset( $s['global_colors'] ) ) ? $s['global_colors'] : array();
}
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_html__' ) ) { function esc_html__( $s, $d = null ) { return esc_html( $s ); } }
function get_stylesheet_directory() { global $FIXTURES; return $FIXTURES; }
function wp_get_custom_css() { return ".customizer-added { background: #eee; }\n/* pasted from AI: ``` */\n.customizer-layout { width: 50%; }"; }
function get_posts( $args ) { $GLOBALS['get_posts_args'][] = $args; return array( (object) array( 'ID' => 42 ) ); }
function get_permalink( $p ) { return 'https://example.test/latest-post/'; }
function apply_filters( $tag, $value ) { return array_key_exists( $tag, $GLOBALS['filter_override'] ?? array() ) ? $GLOBALS['filter_override'][ $tag ] : $value; }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function size_format( $b ) { return $b >= 1024 ? round( $b / 1024, 1 ) . ' KB' : $b . ' B'; }
class WP_Error {
	private $code;
	private $msg;
	public function __construct( $code = '', $msg = '' ) { $this->code = $code; $this->msg = $msg; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->msg; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function sanitize_text_field( $s ) { return trim( preg_replace( '~[\r\n\t]+~', ' ', (string) $s ) ); }
function delete_option( $k ) { unset( $GLOBALS['wp_options'][ $k ] ); return true; }
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['ai_requests'][] = array( 'url' => $url, 'args' => $args );
	if ( ! empty( $GLOBALS['ai_response_queue'] ) ) { // 1.14.0: one answer per call, in order.
		return array_shift( $GLOBALS['ai_response_queue'] );
	}
	if ( isset( $GLOBALS['ai_during_call'] ) ) { // Something that happens while the call is in flight.
		$during = $GLOBALS['ai_during_call'];
		unset( $GLOBALS['ai_during_call'] );
		$during();
	}
	return $GLOBALS['ai_response'];
}
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['ai_requests'][] = array( 'url' => $url, 'args' => $args, 'method' => isset( $args['method'] ) ? $args['method'] : 'GET' );
	return array( 'code' => 200, 'body' => '{}' );
}
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['scheduled'][ $hook ] ) ? $GLOBALS['scheduled'][ $hook ] : false; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function esc_url_raw( $u ) { return filter_var( (string) $u, FILTER_SANITIZE_URL ); }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $u ) { return esc_attr( esc_url_raw( $u ) ); } }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function get_transient( $k ) { return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ] : false; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function get_current_user_id() { return 7; }
function _n( $single, $plural, $n, $domain = null ) { return 1 === (int) $n ? $single : $plural; }
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d ); } }
function add_query_arg( $k, $v, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . rawurlencode( $k ) . '=' . rawurlencode( $v ); }
function get_categories( $a = array() ) { return array( (object) array( 'term_id' => 7, 'name' => 'News' ) ); }
function get_category_link( $c ) { return 'https://example.test/category/news/'; }
function sanitize_file_name( $s ) { return preg_replace( '~[^A-Za-z0-9._-]~', '-', $s ); }
// 1.14.0: settings-screen notices and the update notice's links.
function add_settings_error( $setting, $code, $message, $type = 'error' ) { $GLOBALS['settings_errors'][] = array( 'setting' => $setting, 'code' => $code, 'message' => $message, 'type' => $type ); }
function get_settings_errors( $setting = '' ) { return isset( $GLOBALS['settings_errors'] ) ? $GLOBALS['settings_errors'] : array(); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . ltrim( $p, '/' ); }
function wp_nonce_url( $u, $a = -1 ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . '_wpnonce=' . substr( md5( (string) $a ), 0, 10 ); }

$HOME_HTML = <<<HTML
<!doctype html><html><head>
<style id="generate-style-inline-css">:root{--accent:#1d428a}.dark-thing{color:#fff;padding:4px}</style>
<style id="layout-only-css">.grid{display:grid;gap:10px}</style>
<style id="generate-style-inline-css-dup">:root{--accent:#1d428a}.dark-thing{color:#fff;padding:4px}</style>
<link rel="stylesheet" id="child-css" href="https://example.test/wp-content/themes/generatepress_child/style.css?ver=1" />
<link rel="stylesheet" href="/wp-content/plugins/foo/foo.css" />
<link rel="stylesheet" href="https://example.test/wp-content/uploads/broken.css" />
<link rel="stylesheet" href="https://cdn.example.org/foreign.css" />
<link rel="stylesheet" href="https://example.test/wp-includes/css/dist/block-library/style.min.css" />
</head><body>hello</body></html>
HTML;

function wp_remote_get( $url, $args = array() ) {
	global $HOME_HTML;
	// v1.9.0 background jobs: tests route provider status/result GETs here.
	if ( isset( $GLOBALS['ai_get'] ) ) {
		foreach ( $GLOBALS['ai_get'] as $needle => $response ) {
			if ( false !== strpos( $url, $needle ) ) {
				$GLOBALS['ai_requests'][] = array( 'url' => $url, 'args' => $args, 'method' => 'GET' );
				return $response;
			}
		}
	}
	if ( false !== strpos( $url, 'api.anthropic.com/v1/models' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'data' => array(
			array( 'id' => 'claude-haiku-4-5' ),
			array( 'id' => 'claude-opus-5' ),
			array( 'id' => 'claude-opus-6' ), // Hypothetical future Opus: the default must follow the list, not the hardcoded id.
			array( 'id' => 'claude-fable-5' ),
			array( 'id' => 'not-a-claude' ),
		) ) ) );
	}
	if ( false !== strpos( $url, 'api.openai.com/v1/models' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'data' => array(
			array( 'id' => 'gpt-5' ),
			array( 'id' => 'gpt-4o' ),
			array( 'id' => 'gpt-4o-2024-05-13' ),
			array( 'id' => 'whisper-1' ),
			array( 'id' => 'text-embedding-3-small' ),
		) ) ) );
	}
	if ( 'https://example.test/' === $url ) {
		return array( 'code' => 200, 'body' => $HOME_HTML );
	}
	if ( 'https://example.test/latest-post/' === $url ) {
		// Same styles as home — should dedupe.
		return array( 'code' => 200, 'body' => $HOME_HTML );
	}
	if ( false !== strpos( $url, 'generatepress_child/style.css' ) ) {
		return array( 'code' => 200, 'body' => '.sheet-color { background: #123; } .sheet-layout { float: left; }' );
	}
	if ( 'https://example.test/wp-content/plugins/foo/foo.css' === $url ) {
		return array( 'code' => 200, 'body' => '.foo-color { color: #abc; }' );
	}
	return array( 'code' => 404, 'body' => '' );
}

// ---- fixtures: a child theme (a real child theme's functions.php when available) ----
@mkdir( $FIXTURES, 0777, true );
$real_fn = '/Users/ted/Desktop/dark-mode/functions.php';
if ( is_readable( $real_fn ) ) {
	copy( $real_fn, $FIXTURES . '/functions.php' );
} else {
	file_put_contents( $FIXTURES . '/functions.php', "<?php\nfunction ogm_add_footer_code() {}\nadd_action( 'wp_footer', 'ogm_add_footer_code' );\n" );
}
file_put_contents( $FIXTURES . '/style.css', "/* Theme Name: GP Child */\n.child-rule { color: #333; margin: 0; }\n.child-layout { display: flex; }" );

// Style/script registration stubs, capturing inline CSS for the layer test.
$GLOBALS['inline_css'] = array();
function wp_style_is( $handle, $state ) { return 'generate-style' === $handle && empty( $GLOBALS['no_gp_style'] ); }
function wp_enqueue_style( ...$a ) {}
function wp_add_inline_style( $handle, $css ) { $GLOBALS['inline_css'][] = array( $handle, $css ); }
function wp_register_script( ...$a ) { $GLOBALS['scripts_registered'][] = $a[0]; }
function wp_enqueue_script( ...$a ) { $GLOBALS['scripts_enqueued'][] = $a[0]; }
function wp_script_is( $handle, $state = 'enqueued' ) { return false; }
function wp_print_scripts( ...$a ) {}
function did_action( $hook ) { return 0; }
function register_block_type( $path, $args = array() ) { $GLOBALS['blocks_registered'][] = array( $path, $args ); return true; }
function get_block_wrapper_attributes( $extra = array() ) { return 'class="wp-block-gp-dark-mode-toggle"'; }
function post_type_exists( $type ) { return ! empty( $GLOBALS['post_types'][ $type ] ); }
function is_singular( ...$a ) { return ! empty( $GLOBALS['is_singular'] ); }
function is_front_page() { return ! empty( $GLOBALS['is_front_page'] ); }

// ---- load plugin (hook registrations hit the stubs harmlessly) ----
require dirname( __DIR__ ) . '/gp-dark-mode.php';
require dirname( __DIR__ ) . '/includes/class-ogm-gpdm-bundle.php';
require dirname( __DIR__ ) . '/includes/class-ogm-gpdm-palette.php';

$plugin = OGM_GP_Dark_Mode::instance();
$bundle = OGM_GPDM_Bundle::assemble( $plugin );
$md     = OGM_GPDM_Bundle::to_markdown( $bundle );

file_put_contents( __DIR__ . '/sample-bundle.md', $md );

$pass = 0; $fail = 0;
function check( $label, $cond ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "PASS: $label\n"; } else { $fail++; echo "FAIL: $label\n"; }
}

check( 'markdown non-trivial', strlen( $md ) > 5000 );
check( 'global colors present', false !== strpos( $md, '#1d428a' ) && false !== strpos( $md, '"slug": "accent"' ) );
check( 'color settings filtered in', false !== strpos( $md, 'background_color' ) );
check( 'non-color GP settings excluded', false === strpos( $md, 'container_width' ) && false === strpos( $md, 'nav_dropdown_type' ) );
check( 'framework css embedded', false !== strpos( $md, '--dm-accent' ) );
check( 'additional css marked as never-saved/empty', false !== strpos( $md, 'the plugin ships no default Manual CSS' ) );
check( 'child style.css color rule kept', false !== strpos( $md, '.child-rule { color: #333; }' ) );
check( 'child style.css layout rule dropped', false === strpos( $md, '.child-layout' ) );
check( 'functions.php embedded', false !== strpos( $md, 'ogm_add_footer_code' ) );
check( 'customizer css present', false !== strpos( $md, '.customizer-added' ) );
check( 'inline style captured + reduced', false !== strpos( $md, 'generate-style-inline-css' ) && false !== strpos( $md, '.dark-thing { color: #fff; }' ) );
check( 'layout-only inline block counted as empty', false !== strpos( $md, '1 inline block(s) had no color-relevant rules' ) );
check( 'duplicate inline block deduped on same page', false !== strpos( $md, '1 duplicated earlier blocks' ) );
check( 'same-origin sheet fetched + reduced', false !== strpos( $md, '.sheet-color { background: #123; }' ) && false === strpos( $md, '.sheet-layout' ) );
check( 'cross-origin sheet listed not fetched', false !== strpos( $md, 'cdn.example.org/foreign.css' ) && false !== strpos( $md, 'cross-origin' ) );
check( 'core sheet skipped', false !== strpos( $md, 'WordPress core' ) );
check( 'second page dedupes sheet', false !== strpos( $md, 'already captured above' ) );
check( 'both pages sectioned', false !== strpos( $md, 'Page: https://example.test/latest-post/' ) );
check( 'how-to contract present', false !== strpos( $md, 'How to use this bundle' ) );
check( 'F7: root-relative sheet resolved + fetched', false !== strpos( $md, '.foo-color { color: #abc; }' ) );
check( 'F7: root-relative sheet NOT labeled cross-origin', false === strpos( $md, '/wp-content/plugins/foo/foo.css — cross-origin' ) );
check( 'F10: failed fetch labeled honestly on page 2', false !== strpos( $md, 'broken.css — fetch failed earlier' ) );
check( 'F13: backtick content wrapped in longer fence', false !== strpos( $md, "````css\n.customizer-added" ) );
check( 'GP-active cascade bullet present', false !== strpos( $md, 'BEFORE GeneratePress' ) );

// ---- v1.2.0: layers ----

// Bundle reports the default-on gp-chrome module + its CSS.
check( 'bundle: modules in settings json', false !== strpos( $md, '"gp-chrome": 1' ) );
check( 'bundle: enabled modules listed', false !== strpos( $md, 'Enabled integration modules (Layer 3): gp-chrome' ) );
check( 'bundle: module CSS embedded', false !== strpos( $md, 'GP Dark Mode module: gp-chrome' ) );

// Layer 2 generator against the stubbed Global Colors.
$palette = OGM_GPDM_Palette::generate();
check( 'palette: generates dark-scope block', false !== strpos( $palette, 'html[data-theme="dark"]' ) );
check( 'palette: base-2 surface derived', false !== strpos( $palette, '--base-2:' ) );
check( 'palette: contrast text derived', false !== strpos( $palette, '--contrast:' ) );

// The plugin's own tokens: the fixture's accent IS the framework's built-in
// accent, so its tuned toggle/link/alternate-surface set is kept (nothing
// emitted); any other accent derives them.
check( 'tokens: built-in accent emits no plugin tokens', false === strpos( $palette, '--dm-accent:' ) && false === strpos( $palette, '--bg-2:' ) && false !== strpos( $palette, 'built-in accent' ) );
$GLOBALS['wp_options']['generate_settings']['link_color'] = '#0e6e8e';
$teal = OGM_GPDM_Palette::generate();
check( 'tokens: other accent -> :root track + glow', (bool) preg_match( '~:root \{\n\t--dm-accent: #0e6e8e;.*\n\t--dm-glow: #[0-9a-f]{6};~', $teal ) );
check( 'tokens: other accent -> dark link + glow + alternate surface', (bool) preg_match( '~html\[data-theme="dark"\] \{\n\t--bg-2: #[0-9a-f]{6};[^}]*--surface-2: #[0-9a-f]{6};[^}]*--dm-glow: #[0-9a-f]{6};[^}]*--link: #[0-9a-f]{6};~', $teal ) );
check( 'tokens: printed after the Global Color block', strpos( $teal, '--contrast:' ) < strpos( $teal, '--dm-accent:' ) );
check( 'tokens: Global Color block unchanged by the accent', substr( $palette, 0, strpos( $palette, "}\n" ) ) === substr( $teal, 0, strpos( $teal, "}\n" ) ) );
$GLOBALS['wp_options']['generate_settings']['link_color'] = '#1d428a';

// Usage-aware classification (live WTT case): a background-ish GP setting
// referencing var(--contrast) marks the "text"-named color as a SURFACE —
// combined with the literal text_color hex match, that's conflicting usage,
// so the color must be left unchanged instead of flipped light.
$GLOBALS['wp_options']['generate_settings']['header_background_color'] = 'var(--contrast)';
$roles = OGM_GPDM_Palette::usage_roles( generate_get_global_colors() );
check( 'usage: var() background ref marks surface role', isset( $roles['contrast'] ) && in_array( 'surface', $roles['contrast'], true ) );
check( 'usage: literal text_color hex marks text role', isset( $roles['contrast'] ) && in_array( 'text', $roles['contrast'], true ) );
$conflicted = OGM_GPDM_Palette::generate();
check( 'usage: conflicted color not derived', false === strpos( $conflicted, '--contrast:' ) );
check( 'usage: conflicted color kept with honest note', false !== strpos( $conflicted, 'used as both background and text' ) );
unset( $GLOBALS['wp_options']['generate_settings']['header_background_color'] );

// Front-end assembly order: framework -> module -> additional (last wins).
// Never-saved installs ship NO Manual CSS since 1.6.0 — assemble once to
// prove Layer 4b is silent, then again with an owner-saved marker to prove
// the order.
$GLOBALS['inline_css'] = array();
$plugin->enqueue_front_assets();
$captured = '';
foreach ( $GLOBALS['inline_css'] as $entry ) {
	if ( 'generate-style' === $entry[0] ) { $captured = $entry[1]; break; }
}
check( 'layers: never-saved installs emit no Manual CSS', false === strpos( $captured, '.dark-mode-contact' ) && '' === $plugin->custom_css() );

$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'custom_css' => '.owner-marker { color: #fff; }' );
reset_settings_cache( $plugin );
$GLOBALS['inline_css'] = array();
$plugin->enqueue_front_assets();
$captured = '';
foreach ( $GLOBALS['inline_css'] as $entry ) {
	if ( 'generate-style' === $entry[0] ) { $captured = $entry[1]; break; }
}
$p_framework  = strpos( $captured, 'GP Dark Mode — core framework' );
$p_module     = strpos( $captured, 'GP Dark Mode module: gp-chrome' );
$p_additional = strpos( $captured, '.owner-marker' );
check( 'layers: framework present in inline CSS', false !== $p_framework );
check( 'layers: gp-chrome module present', false !== $p_module );
check( 'layers: additional css present', false !== $p_additional );
check( 'layers: order framework < module < additional', $p_framework < $p_module && $p_module < $p_additional );
check( 'layers: generated palette absent when disabled', false === strpos( $captured, 'Generated dark palette (Layer 2)' ) );
unset( $GLOBALS['wp_options']['ogm_gpdm_settings'] );
reset_settings_cache( $plugin );

// ---- v1.2.0 review fixes ----

function reset_settings_cache( $plugin ) {
	$reset = function () { $this->settings = null; };
	Closure::bind( $reset, $plugin, OGM_GP_Dark_Mode::class )();
}

// Migration A: pre-1.2.0 NEVER-SAVED option (no custom_css, no modules)
// must get ALL modules on — output equals the old full seed.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'default_theme' => 'light' );
$plugin->maybe_upgrade();
$migrated = $GLOBALS['wp_options']['ogm_gpdm_settings']['modules'];
// Exactly the five seed-decomposition modules — newer modules must stay off
// so the upgrade renders identically to the old seed.
check( 'migration: never-saved gets the five decomposition modules on', 5 === count( array_filter( $migrated ) ) && 1 === $migrated['gp-chrome'] && 1 === $migrated['revcontent'] && 0 === $migrated['core-blocks'] && 0 === $migrated['adsense'] );

// Migration B: pre-1.2.0 SAVED option (has custom_css) must get ALL modules
// off — output equals exactly the saved CSS, nothing resurrected.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'default_theme' => 'light', 'custom_css' => '.saved {}' );
reset_settings_cache( $plugin );
$plugin->maybe_upgrade();
$migrated = $GLOBALS['wp_options']['ogm_gpdm_settings']['modules'];
check( 'migration: saved install gets ALL modules off', 0 === count( array_filter( $migrated ) ) );

// Migration is one-time: an option WITH a modules key is left alone.
$GLOBALS['wp_options']['ogm_gpdm_settings']['modules']['gp-chrome'] = 1;
$plugin->maybe_upgrade();
check( 'migration: idempotent once modules key exists', 1 === $GLOBALS['wp_options']['ogm_gpdm_settings']['modules']['gp-chrome'] );

// Generated palette lives in its own UNREGISTERED option (the settings
// sanitizer must never see it), and prints between framework and modules.
update_option( OGM_GP_Dark_Mode::GEN_KEY, OGM_GPDM_Palette::generate() );
check( 'generated: accessor reads GEN_KEY', false !== strpos( $plugin->generated_css(), 'html[data-theme="dark"]' ) );

$GLOBALS['wp_options']['ogm_gpdm_settings'] = array(
	'enable_generated' => 1,
	'modules'          => array( 'gp-chrome' => 1 ),
	'custom_css'       => '.residue-marker { color: #fff; }',
);
reset_settings_cache( $plugin );
$GLOBALS['inline_css'] = array();
$plugin->enqueue_front_assets();
$captured = '';
foreach ( $GLOBALS['inline_css'] as $entry ) {
	if ( 'generate-style' === $entry[0] ) { $captured = $entry[1]; break; }
}
$p_framework = strpos( $captured, 'GP Dark Mode — core framework' );
$p_generated = strpos( $captured, 'Generated dark palette (Layer 2)' );
$p_module    = strpos( $captured, 'GP Dark Mode module: gp-chrome' );
$p_residue   = strpos( $captured, '.residue-marker' );
check( 'generated: printed when enabled', false !== $p_generated );
check( 'layers: full order framework < generated < module < additional', false !== $p_framework && $p_framework < $p_generated && $p_generated < $p_module && $p_module < $p_residue );

// 1.13.3: no layer may close the <style> element it prints into. Two ways
// past the old one-pass strip: a comment inside the tag name, which the
// print-time minifier then removes, and a nested tag that the strip itself
// reassembles. Checked with the minifier on and off, on GeneratePress and
// on the standalone-stylesheet fallback.
require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-ai.php';
$prev_settings = $GLOBALS['wp_options']['ogm_gpdm_settings'];
$prev_gen      = get_option( OGM_GP_Dark_Mode::GEN_KEY );
update_option( OGM_GPDM_AI::AI_CSS_KEY, '.ai-marker{color:red}</sty/**/le><img src=x onerror=alert(1)><</</scriptscript>' );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array(
	'enable_ai_css'     => 1,
	'enable_custom_css' => 1,
	'enable_generated'  => 1,
	'modules'           => array(),
	'custom_css'        => '.manual-marker{content:"a</</stylestyle>b"}</STY/* x */LE><script>alert(2)</script>',
);
update_option( OGM_GP_Dark_Mode::GEN_KEY, '.gen-marker{color:red}</</stylestyle><b>' );
foreach ( array( true, false ) as $minify_on ) {
	foreach ( array( false, true ) as $no_gp ) {
		$GLOBALS['filter_override'] = array( 'ogm_gpdm_minify_css' => $minify_on );
		$GLOBALS['no_gp_style']     = $no_gp;
		reset_settings_cache( $plugin );
		$GLOBALS['inline_css'] = array();
		$plugin->enqueue_front_assets();
		$printed = implode( "\n", array_column( $GLOBALS['inline_css'], 1 ) );
		$label   = ( $minify_on ? 'minified' : 'unminified' ) . ( $no_gp ? ', non-GP' : ', GP' );
		check( "breakout: no layer can close <style> ($label)", false !== strpos( $printed, '.ai-marker' ) && false !== strpos( $printed, '.manual-marker' ) && false !== strpos( $printed, '.gen-marker' ) && ! preg_match( '~</\s*(style|script)~i', $printed ), substr( $printed, -300 ) );
	}
}
$GLOBALS['filter_override'] = array();
$GLOBALS['no_gp_style']     = false;
check( 'sanitize_css: nested tags stripped to a fixed point', false === stripos( OGM_GP_Dark_Mode::sanitize_css( '</</</stylestylestyle>x<<scriptscript' ), '</style' ) && false === stripos( OGM_GP_Dark_Mode::sanitize_css( '</</</stylestylestyle>x<<scriptscript' ), '<script' ) );
check( 'breakout: escape keeps a CSS string\'s meaning', '.a::after{content:"\\3c /style>"}' === OGM_GP_Dark_Mode::escape_style_breakout( '.a::after{content:"</style>"}' ) && '.a{}\\3c /SCRIPT' === OGM_GP_Dark_Mode::escape_style_breakout( '.a{}</SCRIPT' ) && '.a>.b{}' === OGM_GP_Dark_Mode::escape_style_breakout( '.a>.b{}' ) );
check( 'sanitize_css: real CSS untouched', '.a > .b[data-x="1"]::before{content:"<"}' === OGM_GP_Dark_Mode::sanitize_css( '.a > .b[data-x="1"]::before{content:"<"}' ) );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );
update_option( OGM_GP_Dark_Mode::GEN_KEY, $prev_gen );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = $prev_settings;
reset_settings_cache( $plugin );

// sanitize_settings no longer smuggles generated_css into the settings array
// (it lives in GEN_KEY), and unchecked module boxes sanitize to 0.
$sanitized = $plugin->sanitize_settings( array( 'default_theme' => 'dark', 'modules' => array( 'givewp' => '1' ) ) );
check( 'sanitize: no generated_css key in settings', ! array_key_exists( 'generated_css', $sanitized ) );
check( 'sanitize: ai_effort allowlisted', 'max' === $plugin->sanitize_settings( array( 'ai_effort' => 'max' ) )['ai_effort'] && '' === $plugin->sanitize_settings( array( 'ai_effort' => 'turbo' ) )['ai_effort'] );

// The seed-fallback landmine (found live on a staging site, 1.5.9): real WP
// re-enters this sanitizer on EVERY update_option/add_option of OPT_KEY —
// activation seeding and migrations pass arrays with no custom_css field.
// That must never materialize custom_css as '' (which silently retires the
// bundled seed); only an actually-submitted field may write it.
$__saved_opts = $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ];
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = array( 'enable' => 1 );
$re = $plugin->sanitize_settings( array( 'enable' => 1 ) );
check( 're-entry: absent custom_css stays absent (never materialized)', ! array_key_exists( 'custom_css', $re ) );
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ]['custom_css'] = '.mine { color: red; }';
$re = $plugin->sanitize_settings( array( 'enable' => 1 ) );
check( 're-entry: stored custom_css preserved on programmatic write', isset( $re['custom_css'] ) && '.mine { color: red; }' === $re['custom_css'] );
$re = $plugin->sanitize_settings( array( 'enable' => 1, 'custom_css' => '' ) );
check( 're-entry: explicit empty save still retires the seed', array_key_exists( 'custom_css', $re ) && '' === $re['custom_css'] );
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = $__saved_opts;
check( 'sanitize: modules map normalized', 1 === $sanitized['modules']['givewp'] && 0 === $sanitized['modules']['gp-chrome'] );

// ---- v1.3.0: AI assist ----

require_once dirname( __DIR__ ) . '/includes/class-ogm-gpdm-ai.php';

// API-key sanitize semantics: empty keeps stored, "clear" removes, new replaces.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_api_key_anthropic' => 'sk-stored' );
$sanitized = $plugin->sanitize_settings( array( 'ai_api_key_anthropic' => '' ) );
check( 'ai sanitize: empty key input keeps stored key', 'sk-stored' === $sanitized['ai_api_key_anthropic'] );
$sanitized = $plugin->sanitize_settings( array( 'ai_api_key_anthropic' => 'clear' ) );
check( 'ai sanitize: literal clear removes key', '' === $sanitized['ai_api_key_anthropic'] );
$sanitized = $plugin->sanitize_settings( array( 'ai_api_key_openai' => 'sk-new', 'ai_provider' => 'openai', 'ai_model' => 'gpt-5-mini' ) );
check( 'ai sanitize: new key + provider + model accepted', 'sk-new' === $sanitized['ai_api_key_openai'] && 'openai' === $sanitized['ai_provider'] && 'gpt-5-mini' === $sanitized['ai_model'] );
check( 'ai sanitize: per-provider keys independent', 'sk-stored' === $sanitized['ai_api_key_anthropic'] );
$sanitized = $plugin->sanitize_settings( array( 'ai_provider' => 'evil' ) );
check( 'ai sanitize: unknown provider falls back', 'anthropic' === $sanitized['ai_provider'] );

// Missing key → clean error.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => '' );
reset_settings_cache( $plugin );
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai: missing key errors', is_wp_error( $result ) && 'ogm_gpdm_ai_no_key' === $result->get_error_code() );

// Anthropic success path.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-test', 'ai_model' => '' );
reset_settings_cache( $plugin );
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = array(
	'code' => 200,
	'body' => json_encode( array(
		'stop_reason' => 'end_turn',
		'content'     => array(
			array( 'type' => 'thinking', 'thinking' => 'internal' ),
			array( 'type' => 'text', 'text' => "- fixed the widget contrast\n\n```css\nhtml[data-theme=\"dark\"] .prop-test { color: #fff; }\n```" ),
		),
	) ),
);
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai anthropic: review succeeds', true === $result );
$prop = OGM_GPDM_AI::proposal();
check( 'ai anthropic: proposal stored with css', null !== $prop && false !== strpos( $prop['css'], '.prop-test' ) );
check( 'ai anthropic: notes stored', false !== strpos( $prop['notes'], 'fixed the widget' ) );
$req  = $GLOBALS['ai_requests'][0];
$body = json_decode( $req['args']['body'], true );
check( 'ai anthropic: endpoint + default model', false !== strpos( $req['url'], 'api.anthropic.com' ) && 'claude-opus-5-5' === $body['model'] );
check( 'ai anthropic: refusal fallbacks + effort set', 'default' === $body['fallbacks'] && 'medium' === $body['output_config']['effort'] );
check( 'ai anthropic: medium allowance + timeout', 32000 === $body['max_tokens'] && 420 === $req['args']['timeout'] );

// Claude Haiku 5.5 thinks by default too: it gets the effort, the scaled
// allowance and fallbacks:"default" (accepted; the refusal just stands).
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_model'] = 'claude-haiku-5-5';
reset_settings_cache( $plugin );
$GLOBALS['ai_requests'] = array();
OGM_GPDM_AI::run_review( $plugin );
$hbody = json_decode( $GLOBALS['ai_requests'][0]['args']['body'], true );
check( 'ai anthropic: Haiku 5.5 gets effort + allowance + fallbacks', 'claude-haiku-5-5' === $hbody['model'] && 'medium' === $hbody['output_config']['effort'] && 32000 === $hbody['max_tokens'] && 'default' === $hbody['fallbacks'] );
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_model'] = '';
reset_settings_cache( $plugin );
check( 'ai anthropic: beta header + key header', isset( $req['args']['headers']['anthropic-beta'], $req['args']['headers']['x-api-key'] ) );
check( 'ai anthropic: bundle included in prompt', false !== strpos( $body['messages'][0]['content'], 'AI Context Bundle' ) );

// Refusal path.
$GLOBALS['ai_response'] = array(
	'code' => 200,
	'body' => json_encode( array( 'stop_reason' => 'refusal', 'stop_details' => array( 'explanation' => 'declined' ), 'content' => array() ) ),
);
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai anthropic: refusal surfaces as error', is_wp_error( $result ) && 'ogm_gpdm_ai_refusal' === $result->get_error_code() );

// HTTP error path.
$GLOBALS['ai_response'] = array( 'code' => 401, 'body' => json_encode( array( 'error' => array( 'message' => 'invalid x-api-key' ) ) ) );
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai anthropic: http error surfaces message', is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'invalid x-api-key' ) );

// Truncation: max_tokens stop must be rejected, never stored.
$GLOBALS['ai_response'] = array(
	'code' => 200,
	'body' => json_encode( array( 'stop_reason' => 'max_tokens', 'content' => array( array( 'type' => 'text', 'text' => '```css\n.partial {' ) ) ) ),
);
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai anthropic: truncated reply rejected', is_wp_error( $result ) && 'ogm_gpdm_ai_truncated' === $result->get_error_code() );
check( 'ai anthropic: truncation names the allowance + Effort advice', is_wp_error( $result ) && false !== strpos( $result->get_error_message(), '32,000 tokens' ) && false !== strpos( $result->get_error_message(), 'lower Effort' ) && false === strpos( $result->get_error_message(), 'Additional CSS' ) );

// A transport timeout is explained in Effort terms, not as a raw cURL error.
$GLOBALS['ai_response'] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 420001 milliseconds with 0 bytes received' );
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai anthropic: timeout explained with the minute limit', is_wp_error( $result ) && 'ogm_gpdm_ai_timeout' === $result->get_error_code() && false !== strpos( $result->get_error_message(), '7-minute' ) );
$GLOBALS['ai_response'] = new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' );
$result = OGM_GPDM_AI::run_review( $plugin );
check( 'ai anthropic: other transport errors pass through', is_wp_error( $result ) && 'http_request_failed' === $result->get_error_code() );

// OpenAI success path.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa', 'ai_model' => '' );
reset_settings_cache( $plugin );
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = array(
	'code' => 200,
	'body' => json_encode( array( 'choices' => array( array( 'message' => array( 'content' => "```css\n.oa-test { color: #000; }\n```" ) ) ) ) ),
);
$result = OGM_GPDM_AI::run_review( $plugin );
$prop   = OGM_GPDM_AI::proposal();
check( 'ai openai: review succeeds + proposal stored', true === $result && null !== $prop && false !== strpos( $prop['css'], '.oa-test' ) );
$req  = $GLOBALS['ai_requests'][0];
$body = json_decode( $req['args']['body'], true );
check( 'ai openai: endpoint + default model + medium effort default', false !== strpos( $req['url'], 'api.openai.com' ) && 'gpt-6.1-sol' === $body['model'] && 'medium' === $body['reasoning_effort'] && 420 === $req['args']['timeout'] && 32000 === $body['max_completion_tokens'] );
check( 'ai openai: bearer auth', 'Bearer sk-oa' === $req['args']['headers']['authorization'] );

// The Effort setting flows through: Max is capped to high on gpt-5 (the
// o-series/gpt-5.x ceiling) and the HTTP timeout scales with it.
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_effort'] = 'max';
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_model']  = 'gpt-5';
reset_settings_cache( $plugin );
$GLOBALS['ai_requests'] = array();
OGM_GPDM_AI::run_review( $plugin );
$req2  = $GLOBALS['ai_requests'][0];
$body2 = json_decode( $req2['args']['body'], true );
check( 'ai openai: Max effort capped to high on gpt-5 + scaled timeout + allowance', 'high' === $body2['reasoning_effort'] && 660 === $req2['args']['timeout'] && 48000 === $body2['max_completion_tokens'] );
unset( $GLOBALS['wp_options']['ogm_gpdm_settings']['ai_effort'] );
reset_settings_cache( $plugin );

// Apply / restore lifecycle — v1.5.0: the AI layer (4a), Manual untouched.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa', 'custom_css' => '.manual-css {}' );
update_option( OGM_GPDM_AI::AI_CSS_KEY, '.old-ai-css {}', true );
reset_settings_cache( $plugin );
$result = OGM_GPDM_AI::apply_proposal( $plugin );
check( 'ai apply: succeeds', true === $result );
check( 'ai apply: AI stylesheet replaced', false !== strpos( OGM_GPDM_AI::ai_css(), '.oa-test' ) );
check( 'ai apply: Manual CSS untouched', '.manual-css {}' === $GLOBALS['wp_options']['ogm_gpdm_settings']['custom_css'] );
check( 'ai apply: backup holds previous AI css', false !== strpos( OGM_GPDM_AI::backup()['css'], '.old-ai-css' ) );
check( 'ai apply: proposal consumed', null === OGM_GPDM_AI::proposal() );

// Restore is a SWAP of the AI layer: old AI css comes back AND the backup
// now holds what was current — a second restore round-trips.
$result = OGM_GPDM_AI::restore_backup( $plugin );
check( 'ai restore: swaps AI css back', true === $result && false !== strpos( OGM_GPDM_AI::ai_css(), '.old-ai-css' ) );
check( 'ai restore: backup now holds the replaced AI css', false !== strpos( OGM_GPDM_AI::backup()['css'], '.oa-test' ) );
OGM_GPDM_AI::restore_backup( $plugin );
check( 'ai restore: double restore round-trips', false !== strpos( OGM_GPDM_AI::ai_css(), '.oa-test' ) );
check( 'ai restore: Manual CSS still untouched', '.manual-css {}' === $GLOBALS['wp_options']['ogm_gpdm_settings']['custom_css'] );
delete_option( OGM_GPDM_AI::BACKUP_KEY );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );

// ---- v1.3.1: live model lists ----

// Before any refresh: seed list, with the saved custom model kept selectable.
$choices = OGM_GPDM_AI::model_choices( 'anthropic', 'my-custom-model' );
check( 'models: seed list before refresh + current first', 'my-custom-model' === $choices[0] && in_array( 'claude-opus-5-5', $choices, true ) );

check( 'models: refresh without key errors', is_wp_error( OGM_GPDM_AI::refresh_models( 'anthropic', '' ) ) );

$refreshed = OGM_GPDM_AI::refresh_models( 'anthropic', 'sk-x' );
check( 'models anthropic: refreshed + ranked (fable first)', is_array( $refreshed ) && 'claude-fable-5' === $refreshed[0] );
check( 'models anthropic: non-claude ids filtered', ! in_array( 'not-a-claude', $refreshed, true ) );
check( 'models: cache stored per provider', isset( $GLOBALS['wp_options']['ogm_gpdm_ai_models']['anthropic']['ids'] ) );
check( 'models: choices now serve the cache', in_array( 'claude-fable-5', OGM_GPDM_AI::model_choices( 'anthropic' ), true ) );
check( 'models anthropic: default follows the newest Opus in the refreshed list, not the ranked top', 'claude-opus-6' === OGM_GPDM_AI::default_model( 'anthropic' ) );

$refreshed = OGM_GPDM_AI::refresh_models( 'openai', 'sk-x' );
check( 'models openai: gpt-5 first, snapshot collapsed, non-chat filtered', is_array( $refreshed ) && 'gpt-5' === $refreshed[0] && ! in_array( 'gpt-4o-2024-05-13', $refreshed, true ) && ! in_array( 'whisper-1', $refreshed, true ) );
check( 'models openai: default follows the refreshed top', 'gpt-5' === OGM_GPDM_AI::default_model( 'openai' ) );

// The bundle must NEVER contain the API key (it gets downloaded, shared, and
// sent to providers inside the review prompt).
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_api_key_anthropic' => 'sk-super-secret-value' );
reset_settings_cache( $plugin );
$md2 = OGM_GPDM_Bundle::to_markdown( OGM_GPDM_Bundle::assemble( $plugin ) );
check( 'bundle: api key redacted', false === strpos( $md2, 'sk-super-secret-value' ) && false !== strpos( $md2, '(configured, redacted)' ) );

// ---- v1.4.1: font-independent toggle icons ----
$markup = $plugin->toggle_markup();
check( 'toggle: svg icons replace font glyphs', false !== strpos( $markup, '<svg' ) && false === strpos( $markup, '&#9790;' ) && false === strpos( $markup, '&#9728;' ) );
check( 'toggle: moon filled via currentColor', false !== strpos( $markup, 'fill="currentColor"' ) );
check( 'toggle: dm-sun/dm-moon classes preserved for CSS', false !== strpos( $markup, 'dm-sun' ) && false !== strpos( $markup, 'dm-moon' ) );

// ---- v1.7.0: Dark Mode Toggle block ----
// Headers built with a Site Header Block Element / GenerateBlocks Navigation
// have no GeneratePress menu bar, so the automatic toggle never renders there.
$options_before     = $GLOBALS['wp_options'];
$GLOBALS['actions'] = array();
$plugin->boot(); // The harness never fires plugins_loaded; boot() registers the hooks.
$GLOBALS['wp_options'] = $options_before; // boot() also runs maybe_upgrade().
reset_settings_cache( $plugin );
$init_hooked = false;
foreach ( $GLOBALS['actions'] as $hooked ) {
	if ( 'init' === $hooked[0] && is_array( $hooked[1] ) && 'register_blocks' === $hooked[1][1] ) {
		$init_hooked = true;
	}
}
check( 'block: registration hooked on init', $init_hooked );

$GLOBALS['blocks_registered'] = array();
$plugin->register_blocks();
$reg = $GLOBALS['blocks_registered'][0] ?? null;
check( 'block: registered from blocks/toggle with a render callback', null !== $reg && str_ends_with( rtrim( $reg[0], '/' ), 'blocks/toggle' ) && array( $plugin, 'render_toggle_block' ) === $reg[1]['render_callback'] );

$block_dir  = dirname( __DIR__ ) . '/blocks/toggle';
$block_json = json_decode( (string) file_get_contents( $block_dir . '/block.json' ), true );
check( 'block: block.json parses with the expected name + apiVersion 3', is_array( $block_json ) && 'gp-dark-mode/toggle' === $block_json['name'] && 3 === $block_json['apiVersion'] && 'gp-dark-mode' === $block_json['textdomain'] );
check( 'block: server-rendered (no saved markup to go stale)', ! isset( $block_json['attributes'] ) && false !== strpos( (string) file_get_contents( $block_dir . '/index.js' ), 'return null;' ) );
check( 'block: editor files referenced by block.json exist', is_file( $block_dir . '/' . substr( $block_json['editorScript'], 7 ) ) && is_file( $block_dir . '/' . substr( $block_json['editorStyle'], 7 ) ) );
$asset = require $block_dir . '/index.asset.php';
check( 'block: asset file lists the editor globals the script uses', array() === array_diff( array( 'wp-blocks', 'wp-element', 'wp-block-editor' ), $asset['dependencies'] ) );
check( 'block: client registers the same name as block.json', false !== strpos( (string) file_get_contents( $block_dir . '/index.js' ), "registerBlockType( 'gp-dark-mode/toggle'" ) );

$GLOBALS['scripts_enqueued'] = array();
$GLOBALS['wp_options']['ogm_gpdm_settings']['show_toggle'] = 0;
reset_settings_cache( $plugin );
$block_html = $plugin->render_toggle_block( array() );
check( 'block: renders the toggle button inside the block wrapper', 0 === strpos( $block_html, '<div class="wp-block-gp-dark-mode-toggle">' ) && false !== strpos( $block_html, 'class="dm-toggle"' ) && false !== strpos( $block_html, 'role="switch"' ) );
check( 'block: enqueues the toggle script even with the menu-bar toggle off', in_array( 'gp-dark-mode-toggle', $GLOBALS['scripts_enqueued'], true ) );
unset( $GLOBALS['wp_options']['ogm_gpdm_settings']['show_toggle'] );
reset_settings_cache( $plugin );

$fw = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/gp-dark-mode.css' );
check( 'block: front-end CSS drops the menu-bar margin inside the wrapper', false !== strpos( $fw, '.wp-block-gp-dark-mode-toggle .dm-toggle' ) );

// Settings-page hint: a published Site Header Block Element.
$has_header = new ReflectionMethod( $plugin, 'has_site_header_element' );
$GLOBALS['post_types']     = array();
$GLOBALS['get_posts_args'] = array();
check( 'block hint: no GP Premium Elements → no hint, no query', false === $has_header->invoke( $plugin ) && array() === $GLOBALS['get_posts_args'] );
$GLOBALS['post_types'] = array( 'gp_elements' => true );
check( 'block hint: a site-header Block Element is detected', true === $has_header->invoke( $plugin ) );
$q = $GLOBALS['get_posts_args'][0] ?? array();
check( 'block hint: asks for one published site-header element', 'gp_elements' === $q['post_type'] && 'publish' === $q['post_status'] && '_generate_block_type' === $q['meta_key'] && 'site-header' === $q['meta_value'] && 1 === $q['numberposts'] );
$GLOBALS['post_types'] = array();

// ---- v1.4.2: per-provider keys + instructions ----

// Legacy single-key migration: the old ai_api_key moves to the provider it
// was saved for and the legacy field disappears.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'openai', 'ai_api_key' => 'sk-legacy', 'modules' => array( 'gp-chrome' => 1 ) );
reset_settings_cache( $plugin );
$plugin->maybe_upgrade();
$migrated = $GLOBALS['wp_options']['ogm_gpdm_settings'];
check( 'v1.4.2: legacy key migrated to its provider', 'sk-legacy' === $migrated['ai_api_key_openai'] && ! array_key_exists( 'ai_api_key', $migrated ) );

// Cross-provider guard: refresh for openai must use the OPENAI key (empty
// here), never the saved anthropic key.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-ant-secret', 'ai_api_key_openai' => '', 'modules' => array() );
reset_settings_cache( $plugin );
check( 'v1.4.2: key accessor is provider-matched', 'sk-ant-secret' === $plugin->ai_key_for( 'anthropic' ) && '' === $plugin->ai_key_for( 'openai' ) );
$result = OGM_GPDM_AI::refresh_models( 'openai', $plugin->ai_key_for( 'openai' ) );
check( 'v1.4.2: refresh with no key for that provider errors (key never crosses)', is_wp_error( $result ) );

// Instructions ride into the prompt with priority framing.
$prompt = OGM_GPDM_AI::build_user_prompt( 'BUNDLE-BODY', "The footer menu links should be white.\nThe featured-post background should be dark." );
check( 'v1.4.2: instructions in prompt before bundle', false !== strpos( $prompt, "SITE OWNER'S INSTRUCTIONS" ) && strpos( $prompt, 'footer menu links' ) < strpos( $prompt, 'BUNDLE-BODY' ) );
check( 'v1.4.2: no instructions -> no instructions block', false === strpos( OGM_GPDM_AI::build_user_prompt( 'BUNDLE-BODY', '' ), "SITE OWNER'S INSTRUCTIONS" ) );

// run_review reads the stored instructions option.
update_option( OGM_GPDM_AI::INSTRUCTIONS_KEY, 'Make the byline white.', false );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-test', 'modules' => array() );
reset_settings_cache( $plugin );
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = array(
	'code' => 200,
	'body' => json_encode( array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => "```css\n.instr-test { color: #fff; }\n```" ) ) ) ),
);
OGM_GPDM_AI::run_review( $plugin );
$req_body = json_decode( $GLOBALS['ai_requests'][0]['args']['body'], true );
check( 'v1.4.2: stored instructions reach the provider', false !== strpos( $req_body['messages'][0]['content'], 'Make the byline white.' ) );
check( 'v1.4.2: provider-matched key on the wire', 'sk-test' === $GLOBALS['ai_requests'][0]['args']['headers']['x-api-key'] );
delete_option( OGM_GPDM_AI::INSTRUCTIONS_KEY );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );

// ---- v1.4.0: background run status lifecycle ----

// Key mask sentinel: submitting the mask unchanged keeps the stored key.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_api_key_anthropic' => 'sk-keepme' );
$sanitized = $plugin->sanitize_settings( array( 'ai_api_key_anthropic' => OGM_GP_Dark_Mode::KEY_MASK ) );
check( 'v1.4: key mask keeps stored key', 'sk-keepme' === $sanitized['ai_api_key_anthropic'] );

// Status lifecycle.
OGM_GPDM_AI::set_status( 'running' );
check( 'v1.4: running state fresh', OGM_GPDM_AI::is_running() && 'running' === OGM_GPDM_AI::polled_status()['state'] );

// Cron callback success: proposal stored + status done.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-test' );
reset_settings_cache( $plugin );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
$GLOBALS['ai_response'] = array(
	'code' => 200,
	'body' => json_encode( array(
		'stop_reason' => 'end_turn',
		'content'     => array( array( 'type' => 'text', 'text' => "```css\nhtml[data-theme=\"dark\"] .cron-test { color: #fff; }\n```" ) ),
	) ),
);
$plugin->run_ai_review_cron();
check( 'v1.4: cron run stores proposal', null !== OGM_GPDM_AI::proposal() && false !== strpos( OGM_GPDM_AI::proposal()['css'], '.cron-test' ) );
check( 'v1.4: cron run sets done', 'done' === OGM_GPDM_AI::polled_status()['state'] );
check( 'v1.4: done is not running', ! OGM_GPDM_AI::is_running() );

// Cron callback failure: real provider error stored server-side, never in a URL.
$GLOBALS['ai_response'] = array( 'code' => 401, 'body' => json_encode( array( 'error' => array( 'message' => 'invalid x-api-key' ) ) ) );
OGM_GPDM_AI::set_status( 'running' ); // 1.13.3: the worker only runs a queued run.
$plugin->run_ai_review_cron();
$st = OGM_GPDM_AI::polled_status();
check( 'v1.4: cron failure sets error + message', 'error' === $st['state'] && false !== strpos( $st['message'], 'invalid x-api-key' ) );

// Stale running flips to error on poll (cron never ran).
update_option( OGM_GPDM_AI::STATUS_KEY, array( 'state' => 'running', 'message' => '', 'started' => time() - 1000, 'finished' => 0 ), false );
$st = OGM_GPDM_AI::polled_status();
check( 'v1.4: stale running becomes error', 'error' === $st['state'] && false !== stripos( $st['message'], 'cron' ) );
check( 'v1.4: stale running unblocks new runs', ! OGM_GPDM_AI::is_running() );
delete_option( OGM_GPDM_AI::STATUS_KEY );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );

// First-ever apply: the AI layer starts empty; backup records that empty
// state and the Manual layer is never involved.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa' );
reset_settings_cache( $plugin );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );
update_option( OGM_GPDM_AI::PROPOSAL_KEY, array( 'css' => '.fresh {}', 'notes' => '', 'provider' => 'openai', 'model' => 'gpt-5', 'created' => '2026-08-25 00:00:00' ) );
OGM_GPDM_AI::apply_proposal( $plugin );
check( 'ai apply (first ever): AI layer filled, backup empty', false !== strpos( OGM_GPDM_AI::ai_css(), '.fresh' ) && '' === OGM_GPDM_AI::backup()['css'] );
check( 'ai apply (first ever): Manual layer untouched (stays empty)', '' === $plugin->custom_css() );

// ---- v1.5.0: layer split + tabs ----

// Migration: a pre-1.5 option gains enable_ai_css and stale old-semantics
// proposal/backup are cleared.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'custom_css' => '.mine {}', 'modules' => array( 'gp-chrome' => 1 ) );
update_option( OGM_GPDM_AI::PROPOSAL_KEY, array( 'css' => '.stale {}' ) );
update_option( OGM_GPDM_AI::BACKUP_KEY, array( 'css' => '.stale-backup {}' ) );
reset_settings_cache( $plugin );
$plugin->maybe_upgrade();
$migrated = $GLOBALS['wp_options']['ogm_gpdm_settings'];
check( 'v1.5 migration: enable_ai_css added', 1 === $migrated['enable_ai_css'] );
check( 'v1.5 migration: custom_css stays as Manual', '.mine {}' === $migrated['custom_css'] );
check( 'v1.5 migration: stale proposal/backup cleared', ! array_key_exists( 'ogm_gpdm_ai_proposal', $GLOBALS['wp_options'] ) && ! array_key_exists( 'ogm_gpdm_ai_backup', $GLOBALS['wp_options'] ) );

// Full five-layer front-end order: framework < generated < modules < AI < Manual.
update_option( OGM_GP_Dark_Mode::GEN_KEY, '/* GEN-MARKER */ html[data-theme="dark"]{--base:#111}', true );
update_option( OGM_GPDM_AI::AI_CSS_KEY, '/* AI-MARKER */ .ai-layer{color:#fff}', true );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array(
	'enable_generated' => 1,
	'enable_ai_css'    => 1,
	'enable_custom_css' => 1,
	'modules'          => array( 'gp-chrome' => 1 ),
	'custom_css'       => '/* MANUAL-MARKER */ .manual-layer{color:#000}',
);
reset_settings_cache( $plugin );
$GLOBALS['inline_css'] = array();
$plugin->enqueue_front_assets();
$captured = '';
foreach ( $GLOBALS['inline_css'] as $entry ) {
	if ( 'generate-style' === $entry[0] ) { $captured = $entry[1]; break; }
}
$p1 = strpos( $captured, 'GP Dark Mode — core framework' );
$p2 = strpos( $captured, 'GEN-MARKER' );
$p3 = strpos( $captured, 'GP Dark Mode module: gp-chrome' );
$p4 = strpos( $captured, 'AI-MARKER' );
$p5 = strpos( $captured, 'MANUAL-MARKER' );
check( 'v1.5 layers: all five present', false !== $p1 && false !== $p2 && false !== $p3 && false !== $p4 && false !== $p5 );
check( 'v1.5 layers: cascade order 1<2<3<4a<4b', $p1 < $p2 && $p2 < $p3 && $p3 < $p4 && $p4 < $p5 );

// AI layer respects its enable toggle.
$GLOBALS['wp_options']['ogm_gpdm_settings']['enable_ai_css'] = 0;
reset_settings_cache( $plugin );
$GLOBALS['inline_css'] = array();
$plugin->enqueue_front_assets();
$captured = $GLOBALS['inline_css'][0][1];
check( 'v1.5 layers: AI layer disabled by toggle', false === strpos( $captured, 'AI-MARKER' ) && false !== strpos( $captured, 'MANUAL-MARKER' ) );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );
delete_option( OGM_GP_Dark_Mode::GEN_KEY );

// Bundle reports both Layer-4 halves with the right roles.
update_option( OGM_GPDM_AI::AI_CSS_KEY, '.ai-in-bundle {color:#fff}', true );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'custom_css' => '.manual-in-bundle {color:#000}', 'modules' => array( 'gp-chrome' => 1 ) );
reset_settings_cache( $plugin );
$md3 = OGM_GPDM_Bundle::to_markdown( OGM_GPDM_Bundle::assemble( $plugin ) );
check( 'v1.5 bundle: AI layer marked as the deliverable', false !== strpos( $md3, 'Layer 4a — machine-owned; THE DELIVERABLE REPLACES THIS' ) && false !== strpos( $md3, '.ai-in-bundle' ) );
check( 'v1.5 bundle: Manual layer marked read-only', false !== strpos( $md3, 'Layer 4b' ) && false !== strpos( $md3, '.manual-in-bundle' ) );

// ---- v1.5.2: factory reset ----
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'custom_css' => '.saved {}', 'ai_api_key_anthropic' => 'sk-x', 'modules' => array( 'gp-chrome' => 0 ) );
update_option( OGM_GPDM_AI::AI_CSS_KEY, '.ai {}', true );
update_option( OGM_GP_Dark_Mode::GEN_KEY, '.gen {}', true );
update_option( OGM_GPDM_AI::PROPOSAL_KEY, array( 'css' => '.p {}' ) );
OGM_GP_Dark_Mode::reset_all();
$after = $GLOBALS['wp_options']['ogm_gpdm_settings'];
check( 'reset: option re-seeded with detection (gp-chrome on)', 1 === $after['modules']['gp-chrome'] );
check( 'reset: custom_css absent again (Manual back to empty)', ! array_key_exists( 'custom_css', $after ) );
check( 'reset: API key gone', '' === $after['ai_api_key_anthropic'] );
check( 'reset: AI/generated/proposal options gone', ! isset( $GLOBALS['wp_options'][ OGM_GPDM_AI::AI_CSS_KEY ] ) && ! isset( $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::GEN_KEY ] ) && ! isset( $GLOBALS['wp_options'][ OGM_GPDM_AI::PROPOSAL_KEY ] ) );
reset_settings_cache( $plugin );

// The output-toggle warning must target the DELIVERABLE's toggle (enable_ai_css).
$GLOBALS['wp_options']['ogm_gpdm_settings']['enable_ai_css'] = 0;
reset_settings_cache( $plugin );
$md4 = OGM_GPDM_Bundle::to_markdown( OGM_GPDM_Bundle::assemble( $plugin ) );
check( 'v1.5 bundle: warns when the AI layer is disabled', false !== strpos( $md4, 'AI stylesheet output toggle is currently OFF' ) );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );


// ---- v1.9.0: background reviews (Anthropic batches, OpenAI background responses) ----
$json_ok = function ( $data ) { return array( 'code' => 200, 'body' => json_encode( $data ) ); };
$find_req = function ( $needle, $method = null ) {
	foreach ( $GLOBALS['ai_requests'] as $r ) {
		$m = isset( $r['method'] ) ? $r['method'] : 'POST';
		if ( false !== strpos( $r['url'], $needle ) && ( null === $method || $method === $m ) ) {
			return $r;
		}
	}
	return null;
};
$css_reply = "- darkened the cards\n\n```css\nhtml[data-theme=\"dark\"] .bg-test { color: #eee; }\n```";
$start_bg  = function ( $settings ) use ( $plugin ) {
	$GLOBALS['wp_options']['ogm_gpdm_settings'] = $settings;
	reset_settings_cache( $plugin );
	delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
	OGM_GPDM_AI::set_status( 'running' );
	$GLOBALS['ai_requests'] = array();
	$GLOBALS['ai_get']      = array();
};
$force_check = function () {
	OGM_GPDM_AI::patch_status( array( 'checked' => time() - 60 ) );
};

// Mode selection.
delete_option( OGM_GPDM_AI::CAPPED_KEY );
check( 'mode: Automatic calls directly on an ordinary host', false === OGM_GPDM_AI::uses_background( array( 'ai_mode' => '' ) ) && '' === OGM_GPDM_AI::auto_background_reason() );
check( 'mode: Background / Direct settings win', true === OGM_GPDM_AI::uses_background( array( 'ai_mode' => 'background' ) ) && false === OGM_GPDM_AI::uses_background( array( 'ai_mode' => 'direct' ) ) );
update_option( OGM_GPDM_AI::CAPPED_KEY, time() );
check( 'mode: Automatic switches to background once a host cut a review off', true === OGM_GPDM_AI::uses_background( array( 'ai_mode' => '' ) ) && 'learned' === OGM_GPDM_AI::auto_background_reason() );
check( 'mode: Direct still means direct on such a site', false === OGM_GPDM_AI::uses_background( array( 'ai_mode' => 'direct' ) ) );
delete_option( OGM_GPDM_AI::CAPPED_KEY );
check( 'mode: bogus setting reads as Automatic', '' === OGM_GPDM_AI::mode_setting( array( 'ai_mode' => 'turbo' ) ) );

// Anthropic: submit a one-request batch.
$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-bg', 'ai_model' => 'claude-opus-5-5', 'ai_effort' => 'high', 'ai_mode' => 'background' ) );
$GLOBALS['ai_response'] = $json_ok( array( 'id' => 'msgbatch_123', 'processing_status' => 'in_progress' ) );
$result = OGM_GPDM_AI::run_review( $plugin );
$sub    = $GLOBALS['ai_requests'][0];
$sb     = json_decode( $sub['args']['body'], true );
$st     = OGM_GPDM_AI::status();
check( 'bg anthropic: run_review returns submitted', 'submitted' === $result );
check( 'bg anthropic: posts one request to the Batches API', false !== strpos( $sub['url'], '/v1/messages/batches' ) && 1 === count( $sb['requests'] ) && 'gpdm-review' === $sb['requests'][0]['custom_id'] );
check( 'bg anthropic: params carry model, effort and the High allowance', 'claude-opus-5-5' === $sb['requests'][0]['params']['model'] && 'high' === $sb['requests'][0]['params']['output_config']['effort'] && 48000 === $sb['requests'][0]['params']['max_tokens'] );
check( 'bg anthropic: no fallbacks param or beta header (batches reject them)', ! isset( $sb['requests'][0]['params']['fallbacks'] ) && ! isset( $sub['args']['headers']['anthropic-beta'] ) );
check( 'bg anthropic: status records the job', 'running' === $st['state'] && 'background' === $st['mode'] && 'submitted' === $st['phase'] && 'msgbatch_123' === $st['job']['id'] && 48000 === $st['job']['budget'] );
check( 'bg anthropic: page note says batch + can leave', false !== strpos( $st['message'], 'batch' ) && false !== strpos( $st['message'], 'leave this page' ) );
check( 'bg anthropic: no proposal yet, no direct call made', null === OGM_GPDM_AI::proposal() && null === $find_req( 'api.anthropic.com/v1/messages', 'POST' ) || false !== strpos( $find_req( 'api.anthropic.com/v1/messages', 'POST' )['url'], 'batches' ) );

// Still processing.
$force_check();
$GLOBALS['ai_get'] = array( 'batches/msgbatch_123' => $json_ok( array( 'id' => 'msgbatch_123', 'processing_status' => 'in_progress' ) ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg anthropic: in_progress stays running', 'running' === $polled['state'] && null !== $find_req( 'batches/msgbatch_123', 'GET' ) );
check( 'bg: an old background job is not stale (2 h in)', ( function () { OGM_GPDM_AI::patch_status( array( 'started' => time() - 7200 ) ); return OGM_GPDM_AI::is_running(); } )() );

// Throttle: a check moments ago means no provider call.
OGM_GPDM_AI::patch_status( array( 'checked' => time() ) );
$GLOBALS['ai_requests'] = array();
OGM_GPDM_AI::polled_status( $plugin );
check( 'bg: checks are throttled', null === $find_req( 'batches/msgbatch_123', 'GET' ) );

// A transient failure keeps it running with a note.
$force_check();
$GLOBALS['ai_get'] = array( 'batches/msgbatch_123' => array( 'code' => 529, 'body' => '{"error":{"message":"overloaded"}}' ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg: a 5xx check retries instead of failing', 'running' === $polled['state'] && false !== strpos( $polled['message'], 'retries' ) );

// Ended + succeeded: proposal stored, run done, batch deleted.
$force_check();
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_get'] = array(
	'results/msgbatch_123' => array( 'code' => 200, 'body' => json_encode( array( 'custom_id' => 'gpdm-review', 'result' => array( 'type' => 'succeeded', 'message' => array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'thinking', 'thinking' => 'x' ), array( 'type' => 'text', 'text' => $css_reply ) ) ) ) ) ) . "\n" ),
	'batches/msgbatch_123' => $json_ok( array( 'id' => 'msgbatch_123', 'processing_status' => 'ended', 'results_url' => 'https://api.anthropic.com/v1/messages/batches/results/msgbatch_123' ) ),
);
$polled = OGM_GPDM_AI::polled_status( $plugin );
$prop   = OGM_GPDM_AI::proposal();
check( 'bg anthropic: ended batch → proposal stored + done', 'done' === $polled['state'] && null !== $prop && false !== strpos( $prop['css'], '.bg-test' ) && 'claude-opus-5-5' === $prop['model'] );
check( 'bg anthropic: results fetched with the API key', null !== ( $rr = $find_req( 'results/msgbatch_123', 'GET' ) ) && 'sk-bg' === $rr['args']['headers']['x-api-key'] );
check( 'bg anthropic: batch deleted at Anthropic afterwards', null !== $find_req( 'batches/msgbatch_123', 'DELETE' ) );

// Ended with a truncated reply → the allowance error, nothing stored.
$jsonl = function ( $result ) { return array( 'code' => 200, 'body' => json_encode( array( 'custom_id' => 'gpdm-review', 'result' => $result ) ) . "\n" ); };
$ended = $json_ok( array( 'id' => 'msgbatch_9', 'processing_status' => 'ended', 'results_url' => 'https://api.anthropic.com/v1/messages/batches/results/msgbatch_9' ) );
$run_ended = function ( $result ) use ( $start_bg, $json_ok, $jsonl, $ended, $plugin ) {
	$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-bg', 'ai_mode' => 'background' ) );
	OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'effort' => 'medium', 'checked' => time() - 60, 'job' => array( 'id' => 'msgbatch_9', 'budget' => 32000 ) ) );
	$GLOBALS['ai_get'] = array( 'results/msgbatch_9' => $jsonl( $result ), 'batches/msgbatch_9' => $ended );
	return OGM_GPDM_AI::polled_status( $plugin );
};
$polled = $run_ended( array( 'type' => 'succeeded', 'message' => array( 'stop_reason' => 'max_tokens', 'content' => array( array( 'type' => 'text', 'text' => '```css' . "\n.partial {" ) ) ) ) );
check( 'bg anthropic: truncated batch reply rejected with the allowance', 'error' === $polled['state'] && false !== strpos( $polled['message'], '32,000 tokens' ) && null === OGM_GPDM_AI::proposal() );
$polled = $run_ended( array( 'type' => 'errored', 'error' => array( 'type' => 'error', 'error' => array( 'type' => 'invalid_request_error', 'message' => 'bad model' ) ) ) );
check( 'bg anthropic: errored request surfaces its message', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'bad model' ) );
$polled = $run_ended( array( 'type' => 'expired' ) );
check( 'bg anthropic: expired batch explained', 'error' === $polled['state'] && false !== strpos( $polled['message'], '24 hours' ) );
$polled = $run_ended( array( 'type' => 'succeeded', 'message' => array( 'stop_reason' => 'refusal', 'stop_details' => array( 'explanation' => 'nope' ), 'content' => array() ) ) );
check( 'bg anthropic: refusal in a batch result surfaces', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'declined' ) );

// A 404 (job gone) or 401 (key revoked) fails instead of retrying forever.
$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-bg', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'checked' => time() - 60, 'job' => array( 'id' => 'msgbatch_gone', 'budget' => 32000 ) ) );
$GLOBALS['ai_get'] = array( 'batches/msgbatch_gone' => array( 'code' => 404, 'body' => '{"error":{"message":"not found"}}' ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg: a 404 check fails the run', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'not found' ) );

// The key removed mid-run.
$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => '', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'checked' => time() - 60, 'job' => array( 'id' => 'msgbatch_k', 'budget' => 32000 ) ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg: a removed key ends the run with an explanation', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'key was removed' ) );

// Cancel.
$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-bg', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'job' => array( 'id' => 'msgbatch_c', 'budget' => 32000 ) ) );
// 1.13.3: the cancel's answer counts. A timeout or 5xx is reported and the
// run stays tracked (it's still running and billing at the provider).
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
$cancel = OGM_GPDM_AI::cancel_job( $plugin );
check( 'bg: a cancel that times out is an error, and the run keeps its job', is_wp_error( $cancel ) && false !== strpos( $cancel->get_error_message(), 'timed out' ) && 'running' === OGM_GPDM_AI::status()['state'] && 'msgbatch_c' === OGM_GPDM_AI::status()['job']['id'] );
$GLOBALS['ai_response'] = array( 'code' => 503, 'body' => '{"error":{"message":"overloaded"}}' );
$cancel = OGM_GPDM_AI::cancel_job( $plugin );
check( 'bg: a 5xx cancel is an error, and the run keeps its job', is_wp_error( $cancel ) && 'running' === OGM_GPDM_AI::status()['state'] && 'msgbatch_c' === OGM_GPDM_AI::status()['job']['id'] );
// Accepted: Anthropic deletes a batch only once it has ended, so the run
// stays open as "canceling" and the collector closes it and deletes it.
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = $json_ok( array( 'id' => 'msgbatch_c', 'processing_status' => 'canceling' ) );
$cancel = OGM_GPDM_AI::cancel_job( $plugin );
$st     = OGM_GPDM_AI::status();
check( 'bg: Anthropic cancel accepted → still tracked as canceling', 'canceling' === $cancel && null !== $find_req( 'batches/msgbatch_c/cancel' ) && 'running' === $st['state'] && ! empty( $st['canceling'] ) && 'msgbatch_c' === $st['job']['id'] && null === $find_req( 'batches/msgbatch_c', 'DELETE' ) );
$force_check();
$GLOBALS['ai_get'] = array(
	'results/msgbatch_c' => array( 'code' => 200, 'body' => json_encode( array( 'custom_id' => 'gpdm-review', 'result' => array( 'type' => 'canceled' ) ) ) . "\n" ),
	'batches/msgbatch_c' => $json_ok( array( 'id' => 'msgbatch_c', 'processing_status' => 'ended', 'results_url' => 'https://api.anthropic.com/v1/messages/batches/results/msgbatch_c' ) ),
);
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg: the ended, canceled batch closes the run and is deleted at Anthropic', 'error' === $polled['state'] && 'Review canceled.' === $polled['message'] && null !== $find_req( 'batches/msgbatch_c', 'DELETE' ) );
// OpenAI: a canceled response can be deleted straight away.
$start_bg( array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'openai', 'job' => array( 'id' => 'resp_c', 'budget' => 32000 ) ) );
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = $json_ok( array( 'id' => 'resp_c', 'status' => 'cancelled' ) );
$cancel = OGM_GPDM_AI::cancel_job( $plugin );
check( 'bg: OpenAI cancel closes the run and deletes the stored response', true === $cancel && null !== $find_req( 'responses/resp_c/cancel' ) && null !== $find_req( 'responses/resp_c', 'DELETE' ) && 'error' === OGM_GPDM_AI::status()['state'] && 'Review canceled.' === OGM_GPDM_AI::status()['message'] );
OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'mode' => 'direct', 'phase' => 'calling' ) );
check( 'bg: a direct call can’t be canceled', is_wp_error( OGM_GPDM_AI::cancel_job( $plugin ) ) );

// OpenAI: background response.
$start_bg( array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa', 'ai_model' => 'gpt-6.1-sol', 'ai_mode' => 'background' ) );
$GLOBALS['ai_response'] = $json_ok( array( 'id' => 'resp_42', 'status' => 'queued' ) );
$result = OGM_GPDM_AI::run_review( $plugin );
$sub    = $GLOBALS['ai_requests'][0];
$ob     = json_decode( $sub['args']['body'], true );
check( 'bg openai: posts a background response', 'submitted' === $result && false !== strpos( $sub['url'], '/v1/responses' ) && true === $ob['background'] && true === $ob['store'] );
check( 'bg openai: model, effort, allowance, system + user prompts', 'gpt-6.1-sol' === $ob['model'] && 'medium' === $ob['reasoning']['effort'] && 32000 === $ob['max_output_tokens'] && false !== strpos( $ob['instructions'], 'dark mode' ) && 'user' === $ob['input'][0]['role'] && false !== strpos( $ob['input'][0]['content'], 'AI Context Bundle' ) );
check( 'bg openai: bearer auth', 'Bearer sk-oa' === $sub['args']['headers']['authorization'] );
check( 'bg openai: page note says background mode', false !== strpos( OGM_GPDM_AI::status()['message'], 'OpenAI' ) );

$force_check();
$GLOBALS['ai_get'] = array( 'responses/resp_42' => $json_ok( array( 'id' => 'resp_42', 'status' => 'in_progress' ) ) );
check( 'bg openai: in_progress stays running', 'running' === OGM_GPDM_AI::polled_status( $plugin )['state'] );

$force_check();
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_get'] = array( 'responses/resp_42' => $json_ok( array(
	'id'     => 'resp_42',
	'status' => 'completed',
	'output' => array(
		array( 'type' => 'reasoning', 'summary' => array() ),
		array( 'type' => 'message', 'role' => 'assistant', 'content' => array( array( 'type' => 'output_text', 'text' => $css_reply ) ) ),
	),
) ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
$prop   = OGM_GPDM_AI::proposal();
check( 'bg openai: completed → proposal stored + done', 'done' === $polled['state'] && null !== $prop && false !== strpos( $prop['css'], '.bg-test' ) && 'openai' === $prop['provider'] );
check( 'bg openai: response deleted at OpenAI afterwards', null !== $find_req( 'responses/resp_42', 'DELETE' ) );

$run_oa = function ( $response ) use ( $start_bg, $json_ok, $plugin ) {
	$start_bg( array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa', 'ai_mode' => 'background' ) );
	OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'openai', 'model' => 'gpt-6.1-sol', 'effort' => 'high', 'checked' => time() - 60, 'job' => array( 'id' => 'resp_7', 'budget' => 48000 ) ) );
	$GLOBALS['ai_get'] = array( 'responses/resp_7' => $json_ok( $response ) );
	return OGM_GPDM_AI::polled_status( $plugin );
};
$polled = $run_oa( array( 'id' => 'resp_7', 'status' => 'incomplete', 'incomplete_details' => array( 'reason' => 'max_output_tokens' ), 'output' => array() ) );
check( 'bg openai: incomplete at max_output_tokens → allowance error', 'error' === $polled['state'] && false !== strpos( $polled['message'], '48,000 tokens' ) );
$polled = $run_oa( array( 'id' => 'resp_7', 'status' => 'failed', 'error' => array( 'message' => 'server exploded' ) ) );
check( 'bg openai: failed surfaces the error', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'server exploded' ) );
$polled = $run_oa( array( 'id' => 'resp_7', 'status' => 'completed', 'output' => array( array( 'type' => 'message', 'content' => array( array( 'type' => 'refusal', 'refusal' => 'cannot help' ) ) ) ) ) );
check( 'bg openai: a refusal surfaces', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'declined' ) );

// The cron check re-queues itself while the job runs.
$start_bg( array( 'ai_provider' => 'openai', 'ai_api_key_openai' => 'sk-oa', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'openai', 'checked' => time(), 'job' => array( 'id' => 'resp_8', 'budget' => 32000 ) ) );
$GLOBALS['ai_get'] = array( 'responses/resp_8' => $json_ok( array( 'id' => 'resp_8', 'status' => 'in_progress' ) ) );
$plugin->run_ai_check_cron();
check( 'bg: the cron check forces a provider call (ignores the throttle)', null !== $find_req( 'responses/resp_8', 'GET' ) );

// Dead direct runs: the phase says what happened, Automatic learns.
delete_option( OGM_GPDM_AI::CAPPED_KEY );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-x', 'ai_mode' => '' );
reset_settings_cache( $plugin );
OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'mode' => 'direct', 'phase' => 'calling', 'phase_at' => time() - 30, 'effort' => 'high' ) );
check( 'dead run: a direct call inside its time limit is still running', 'running' === OGM_GPDM_AI::polled_status( $plugin )['state'] );
OGM_GPDM_AI::patch_status( array( 'phase_at' => time() - 800, 'started' => time() - 810 ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'dead run: a call past its time limit = the host ended it', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'host ended the request' ) );
check( 'dead run: Automatic learns → next review goes to the background', (bool) get_option( OGM_GPDM_AI::CAPPED_KEY ) && true === OGM_GPDM_AI::uses_background( $plugin->settings() ) );

delete_option( OGM_GPDM_AI::CAPPED_KEY );
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_mode'] = 'direct';
reset_settings_cache( $plugin );
OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'mode' => 'direct', 'phase' => 'calling', 'phase_at' => time() - 1000, 'started' => time() - 1000, 'effort' => 'low' ) );
$polled = OGM_GPDM_AI::polled_status( $plugin );
check( 'dead run: explicit Direct → advice to switch, no silent learning', false !== strpos( $polled['message'], 'Set Review mode to Background' ) && ! get_option( OGM_GPDM_AI::CAPPED_KEY ) );

OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'started' => time() - 1000, 'phase' => 'queued' ) );
check( 'dead run: never picked up = cron', false !== strpos( OGM_GPDM_AI::polled_status( $plugin )['message'], 'WP-Cron' ) );
OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'started' => time() - 1000, 'phase' => 'bundle' ) );
check( 'dead run: died while gathering CSS says so', false !== strpos( OGM_GPDM_AI::polled_status( $plugin )['message'], 'gathering the site' ) );

// A direct review that succeeds in Direct mode clears the learned flag.
update_option( OGM_GPDM_AI::CAPPED_KEY, time() );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-x', 'ai_mode' => 'direct' );
reset_settings_cache( $plugin );
OGM_GPDM_AI::set_status( 'running' );
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = $json_ok( array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => $css_reply ) ) ) );
$plugin->run_ai_review_cron();
check( 'direct: success in Direct mode clears the learned flag', 'done' === OGM_GPDM_AI::status()['state'] && ! get_option( OGM_GPDM_AI::CAPPED_KEY ) );
check( 'direct: the call phase was recorded with its effort', false !== strpos( $GLOBALS['ai_requests'][0]['url'], 'api.anthropic.com/v1/messages' ) );

// The worker hands a background job to the cron check.
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_mode'] = 'background';
reset_settings_cache( $plugin );
OGM_GPDM_AI::set_status( 'running' );
$GLOBALS['ai_response'] = $json_ok( array( 'id' => 'msgbatch_w', 'processing_status' => 'in_progress' ) );
$plugin->run_ai_review_cron();
check( 'worker: a submitted job stays running (no premature done)', 'running' === OGM_GPDM_AI::status()['state'] && 'msgbatch_w' === OGM_GPDM_AI::status()['job']['id'] );

// ---- 1.13.3: run ids and the direct-call deadline ----
// A live Max call isn't ruled dead because the cron queue was slow: the
// deadline runs from when the call began (SPEC), not from the click.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-x', 'ai_mode' => 'direct' );
reset_settings_cache( $plugin );
delete_option( OGM_GPDM_AI::CAPPED_KEY );
OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'mode' => 'direct', 'phase' => 'calling', 'started' => time() - 905, 'phase_at' => time() - 600, 'effort' => 'max' ) );
check( 'deadline: a Max call 10 min in (15 after the click) is still live', OGM_GPDM_AI::is_running() && 'running' === OGM_GPDM_AI::polled_status( $plugin )['state'] );
OGM_GPDM_AI::patch_status( array( 'phase_at' => time() - 901 ) );
check( 'deadline: past its own timeout + 60 s, the host ended it', 'error' === OGM_GPDM_AI::polled_status( $plugin )['state'] );

// Each run's cron event carries its id; an event for another run makes no call.
$st_a = OGM_GPDM_AI::set_status( 'running' );
$st_b = OGM_GPDM_AI::set_status( 'running' );
check( 'run id: each run gets its own', ! empty( $st_a['run'] ) && ! empty( $st_b['run'] ) && $st_a['run'] !== $st_b['run'] );
$GLOBALS['ai_requests'] = array();
$plugin->run_ai_review_cron( $st_a['run'] );
check( 'run id: an event for an older run makes no call and leaves the status alone', array() === $GLOBALS['ai_requests'] && 'running' === OGM_GPDM_AI::status()['state'] && 'queued' === OGM_GPDM_AI::status()['phase'] && $st_b['run'] === OGM_GPDM_AI::status()['run'] );

// A queued run ruled "never started": its event goes, and if it fires anyway
// it makes no paid call after the page said the run failed.
$st_q = OGM_GPDM_AI::set_status( 'running' );
OGM_GPDM_AI::patch_status( array( 'started' => time() - 1000 ) );
$GLOBALS['unscheduled'] = array();
check( 'run id: a queued run past the window is ruled dead', false !== strpos( OGM_GPDM_AI::polled_status( $plugin )['message'], 'WP-Cron' ) );
check( 'run id: …and its cron event is unscheduled', in_array( 'ogm_gpdm_run_ai_review', $GLOBALS['unscheduled'], true ) );
$GLOBALS['ai_requests'] = array();
$plugin->run_ai_review_cron( $st_q['run'] );
check( 'run id: the dead run\'s late event makes no paid call', array() === $GLOBALS['ai_requests'] && 'error' === OGM_GPDM_AI::status()['state'] );

// A call that finishes after a newer run started must not close that run
// (dropping its batch id, so the batch was never collected or deleted).
$st_old = OGM_GPDM_AI::set_status( 'running' );
$GLOBALS['ai_requests']    = array();
$GLOBALS['ai_response']    = $json_ok( array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => $css_reply ) ) ) );
$GLOBALS['ai_during_call'] = function () {
	OGM_GPDM_AI::set_status( 'running' );
	OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'job' => array( 'id' => 'msgbatch_new', 'budget' => 32000 ) ) );
};
$plugin->run_ai_review_cron( $st_old['run'] );
$st = OGM_GPDM_AI::status();
check( 'run id: the old run did call the model', 1 === count( $GLOBALS['ai_requests'] ) );
check( 'run id: a late finish leaves the newer run running with its job id', 'running' === $st['state'] && isset( $st['job']['id'] ) && 'msgbatch_new' === $st['job']['id'] && $st_old['run'] !== $st['run'] );
delete_option( OGM_GPDM_AI::STATUS_KEY );

$GLOBALS['ai_get'] = array();
delete_option( OGM_GPDM_AI::STATUS_KEY );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
delete_option( OGM_GPDM_AI::CAPPED_KEY );


// ---- v1.10.0: measured contrast check + Claude in Chrome ----
require_once dirname( __DIR__ ) . '/includes/class-ogm-gpdm-audit.php';
delete_option( OGM_GPDM_Audit::OPTION );

$pages = OGM_GPDM_Audit::pages();
$labels = array_map( function ( $p ) { return $p['label']; }, $pages );
check( 'audit pages: home, post, page, category, search, 404', array( 'Homepage', 'Latest post', 'A page', 'Category archive', 'Search results', 'Not found (404)' ) === $labels );
check( 'audit pages: all on this site', count( array_filter( $pages, function ( $p ) { return 0 === strpos( $p['url'], 'https://example.test/' ); } ) ) === count( $pages ) );
check( 'audit: own-host check rejects other hosts', OGM_GPDM_Audit::is_own_url( 'https://example.test/x' ) && ! OGM_GPDM_Audit::is_own_url( 'https://evil.test/x' ) && ! OGM_GPDM_Audit::is_own_url( 'javascript:alert(1)' ) );

$browser = array(
	'width' => 1280,
	'pages' => array(
		array(
			'url' => 'https://example.test/', 'label' => 'Homepage', 'ok' => true, 'texts' => 310, 'interactive' => 44,
			'dark_total' => 3, 'light_total' => 1, 'island_total' => 1,
			'failures' => array(
				array( 'selector' => '#footer .widget a', 'sample' => 'Privacy', 'fg' => '#555555', 'bg' => '#222222', 'ratio' => 2.1, 'need' => 4.5, 'count' => 6, 'state' => 'normal', 'also_light' => false ),
				array( 'selector' => '.main-navigation a', 'sample' => 'Home', 'fg' => '#1D428A', 'bg' => '#101010', 'ratio' => 1.9, 'need' => 4.5, 'count' => 1, 'state' => 'hover' ),
				array( 'selector' => '<script>alert(1)</script>', 'sample' => "x\ny", 'fg' => 'red', 'bg' => '#000000', 'ratio' => 3 ), // bad color: dropped
				array( 'selector' => '.big h1', 'fg' => '#777777', 'bg' => '#333333', 'ratio' => 99, 'need' => 3, 'state' => 'sideways', 'also_light' => 1 ),
			),
			'islands' => array( array( 'selector' => '.card.white', 'bg' => '#ffffff', 'w' => 600, 'h' => 300 ), array( 'selector' => '.bad', 'bg' => 'white' ) ),
		),
		array( 'url' => 'https://evil.test/', 'label' => 'Elsewhere', 'ok' => true ), // foreign host: dropped
		array( 'url' => 'https://example.test/gpdm-contrast-check-not-found/', 'label' => 'Not found (404)', 'ok' => false, 'error' => 'the page could not be rendered' ),
	),
);
$saved = OGM_GPDM_Audit::save_from_json( json_encode( $browser ) );
check( 'audit save: stored', is_array( $saved ) && null !== OGM_GPDM_Audit::get() );
check( 'audit save: foreign-host page dropped', 2 === count( $saved['pages'] ) );
$f = $saved['pages'][0]['failures'];
check( 'audit save: rows with invalid colors dropped, hex lowercased', 3 === count( $f ) && '#1d428a' === $f[1]['fg'] );
check( 'audit save: ratio clamped to 21, need 3 kept, bad state → normal', 21.0 === $f[2]['ratio'] && 3.0 === $f[2]['need'] && 'normal' === $f[2]['state'] && true === $f[2]['also_light'] );
check( 'audit save: hover state kept', 'hover' === $f[1]['state'] );
check( 'audit save: islands validated', 1 === count( $saved['pages'][0]['islands'] ) && '#ffffff' === $saved['pages'][0]['islands'][0]['bg'] );
check( 'audit save: garbage rejected', is_wp_error( OGM_GPDM_Audit::save_from_json( '{"pages":[]}' ) ) && is_wp_error( OGM_GPDM_Audit::save_from_json( 'not json' ) ) );
$t = OGM_GPDM_Audit::totals( $saved );
check( 'audit totals: failed pages excluded', 1 === $t['ok'] && 3 === $t['dark'] && 1 === $t['light'] && 1 === $t['islands'] );

$amd = OGM_GPDM_Audit::to_markdown( $saved );
check( 'audit md: section heading + method', false !== strpos( $amd, '## 6. Measured contrast in dark mode' ) && false !== strpos( $amd, 'scripts off' ) );
check( 'audit md: worst first, hover marked', strpos( $amd, '.main-navigation a` [hover]' ) < strpos( $amd, '#footer .widget a' ) );
check( 'audit md: dark-only before light-too', strpos( $amd, '#footer .widget a' ) < strpos( $amd, '.big h1' ) && false !== strpos( $amd, 'also fails in light mode' ) );
check( 'audit md: counts, page labels, failed page reason', false !== strpos( $amd, '×6' ) && false !== strpos( $amd, '· Homepage' ) && false !== strpos( $amd, 'not checked: the page could not be rendered' ) );
check( 'audit md: light panels listed', false !== strpos( $amd, '`.card.white` — background #ffffff, 600×300px' ) );
check( 'audit md: the script selector is inert text, not markup', false === strpos( $amd, '<script>' ) );

// ---- v1.13.0: form-field borders (WCAG 1.4.11) ----
// The fixture above is the pre-1.13.0 shape (no field keys): it must still read.
check( 'fields compat: an old-shape check has no field measurements', false === $t['fields_measured'] && 0 === $t['fields'] && ! isset( $saved['pages'][0]['fields_checked'] ) && ! isset( $saved['pages'][0]['fields'] ) );
check( 'fields compat md: says fields were not measured', false !== strpos( $amd, 'Form-field borders were not measured' ) && false !== strpos( $amd, '| 3 | not measured | 1 |' ) );
check( 'fields compat md: no field section or field method sentence', false === strpos( $amd, 'form-field borders under 3:1' ) && false === strpos( $amd, 'WCAG 1.4.11' ) );
$old_html = OGM_GP_Dark_Mode::audit_summary_html( $saved );
check( 'fields compat html: old headline, "not measured" column, failed row spans 5', false !== strpos( $old_html, 'Dark mode: 3 text contrast failure(s) and 1 light panel(s) on 1 page(s)' ) && false !== strpos( $old_html, '<td>not measured</td>' ) && false !== strpos( $old_html, 'colspan="5"' ) && false === strpos( $old_html, 'ogm-gpdm-swatch-field' ) );
// A check stored by 1.12.x reads straight from the option, never through save_from_json.
update_option( OGM_GPDM_Audit::OPTION, $saved, false );
check( 'fields compat: a stored old check still loads and renders', null !== OGM_GPDM_Audit::get() && false !== strpos( OGM_GPDM_Audit::to_markdown( OGM_GPDM_Audit::get() ), 'not measured' ) );

$browser_f = $browser;
$browser_f['pages'][0] += array( 'fields_checked' => 7, 'field_total' => 4, 'field_light_total' => 1 );
$browser_f['pages'][0]['fields'] = array(
	array( 'selector' => '.site-content input.divider', 'sample' => 'Your email', 'border' => '#333340', 'field' => '#1B1B20', 'bg' => '#0f0f12', 'ratio_field' => 1.38, 'ratio_bg' => 1.54, 'ratio' => 9, 'count' => 2, 'state' => 'normal', 'also_light' => false, 'over_image' => false ),
	array( 'selector' => '#searchform input', 'sample' => 'Search', 'border' => '#444444', 'field' => '#222222', 'bg' => '#111111', 'ratio_field' => 1.62, 'ratio_bg' => 1.93, 'count' => 1, 'state' => 'focus' ),
	array( 'selector' => '.both textarea', 'sample' => "Message\nhere", 'border' => '#cccccc', 'field' => '#ffffff', 'bg' => '#ffffff', 'ratio_field' => 1.61, 'ratio_bg' => 1.61, 'state' => 'normal', 'also_light' => 1 ),
	array( 'selector' => '.bad-color', 'border' => 'grey', 'field' => '#000000', 'bg' => '#000000', 'ratio_field' => 1, 'ratio_bg' => 1 ), // bad color: dropped
	array( 'sample' => 'no selector', 'border' => '#101010', 'field' => '#000000', 'bg' => '#000000', 'ratio_field' => 1, 'ratio_bg' => 1 ), // no selector: dropped
	array( 'selector' => '<img src=x onerror=alert(1)>', 'border' => '#101010', 'field' => '#000000', 'bg' => '#000000', 'ratio_field' => 0.2, 'ratio_bg' => 50, 'count' => 5000, 'state' => 'hover' ),
);
// The same divider field on a second page merges into one row.
$browser_f['pages'][] = array(
	'url' => 'https://example.test/a-page/', 'label' => 'A page', 'ok' => true, 'texts' => 90, 'dark_total' => 0, 'light_total' => 0, 'island_total' => 0,
	'fields_checked' => 2, 'field_total' => 1, 'field_light_total' => 0,
	'fields' => array( array( 'selector' => '.site-content input.divider', 'sample' => 'Your email', 'border' => '#333340', 'field' => '#1b1b20', 'bg' => '#0f0f12', 'ratio_field' => 1.38, 'ratio_bg' => 1.54, 'count' => 1, 'state' => 'normal' ) ),
);
$fsaved = OGM_GPDM_Audit::save_from_json( json_encode( $browser_f ) );
$ff     = $fsaved['pages'][0]['fields'];
check( 'fields save: counts kept per page', 7 === $fsaved['pages'][0]['fields_checked'] && 4 === $fsaved['pages'][0]['field_total'] && 1 === $fsaved['pages'][0]['field_light_total'] );
check( 'fields save: rows without a selector or with a bad color dropped, hex lowercased', 4 === count( $ff ) && '#1b1b20' === $ff[0]['field'] );
check( 'fields save: overall ratio recomputed from the two, never taken from the payload', 1.38 === $ff[0]['ratio'] && 1.38 === $ff[0]['ratio_field'] && 1.54 === $ff[0]['ratio_bg'] );
check( 'fields save: ratios clamped to 1–21, count capped, unknown state → normal', 1.0 === $ff[3]['ratio_field'] && 21.0 === $ff[3]['ratio_bg'] && 1.0 === $ff[3]['ratio'] && 999 === $ff[3]['count'] && 'normal' === $ff[3]['state'] );
check( 'fields save: focus state and also_light kept, sample flattened', 'focus' === $ff[1]['state'] && true === $ff[2]['also_light'] && false === $ff[0]['also_light'] && false === strpos( $ff[2]['sample'], "\n" ) );
$many = $browser_f;
$many['pages'][0]['fields'] = array_fill( 0, 45, $browser_f['pages'][0]['fields'][0] );
$msaved = OGM_GPDM_Audit::save_from_json( json_encode( $many ) );
check( 'fields save: at most MAX_FIELDS rows per page', OGM_GPDM_Audit::MAX_FIELDS === count( $msaved['pages'][0]['fields'] ) );
$ft = OGM_GPDM_Audit::totals( $fsaved );
check( 'fields totals: measured, summed across pages', true === $ft['fields_measured'] && 5 === $ft['fields'] && 9 === $ft['fields_checked'] && 1 === $ft['fields_light'] && 3 === $ft['dark'] );

$ranked = OGM_GPDM_Audit::ranked_field_failures( $fsaved );
check( 'fields ranked: merged across pages (count + pages)', 4 === count( $ranked ) && 3 === $ranked[1]['count'] && array( 'Homepage', 'A page' ) === $ranked[1]['pages'] );
check( 'fields ranked: dark-only worst first, light-too last', 1.0 === $ranked[0]['ratio'] && '.site-content input.divider' === $ranked[1]['selector'] && 'focus' === $ranked[2]['state'] && '.both textarea' === $ranked[3]['selector'] );

$fmd = OGM_GPDM_Audit::to_markdown( $fsaved );
check( 'fields md: method sentence and totals', false !== strpos( $fmd, 'WCAG 1.4.11' ) && false !== strpos( $fmd, '5 dark-mode form-field border failure(s) (9 fields with a border measured)' ) && false === strpos( $fmd, 'were not measured' ) );
check( 'fields md: table column per page', false !== strpos( $fmd, '| 3 | 4 | 1 |' ) && false !== strpos( $fmd, '| 0 | 1 | 0 |' ) );
check( 'fields md: section after text failures, before light panels', strpos( $fmd, '### Dark-mode text failures' ) < strpos( $fmd, '### Dark-mode form-field borders under 3:1' ) && strpos( $fmd, '### Dark-mode form-field borders under 3:1' ) < strpos( $fmd, '### Light panels' ) );
check( 'fields md: one line says border, both ratios, both colors', false !== strpos( $fmd, '- `.site-content input.divider` — "Your email" — border #333340 = 1.38:1 against the field (#1b1b20) and 1.54:1 against the background around it (#0f0f12); needs 3:1 against both ×3 · Homepage, A page' ) );
check( 'fields md: focus marked, light-too marked, --field-border named', false !== strpos( $fmd, '`#searchform input` [focus]' ) && 1 === preg_match( '~`\.both textarea`[^\n]*also fails in light mode~', $fmd ) && false !== strpos( $fmd, '`--field-border`' ) );

$fhtml = OGM_GP_Dark_Mode::audit_summary_html( $fsaved );
check( 'fields html: headline counts field borders', false !== strpos( $fhtml, '3 text contrast failure(s), 5 form-field border(s) under 3:1 and 1 light panel(s) on 2 page(s)' ) );
check( 'fields html: column per page and a field list with swatches', false !== strpos( $fhtml, '<td>4</td>' ) && false !== strpos( $fhtml, 'Form-field borders under 3:1' ) && false !== strpos( $fhtml, 'ogm-gpdm-swatch-field" style="background:#1b1b20;border-color:#333340;box-shadow:0 0 0 4px #0f0f12"' ) );
check( 'fields html: focus marked, both ratios shown', false !== strpos( $fhtml, '<em>focus</em>' ) && false !== strpos( $fhtml, '1.38:1 against the field, 1.54:1 against the background' ) );
check( 'fields html: selectors escaped', false === strpos( $fhtml, '<img' ) && false !== strpos( $fhtml, '&lt;img src=x' ) );

$no_field_fail = $browser_f;
foreach ( $no_field_fail['pages'] as &$nfp ) {
	if ( isset( $nfp['fields'] ) ) {
		$nfp['fields'] = array();
		$nfp['field_total'] = 0;
	}
	$nfp['failures'] = array();
	$nfp['islands']  = array();
}
unset( $nfp );
$clean = OGM_GPDM_Audit::save_from_json( json_encode( $no_field_fail ) );
check( 'fields md: a clean check with fields measured says no failures', false !== strpos( OGM_GPDM_Audit::to_markdown( $clean ), 'No dark-mode contrast failures or light panels were measured' ) );
$only_fields = $browser_f;
foreach ( $only_fields['pages'] as &$ofp ) {
	$ofp['failures'] = array();
	$ofp['islands']  = array();
}
unset( $ofp );
$omd = OGM_GPDM_Audit::to_markdown( OGM_GPDM_Audit::save_from_json( json_encode( $only_fields ) ) );
check( 'fields md: field failures alone are never reported as "no failures"', false !== strpos( $omd, '### Dark-mode form-field borders under 3:1' ) && false === strpos( $omd, 'No dark-mode contrast failures' ) );
$fsaved = OGM_GPDM_Audit::save_from_json( json_encode( $browser_f ) ); // the stored check for the bundle and prompts below

// The bundle carries it, the prompt points at it.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-a', 'ai_mode' => 'direct' );
reset_settings_cache( $plugin );
$bmd = OGM_GPDM_Bundle::to_markdown( OGM_GPDM_Bundle::assemble( $plugin ) );
check( 'bundle: section 6 present with the measured rows', false !== strpos( $bmd, '## 6. Measured contrast in dark mode' ) && false !== strpos( $bmd, '#footer .widget a' ) );
check( 'bundle: contract says section 6 is measured', false !== strpos( $bmd, 'Section 6, when present' ) );
check( 'bundle: section 6 carries form-field borders, contract names them', false !== strpos( $bmd, '### Dark-mode form-field borders under 3:1' ) && false !== strpos( $bmd, 'form-field border under 3:1 and light panel it lists' ) );
check( 'prompt: MEASURED PROBLEMS covers field borders and --field-border', false !== strpos( OGM_GPDM_AI::build_user_prompt( $bmd ), "border must reach 3:1 against both the field's own fill and the background around it" ) && false !== strpos( OGM_GPDM_AI::build_user_prompt( $bmd ), '--field-border' ) );
check( 'prompt: MEASURED PROBLEMS instruction when the bundle has a check', false !== strpos( OGM_GPDM_AI::build_user_prompt( $bmd ), 'MEASURED PROBLEMS' ) );
check( 'prompt: no measured instruction without a check', false === strpos( OGM_GPDM_AI::build_user_prompt( 'bundle without section six' ), 'MEASURED PROBLEMS' ) );
$GLOBALS['ai_requests'] = array();
$GLOBALS['ai_response'] = array( 'code' => 200, 'body' => json_encode( array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => "```css\nhtml[data-theme=\"dark\"] .m { color: #fff; }\n```" ) ) ) ) );
OGM_GPDM_AI::run_review( $plugin );
$sent = json_decode( $GLOBALS['ai_requests'][0]['args']['body'], true );
check( 'review: the request carries the measured section', false !== strpos( $sent['messages'][0]['content'], '## 6. Measured contrast in dark mode' ) && false !== strpos( $sent['messages'][0]['content'], 'MEASURED PROBLEMS' ) );

// Claude in Chrome prompt.
update_option( OGM_GPDM_AI::AI_CSS_KEY, 'html[data-theme="dark"] .ai-now { color: #eee; }', true );
$GLOBALS['wp_options']['ogm_gpdm_settings']['custom_css'] = '.manual-now { color: #000; }';
reset_settings_cache( $plugin );
$cp = OGM_GPDM_Audit::chrome_prompt( $plugin );
check( 'chrome prompt: site, pages, how dark mode works', false !== strpos( $cp, 'Example Site' ) && false !== strpos( $cp, 'https://example.test/category/news/' ) && false !== strpos( $cp, 'data-theme="dark"' ) );
check( 'chrome prompt: measured problems, current AI + Manual CSS, deliverable', false !== strpos( $cp, '#footer .widget a' ) && false !== strpos( $cp, '.ai-now' ) && false !== strpos( $cp, '.manual-now' ) && false !== strpos( $cp, 'ONE ```css code block' ) );
check( 'chrome prompt: no API key, no functions.php', false === strpos( $cp, 'sk-a' ) && false === strpos( $cp, 'functions.php' ) );
check( 'chrome prompt: measured field borders included', false !== strpos( $cp, '`.site-content input.divider` — "Your email" — border #333340' ) );
delete_option( OGM_GPDM_Audit::OPTION );
check( 'chrome prompt: says when nothing was measured', false !== strpos( OGM_GPDM_Audit::chrome_prompt( $plugin ), 'contrast check hasn\'t been run' ) );

// Pasting Claude's reply as a proposal.
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
$r1 = OGM_GPDM_AI::store_pasted_proposal( "- Fixed the footer links.\n\n```css\nhtml[data-theme=\"dark\"] #footer a { color: #ddd; }\n```" );
$pp = OGM_GPDM_AI::proposal();
check( 'paste: a full reply becomes a proposal (notes + css)', true === $r1 && false !== strpos( $pp['css'], '#footer a' ) && false !== strpos( $pp['notes'], 'footer links' ) && 'Pasted' === $pp['provider'] && 'Claude in Chrome' === $pp['model'] );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
check( 'paste: bare CSS without data-theme still accepted', true === OGM_GPDM_AI::store_pasted_proposal( ':root { --x: #000; }' ) && false !== strpos( OGM_GPDM_AI::proposal()['css'], '--x' ) );
check( 'paste: empty or CSS-less input rejected', is_wp_error( OGM_GPDM_AI::store_pasted_proposal( '   ' ) ) && is_wp_error( OGM_GPDM_AI::store_pasted_proposal( 'Thanks, all done!' ) ) );
// 1.13.3: a reply copied as rendered text loses its ``` lines. Its prose goes
// to the notes; a cut-off selection is refused instead of replacing the layer.
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
$r_rendered = OGM_GPDM_AI::store_pasted_proposal( "I tested these live on the homepage.\n- Header: the logo plate keeps its white.\n\nhtml[data-theme=\"dark\"] .site-footer a { color: #ddd; }" );
$pp         = OGM_GPDM_AI::proposal();
check( 'paste: rendered reply — prose to the notes, CSS starts at the rule', true === $r_rendered && 0 === strpos( $pp['css'], 'html[data-theme="dark"] .site-footer a' ) && false !== strpos( $pp['notes'], 'logo plate' ) );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
$r_cut = OGM_GPDM_AI::store_pasted_proposal( "html[data-theme=\"dark\"] .a { color: #fff; }\nhtml[data-theme=\"dark\"] .b { color:" );
check( 'paste: a cut-off selection is refused, nothing stored', is_wp_error( $r_cut ) && false !== strpos( $r_cut->get_error_message(), '```css' ) && null === OGM_GPDM_AI::proposal() );
check( 'paste: cut-off bare CSS (no data-theme) refused too', is_wp_error( OGM_GPDM_AI::store_pasted_proposal( ':root { --x: #000;' ) ) );

// 1.13.3: on a utf8mb3 options table one emoji made WordPress refuse the
// whole proposal write; store_proposal() ignored that, the page said "a
// proposal is ready" and showed the OLD proposal.
update_option( OGM_GPDM_AI::PROPOSAL_KEY, array( 'css' => '.old-proposal{}', 'notes' => '', 'provider' => 'X', 'model' => 'Y', 'created' => '2026-11-01 10:00:00' ), false );
$GLOBALS['utf8mb3'] = true;
$r_moon = OGM_GPDM_AI::store_pasted_proposal( "\u{1F319} Darkened the footer.\n\n```css\nhtml[data-theme=\"dark\"] .moon::before { content: \"\u{1F319} night\"; }\n```" );
$pp     = OGM_GPDM_AI::proposal();
check( 'utf8mb3: a reply with an emoji is stored, not lost', true === $r_moon && false !== strpos( $pp['css'], '.moon' ) );
check( 'utf8mb3: 4-byte characters stored as a CSS escape and an HTML entity', false !== strpos( $pp['css'], 'content: "\\01F319 night"' ) && 0 === strpos( $pp['notes'], '&#x1F319; Darkened' ) );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::PROPOSAL_KEY;
$r_refused = OGM_GPDM_AI::store_pasted_proposal( "```css\nhtml[data-theme=\"dark\"] .brand-new { color: #fff; }\n```" );
unset( $GLOBALS['refuse_option'] );
check( 'store: a refused write is an error, never "ready" over the old proposal', is_wp_error( $r_refused ) && false === strpos( OGM_GPDM_AI::proposal()['css'], '.brand-new' ) );
$plugin->sanitize_settings( array( 'ai_instructions' => "Make the \u{1F319} icon white" ) );
check( 'utf8mb3: instructions with an emoji are saved', 'Make the &#x1F319; icon white' === get_option( 'ogm_gpdm_ai_instructions' ) );
check( 'utf8mb3: the instructions box shows the emoji again', "Make the \u{1F319} icon white" === OGM_GPDM_AI::readable_text( get_option( 'ogm_gpdm_ai_instructions' ) ) );
$GLOBALS['utf8mb3'] = false;
check( 'storable: BMP text and CSS untouched', 'Fix the ✅ footer — “now”' === OGM_GPDM_AI::storable_text( 'Fix the ✅ footer — “now”' ) && '.a::after{content:"→ ✓"}' === OGM_GPDM_AI::storable_css( '.a::after{content:"→ ✓"}' ) );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
delete_option( 'ogm_gpdm_ai_instructions' );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );


// ---- v1.11.0: GP's light surfaces darkened in the gp-chrome module output ----
$GLOBALS['wp_options']['generate_settings'] = array(
	'global_colors'           => array( array( 'slug' => 'base-3', 'color' => '#ffffff' ), array( 'slug' => 'brand', 'color' => '#0b2545' ) ),
	'header_background_color' => 'var(--base-3)',
	'footer_background_color' => 'var(--brand)',
);
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'modules' => array( 'gp-chrome' => 1 ) );
reset_settings_cache( $plugin );
$mods = $plugin->modules_css();
check( 'gp surfaces: the light header is darkened in the module output', false !== strpos( $mods, 'html[data-theme="dark"] .site-header' ) );
check( 'gp surfaces: the brand-colored footer is left alone', false === strpos( $mods, '.site-info {' ) );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'modules' => array( 'gp-chrome' => 0 ) );
reset_settings_cache( $plugin );
check( 'gp surfaces: none when the GeneratePress module is off', false === strpos( $plugin->modules_css(), '.site-header' ) );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'modules' => array( 'gp-chrome' => 1 ), 'enable_generated' => 1 );
update_option( OGM_GP_Dark_Mode::GEN_KEY, "html[data-theme=\"dark\"] {\n\t--base-3: #121212;\n}", true );
reset_settings_cache( $plugin );
check( 'gp surfaces: the enabled palette remaps base-3, so no override', false === strpos( $plugin->modules_css(), '.site-header' ) );
$GLOBALS['wp_options']['ogm_gpdm_settings']['enable_generated'] = 0;
reset_settings_cache( $plugin );
check( 'gp surfaces: palette stored but disabled → the override is back', false !== strpos( $plugin->modules_css(), '.site-header' ) );
delete_option( OGM_GP_Dark_Mode::GEN_KEY );
unset( $GLOBALS['wp_options']['generate_settings'] );


// ---- 1.13.3: a model id saved under the other provider is dropped ----
$san = $plugin->sanitize_settings( array( 'ai_provider' => 'openai', 'ai_model' => 'claude-sonnet-5-5' ) );
check( 'model guard: a Claude id under OpenAI falls back to the provider default', '' === $san['ai_model'] );
$san = $plugin->sanitize_settings( array( 'ai_provider' => 'anthropic', 'ai_model' => 'gpt-6.1-sol' ) );
check( 'model guard: an OpenAI id under Anthropic falls back too', '' === $san['ai_model'] );
$san = $plugin->sanitize_settings( array( 'ai_provider' => 'anthropic', 'ai_model' => 'o4-mini' ) );
check( 'model guard: an o-series id under Anthropic falls back too', '' === $san['ai_model'] );
$san = $plugin->sanitize_settings( array( 'ai_provider' => 'openai', 'ai_model' => 'gpt-6.1-sol' ) );
$san2 = $plugin->sanitize_settings( array( 'ai_provider' => 'anthropic', 'ai_model' => 'claude-opus-5-5' ) );
check( 'model guard: matching ids are kept', 'gpt-6.1-sol' === $san['ai_model'] && 'claude-opus-5-5' === $san2['ai_model'] );


// ---- v1.11.1: review instructions ride Save Settings ----
update_option( 'ogm_gpdm_ai_instructions', 'Old instructions from the last review', false );
$san = $plugin->sanitize_settings( array( 'default_theme' => 'light', 'ai_instructions' => '' ) );
check( 'instructions: an emptied box clears them on Save Settings', '' === get_option( 'ogm_gpdm_ai_instructions' ) );
check( 'instructions: never stored in the settings array', ! array_key_exists( 'ai_instructions', $san ) );
$plugin->sanitize_settings( array( 'ai_instructions' => "  Fix the footer links.\nAnd the sidebar.  " ) );
check( 'instructions: new text saved (sanitized, multi-line kept)', "Fix the footer links.\nAnd the sidebar." === get_option( 'ogm_gpdm_ai_instructions' ) );
$plugin->sanitize_settings( array( 'default_theme' => 'dark' ) );
check( 'instructions: an update without the field leaves them alone', "Fix the footer links.\nAnd the sidebar." === get_option( 'ogm_gpdm_ai_instructions' ) );
$plugin->sanitize_settings( array( 'ai_instructions' => str_repeat( 'x', 5000 ) ) );
check( 'instructions: capped at 4,000 characters', 4000 === strlen( get_option( 'ogm_gpdm_ai_instructions' ) ) );
delete_option( 'ogm_gpdm_ai_instructions' );


// ---- v1.12.0: settings Export / Import ----
require_once dirname( __DIR__ ) . '/includes/class-ogm-gpdm-transfer.php';
$site_a = array(
	'default_theme' => 'dark', 'respect_system' => 1, 'show_toggle' => 1, 'accent_nav' => 1, 'enable_generated' => 1, 'enable_ai_css' => 1, 'enable_custom_css' => 1,
	'modules' => array( 'gp-chrome' => 1, 'revcontent' => 1, 'forminator' => 0 ),
	'ai_provider' => 'anthropic', 'ai_model' => 'claude-opus-5-5', 'ai_effort' => 'high', 'ai_mode' => 'background',
	'ai_api_key_anthropic' => 'sk-ant-SITE-A', 'ai_api_key_openai' => '', 'custom_css' => 'html[data-theme="dark"] .a-manual { color: #fff; }',
);
$GLOBALS['wp_options']['ogm_gpdm_settings'] = $site_a;
update_option( OGM_GP_Dark_Mode::GEN_KEY, "html[data-theme=\"dark\"] {\n\t--base-3: #121212;\n}", true );
update_option( OGM_GPDM_AI::AI_CSS_KEY, 'html[data-theme="dark"] .a-ai { color: #eee; }', true );
update_option( OGM_GPDM_AI::INSTRUCTIONS_KEY, 'Site A instructions', false );
update_option( 'ogm_gpdm_ai_models', array( 'anthropic' => array( 'ids' => array( 'x' ) ) ) );
reset_settings_cache( $plugin );

$doc = OGM_GPDM_Transfer::build_export( $plugin );
check( 'export: identifies itself (plugin, format, version, site)', 'gp-dark-mode' === $doc['plugin'] && 1 === $doc['format'] && OGM_GPDM_VERSION === $doc['version'] && 'https://example.test/' === $doc['site'] );
check( 'export: no API keys by default', ! isset( $doc['settings']['ai_api_key_anthropic'] ) && ! isset( $doc['settings']['ai_api_key_openai'] ) && false === $doc['includes_api_keys'] && false === strpos( json_encode( $doc ), 'SITE-A' ) );
check( 'export: settings, modules and every layer included', 'dark' === $doc['settings']['default_theme'] && 1 === $doc['settings']['modules']['revcontent'] && false !== strpos( $doc['manual_css'], '.a-manual' ) && false !== strpos( $doc['generated_css'], '--base-3' ) && false !== strpos( $doc['ai_css'], '.a-ai' ) && 'Site A instructions' === $doc['ai_instructions'] );
check( 'export: Manual CSS travels as manual_css, not inside settings', ! isset( $doc['settings']['custom_css'] ) );
check( 'export: site-specific state left out', ! isset( $doc['ai_models'] ) && ! isset( $doc['audit'] ) && false === strpos( json_encode( $doc ), 'ai_models' ) );
$doc_keys = OGM_GPDM_Transfer::build_export( $plugin, true );
check( 'export: keys included only when asked', 'sk-ant-SITE-A' === $doc_keys['settings']['ai_api_key_anthropic'] && true === $doc_keys['includes_api_keys'] );
check( 'export: filename names the host', 0 === strpos( OGM_GPDM_Transfer::export_filename(), 'gp-dark-mode-settings-example.test-' ) );

// Parsing guards.
check( 'import: empty / not JSON / other plugin rejected', is_wp_error( OGM_GPDM_Transfer::parse( '' ) ) && is_wp_error( OGM_GPDM_Transfer::parse( 'nope' ) ) && is_wp_error( OGM_GPDM_Transfer::parse( '{"plugin":"other","format":1,"settings":{}}' ) ) );
check( 'import: unknown format and missing settings rejected', is_wp_error( OGM_GPDM_Transfer::parse( '{"plugin":"gp-dark-mode","format":9,"settings":{}}' ) ) && is_wp_error( OGM_GPDM_Transfer::parse( '{"plugin":"gp-dark-mode","format":1}' ) ) );
check( 'import: oversized file rejected', is_wp_error( OGM_GPDM_Transfer::parse( str_repeat( ' ', OGM_GPDM_Transfer::MAX_BYTES + 1 ) ) ) );
$sneaky = json_decode( json_encode( $doc ), true );
$sneaky['settings']['evil_key'] = 'x';
$sneaky['settings']['ai_api_key_anthropic'] = 'sk-smuggled';
$parsed = OGM_GPDM_Transfer::parse( json_encode( $sneaky ) );
check( 'import: unknown settings dropped; keys ignored unless the file says it includes them', ! isset( $parsed['settings']['evil_key'] ) && ! isset( $parsed['settings']['ai_api_key_anthropic'] ) );

// Site B: different everything, its own key.
$site_b = array( 'default_theme' => 'light', 'respect_system' => 0, 'accent_nav' => 0, 'enable_generated' => 0, 'modules' => array( 'gp-chrome' => 1, 'revcontent' => 0, 'forminator' => 1, 'contact-form-7' => 1 ), 'ai_provider' => 'openai', 'ai_effort' => '', 'ai_mode' => '', 'ai_api_key_anthropic' => 'sk-ant-SITE-B', 'ai_api_key_openai' => 'sk-oa-SITE-B', 'custom_css' => '.b-manual { color: red; }' );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = $site_b;
update_option( OGM_GP_Dark_Mode::GEN_KEY, '', true );
update_option( OGM_GPDM_AI::AI_CSS_KEY, '.b-ai {}', true );
update_option( OGM_GPDM_AI::INSTRUCTIONS_KEY, 'Site B instructions', false );
delete_option( OGM_GPDM_Transfer::BACKUP_KEY );
reset_settings_cache( $plugin );
$b_before = $GLOBALS['wp_options']['ogm_gpdm_settings'];

$older = json_decode( json_encode( $doc ), true );
unset( $older['settings']['modules']['contact-form-7'] ); // As if exported by a version without that module.
$import = OGM_GPDM_Transfer::parse( json_encode( $older ) );
$diff   = OGM_GPDM_Transfer::diff( $plugin, $import );
$labels = array_map( function ( $r ) { return $r[0]; }, $diff['settings'] );
check( 'preview: lists the setting changes', in_array( 'Default theme', $labels, true ) && in_array( 'Review mode', $labels, true ) && in_array( 'AI provider', $labels, true ) );
check( 'preview: lists module changes, not unknown ones', 2 === count( $diff['modules'] ) );
check( 'preview: stylesheets compared, instructions flagged', 3 === count( $diff['css'] ) && true === $diff['instructions'] );
check( 'preview: says this site keeps its keys', (bool) array_filter( $diff['notes'], function ( $n ) { return false !== strpos( $n, 'keys stay as they are' ); } ) );
$html = OGM_GPDM_Transfer::preview_html( $plugin, $import );
check( 'preview: HTML names the source and escapes values', false !== strpos( $html, 'https://example.test/' ) && false !== strpos( $html, '<table' ) );
check( 'preview: writes nothing', $b_before === $GLOBALS['wp_options']['ogm_gpdm_settings'] && null === OGM_GPDM_Transfer::backup() );
$newer = $older; $newer['version'] = '99.0.0';
check( 'preview: warns about a newer exporting version', (bool) array_filter( OGM_GPDM_Transfer::diff( $plugin, OGM_GPDM_Transfer::parse( json_encode( $newer ) ) )['notes'], function ( $n ) { return false !== strpos( $n, 'newer version' ); } ) );

// Apply.
OGM_GPDM_Transfer::stash( $import );
check( 'stash: held for this user', is_array( OGM_GPDM_Transfer::stashed() ) );
OGM_GPDM_Transfer::apply( $plugin, $import );
$after = $plugin->settings();
check( 'apply: settings copied', 'dark' === $after['default_theme'] && 1 === $after['respect_system'] && 'background' === $after['ai_mode'] && 'claude-opus-5-5' === $after['ai_model'] && 'anthropic' === $after['ai_provider'] );
check( 'apply: this site\'s API keys kept', 'sk-ant-SITE-B' === $after['ai_api_key_anthropic'] && 'sk-oa-SITE-B' === $after['ai_api_key_openai'] );
check( 'apply: modules copied; one unknown to the file keeps this site\'s choice', 1 === $after['modules']['revcontent'] && 0 === $after['modules']['forminator'] && 1 === $after['modules']['contact-form-7'] );
check( 'apply: every layer copied', false !== strpos( $plugin->custom_css(), '.a-manual' ) && false !== strpos( $plugin->generated_css(), '--base-3' ) && false !== strpos( OGM_GPDM_AI::ai_css(), '.a-ai' ) && 'Site A instructions' === get_option( OGM_GPDM_AI::INSTRUCTIONS_KEY ) );
check( 'apply: backup of the previous state kept', null !== OGM_GPDM_Transfer::backup() && 'sk-ant-SITE-B' === OGM_GPDM_Transfer::backup()['settings']['ai_api_key_anthropic'] && '.b-ai {}' === OGM_GPDM_Transfer::backup()['ai_css'] );

// Undo puts every bit back.
check( 'undo: succeeds', true === OGM_GPDM_Transfer::undo( $plugin ) );
$undone = $plugin->settings();
check( 'undo: settings, keys and modules restored', 'light' === $undone['default_theme'] && 'openai' === $undone['ai_provider'] && 'sk-ant-SITE-B' === $undone['ai_api_key_anthropic'] && 0 === $undone['modules']['revcontent'] && 1 === $undone['modules']['forminator'] );
check( 'undo: layers and instructions restored', '.b-manual { color: red; }' === $plugin->custom_css() && '' === $plugin->generated_css() && '.b-ai {}' === OGM_GPDM_AI::ai_css() && 'Site B instructions' === get_option( OGM_GPDM_AI::INSTRUCTIONS_KEY ) );
check( 'undo: backup consumed; a second undo errors', null === OGM_GPDM_Transfer::backup() && is_wp_error( OGM_GPDM_Transfer::undo( $plugin ) ) );

// Keys included: they replace this site's; an empty one leaves this site's alone.
$with_keys = OGM_GPDM_Transfer::parse( json_encode( $doc_keys ) );
OGM_GPDM_Transfer::apply( $plugin, $with_keys );
check( 'apply with keys: the file\'s key replaces; an empty one doesn\'t erase', 'sk-ant-SITE-A' === $plugin->settings()['ai_api_key_anthropic'] && 'sk-oa-SITE-B' === $plugin->settings()['ai_api_key_openai'] );
OGM_GPDM_Transfer::undo( $plugin );
check( 'undo after a keyed import: this site\'s key back', 'sk-ant-SITE-B' === $plugin->settings()['ai_api_key_anthropic'] );

// 1.13.3: with the settings sanitizer registered (as register_setting() does
// on every admin request), update_option() runs it a SECOND time on the
// already-clean row. A site that had NO key, imported a keyed file, then
// clicked Undo must end with no key — the second pass read the cleared ''
// as "keep the stored key" and kept the imported one.
$keyed_before = $GLOBALS['wp_options']['ogm_gpdm_settings'];
$GLOBALS['wp_options']['ogm_gpdm_settings']['ai_api_key_anthropic'] = '';
reset_settings_cache( $plugin );
add_filter( 'sanitize_option_' . OGM_GP_Dark_Mode::OPT_KEY, array( $plugin, 'sanitize_settings' ) );
OGM_GPDM_Transfer::apply( $plugin, $with_keys );
check( 'sanitizer registered: a keyed import lands the file\'s key', 'sk-ant-SITE-A' === $plugin->settings()['ai_api_key_anthropic'] );
OGM_GPDM_Transfer::undo( $plugin );
check( 'sanitizer registered: undo removes a key the site never had', '' === $plugin->settings()['ai_api_key_anthropic'] && 'sk-oa-SITE-B' === $plugin->settings()['ai_api_key_openai'] );
check( 'sanitizer registered: still attached after the import writes', 10 === has_filter( 'sanitize_option_' . OGM_GP_Dark_Mode::OPT_KEY, array( $plugin, 'sanitize_settings' ) ) );
remove_filter( 'sanitize_option_' . OGM_GP_Dark_Mode::OPT_KEY, array( $plugin, 'sanitize_settings' ) );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = $keyed_before;
reset_settings_cache( $plugin );

// Imported CSS is sanitized like any other layer.
$hostile = json_decode( json_encode( $doc ), true );
$hostile['ai_css'] = '.x{color:red}</style><script>alert(1)</script>';
OGM_GPDM_Transfer::apply( $plugin, OGM_GPDM_Transfer::parse( json_encode( $hostile ) ) );
check( 'apply: CSS sanitized (no </style breakout)', false === stripos( OGM_GPDM_AI::ai_css(), '</style' ) );
OGM_GPDM_Transfer::undo( $plugin );

// A site whose Manual CSS was never saved: undo must leave it empty, not keep the import's.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'default_theme' => 'light', 'modules' => array( 'gp-chrome' => 1 ) );
reset_settings_cache( $plugin );
OGM_GPDM_Transfer::apply( $plugin, $import );
check( 'never-saved Manual CSS: the import fills it', false !== strpos( $plugin->custom_css(), '.a-manual' ) );
OGM_GPDM_Transfer::undo( $plugin );
check( 'never-saved Manual CSS: undo empties it again', '' === $plugin->custom_css() );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = $b_before;
reset_settings_cache( $plugin );

// Round trip: export B, import into B → nothing changes.
$self = OGM_GPDM_Transfer::parse( json_encode( OGM_GPDM_Transfer::build_export( $plugin ) ) );
$d2   = OGM_GPDM_Transfer::diff( $plugin, $self );
check( 'round trip: importing a site\'s own export changes nothing', empty( $d2['settings'] ) && empty( $d2['modules'] ) && ! array_filter( array_column( $d2['css'], 3 ) ) && false === $d2['instructions'] );

delete_option( 'ogm_gpdm_ai_models' );
delete_option( OGM_GPDM_Transfer::BACKUP_KEY );
delete_option( OGM_GPDM_AI::INSTRUCTIONS_KEY );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );
delete_option( OGM_GP_Dark_Mode::GEN_KEY );

// ---- 1.13.2: the branded header prints the brand kit's logo as the h1 ----
$hdr = new ReflectionMethod( $plugin, 'render_header' );
if ( PHP_VERSION_ID < 80100 ) {
	$hdr->setAccessible( true ); // A no-op since PHP 8.1, deprecated in 8.5.
}
ob_start();
$hdr->invoke( $plugin );
$hdr_html = (string) ob_get_clean();
check( 'brand header: the h1 is the logo image, named for screen readers', 1 === preg_match( '#<h1 class="ogm-gpdm-logo"><img src="[^"]*assets/img/logo\.svg\?ver=' . preg_quote( OGM_GPDM_VERSION, '#' ) . '" width="260" height="36" alt="GP Dark Mode"></h1>#', $hdr_html ) );
check( 'brand header: tagline and version pill kept, old dashicon mark gone', false !== strpos( $hdr_html, 'by Orchard Grove Media' ) && false !== strpos( $hdr_html, 'v' . OGM_GPDM_VERSION ) && false === strpos( $hdr_html, 'dashicons' ) );
check( 'brand header: the logo file ships, outlined (no text or fonts) and with no external references', is_file( OGM_GPDM_DIR . 'assets/img/logo.svg' ) && 0 === preg_match( '#<text|<image|href=|font-family|<style#', (string) file_get_contents( OGM_GPDM_DIR . 'assets/img/logo.svg' ) ) );

// =====================================================================
// 1.14.0
// =====================================================================
require_once OGM_GPDM_DIR . 'includes/class-ogm-gpdm-css.php';
$snap_options = $GLOBALS['wp_options'];
$printed_gp   = function () use ( $plugin ) {
	reset_settings_cache( $plugin );
	$GLOBALS['inline_css'] = array();
	$plugin->enqueue_front_assets();
	foreach ( $GLOBALS['inline_css'] as $entry ) {
		if ( 'generate-style' === $entry[0] ) {
			return $entry[1];
		}
	}
	return '';
};

// ---- (1) a layer left open is closed off where it ends ----
// The live symptom: one missing brace in the Manual CSS took GeneratePress's
// :root Global Colors (printed after it in the same <style>) with it.
update_option( OGM_GP_Dark_Mode::GEN_KEY, "html[data-theme=\"dark\"] {\n\t--base-3: #121212;\n}\n/* palette note", true );
update_option( OGM_GPDM_AI::AI_CSS_KEY, 'html[data-theme="dark"] .ai-open::after { content: "moon', true );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array(
	'enable_generated'  => 1,
	'enable_ai_css'     => 1,
	'enable_custom_css' => 1,
	'modules'           => array( 'gp-chrome' => 1 ),
	'custom_css'        => "html[data-theme=\"dark\"] .manual-open { color: #fff;\nhtml[data-theme=\"dark\"] .after { color: #eee; }\n",
);
foreach ( array( true, false ) as $minify_on ) {
	$GLOBALS['filter_override'] = array( 'ogm_gpdm_minify_css' => $minify_on );
	$printed  = $printed_gp();
	$label    = $minify_on ? 'minified' : 'unminified';
	$ai_at    = strrpos( substr( $printed, 0, (int) strpos( $printed, '.ai-open' ) ), "\n" );
	$man_at   = strrpos( substr( $printed, 0, (int) strpos( $printed, '.manual-open' ) ), "\n" );
	check( "containment ($label): every layer printed", false !== strpos( $printed, '--base-3' ) && false !== strpos( $printed, '.ai-open' ) && false !== strpos( $printed, '.manual-open' ) );
	check( "containment ($label): the palette's open comment ends before the next layer", false !== $ai_at && '' === OGM_GPDM_CSS::balance( substr( $printed, 0, $ai_at ) )['tail'] );
	check( "containment ($label): the AI layer's open string ends before the Manual CSS", false !== $man_at && $man_at > $ai_at && '' === OGM_GPDM_CSS::balance( substr( $printed, 0, $man_at ) )['tail'] );
	check( "containment ($label): GeneratePress's :root colors printed after stay a rule of their own", null === OGM_GPDM_CSS::balance( $printed . "\n:root{--accent:#1e73be}" )['issue'] );
}
$GLOBALS['filter_override'] = array();
// The framework and modules ship balanced, so they print as they are.
check( 'containment: shipped layers printed untouched', false !== strpos( $printed, OGM_GP_Dark_Mode::framework_css() ) && false !== strpos( $printed, $plugin->modules_css() ) );

// ---- (1) Manual CSS with a problem is saved, with a warning ----
$GLOBALS['settings_errors'] = array();
$bad_manual = "html[data-theme=\"dark\"] .a { color: #fff;\nhtml[data-theme=\"dark\"] .b { color: #eee; }";
$san        = $plugin->sanitize_settings( array( 'custom_css' => $bad_manual ) );
$plugin->sanitize_settings( array( 'custom_css' => $bad_manual ) ); // options.php can run the sanitizer twice on one save.
$warn = $GLOBALS['settings_errors'];
check( 'manual warning: the CSS is saved as typed', $bad_manual === $san['custom_css'] );
check( 'manual warning: one warning, even when the sanitizer runs twice', 1 === count( $warn ) && 'ogm_gpdm_manual_unbalanced' === $warn[0]['code'] && 'warning' === $warn[0]['type'] && OGM_GP_Dark_Mode::OPT_KEY === $warn[0]['setting'] );
check( 'manual warning: says it saved, names the line, and what visitors get', 0 === strpos( $warn[0]['message'], 'Settings saved, but' ) && false !== strpos( $warn[0]['message'], 'the { on line 1 has no matching }' ) && false !== strpos( $warn[0]['message'], 'closed off where the Manual CSS ends' ) );
$GLOBALS['settings_errors'] = array();
$plugin->sanitize_settings( array( 'custom_css' => ".a { color: red; };\n.b { color: blue; }" ) );
check( 'manual warning: the "};" typo is named, without the closing-off sentence', 1 === count( $GLOBALS['settings_errors'] ) && false !== strpos( $GLOBALS['settings_errors'][0]['message'], 'the ; on line 1 is outside any rule' ) && false === strpos( $GLOBALS['settings_errors'][0]['message'], 'closed off' ) );
$GLOBALS['settings_errors'] = array();
$plugin->sanitize_settings( array( 'custom_css' => '.ok { color: red; }' ) );
$plugin->sanitize_settings( array( 'default_theme' => 'dark' ) );
check( 'manual warning: none for whole CSS, or a save without the field', array() === $GLOBALS['settings_errors'] );

// ---- (2) 4-byte characters on a utf8mb3 options table ----
$GLOBALS['utf8mb3'] = true;
$moon_css = "html[data-theme=\"dark\"] .moon::before { content: \"\u{1F319}\"; }";
$row      = $plugin->sanitize_settings( array( 'custom_css' => $moon_css, 'ai_model' => "claude-opus-5-5 \u{1F680}" ) );
check( 'utf8mb3: Manual CSS with an emoji is saved (was: the whole row refused)', true === $plugin->write_settings( $row ) && false !== strpos( $plugin->custom_css(), '.moon' ) );
check( 'utf8mb3: stored as a CSS escape, shown in the Manual box as the emoji', false !== strpos( $plugin->custom_css(), '\\01F319' ) && $moon_css === OGM_GPDM_AI::readable_css( $plugin->custom_css() ) );
check( 'utf8mb3: the Manual box is filled through readable_css()', false !== strpos( (string) file_get_contents( OGM_GPDM_DIR . 'gp-dark-mode.php' ), 'esc_textarea( OGM_GPDM_AI::readable_css( $this->custom_css() ) )' ) );
$GLOBALS['wp_options']['ogm_gpdm_settings']['enable_custom_css'] = 1;
check( 'utf8mb3: the front end prints the escape (the same character to a browser)', false !== strpos( $printed_gp(), 'content: "\\01F319"' ) );
check( 'checked write: a refused settings row is an error, never "saved"', ( function () use ( $plugin, $row ) { $GLOBALS['refuse_option'] = OGM_GP_Dark_Mode::OPT_KEY; $r = $plugin->write_settings( $row ); unset( $GLOBALS['refuse_option'] ); return is_wp_error( $r ) && 'ogm_gpdm_write_failed' === $r->get_error_code(); } )() );
$GLOBALS['wp_options']['ogm_gpdm_settings']['custom_css'] = '';

// The contrast check: emoji in a selector or a sample, and half an emoji
// (the browser cut a long string in the middle of one).
$emoji_check = $browser;
$emoji_check['pages'][0]['failures'][0]['sample']   = "Join \u{1F44D} now";
$emoji_check['pages'][0]['failures'][1]['selector'] = ".menu-\u{1F319} a";
$emoji_json = str_replace( 'Join', 'Cut \\ud83c Join', json_encode( $emoji_check ) );
$esaved     = OGM_GPDM_Audit::save_from_json( $emoji_json );
check( 'utf8mb3: a contrast check with emoji and a cut-off emoji is stored', is_array( $esaved ) && null !== OGM_GPDM_Audit::get() );
check( 'utf8mb3: the cut-off half becomes U+FFFD, emoji become escapes', is_array( $esaved ) && false !== strpos( $esaved['pages'][0]['failures'][0]['sample'], "Cut \u{FFFD} Join &#x1F44D; now" ) && false !== strpos( $esaved['pages'][0]['failures'][1]['selector'], '.menu-\\01F319 a' ) );
$GLOBALS['refuse_option'] = OGM_GPDM_Audit::OPTION;
check( 'checked write: a refused contrast check is an error', is_wp_error( OGM_GPDM_Audit::save_from_json( json_encode( $browser ) ) ) );
unset( $GLOBALS['refuse_option'] );
delete_option( OGM_GPDM_Audit::OPTION );
$audit_js = (string) file_get_contents( OGM_GPDM_DIR . 'assets/admin/gp-dark-mode-audit.js' );
check( 'audit script: long strings cut without splitting an emoji', false !== strpos( $audit_js, 'function cut(' ) && 0 === preg_match( '~\.slice\(\s*0,\s*(?:60|150|200)\s*\)~', $audit_js ) );

// An import file with emoji in every layer and in the instructions.
$emoji_doc = json_decode( json_encode( $doc ), true );
$emoji_doc['manual_css']      = ".m::before { content: \"\u{1F319}\"; }";
$emoji_doc['ai_css']          = ".a::before { content: \"\u{2B50}\u{1F31F}\"; }";
$emoji_doc['generated_css']   = "html[data-theme=\"dark\"] { --x: #000; } /* \u{1F3A8} */";
$emoji_doc['ai_instructions'] = "Keep the \u{1F319} icon";
$emoji_import = OGM_GPDM_Transfer::parse( json_encode( $emoji_doc ) );
$applied      = OGM_GPDM_Transfer::apply( $plugin, $emoji_import );
check( 'utf8mb3: an import with emoji lands every part', true === $applied && false !== strpos( $plugin->custom_css(), '\\01F319' ) && false !== strpos( OGM_GPDM_AI::ai_css(), '\\01F31F' ) && false !== strpos( $plugin->generated_css(), '\\01F3A8' ) && 'Keep the &#x1F319; icon' === get_option( OGM_GPDM_AI::INSTRUCTIONS_KEY ) );
check( 'import undo after an emoji import', true === OGM_GPDM_Transfer::undo( $plugin ) );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::AI_CSS_KEY;
$refused = OGM_GPDM_Transfer::apply( $plugin, $emoji_import );
unset( $GLOBALS['refuse_option'] );
check( 'checked import: a refused part is named, and Undo is offered', is_wp_error( $refused ) && 'ogm_gpdm_import_write_failed' === $refused->get_error_code() && false !== strpos( $refused->get_error_message(), 'AI stylesheet' ) && null !== OGM_GPDM_Transfer::backup() );
check( 'checked import: Undo puts the rest back', true === OGM_GPDM_Transfer::undo( $plugin ) );
$GLOBALS['refuse_option'] = OGM_GPDM_Transfer::BACKUP_KEY;
$no_backup = OGM_GPDM_Transfer::apply( $plugin, $emoji_import );
unset( $GLOBALS['refuse_option'] );
check( 'checked import: without a backup nothing is imported', is_wp_error( $no_backup ) && 'ogm_gpdm_import_backup_failed' === $no_backup->get_error_code() && false === strpos( $plugin->custom_css(), '01F319' ) );
$GLOBALS['utf8mb3'] = false;

// Apply / Restore: every write checked; nothing half-done.
update_option( OGM_GPDM_AI::AI_CSS_KEY, '.current-ai{}', true );
update_option( OGM_GPDM_AI::BACKUP_KEY, array( 'css' => '.older-backup{}', 'created' => '2026-11-01 10:00:00' ), false );
OGM_GPDM_AI::store_pasted_proposal( "```css\nhtml[data-theme=\"dark\"] .new-proposal { color: #fff; }\n```" );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::AI_CSS_KEY;
$r = OGM_GPDM_AI::apply_proposal( $plugin );
unset( $GLOBALS['refuse_option'] );
check( 'apply: a refused stylesheet write is an error; proposal, stylesheet and backup unchanged', is_wp_error( $r ) && null !== OGM_GPDM_AI::proposal() && '.current-ai{}' === OGM_GPDM_AI::ai_css() && '.older-backup{}' === OGM_GPDM_AI::backup()['css'] );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::BACKUP_KEY;
$r = OGM_GPDM_AI::apply_proposal( $plugin );
unset( $GLOBALS['refuse_option'] );
check( 'apply: a refused backup write changes nothing', is_wp_error( $r ) && null !== OGM_GPDM_AI::proposal() && '.current-ai{}' === OGM_GPDM_AI::ai_css() );
check( 'apply: succeeds once the database takes it', true === OGM_GPDM_AI::apply_proposal( $plugin ) && false !== strpos( OGM_GPDM_AI::ai_css(), '.new-proposal' ) && '.current-ai{}' === OGM_GPDM_AI::backup()['css'] );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::BACKUP_KEY;
$r = OGM_GPDM_AI::restore_backup( $plugin );
unset( $GLOBALS['refuse_option'] );
check( 'restore: a refused backup write puts the current stylesheet back', is_wp_error( $r ) && false !== strpos( OGM_GPDM_AI::ai_css(), '.new-proposal' ) && '.current-ai{}' === OGM_GPDM_AI::backup()['css'] );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::AI_CSS_KEY;
$r = OGM_GPDM_AI::restore_backup( $plugin );
unset( $GLOBALS['refuse_option'] );
check( 'restore: a refused stylesheet write changes nothing', is_wp_error( $r ) && false !== strpos( OGM_GPDM_AI::ai_css(), '.new-proposal' ) && '.current-ai{}' === OGM_GPDM_AI::backup()['css'] );
delete_option( OGM_GPDM_AI::BACKUP_KEY );
delete_option( OGM_GPDM_AI::AI_CSS_KEY );

// A background result the database refuses is collected again at the next
// check (twice), not thrown away with the provider's copy.
$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-bg', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'effort' => 'medium', 'checked' => time() - 60, 'job' => array( 'id' => 'msgbatch_9', 'budget' => 32000 ) ) );
$GLOBALS['ai_get'] = array( 'results/msgbatch_9' => $jsonl( array( 'type' => 'succeeded', 'message' => array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => $css_reply ) ) ) ) ), 'batches/msgbatch_9' => $ended );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::PROPOSAL_KEY;
$p1 = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg store retry: a refused result keeps the run and the batch', 'running' === $p1['state'] && false !== strpos( $p1['message'], 'saving it failed' ) && 1 === OGM_GPDM_AI::status()['store_failures'] && null === $find_req( 'batches/msgbatch_9', 'DELETE' ) );
unset( $GLOBALS['refuse_option'] );
$force_check();
$p2 = OGM_GPDM_AI::polled_status( $plugin );
check( 'bg store retry: the next check stores it', 'done' === $p2['state'] && null !== OGM_GPDM_AI::proposal() && false !== strpos( OGM_GPDM_AI::proposal()['css'], '.bg-test' ) && null !== $find_req( 'batches/msgbatch_9', 'DELETE' ) );
$start_bg( array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-bg', 'ai_mode' => 'background' ) );
OGM_GPDM_AI::patch_status( array( 'mode' => 'background', 'phase' => 'submitted', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'effort' => 'medium', 'checked' => time() - 60, 'job' => array( 'id' => 'msgbatch_9', 'budget' => 32000 ) ) );
$GLOBALS['ai_get'] = array( 'results/msgbatch_9' => $jsonl( array( 'type' => 'succeeded', 'message' => array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => $css_reply ) ) ) ) ), 'batches/msgbatch_9' => $ended );
$GLOBALS['refuse_option'] = OGM_GPDM_AI::PROPOSAL_KEY;
OGM_GPDM_AI::polled_status( $plugin );
$force_check();
OGM_GPDM_AI::polled_status( $plugin );
$force_check();
$p3 = OGM_GPDM_AI::polled_status( $plugin );
unset( $GLOBALS['refuse_option'] );
check( 'bg store retry: the third refusal ends the run with the reason', 'error' === $p3['state'] && false !== strpos( $p3['message'], 'database refused' ) && null !== $find_req( 'batches/msgbatch_9', 'DELETE' ) );

// ---- (4) effort by Claude version, and one retry when a model refuses it ----
delete_option( OGM_GPDM_AI::PLAIN_MODELS_KEY );
$GLOBALS['wp_options']['ogm_gpdm_settings'] = array( 'ai_provider' => 'anthropic', 'ai_api_key_anthropic' => 'sk-test', 'ai_model' => 'claude-opus-6', 'ai_effort' => 'high', 'ai_mode' => 'direct' );
reset_settings_cache( $plugin );
check( 'effort summary: a future Claude gets High', 'With the saved settings a review uses claude-opus-6 at Effort High: a reply allowance of 48,000 tokens and a time limit of 11 minutes.' === OGM_GP_Dark_Mode::effort_summary( $plugin->settings() ) );
$ok_reply = array( 'code' => 200, 'body' => json_encode( array( 'stop_reason' => 'end_turn', 'content' => array( array( 'type' => 'text', 'text' => "```css\nhtml[data-theme=\"dark\"] .retry-ok { color: #fff; }\n```" ) ) ) ) );
$GLOBALS['ai_requests']       = array();
$GLOBALS['ai_response_queue'] = array( array( 'code' => 400, 'body' => '{"type":"error","error":{"type":"invalid_request_error","message":"output_config.effort: Extra inputs are not permitted"}}' ), $ok_reply );
$r      = OGM_GPDM_AI::run_review( $plugin );
$first  = json_decode( $GLOBALS['ai_requests'][0]['args']['body'], true );
$second = isset( $GLOBALS['ai_requests'][1] ) ? json_decode( $GLOBALS['ai_requests'][1]['args']['body'], true ) : array();
check( 'effort retry: a 400 naming the parameter is retried once and succeeds', true === $r && 2 === count( $GLOBALS['ai_requests'] ) && false !== strpos( OGM_GPDM_AI::proposal()['css'], '.retry-ok' ) );
check( 'effort retry: first request had effort + fallbacks, the retry neither', 'high' === $first['output_config']['effort'] && 'default' === $first['fallbacks'] && ! isset( $second['output_config'] ) && ! isset( $second['fallbacks'] ) && ! isset( $GLOBALS['ai_requests'][1]['args']['headers']['anthropic-beta'] ) );
check( 'effort retry: the allowance still follows Effort', 48000 === $second['max_tokens'] && 660 === $GLOBALS['ai_requests'][1]['args']['timeout'] );
check( 'effort retry: the model is remembered; the next review sends no effort at all', in_array( 'claude-opus-6', (array) get_option( OGM_GPDM_AI::PLAIN_MODELS_KEY, array() ), true ) && ! OGM_GPDM_AI::sends_effort_params( 'claude-opus-6' ) && ( function () use ( $plugin, $ok_reply ) { $GLOBALS['ai_requests'] = array(); $GLOBALS['ai_response'] = $ok_reply; OGM_GPDM_AI::run_review( $plugin ); $b = json_decode( $GLOBALS['ai_requests'][0]['args']['body'], true ); return 1 === count( $GLOBALS['ai_requests'] ) && ! isset( $b['output_config'] ); } )() );
check( 'effort summary: says the model refused Effort', false !== strpos( OGM_GP_Dark_Mode::effort_summary( $plugin->settings() ), 'refused the Effort setting once, so none is sent' ) );
$GLOBALS['ai_requests']       = array();
$GLOBALS['ai_response_queue'] = array( array( 'code' => 400, 'body' => '{"error":{"message":"output_config: not permitted"}}' ), $ok_reply );
$r = OGM_GPDM_AI::run_review( $plugin );
check( 'effort retry: never loops (a plain model\'s 400 is just an error)', is_wp_error( $r ) && 1 === count( $GLOBALS['ai_requests'] ) );
delete_option( OGM_GPDM_AI::PLAIN_MODELS_KEY );
$GLOBALS['ai_requests']       = array();
$GLOBALS['ai_response_queue'] = array( array( 'code' => 400, 'body' => '{"error":{"message":"max_tokens: 48000 > 32000, the maximum allowed"}}' ), $ok_reply );
$r = OGM_GPDM_AI::run_review( $plugin );
check( 'effort retry: other 400s are not retried', is_wp_error( $r ) && 1 === count( $GLOBALS['ai_requests'] ) && false === get_option( OGM_GPDM_AI::PLAIN_MODELS_KEY ) );
$GLOBALS['ai_response_queue'] = array();
// A batch refused for the parameter: remembered, and the owner told to run again.
$polled = $run_ended( array( 'type' => 'errored', 'error' => array( 'type' => 'error', 'error' => array( 'type' => 'invalid_request_error', 'message' => 'output_config.effort: Extra inputs are not permitted' ) ) ) );
check( 'effort batch: refused for effort → remembered, "run it again"', 'error' === $polled['state'] && false !== strpos( $polled['message'], 'Run the review again' ) && ! OGM_GPDM_AI::sends_effort_params( 'claude-opus-5-5' ) );
delete_option( OGM_GPDM_AI::PLAIN_MODELS_KEY );
check( 'effort summary: a model with no Effort', 'With the saved settings a review uses gpt-4o, which takes no Effort setting: a reply allowance of 16,000 tokens and a time limit of 4 minutes.' === OGM_GP_Dark_Mode::effort_summary( array( 'ai_provider' => 'openai', 'ai_model' => 'gpt-4o', 'ai_effort' => 'high' ) ) );
check( 'effort summary: the provider default model when none is saved', 0 === strpos( OGM_GP_Dark_Mode::effort_summary( array( 'ai_provider' => 'anthropic', 'ai_model' => '' ) ), 'With the saved settings a review uses claude-opus-5-5 at Effort Medium' ) );
delete_option( OGM_GPDM_AI::PROPOSAL_KEY );
OGM_GPDM_AI::set_status( 'idle' );

// ---- (3) the installed version, and a notice of what visitors see differently ----
$notice_ids = function () { $n = get_option( OGM_GP_Dark_Mode::NOTICE_KEY, null ); return is_array( $n ) ? $n['items'] : null; };
$GLOBALS['wp_options']['generate_settings'] = array( 'global_colors' => array( array( 'slug' => 'base-3', 'color' => '#ffffff' ) ), 'header_background_color' => 'var(--base-3)' );
unset( $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ], $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::VERSION_KEY ], $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::NOTICE_KEY ] );
OGM_GP_Dark_Mode::activate();
$plugin->maybe_upgrade();
check( 'version: a fresh install records it, with no notice', OGM_GPDM_VERSION === get_option( OGM_GP_Dark_Mode::VERSION_KEY ) && null === $notice_ids() && '' === $plugin->upgrade_notice_html() );
unset( $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ], $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::VERSION_KEY ] );
$plugin->maybe_upgrade();
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = array( 'modules' => array( 'gp-chrome' => 1 ), 'enable_ai_css' => 1, 'custom_css' => '' );
$plugin->maybe_upgrade();
check( 'version: no settings row (a new sub-site) — recorded quietly; a first save is no "update"', OGM_GPDM_VERSION === get_option( OGM_GP_Dark_Mode::VERSION_KEY ) && null === $notice_ids() );

// Updated from before 1.14.0: the version is unknown.
$pre114 = array( 'default_theme' => 'light', 'accent_nav' => 0, 'modules' => array( 'gp-chrome' => 1 ), 'enable_ai_css' => 1, 'custom_css' => '.mine{}' );
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = $pre114;
unset( $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::VERSION_KEY ] );
reset_settings_cache( $plugin );
$plugin->maybe_upgrade();
$n    = get_option( OGM_GP_Dark_Mode::NOTICE_KEY );
$html = $plugin->upgrade_notice_html();
check( 'notice: an update from an unknown version lists every change', is_array( $n ) && '' === $n['from'] && array( 'menu', 'surfaces', 'theme-accent', 'fields' ) === $n['items'] && OGM_GPDM_VERSION === get_option( OGM_GP_Dark_Mode::VERSION_KEY ) );
check( 'notice: no setting is changed', $pre114 === $GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] );
check( 'notice: says the old version is unknown, shows what applies here', false !== strpos( $html, 'can’t tell what this site ran before' ) && false !== strpos( $html, 'menu bar is no longer filled' ) && false !== strpos( $html, 'GeneratePress areas that are light' ) && false !== strpos( $html, 'grey border' ) && false === strpos( $html, 'applies again in light mode' ) );
check( 'notice: one-click way back for the menu, nonced, plus cache advice and Dismiss', false !== strpos( $html, 'Keep the accent-colored menu' ) && false !== strpos( $html, 'admin-post.php?action=ogm_gpdm_keep_accent_nav&amp;_wpnonce=' ) && false !== strpos( $html, 'None of your settings were changed' ) && false !== strpos( $html, 'purge it' ) && false !== strpos( $html, 'action=ogm_gpdm_dismiss_upgrade' ) );
$plugin->maybe_upgrade();
check( 'notice: idempotent', $n === get_option( OGM_GP_Dark_Mode::NOTICE_KEY ) );
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ]['accent_nav'] = 1;
reset_settings_cache( $plugin );
check( 'notice: with the accent menu on, the menu line goes', false === strpos( $plugin->upgrade_notice_html(), 'Keep the accent-colored menu' ) && false !== strpos( $plugin->upgrade_notice_html(), 'grey border' ) );
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = array_merge( $pre114, array( 'modules' => array( 'gp-chrome' => 0 ) ) );
reset_settings_cache( $plugin );
check( 'notice: with the GeneratePress module off, the menu and surface lines go', false === strpos( $plugin->upgrade_notice_html(), 'menu bar' ) && false === strpos( $plugin->upgrade_notice_html(), 'GeneratePress areas' ) );
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = $pre114;
reset_settings_cache( $plugin );
// "Keep the accent-colored menu": the setting through write_settings, then the line drops.
$drop = new ReflectionMethod( OGM_GP_Dark_Mode::class, 'drop_notice_item' );
if ( PHP_VERSION_ID < 80100 ) {
	$drop->setAccessible( true );
}
$keep_row               = get_option( OGM_GP_Dark_Mode::OPT_KEY );
$keep_row['accent_nav'] = 1;
check( 'keep accent menu: the setting is written', true === $plugin->write_settings( $keep_row ) && 1 === $plugin->settings()['accent_nav'] );
$drop->invoke( null, 'menu' );
check( 'keep accent menu: its line leaves the notice, the rest stay', array( 'surfaces', 'theme-accent', 'fields' ) === $notice_ids() );
foreach ( array( 'surfaces', 'theme-accent', 'fields' ) as $id ) {
	$drop->invoke( null, $id );
}
check( 'notice: gone once every line is dropped', null === $notice_ids() );

// Updated from a recorded version: only what changed since.
$GLOBALS['wp_options'][ OGM_GP_Dark_Mode::OPT_KEY ] = $pre114;
reset_settings_cache( $plugin );
update_option( OGM_GP_Dark_Mode::VERSION_KEY, '1.11.5' );
$plugin->maybe_upgrade();
$n = get_option( OGM_GP_Dark_Mode::NOTICE_KEY );
check( 'notice: from 1.11.5, only the 1.12.x changes', is_array( $n ) && '1.11.5' === $n['from'] && array( 'theme-accent', 'fields' ) === $n['items'] );
check( 'notice: names both versions', false !== strpos( $plugin->upgrade_notice_html(), 'updated from 1.11.5 to ' . OGM_GPDM_VERSION ) );
update_option( OGM_GP_Dark_Mode::VERSION_KEY, '1.10.0' );
$plugin->maybe_upgrade();
$n = get_option( OGM_GP_Dark_Mode::NOTICE_KEY );
check( 'notice: a second update while one shows merges, keeping the older start', '1.11.5' === $n['from'] && array( 'theme-accent', 'fields', 'menu', 'surfaces' ) === $n['items'] );
delete_option( OGM_GP_Dark_Mode::NOTICE_KEY );
update_option( OGM_GP_Dark_Mode::VERSION_KEY, '1.12.2' );
$plugin->maybe_upgrade();
check( 'notice: none when nothing visible changed since the recorded version', null === $notice_ids() && OGM_GPDM_VERSION === get_option( OGM_GP_Dark_Mode::VERSION_KEY ) );
update_option( OGM_GP_Dark_Mode::VERSION_KEY, '99.0.0' );
$plugin->maybe_upgrade();
check( 'notice: none after a downgrade', null === $notice_ids() && OGM_GPDM_VERSION === get_option( OGM_GP_Dark_Mode::VERSION_KEY ) );
update_option( OGM_GP_Dark_Mode::NOTICE_KEY, array( 'from' => '', 'items' => array( 'menu' ) ) );
update_option( OGM_GPDM_AI::PLAIN_MODELS_KEY, array( 'claude-x' ) );
update_option( OGM_GP_Dark_Mode::VERSION_KEY, '1.10.0' );
OGM_GP_Dark_Mode::reset_all();
check( 'cleanup: Reset clears the notice and remembered models, and starts as a fresh install', null === $notice_ids() && false === get_option( OGM_GPDM_AI::PLAIN_MODELS_KEY ) && OGM_GPDM_VERSION === get_option( OGM_GP_Dark_Mode::VERSION_KEY ) );
$uninstall = (string) file_get_contents( OGM_GPDM_DIR . 'uninstall.php' );
check( 'cleanup: uninstall removes the new options', false !== strpos( $uninstall, "'ogm_gpdm_version'" ) && false !== strpos( $uninstall, "'ogm_gpdm_upgrade_notice'" ) && false !== strpos( $uninstall, "'ogm_gpdm_ai_plain_models'" ) );
foreach ( OGM_GP_Dark_Mode::visible_changes() as $id => $c ) {
	check( "visible change '$id': a released version, wording and a known condition", version_compare( $c['version'], OGM_GPDM_VERSION, '<=' ) && '' !== $c['text'] && in_array( $c['applies'], array( 'always', 'plain-menu', 'gp-chrome', 'not-gp' ), true ) );
}

// ---- 1.15.0: reader text size buttons ----
$ts_snap = $GLOBALS['wp_options'];
$ts_page = function ( array $settings, $singular, $front = false ) use ( $plugin ) {
	$GLOBALS['wp_options']['ogm_gpdm_settings'] = $settings;
	$GLOBALS['is_singular']                     = $singular;
	$GLOBALS['is_front_page']                   = $front;
	reset_settings_cache( $plugin );
	$GLOBALS['inline_css']       = array();
	$GLOBALS['scripts_enqueued'] = array();
	$plugin->enqueue_front_assets();
	ob_start();
	$plugin->print_head_script();
	$head = ob_get_clean();
	ob_start();
	$plugin->render_menu_bar_text_size();
	$bar = ob_get_clean();
	return array(
		'css'  => implode( "\n", array_map( function ( $e ) { return $e[1]; }, $GLOBALS['inline_css'] ) ),
		'head' => $head,
		'bar'  => $bar,
		'js'   => in_array( 'gp-dark-mode-toggle', $GLOBALS['scripts_enqueued'], true ),
	);
};
$ts_base = array( 'default_theme' => 'light', 'show_toggle' => 0, 'enable_custom_css' => 1, 'custom_css' => '.ts-manual { color: red; }' );
$ts_on   = array_merge( $ts_base, array( 'text_size' => 1 ) );

check( 'text size: off by default', 0 === OGM_GP_Dark_Mode::defaults()['text_size'] );
check( 'text size: saved as 0 or 1', 1 === $plugin->sanitize_settings( array( 'text_size' => 'yes' ) )['text_size'] && 0 === $plugin->sanitize_settings( array() )['text_size'] );

$off = $ts_page( $ts_base, true );
check( 'text size off: no stylesheet, no head code, no buttons, no script', false === strpos( $off['css'], 'data-text-size' ) && false === strpos( $off['css'], 'gpdm-text-size' ) && false === strpos( $off['head'], 'text-size' ) && '' === $off['bar'] && ! $off['js'] );
check( 'text size off: the shortcode prints nothing', '' === $plugin->shortcode_text_size() );

$on = $ts_page( $ts_on, true );
$ts_raw = OGM_GP_Dark_Mode::text_size_css();
check( 'text size on: the stylesheet prints', false !== strpos( $on['css'], ':root[data-text-size="large"]' ) && false !== strpos( $on['css'], '.gpdm-text-size' ) );
$ts_without = str_replace( array( "\n" . OGM_GPDM_CSS::minify( $ts_raw ), "\n" . $ts_raw ), '', $on['css'] );
check( 'text size on: it only adds its own stylesheet (everything else prints as before)', $ts_without !== $on['css'] && $ts_without === $off['css'] );
check( 'text size on: printed straight after the framework, before the site\'s layers', strpos( $on['css'], '--gpdm-text-scale' ) < strpos( $on['css'], '.ts-manual' ) );
check( 'text size on: the head script applies the saved size (localStorage, then cookie) before paint', false !== strpos( $on['head'], "localStorage.getItem('text-size')" ) && false !== strpos( $on['head'], "getCookie('text-size')" ) && false !== strpos( $on['head'], "d.setAttribute('data-text-size', size)" ) && false !== strpos( $on['head'], "size === 'large' || size === 'larger'" ) );
check( 'text size on: the head script still parses its config and sets the theme', false !== strpos( $on['head'], "d.setAttribute('data-theme', theme)" ) && substr_count( $on['head'], '<script' ) === 1 );
check( 'text size on: the script loads for the buttons with the dark-mode toggle hidden', $on['js'] );

// The buttons.
$bar = $on['bar'];
check( 'buttons: a labelled group of three toggle buttons', 1 === substr_count( $bar, 'role="group" aria-label="Text size"' ) && 3 === substr_count( $bar, '<button type="button" class="gpdm-ts-btn"' ) && 3 === substr_count( $bar, 'aria-pressed=' ) );
check( 'buttons: Normal, Large and Larger, Normal pressed until the script reads the reader\'s choice', false !== strpos( $bar, 'data-gpdm-size="normal" aria-pressed="true" aria-label="Normal text"' ) && false !== strpos( $bar, 'data-gpdm-size="large" aria-pressed="false" aria-label="Large text"' ) && false !== strpos( $bar, 'data-gpdm-size="larger" aria-pressed="false" aria-label="Larger text"' ) );
check( 'buttons: inline SVG glyphs growing in size, no text in a site font', 3 === substr_count( $bar, '<svg viewBox="0 0 16 16"' ) && false !== strpos( $bar, 'width="12" height="12"' ) && false !== strpos( $bar, 'width="15" height="15"' ) && false !== strpos( $bar, 'width="18" height="18"' ) && '' === trim( strip_tags( $bar ) ) && 3 === substr_count( $bar, 'aria-hidden="true" focusable="false"' ) );
check( 'buttons: no ids (GeneratePress prints the menu bar twice)', false === strpos( $bar, ' id=' ) );
$ts_prio = null;
$tg_prio = null;
foreach ( $GLOBALS['actions'] as $hooked ) {
	if ( 'generate_menu_bar_items' === $hooked[0] && is_array( $hooked[1] ) ) {
		if ( 'render_menu_bar_text_size' === $hooked[1][1] ) {
			$ts_prio = $hooked[2];
		} elseif ( 'render_menu_bar_toggle' === $hooked[1][1] ) {
			$tg_prio = $hooked[2];
		}
	}
}
check( 'buttons: in the menu bar just before the dark-mode toggle', null !== $ts_prio && null !== $tg_prio && $ts_prio < $tg_prio );

$archive = $ts_page( $ts_on, false );
check( 'buttons: not on archives (no post text there); the stylesheet still prints for shortcodes', '' === $archive['bar'] && ! $archive['js'] && false !== strpos( $archive['css'], '.gpdm-text-size' ) );
$front = $ts_page( $ts_on, true, true );
check( 'buttons: not on the front page', '' === $front['bar'] );
$GLOBALS['filter_override'] = array( 'ogm_gpdm_show_text_size' => true );
$forced = $ts_page( $ts_on, false );
$GLOBALS['filter_override'] = array();
check( 'buttons: a filter can show them on any page', '' !== $forced['bar'] && $forced['js'] );
$with_toggle = $ts_page( array_merge( $ts_on, array( 'show_toggle' => 1 ) ), false );
check( 'buttons: the script still loads for the toggle on pages without the buttons', $with_toggle['js'] );

$ts_page( $ts_on, false );
$GLOBALS['scripts_enqueued'] = array();
$sc = $plugin->shortcode_text_size();
check( 'shortcode: [gp_text_size] prints the buttons anywhere and loads their script', false !== strpos( $sc, 'class="gpdm-text-size"' ) && in_array( 'gp-dark-mode-toggle', $GLOBALS['scripts_enqueued'], true ) );
$GLOBALS['scripts_enqueued'] = array();
check( 'shortcode: [gp_dark_mode_toggle] still prints the toggle and loads the script', false !== strpos( $plugin->shortcode_toggle(), 'class="dm-toggle"' ) && in_array( 'gp-dark-mode-toggle', $GLOBALS['scripts_enqueued'], true ) );

$GLOBALS['no_gp_style'] = true;
$plain = $ts_page( $ts_on, true );
$GLOBALS['no_gp_style'] = false;
check( 'text size on, not GeneratePress: the stylesheet prints after the framework file', false !== strpos( $plain['css'], ':root[data-text-size="larger"]' ) && 'gp-dark-mode-core' === $GLOBALS['inline_css'][0][0] );

// Export / import.
$GLOBALS['wp_options']['ogm_gpdm_settings'] = $ts_on;
reset_settings_cache( $plugin );
$ts_doc = OGM_GPDM_Transfer::build_export( $plugin );
check( 'transfer: exported', 1 === $ts_doc['settings']['text_size'] );
$ts_old = $ts_doc;
unset( $ts_old['settings']['text_size'] );
$ts_old['version'] = '1.14.0';
OGM_GPDM_Transfer::apply( $plugin, OGM_GPDM_Transfer::parse( json_encode( $ts_old ) ) );
reset_settings_cache( $plugin );
check( 'transfer: a file from before 1.15.0 keeps this site\'s choice', 1 === $plugin->settings()['text_size'] );
$ts_none = $ts_doc;
$ts_none['settings']['text_size'] = 0;
$ts_diff = OGM_GPDM_Transfer::diff( $plugin, OGM_GPDM_Transfer::parse( json_encode( $ts_none ) ) );
check( 'transfer: the preview names the change', in_array( array( 'Text size buttons', 'On', 'Off' ), $ts_diff['settings'], true ) );
OGM_GPDM_Transfer::apply( $plugin, OGM_GPDM_Transfer::parse( json_encode( $ts_none ) ) );
reset_settings_cache( $plugin );
check( 'transfer: applied', 0 === $plugin->settings()['text_size'] );

// The Settings tab row and the sidebar line.
if ( ! function_exists( 'checked' ) ) { function checked( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? " checked='checked'" : ''; if ( $echo ) { echo $r; } return $r; } }
if ( ! function_exists( 'selected' ) ) { function selected( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? " selected='selected'" : ''; if ( $echo ) { echo $r; } return $r; } }
if ( ! function_exists( 'human_time_diff' ) ) { function human_time_diff( $a, $b = 0 ) { return '1 min'; } }
if ( ! function_exists( 'is_multisite' ) ) { function is_multisite() { return false; } }
$ts_render = function ( $method, array $settings ) use ( $plugin ) {
	$GLOBALS['wp_options']['ogm_gpdm_settings'] = $settings;
	reset_settings_cache( $plugin );
	$m = new ReflectionMethod( $plugin, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}
	ob_start();
	try {
		$m->invoke( $plugin, $plugin->settings() );
	} catch ( Throwable $e ) {
		echo 'RENDER ERROR: ' . $e->getMessage();
	}
	return (string) ob_get_clean();
};
$tab_on  = $ts_render( 'render_tab_settings', $ts_on );
$tab_off = $ts_render( 'render_tab_settings', $ts_base );
check( 'settings tab: renders to the end with the new row', false === strpos( $tab_on, 'RENDER ERROR' ) && false === strpos( $tab_off, 'RENDER ERROR' ) && false !== strpos( $tab_on, '>Text size buttons</th>' ) );
check( 'settings tab: the checkbox saves into the settings and shows its state', false !== strpos( $tab_on, 'name="ogm_gpdm_settings[text_size]" value="1"  checked=\'checked\'' ) && false !== strpos( $tab_off, 'name="ogm_gpdm_settings[text_size]" value="1"  />' ) );
check( 'settings tab: says what grows, what doesn\'t, and the shortcode', false !== strpos( $tab_on, 'Large (115%) and Larger (130%)' ) && false !== strpos( $tab_on, 'headings, images, embeds and ads keep their size' ) && false !== strpos( $tab_on, '<code>[gp_text_size]</code>' ) );
$side_on  = $ts_render( 'render_sidebar', $ts_on );
$side_off = $ts_render( 'render_sidebar', $ts_base );
check( 'sidebar: Text size buttons On / Off', false !== strpos( $side_on, '<span class="ogm-gpdm-dot is-on"></span><span class="label">Text size buttons</span><span class="value">On</span>' ) && false !== strpos( $side_off, '<span class="label">Text size buttons</span><span class="value">Off</span>' ) );

$GLOBALS['wp_options']   = $ts_snap;
$GLOBALS['is_singular']  = false;
$GLOBALS['is_front_page'] = false;
reset_settings_cache( $plugin );

// ---- golden output: what visitors get, frozen for two sites ----
// A failure here means the printed CSS changed. If visitors will see the
// difference, add it to OGM_GP_Dark_Mode::visible_changes(); then refresh
// the fixtures with: UPDATE_GOLDEN=1 php tests/smoke.php
require_once __DIR__ . '/golden-scenarios.php';
foreach ( array_keys( gpdm_golden_scenarios() ) as $gname ) {
	$gfile = __DIR__ . '/fixtures/golden-' . $gname . '.css';
	$gnow  = gpdm_golden_css( $plugin, $gname );
	if ( getenv( 'UPDATE_GOLDEN' ) ) {
		file_put_contents( $gfile, $gnow );
		echo "(golden-$gname.css updated)\n";
	}
	$gwas = is_file( $gfile ) ? (string) file_get_contents( $gfile ) : '';
	check( "golden ($gname): printed CSS unchanged — if it changed on purpose, add a visible_changes() entry, then UPDATE_GOLDEN=1", '' !== $gwas && $gwas === $gnow );
}

$GLOBALS['wp_options'] = $snap_options;
reset_settings_cache( $plugin );

echo "\n$pass passed, $fail failed\n";
echo 'Sample bundle: ' . strlen( $md ) . " bytes -> sample-bundle.md\n";
exit( $fail > 0 ? 1 : 0 );
