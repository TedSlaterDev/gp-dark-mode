<?php
/**
 * GP Dark Mode — does close_open() really contain a broken layer? (1.14.0)
 *
 * Served by tests/browser.php through PHP's built-in server (tests/ never
 * ships). Each broken layer is printed in its own <style>, followed by a
 * marker rule standing in for the CSS GeneratePress appends to the same
 * element. The marker paints its paragraph green only if the browser's own
 * CSS parser reached it as a separate rule.
 *
 * Four variants per layer: raw (the control: a broken layer must swallow the
 * marker, or the case proves nothing), closed, minified, minified + closed.
 */
define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__, 3 ) . '/includes/class-ogm-gpdm-css.php';

// Every case swallows the marker when printed raw.
$cases = array(
	'missing brace'                => "\n\n.a{color:red",
	'missing brace, nested'        => "@media (x){\n.b{color:red}",
	'open comment'                 => ".a{color:red}\n/* note",
	'open comment inside a block'  => '.a{color:red; /* x',
	'open string'                  => '.a::after{content:"x',
	'open string, trailing \\'     => ".a::after{content:'x\\",
	'open unquoted url'            => '.a{background:url(foo.png',
	'unquoted url holding a }'     => '.a{background:url(}',
	'open quoted url'              => '.a{background:url("x.png',
	'open paren'                   => '.a{width:calc(100% - 2px',
	'a } inside ( )'               => '.a{width:calc(1px}',
	'open attribute selector'      => 'a[href',
	'unfinished selector'          => ".a{}\n.b",
	'unfinished at-rule'           => '@layer x',
	'stray } at the end'           => ".a{}\n}",
	'stray ; at the end'           => '.a{};',
);

$rows = array();
$css  = '';
$html = '';
$n    = 0;
foreach ( $cases as $label => $layer ) {
	$variants = array(
		'raw'          => $layer,
		'closed'       => OGM_GPDM_CSS::close_open( $layer ),
		'minified'     => OGM_GPDM_CSS::minify( $layer ),
		'min+closed'   => OGM_GPDM_CSS::close_open( OGM_GPDM_CSS::minify( $layer ) ),
	);
	foreach ( $variants as $variant => $printed ) {
		$n++;
		$id     = 'm' . $n;
		$rows[] = array( 'id' => $id, 'case' => $label, 'variant' => $variant );
		$css   .= '<style>' . $printed . "\n#" . $id . "{color:rgb(0, 128, 0)}</style>\n";
		$html  .= '<p id="' . $id . '">' . htmlspecialchars( $label . ' / ' . $variant ) . "</p>\n";
	}
}
?><!doctype html>
<html><head><meta charset="utf-8"><title>balance containment</title>
<?php echo $css; // phpcs:ignore -- test fixture, fixed strings. ?>
</head><body>
<?php echo $html; // phpcs:ignore ?>
<pre id="out"></pre>
<script>
var rows = <?php echo json_encode( $rows ); ?>;
rows.forEach( function ( r ) {
	r.green = 'rgb(0, 128, 0)' === getComputedStyle( document.getElementById( r.id ) ).color;
} );
document.getElementById( 'out' ).textContent = 'RESULT ' + JSON.stringify( rows );
</script>
</body></html>
