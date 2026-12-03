<?php
/**
 * GP Dark Mode — a post page with the reader text size buttons on (1.15.0).
 *
 * Served by tests/browser.php through PHP's built-in server (tests/ never
 * ships) and loaded in frames by harness.html. The plugin itself prints the
 * head script, the inline stylesheet (through enqueue_front_assets(), as on
 * GeneratePress) and the buttons; the theme's rules print after them, as on
 * a real site, and copy the post-text rules of the busiest site running the
 * plugin: the size on the post container, headings in px, ad slots in divs.
 *
 * Query: ls=<value> seeds localStorage['text-size'], cookie=<value> seeds the
 * cookie (both cleared first: a returning reader); nols=1 makes localStorage
 * refuse writes before the toggle script loads.
 */
define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['gpdm_fixture_inline'] = array();
function plugin_dir_path( $f ) { return rtrim( dirname( $f ), '/' ) . '/'; }
function plugin_dir_url( $f ) { return '/'; }
function plugin_basename( $f ) { return 'gp-dark-mode/gp-dark-mode.php'; }
function register_activation_hook( ...$a ) {}
function register_deactivation_hook( ...$a ) {}
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function apply_filters( $tag, $value ) { return $value; }
function __( $t, $d = null ) { return $t; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr__( $t, $d = null ) { return esc_attr( $t ); }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function get_option( $k, $d = false ) {
	if ( 'ogm_gpdm_settings' === $k ) {
		return array(
			'default_theme'     => 'light',
			'show_toggle'       => 1,
			'text_size'         => 1,
			'enable_ai_css'     => 0,
			'enable_custom_css' => 0,
			'enable_generated'  => 0,
			'modules'           => array(),
		);
	}
	return $d;
}
function is_singular() { return true; }
function is_front_page() { return false; }
function wp_style_is( $h, $s = 'enqueued' ) { return 'generate-style' === $h; }
function wp_add_inline_style( $h, $css ) { $GLOBALS['gpdm_fixture_inline'][] = $css; }
function wp_enqueue_style( ...$a ) {}
function wp_register_script( ...$a ) {}
function wp_enqueue_script( ...$a ) {}

require dirname( __DIR__, 3 ) . '/gp-dark-mode.php';
$plugin = OGM_GP_Dark_Mode::instance();
$plugin->enqueue_front_assets();
$sizes = $plugin->text_size_markup();
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>text size fixture</title>
<script>
// A returning reader: what an earlier visit left behind.
(function () {
	var q = new URLSearchParams(location.search);
	try { localStorage.removeItem('text-size'); } catch (e) {}
	document.cookie = 'text-size=; path=/; max-age=0';
	if (q.get('ls')) { localStorage.setItem('text-size', q.get('ls')); }
	if (q.get('cookie')) { document.cookie = 'text-size=' + q.get('cookie') + '; path=/'; }
})();
</script>
<?php $plugin->print_head_script(); ?>
<script>window.gpdmBeforeBody = document.documentElement.getAttribute('data-text-size');</script>
<style id="generate-style-inline-css"><?php echo implode( "\n", $GLOBALS['gpdm_fixture_inline'] ); // phpcs:ignore -- the plugin's own escaped output. ?></style>
<style id="theme-css">
/* Printed after the plugin, like GeneratePress's dynamic CSS and a child theme. */
body { margin: 0; font-family: Arial, sans-serif; font-size: 17px; line-height: 1.5; }
body.single .entry-content { font-size: 18px; }
body.single .entry-content > p { font-size: 18px; }
body.single h3 { font-size: 24px; }
.code-block { font-size: 14px; }
.main-navigation { background: #1e3a8a; }
.main-navigation .menu-bar-items { display: flex; align-items: center; color: #ffffff; }
button { color: #ffffff; background-color: #1e73be; padding: 10px 20px; }
button:hover, button:focus { color: #ffffff; background-color: #222222; }
</style>
</head>
<body class="single">
<nav class="main-navigation"><div class="menu-bar-items" id="bar"><?php echo $sizes . $plugin->toggle_markup(); // phpcs:ignore ?></div></nav>
<div class="mobile-menu-control-wrapper" style="display:none"><div class="menu-bar-items" id="bar2"><?php echo $sizes; // phpcs:ignore ?></div></div>
<article><div class="inside-article">
<h1 class="entry-title">A post</h1>
<div class="entry-content">
<div class="speaker-mute" id="share"><ul><li id="share-li">Share</li></ul></div>
<p id="p1">The first paragraph of the post.</p>
<h3 id="h3">A heading</h3>
<ul id="ul1"><li id="li1">A list item</li></ul>
<blockquote id="bq"><p id="bqp">A quotation.</p></blockquote>
<div class="code-block" id="ad"><span id="ad-text">Advertisement</span></div>
<p id="p-img"><img id="img" width="300" height="100" alt="" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='300' height='100'/%3E"></p>
<figure class="wp-block-image" id="fig"><img id="img2" width="200" height="50" alt="" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='50'/%3E"><figcaption id="cap">A caption</figcaption></figure>
<table id="tbl"><tr><td id="td">A cell</td></tr></table>
<div class="wp-block-group"><p id="nested">A paragraph inside a block group</p></div>
</div>
</div></article>
<script>
if (new URLSearchParams(location.search).get('nols')) {
	Storage.prototype.setItem = function () { throw new Error('blocked'); };
}
</script>
<script src="/assets/js/dark-mode-toggle.js"></script>
</body></html>
