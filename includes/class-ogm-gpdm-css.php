<?php
/**
 * GP Dark Mode — print-time CSS minifier (no WordPress dependencies).
 *
 * The plugin prints its stylesheet layers INLINE on every page, so every
 * byte ships with every pageview. Source files stay readable — maintainers'
 * docblocks alone are ~47% of the shipped layers — and only the printed
 * output is reduced. Comments and whitespace only: the rule set is provably
 * unchanged (tests/coverage.php parses raw and minified output to identical
 * selector+declaration maps and checks quoted strings byte-for-byte).
 *
 * @package GP_Dark_Mode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OGM_GPDM_CSS {

	/**
	 * A double- or single-quoted CSS string, escapes honored.
	 *
	 * Possessive (++ / *+): no backtracking state is kept per character, so a
	 * long string — an inline SVG data URI runs to tens of KB — can't exhaust
	 * the PCRE JIT stack. The plain form failed past about 8 KB (1.13.3).
	 */
	const STRING = '"(?:[^"\\\\]++|\\\\.)*+"|\'(?:[^\'\\\\]++|\\\\.)*+\'';

	/**
	 * Minify a stylesheet: strip comments, collapse whitespace outside quoted
	 * strings.
	 *
	 * Quoted strings pass through verbatim, so attribute selectors such as
	 * [style*="position: fixed"] keep their exact text. Whitespace is removed
	 * around { } ; , > and AFTER a colon — never before one, because
	 * "a :hover" (any hovered descendant) and "a:hover" are different
	 * selectors. Everything else collapses to a single space, which keeps
	 * calc() operators and "!important" intact.
	 *
	 * @param string $css Raw CSS.
	 * @return string Minified CSS.
	 */
	public static function minify( $css ) {
		$css = (string) $css;
		if ( '' === trim( $css ) ) {
			return '';
		}
		$original = $css;

		// 1. Comments: well-formed pairs only. An unterminated comment is left
		//    alone — the browser discards it to end-of-sheet either way.
		$css = preg_replace( '~/\*.*?\*/~s', '', $css );
		if ( null === $css ) {
			return $original;
		}

		// 2. Whitespace, string-aware.
		$css = preg_replace_callback(
			'~(' . self::STRING . ')|(\s*[{};,>]\s*)|(:\s+)|(\s+)~s',
			function ( $m ) {
				if ( isset( $m[1] ) && '' !== $m[1] ) {
					return $m[1];
				}
				if ( isset( $m[2] ) && '' !== $m[2] ) {
					return trim( $m[2] );
				}
				if ( isset( $m[3] ) && '' !== $m[3] ) {
					return ':';
				}
				return ' ';
			},
			$css
		);
		if ( null === $css ) {
			return $original;
		}

		// 3. A semicolon before a closing brace is redundant (string-safe).
		$css = preg_replace_callback(
			'~(' . self::STRING . ')|;\}~s',
			function ( $m ) {
				return ( isset( $m[1] ) && '' !== $m[1] ) ? $m[1] : '}';
			},
			$css
		);

		// Any preg_* failure (a PCRE limit) returns null. Print the sheet
		// unminified rather than an empty one: the framework and every layer
		// travel in this string, so '' would switch dark mode off sitewide.
		return null === $css ? $original : trim( $css );
	}

	/**
	 * Whether text is a whole stylesheet: every block, comment and string
	 * closed, no stray '}', and it ends at a '}' or a closed comment. Quote-
	 * and comment-aware, so braces inside either don't count. Used to refuse
	 * pasted text that was cut off or copied without its code fence (1.13.3).
	 *
	 * @param string $css Candidate CSS.
	 * @return bool
	 */
	public static function is_complete( $css ) {
		$css = trim( (string) $css );
		if ( '' === $css ) {
			return false;
		}
		$depth = 0;
		$len   = strlen( $css );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $css[ $i ];
			if ( '/' === $ch && $i + 1 < $len && '*' === $css[ $i + 1 ] ) {
				$end = strpos( $css, '*/', $i + 2 );
				if ( false === $end ) {
					return false;
				}
				$i = $end + 1;
				continue;
			}
			if ( '"' === $ch || "'" === $ch ) {
				// A CSS string ends at its quote; an unescaped newline means it
				// was never closed.
				for ( $j = $i + 1; $j < $len; $j++ ) {
					if ( '\\' === $css[ $j ] ) {
						$j++;
					} elseif ( $ch === $css[ $j ] ) {
						break;
					} elseif ( "\n" === $css[ $j ] ) {
						return false;
					}
				}
				if ( $j >= $len ) {
					return false;
				}
				$i = $j;
				continue;
			}
			if ( '{' === $ch ) {
				$depth++;
			} elseif ( '}' === $ch ) {
				$depth--;
				if ( $depth < 0 ) {
					return false;
				}
			}
		}
		return 0 === $depth && ( '}' === substr( $css, -1 ) || '*/' === substr( $css, -2 ) );
	}

	/**
	 * What a stylesheet leaves open at its end, read the way a browser's CSS
	 * parser reads it (1.14.0). The plugin prints all its layers in ONE
	 * <style> element, and GeneratePress appends its own dynamic CSS (Global
	 * Colors, typography) to the same element. So a layer that ends inside a
	 * comment, a string, an unquoted url(), an open bracket or an unfinished
	 * selector carries on into whatever follows it: one missing brace in the
	 * Manual CSS took GeneratePress's :root colors with it, in light mode as
	 * well as dark, and the page cache kept serving it.
	 *
	 * Follows CSS Syntax Level 3: a newline ends a string (a "bad string");
	 * an unquoted url( runs to the next ')'; inside a ( ) or [ ] block a '}'
	 * is just a token, and inside { } a ')' is; a '}' with nothing open at the
	 * top level starts a selector that swallows the next rule.
	 *
	 * Returns:
	 * - 'tail': the characters that close everything off, in order ('' when
	 *   nothing is open). Appended, they stop the damage at this layer —
	 *   exactly what a browser does at the end of a stylesheet file.
	 * - 'issue': null, or ['what' => comment|string|url|block|paren|bracket|
	 *   selector|at-rule|stray|stray-semi, 'line' => 1-based line] for the
	 *   first problem worth telling the owner about. A stray '}' or ';' in the
	 *   middle is reported (it hides the rule after it) though it needs no tail.
	 *
	 * @param string $css A stylesheet.
	 * @return array{tail:string,issue:?array}
	 */
	public static function balance( $css ) {
		$css      = (string) $css;
		$len      = strlen( $css );
		$ws       = " \t\n\r\f";
		$closer   = array(
			'{' => '}',
			'(' => ')',
			'[' => ']',
		);
		$stack    = array(); // Open brackets: [ char, offset ].
		$pre      = '';      // Top level: '' between rules, 'at' in an at-rule's prelude, 'rule' in a selector.
		$pre_at   = 0;
		$stray    = null;    // The first stray '}' or ';' at the top level: [ what, offset ].
		$open     = null;    // An open comment / string / url at the end: [ what, offset ].
		$tail     = '';
		$i        = 0;

		while ( $i < $len ) {
			$run = strcspn( $css, "/\"'{}()[];@\\", $i );
			if ( $run > 0 ) {
				$blank = strspn( $css, $ws, $i, $run );
				if ( $blank < $run && empty( $stack ) && '' === $pre ) {
					$pre    = 'rule';
					$pre_at = $i + $blank;
				}
				$i += $run;
				continue;
			}
			$ch = $css[ $i ];

			if ( '/' === $ch && $i + 1 < $len && '*' === $css[ $i + 1 ] ) {
				$end = strpos( $css, '*/', $i + 2 );
				if ( false === $end ) {
					$open = array( 'comment', $i );
					$tail = '*/';
					break;
				}
				$i = $end + 2;
				continue;
			}

			// Anything below is a token: at the top level it starts a prelude.
			if ( empty( $stack ) && '' === $pre && ! in_array( $ch, array( '{', ';' ), true ) ) {
				$pre    = '@' === $ch ? 'at' : 'rule';
				$pre_at = $i;
			}

			if ( '"' === $ch || "'" === $ch ) {
				$j     = $i + 1;
				$state = 'open';
				while ( $j < $len ) {
					$j += strcspn( $css, $ch . "\\\n\r\f", $j );
					if ( $j >= $len ) {
						break;
					}
					$c = $css[ $j ];
					if ( '\\' === $c ) {
						if ( $j + 1 >= $len ) {
							$state = 'open-escape';
							$j     = $len;
							break;
						}
						// An escaped character, or an escaped newline (a line
						// continuation; CRLF counts as one).
						$j += ( "\r" === $css[ $j + 1 ] && $j + 2 < $len && "\n" === $css[ $j + 2 ] ) ? 3 : 2;
						continue;
					}
					$state = $ch === $c ? 'closed' : 'bad'; // A newline ends a bad string, unconsumed.
					if ( 'closed' === $state ) {
						$j++;
					}
					break;
				}
				if ( 'open' === $state || 'open-escape' === $state ) {
					$open = array( 'string', $i );
					// A trailing backslash would escape the closing quote.
					$tail = ( 'open-escape' === $state ? '\\' : '' ) . $ch;
					break;
				}
				$i = $j;
				continue;
			}

			if ( '\\' === $ch ) {
				// An escape outside a string ("\{" is part of a name). A
				// backslash before a newline is a lone delimiter.
				$i += ( $i + 1 < $len && false === strpos( "\n\r\f", $css[ $i + 1 ] ) ) ? 2 : 1;
				continue;
			}

			if ( '(' === $ch && $i >= 3 && 0 === strcasecmp( substr( $css, $i - 3, 3 ), 'url' ) && ( 3 === $i || ! self::is_name_char( $css[ $i - 4 ] ) ) ) {
				$k = $i + 1 + strspn( $css, $ws, $i + 1 );
				if ( $k >= $len || ( '"' !== $css[ $k ] && "'" !== $css[ $k ] ) ) {
					// An unquoted url( is one token: braces, quotes and
					// comment markers inside it are plain text up to ')'.
					$j = $k;
					while ( $j < $len ) {
						$j += strcspn( $css, ')\\', $j );
						if ( $j < $len && '\\' === $css[ $j ] ) {
							$j += 2;
							continue;
						}
						break;
					}
					if ( $j >= $len ) {
						$open = array( 'url', $i - 3 );
						$tail = ')';
						break;
					}
					$i = $j + 1;
					continue;
				}
			}

			if ( isset( $closer[ $ch ] ) ) {
				if ( '{' === $ch && empty( $stack ) ) {
					$pre = ''; // The block ends this rule's prelude.
				}
				$stack[] = array( $ch, $i );
			} elseif ( '}' === $ch || ')' === $ch || ']' === $ch ) {
				$top = end( $stack );
				if ( false !== $top && $closer[ $top[0] ] === $ch ) {
					array_pop( $stack );
				} elseif ( empty( $stack ) && '}' === $ch && null === $stray ) {
					$stray = array( 'stray', $i ); // Starts a selector that swallows the next rule.
				}
				// Otherwise a mismatched closer inside a block is just a token.
			} elseif ( ';' === $ch && empty( $stack ) ) {
				if ( 'at' === $pre ) {
					$pre = ''; // "@import …;" ends here.
				} elseif ( '' === $pre ) {
					$pre    = 'rule'; // A stray ';' (the "};" typo) starts a selector too.
					$pre_at = $i;
					if ( null === $stray ) {
						$stray = array( 'stray-semi', $i );
					}
				}
			}
			$i++;
		}

		for ( $k = count( $stack ) - 1; $k >= 0; $k-- ) {
			$tail .= $closer[ $stack[ $k ][0] ];
		}
		if ( 'at' === $pre ) {
			$tail .= ';'; // At the end of a file an at-rule ends without one.
		} elseif ( 'rule' === $pre ) {
			$tail .= '{}'; // An empty rule: the unfinished selector styles nothing.
		}

		$issue = null;
		if ( null !== $open ) {
			$issue = array( $open[0], $open[1] );
		} elseif ( ! empty( $stack ) ) {
			$top   = end( $stack ); // The innermost: usually the one missing its closer.
			$names = array(
				'{' => 'block',
				'(' => 'paren',
				'[' => 'bracket',
			);
			$issue = array( $names[ $top[0] ], $top[1] );
		} elseif ( null !== $stray ) {
			$issue = $stray;
		} elseif ( '' !== $pre ) {
			$issue = array( 'at' === $pre ? 'at-rule' : 'selector', $pre_at );
		}

		return array(
			'tail'  => $tail,
			'issue' => null === $issue ? null : array(
				'what' => $issue[0],
				'line' => substr_count( $css, "\n", 0, min( $len, $issue[1] ) ) + 1,
			),
		);
	}

	/**
	 * A layer closed off at its end, so nothing it leaves open can reach the
	 * CSS printed after it (1.14.0). Unchanged when nothing is open.
	 *
	 * @param string $css A stylesheet layer.
	 * @return string
	 */
	public static function close_open( $css ) {
		$css = (string) $css;
		return $css . self::balance( $css )['tail'];
	}

	/** A character that can continue a CSS name (so "myurl(" is not "url("). */
	private static function is_name_char( $ch ) {
		return ctype_alnum( $ch ) || '-' === $ch || '_' === $ch || ord( $ch ) >= 0x80;
	}

	/**
	 * Split text into the prose before its first rule and the CSS from there
	 * on. The CSS starts at the first line that opens a block, a comment or
	 * an at-rule, together with the selector-list lines just above it (each
	 * ends with a comma).
	 *
	 * @param string $text Text that may start with prose.
	 * @return array{notes:string,css:string}
	 */
	public static function split_leading_prose( $text ) {
		$lines = preg_split( '~\R~', trim( (string) $text ) );
		$first = null;
		foreach ( $lines as $i => $line ) {
			$t = ltrim( $line );
			if ( false !== strpos( $t, '{' ) || 0 === strpos( $t, '/*' ) || 0 === strpos( $t, '@' ) ) {
				$first = $i;
				break;
			}
		}
		if ( null === $first ) {
			return array(
				'notes' => trim( (string) $text ),
				'css'   => '',
			);
		}
		while ( $first > 0 && ',' === substr( rtrim( $lines[ $first - 1 ] ), -1 ) ) {
			$first--;
		}
		return array(
			'notes' => trim( implode( "\n", array_slice( $lines, 0, $first ) ) ),
			'css'   => trim( implode( "\n", array_slice( $lines, $first ) ) ),
		);
	}
}
