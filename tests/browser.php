<?php
/**
 * GP Dark Mode — the contrast-check engine in a real browser (1.13.0).
 *
 * Serves the plugin folder with PHP's built-in server, opens
 * tests/fixtures/audit/harness.html in headless Chrome, and checks what
 * assets/admin/gp-dark-mode-audit.js measured on tests/fixtures/audit/fields.html
 * and (1.13.1) gp-outside.html, which loads the real framework stylesheet.
 * Since 1.15.0 it also opens tests/fixtures/text-size/harness.html: the
 * reader text size buttons on a post page.
 *
 * Optional: prints "(skipped: …)" and exits 0 when no Chrome/Chromium is
 * found. Set CHROME=/path/to/chrome to choose one.
 */

$pass = 0;
$fail = 0;
function check( $label, $cond, $detail = "" ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "PASS: $label\n"; } else { $fail++; echo "FAIL: $label" . ( "" !== $detail ? " — $detail" : "" ) . "\n"; }
}

function find_chrome() {
	$env = getenv( 'CHROME' );
	if ( $env && is_executable( $env ) ) {
		return $env;
	}
	foreach ( array( '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Chromium.app/Contents/MacOS/Chromium' ) as $mac ) {
		if ( is_executable( $mac ) ) {
			return $mac;
		}
	}
	foreach ( array( 'google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser' ) as $bin ) {
		$path = trim( (string) shell_exec( 'command -v ' . escapeshellarg( $bin ) . ' 2>/dev/null' ) );
		if ( '' !== $path ) {
			return $path;
		}
	}
	return '';
}

$chrome = find_chrome();
if ( '' === $chrome ) {
	echo "(skipped: no Chrome or Chromium found — set CHROME=/path/to/chrome to run the browser check)\n";
	exit( 0 );
}

// A free port, then the built-in server on it.
$probe = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );
if ( ! $probe ) {
	echo "(skipped: no free local port: $errstr)\n";
	exit( 0 );
}
$port = (int) substr( strrchr( stream_socket_get_name( $probe, false ), ':' ), 1 );
fclose( $probe );

$root   = dirname( __DIR__ );
$server = proc_open(
	array( PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root ),
	array( 0 => array( 'pipe', 'r' ), 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ),
	$pipes
);
for ( $i = 0; $i < 50 && ! @fsockopen( '127.0.0.1', $port ); $i++ ) {
	usleep( 100000 );
}

$profile = sys_get_temp_dir() . '/gpdm-browser-test-' . getmypid();
$cmd     = escapeshellarg( $chrome ) . ' --headless=new --disable-gpu --no-first-run --no-default-browser-check'
	. ' --user-data-dir=' . escapeshellarg( $profile )
	. ' --virtual-time-budget=15000 --dump-dom '
	. escapeshellarg( 'http://127.0.0.1:' . $port . '/tests/fixtures/audit/harness.html' ) . ' 2>/dev/null';
$dom = (string) shell_exec( $cmd );

// 1.14.0: broken layers closed off by OGM_GPDM_CSS::close_open(), read by a
// real CSS parser (tests/fixtures/balance/containment.php).
$cmd_balance = str_replace( 'tests/fixtures/audit/harness.html', 'tests/fixtures/balance/containment.php', $cmd );
$dom_balance = (string) shell_exec( $cmd_balance );

// 1.15.0: the reader text size buttons on a post page
// (tests/fixtures/text-size/harness.html loads page.php once per scenario).
$cmd_size = str_replace( 'tests/fixtures/audit/harness.html', 'tests/fixtures/text-size/harness.html', $cmd );
$dom_size = (string) shell_exec( $cmd_size );

proc_terminate( $server );
proc_close( $server );
exec( 'rm -rf ' . escapeshellarg( $profile ) );

$out = preg_match( '~<pre id="out">(.*?)</pre>~s', $dom, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
check( 'harness: the check finished', 0 === strpos( $out, 'RESULT ' ) );
$result = json_decode( (string) substr( $out, 7 ), true );
$page   = is_array( $result ) && isset( $result['pages'][0] ) ? $result['pages'][0] : array();
check( 'harness: the fixture page rendered', ! empty( $page['ok'] ) );

$rows = array();
foreach ( isset( $page['fields'] ) ? $page['fields'] : array() as $f ) {
	$rows[ $f['selector'] . ( 'focus' === $f['state'] ? ':focus' : '' ) ] = $f;
}
$near = function ( $a, $b ) {
	return abs( (float) $a - (float) $b ) < 0.02;
};

check( 'fields: counts (10 bordered fields; submit, checkbox, hidden and borderless skipped)', isset( $page['fields_checked'] ) && 10 === $page['fields_checked'] );
check( 'fields: 5 dark-mode failures, 1 in light mode', isset( $page['field_total'] ) && 5 === $page['field_total'] && 1 === $page['field_light_total'] );
check( 'fields: exactly the failing fields are listed', array( '#both-modes', '#divider-field', '#focus-bad:focus', '#translucent', '#value-field' ) === ( function ( $k ) { sort( $k ); return $k; } )( array_keys( $rows ) ) );

$d = isset( $rows['#divider-field'] ) ? $rows['#divider-field'] : array();
check( 'divider-colored border: 1.38:1 on the field, 1.54:1 on the page', $d && '#333340' === $d['border'] && '#1b1b20' === $d['field'] && '#0f0f12' === $d['bg'] && $near( $d['ratio_field'], 1.38 ) && $near( $d['ratio_bg'], 1.54 ) && $near( $d['ratio'], 1.38 ) );
check( 'divider-colored border: dark-mode only, sample from the placeholder', $d && false === $d['also_light'] && 'Your email' === $d['sample'] && 'normal' === $d['state'] );

$fo = isset( $rows['#focus-bad:focus'] ) ? $rows['#focus-bad:focus'] : array();
check( 'focus: a field that passes at rest but fails on focus is listed as focus only', $fo && '#2a2a30' === $fo['border'] && 'Search' === $fo['sample'] && ! isset( $rows['#focus-bad'] ) );

$b = isset( $rows['#both-modes'] ) ? $rows['#both-modes'] : array();
check( 'both modes: marked as failing in light mode too', $b && true === $b['also_light'] && 'message' === $b['sample'] );

$t = isset( $rows['#translucent'] ) ? $rows['#translucent'] : array();
check( 'translucent border: composited over the field, not reported as white', $t && '#ffffff' !== $t['border'] && $near( $t['ratio_field'], 1.43 ) );

$v = isset( $rows['#value-field'] ) ? $rows['#value-field'] : array();
check( 'privacy: the sample is the field name, never what is typed in it', $v && 'token' === $v['sample'] && false === strpos( $out, 'private-value-xyz' ) && false === strpos( $out, 'hidden-value' ) );

check( 'passes: strong border, strong bottom border only, one strong side, fill that stands out', ! isset( $rows['#ok-text'] ) && ! isset( $rows['#underline'] ) && ! isset( $rows['#mixed-sides'] ) && ! isset( $rows['#light-field'] ) && ! isset( $rows['#sel'] ) );
check( 'no text or light-panel noise from the fixture', isset( $page['dark_total'] ) && 0 === $page['dark_total'] && 0 === $page['island_total'] );

// 1.13.1: GeneratePress's own fields outside .site-content, with the real
// framework stylesheet, GP's field rules and the generated palette for GP's
// default colors. Without the site-wide field-border selectors the header
// search and the footer fields measure 1.16:1 (border #292929 on #191d22).
$gp = isset( $result['pages'][1] ) ? $result['pages'][1] : array();
check( 'GP fixture: rendered with the framework stylesheet', ! empty( $gp['ok'] ) );
check( 'GP fixture: header, content and footer fields measured (borderless navigation search skipped)', isset( $gp['fields_checked'] ) && 5 === $gp['fields_checked'] );
check( 'GP fixture: no field fails in dark mode, inside or outside the content area', isset( $gp['field_total'] ) && 0 === $gp['field_total'] && array() === $gp['fields'], isset( $gp['fields'] ) ? json_encode( $gp['fields'] ) : '' );
check( 'GP fixture: light mode untouched (GP\'s default field border fails there on its own)', isset( $gp['field_light_total'] ) && 5 === $gp['field_light_total'] );

// 1.14.0: a layer left open must not reach the CSS printed after it.
$bal_out  = preg_match( '~<pre id="out">(.*?)</pre>~s', $dom_balance, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
$bal_rows = 0 === strpos( $bal_out, 'RESULT ' ) ? json_decode( (string) substr( $bal_out, 7 ), true ) : null;
check( 'containment: the fixture page ran', is_array( $bal_rows ) && count( $bal_rows ) >= 64 );
$swallowed = array();
$no_leak   = array();
foreach ( is_array( $bal_rows ) ? $bal_rows : array() as $r ) {
	if ( 'raw' === $r['variant'] && $r['green'] ) {
		$no_leak[] = $r['case'];
	}
	if ( ( 'closed' === $r['variant'] || 'min+closed' === $r['variant'] ) && ! $r['green'] ) {
		$swallowed[] = $r['case'] . ' (' . $r['variant'] . ')';
	}
}
check( 'containment control: every broken layer, printed raw, swallows the CSS after it', is_array( $bal_rows ) && array() === $no_leak, implode( ', ', $no_leak ) );
check( 'containment: closed off (minified or not), no broken layer reaches the CSS after it', is_array( $bal_rows ) && array() === $swallowed, implode( ', ', $swallowed ) );

// 1.15.0: reader text size. The fixture's theme rules copy a live site's:
// post text 18px on the container, h3 24px, ad slots 14px in divs.
$size_out = preg_match( '~<pre id="out">(.*?)</pre>~s', $dom_size, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
$ts       = 0 === strpos( $size_out, 'RESULT ' ) ? json_decode( (string) substr( $size_out, 7 ), true ) : null;
check( 'text size: the fixture page ran', is_array( $ts ) && isset( $ts['noStorageNormal'] ), substr( $size_out, 0, 200 ) );
$ts = is_array( $ts ) ? $ts : array();
$g  = function ( $scenario, $key ) use ( $ts ) {
	return isset( $ts[ $scenario ][ $key ] ) ? $ts[ $scenario ][ $key ] : null;
};
$px = function ( $scenario, $id ) use ( $ts ) {
	return isset( $ts[ $scenario ]['px'][ $id ] ) ? (float) $ts[ $scenario ]['px'][ $id ] : null;
};
$is = function ( $a, $b ) {
	return null !== $a && abs( $a - $b ) < 0.05;
};
$grown = array( 'p1', 'li1', 'bq', 'bqp', 'p-img', 'cap', 'td' );
$kept  = array( 'h1' => 34, 'h3' => 24, 'ad-text' => 14, 'share-li' => 18, 'nested' => 18 );
$sizes_ok = function ( $scenario, $factor ) use ( $grown, $kept, $px, $is ) {
	foreach ( $grown as $id ) {
		if ( ! $is( $px( $scenario, $id ), 18 * $factor ) ) {
			return "$id = " . var_export( $px( $scenario, $id ), true );
		}
	}
	foreach ( $kept as $id => $want ) {
		if ( ! $is( $px( $scenario, $id ), $want ) ) {
			return "$id = " . var_export( $px( $scenario, $id ), true );
		}
	}
	return '';
};
check( 'text size: a new reader gets the site\'s sizes, no attribute, Normal pressed', null === $g( 'fresh', 'size' ) && '' === $sizes_ok( 'fresh', 1 ) && 'true,false,false' === $g( 'fresh', 'pressed' ), $sizes_ok( 'fresh', 1 ) );
check( 'text size: Large makes the post text 115% (18px -> 20.7px), over a theme rule on the paragraphs', 'large' === $g( 'clickLarge', 'size' ) && '' === $sizes_ok( 'clickLarge', 1.15 ), $sizes_ok( 'clickLarge', 1.15 ) );
check( 'text size: Larger makes it 130% (23.4px)', 'larger' === $g( 'clickLarger', 'size' ) && '' === $sizes_ok( 'clickLarger', 1.3 ), $sizes_ok( 'clickLarger', 1.3 ) );
check( 'text size: headings, the ad slot, share buttons and text in block wrappers keep their size', '' === $sizes_ok( 'clickLarger', 1.3 ) );
check( 'text size: images keep their size, alone or inside a paragraph', 300.0 === (float) $g( 'clickLarger', 'img' ) && 200.0 === (float) $g( 'clickLarger', 'img2' ) );
check( 'text size: Normal puts everything back and forgets the choice', null === $g( 'clickNormal', 'size' ) && '' === $sizes_ok( 'clickNormal', 1 ) && null === $g( 'clickNormal', 'ls' ) && null === $g( 'clickNormal', 'cookie' ) && 'true,false,false' === $g( 'clickNormal', 'pressed' ) );
check( 'text size: a click presses one button in every copy of the menu bar', 'false,true,false' === $g( 'clickLarge', 'pressed' ) && 'false,true,false' === $g( 'clickLarge', 'pressed2' ) && 'false,false,true' === $g( 'clickLarger', 'pressed2' ) );
check( 'text size: the choice is saved in localStorage (no cookie when storage works)', 'large' === $g( 'clickLarge', 'ls' ) && null === $g( 'clickLarge', 'cookie' ) && 'larger' === $g( 'clickLarger', 'ls' ) );
check( 'text size: the dark-mode toggle leaves the text size alone', 'dark' === $g( 'afterThemeToggle', 'theme' ) && 'large' === $g( 'afterThemeToggle', 'size' ) && '' === $sizes_ok( 'afterThemeToggle', 1.15 ) );
check( 'text size: a returning reader\'s size is on <html> before the body exists (no reflow)', 'large' === $g( 'savedLarge', 'beforeBody' ) && '' === $sizes_ok( 'savedLarge', 1.15 ) && 'false,true,false' === $g( 'savedLarge', 'pressed' ) && 'larger' === $g( 'savedLarger', 'beforeBody' ) && '' === $sizes_ok( 'savedLarger', 1.3 ) );
check( 'text size: a cookie is read when localStorage holds nothing', 'larger' === $g( 'cookieOnly', 'beforeBody' ) && '' === $sizes_ok( 'cookieOnly', 1.3 ) );
check( 'text size: an unknown saved value is ignored', null === $g( 'junk', 'size' ) && '' === $sizes_ok( 'junk', 1 ) && 'true,false,false' === $g( 'junk', 'pressed' ) );
check( 'text size: without localStorage the choice goes to a cookie, and Normal deletes it', 'large' === $g( 'noStorageLarge', 'cookie' ) && null === $g( 'noStorageLarge', 'ls' ) && '' === $sizes_ok( 'noStorageLarge', 1.15 ) && null === $g( 'noStorageNormal', 'cookie' ) && null === $g( 'noStorageNormal', 'size' ) );
$look = isset( $ts['look'] ) ? $ts['look'] : array();
check( 'buttons: menu-bar text color and no theme button paint, at rest and focused', $look && 'rgb(255, 255, 255)' === $look['color'] && 'rgba(0, 0, 0, 0)' === $look['bg'] && 'rgba(0, 0, 0, 0)' === $look['focusBg'] && '4px' === $look['padding'], json_encode( $look ) );
check( 'buttons: the chosen size is underlined in the text color, the others not', $look && 'rgb(255, 255, 255)' === $look['pressedLine'] && 'rgba(0, 0, 0, 0)' === $look['unpressedLine'] );
check( 'buttons: 28 x 30 px targets (WCAG 2.5.8 asks for 24), glyphs 12 / 15 / 18 px, just before the toggle', $look && $look['w'] >= 24 && 30.0 === (float) $look['h'] && '12,15,18' === $look['glyphs'] && true === $look['beforeToggle'] );

echo "\nbrowser: $pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
