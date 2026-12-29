<?php
/**
 * Strict validator for HTML email templates imported into the builder.
 *
 * @package EEBLite_Plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates pasted or uploaded HTML documents before importing them into
 * Easy Email Builder Lite.
 *
 * Checks document encoding, size, HTML structure, required document elements,
 * unsafe markup, unsupported attributes and URLs, merge-tag syntax, and
 * conditional comment balance. The importer preserves the original HTML
 * without automatically rewriting or correcting the markup.
 *
 * Validation errors prevent import and include human-readable descriptions
 * with line numbers where available. Non-critical issues, such as missing
 * metadata, inaccessible image URLs, missing alternative text, unsupported
 * email-client elements, and potential Gmail message clipping, are reported
 * as warnings without blocking import.
 *
 * @package EEBLite_Plugin
 */
class EEBLite_Html_Importer {

	/**
	 * Maximum permitted HTML document size in bytes.
	 *
	 * @var int
	 */
	const MAX_BYTES = 1048576;

	/**
	 * HTML document size threshold for generating a warning, in bytes.
	 *
	 * @var int
	 */
	const WARN_BYTES = 102400;

	/**
	 * Maximum number of validation issues to report.
	 *
	 * @var int
	 */
	const MAX_ISSUES = 25;

	/**
	 * HTML void elements that do not require closing tags.
	 *
	 * @var array
	 */
	private static $void = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/**
	 * HTML elements that may omit their closing tags under HTML rules.
	 *
	 * @var array
	 */
	private static $optional_end = array( 'p', 'li', 'td', 'th', 'tr', 'tbody', 'thead', 'tfoot', 'colgroup', 'dt', 'dd', 'option' );

	/**
	 * HTML elements whose contents are treated as raw text during parsing.
	 *
	 * @var array
	 */
	private static $raw_text = array( 'script', 'style', 'textarea', 'title' );

	/**
	 * HTML elements whose opening tags implicitly close an open paragraph.
	 *
	 * @var array
	 */
	private static $closes_p = array( 'address', 'article', 'aside', 'blockquote', 'div', 'dl', 'fieldset', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul' );

	/**
	 * HTML elements that are prohibited during email template import.
	 *
	 * Maps forbidden element names to the validation error messages explaining
	 * why each element is not permitted in email content.
	 *
	 * @return array<string, string>
	 */
	private static function forbidden_tags() {
		return array(
			'script'   => __( 'JavaScript is not allowed in emails', 'easy-email-builder-lite' ),
			'iframe'   => __( 'iframes are not supported by email clients and are unsafe', 'easy-email-builder-lite' ),
			'frame'    => __( 'frames are not supported by email clients', 'easy-email-builder-lite' ),
			'frameset' => __( 'frames are not supported by email clients', 'easy-email-builder-lite' ),
			'object'   => __( 'embedded objects are not allowed', 'easy-email-builder-lite' ),
			'embed'    => __( 'embedded objects are not allowed', 'easy-email-builder-lite' ),
			'applet'   => __( 'applets are not allowed', 'easy-email-builder-lite' ),
			'base'     => __( '<base> changes how every link resolves and is not allowed', 'easy-email-builder-lite' ),
		);
	}

	/**
	 * HTML elements that may be unsuitable for email client compatibility.
	 *
	 * Maps element names to warning messages displayed when these elements
	 * are detected during HTML validation. Their presence generates warnings
	 * rather than automatically preventing import.
	 *
	 * @return array<string, string>
	 */
	private static function risky_tags() {
		return array(
			'form'     => __( 'forms do not work in most email clients', 'easy-email-builder-lite' ),
			'input'    => __( 'form controls do not work in most email clients', 'easy-email-builder-lite' ),
			'select'   => __( 'form controls do not work in most email clients', 'easy-email-builder-lite' ),
			'textarea' => __( 'form controls do not work in most email clients', 'easy-email-builder-lite' ),
			'button'   => __( '<button> does not work in most email clients — use a styled link instead', 'easy-email-builder-lite' ),
			'svg'      => __( 'inline SVG is not supported by Gmail/Outlook', 'easy-email-builder-lite' ),
			'canvas'   => __( '<canvas> is not supported by email clients', 'easy-email-builder-lite' ),
			'video'    => __( '<video> is not supported by most email clients', 'easy-email-builder-lite' ),
			'audio'    => __( '<audio> is not supported by most email clients', 'easy-email-builder-lite' ),
		);
	}

	/**
	 * HTML element names recognized by the importer.
	 *
	 * Used to distinguish known HTML elements from unknown or unsupported
	 * elements during document validation.
	 *
	 * @var array
	 */
	private static $known = array(
		'a',
		'abbr',
		'address',
		'area',
		'article',
		'aside',
		'b',
		'bdi',
		'bdo',
		'big',
		'blockquote',
		'body',
		'br',
		'caption',
		'center',
		'cite',
		'code',
		'col',
		'colgroup',
		'dd',
		'del',
		'details',
		'dfn',
		'div',
		'dl',
		'dt',
		'em',
		'fieldset',
		'figcaption',
		'figure',
		'font',
		'footer',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'head',
		'header',
		'hgroup',
		'hr',
		'html',
		'i',
		'img',
		'ins',
		'kbd',
		'label',
		'legend',
		'li',
		'link',
		'main',
		'map',
		'mark',
		'meta',
		'nav',
		'noscript',
		'ol',
		'optgroup',
		'option',
		'p',
		'picture',
		'pre',
		'q',
		's',
		'samp',
		'section',
		'small',
		'source',
		'span',
		'strike',
		'strong',
		'style',
		'sub',
		'summary',
		'sup',
		'table',
		'tbody',
		'td',
		'tfoot',
		'th',
		'thead',
		'time',
		'title',
		'tr',
		'track',
		'tt',
		'u',
		'ul',
		'var',
		'wbr',
	);

	/**
	 * Validate an HTML document.
	 *
	 * @param mixed $html Raw HTML string.
	 * @return array {
	 *   @type bool  $valid    True when there are no errors.
	 *   @type array $errors   List of { message, line } — any error blocks the import.
	 *   @type array $warnings List of { message, line } — informational.
	 *   @type array $stats    { bytes, lines, images, links, tags:[…], has_doctype }
	 * }
	 */
	public static function validate( $html ) {
		$errors   = array();
		$warnings = array();
		$stats    = array(
			'bytes'       => 0,
			'lines'       => 0,
			'images'      => 0,
			'links'       => 0,
			'tags'        => array(),
			'has_doctype' => false,
		);

		$add = function ( &$messages, $message, $offset = null ) use ( &$html ) {
			$line = null;
			if ( null !== $offset ) {
				$line = substr_count( substr( $html, 0, max( 0, (int) $offset ) ), "\n" ) + 1;
			}
			$messages[] = array(
				'message' => $message,
				'line'    => $line,
			);
		};

		if ( ! is_string( $html ) ) {
			$add( $errors, __( 'No HTML was provided.', 'easy-email-builder-lite' ) );
			return self::result( $errors, $warnings, $stats );
		}

		$stats['bytes'] = strlen( $html );
		$stats['lines'] = substr_count( $html, "\n" ) + 1;

		if ( '' === trim( $html ) ) {
			$add( $errors, __( 'The HTML is empty.', 'easy-email-builder-lite' ) );
			return self::result( $errors, $warnings, $stats );
		}
		if ( $stats['bytes'] > self::MAX_BYTES ) {
			$add(
				$errors,
				sprintf(
					/* translators: %s: HTML file size in kilobytes. */
					__( 'The HTML is too large (%s KB). The limit is 1024 KB.', 'easy-email-builder-lite' ),
					number_format_i18n( $stats['bytes'] / 1024, 0 )
				)
			);

			return self::result( $errors, $warnings, $stats );
		}
		if ( false !== strpos( $html, "\0" ) ) {
			$add( $errors, __( 'The HTML contains null bytes, which are not allowed.', 'easy-email-builder-lite' ) );
			return self::result( $errors, $warnings, $stats );
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $html, 'UTF-8' ) ) {
			$add( $errors, __( 'The HTML is not valid UTF-8. Re-save the file as UTF-8 and try again.', 'easy-email-builder-lite' ) );
			return self::result( $errors, $warnings, $stats );
		}
		if ( $stats['bytes'] > self::WARN_BYTES ) {
			/* translators: %s: size in KB */
			$add( $warnings, sprintf( __( 'This HTML is %s KB. Gmail clips emails larger than about 102 KB, hiding the rest behind a "View entire message" link.', 'easy-email-builder-lite' ), number_format_i18n( $stats['bytes'] / 1024, 0 ) ) );
		}

		self::scan_structure( $html, $errors, $warnings, $stats, $add );

		self::scan_merge_tags( $html, $errors, $warnings, $stats, $add );

		return self::result( $errors, $warnings, $stats );
	}

	/**
	 * Merge tag names that are known to the builder (used to warn about typos).
	 *
	 * @return string[] e.g. array( 'customer.first_name', … )
	 */
	private static function known_tags() {
		$known = array();
		foreach ( EEBLite_Merge_Tags::get_groups() as $group ) {
			foreach ( $group['tags'] as $tag ) {
				$known[] = trim( $tag[0], '{} ' );
			}
		}
		return $known;
	}

	/**
	 * Builds the normalized HTML validation result.
	 *
	 * Limits the number of reported errors and warnings to the configured
	 * maximum and appends a summary message when additional issues exist.
	 * Determines the document's validity from the remaining errors and
	 * includes the validation statistics in the returned result.
	 *
	 * @param array $errors   Validation errors, including messages and line numbers.
	 * @param array $warnings Validation warnings, including messages and line numbers.
	 * @param array $stats    HTML document validation statistics.
	 * @return array Validation result containing validity, errors, warnings,
	 *               and document statistics.
	 */
	private static function result( $errors, $warnings, $stats ) {
		$more_errors   = max( 0, count( $errors ) - self::MAX_ISSUES );
		$more_warnings = max( 0, count( $warnings ) - self::MAX_ISSUES );
		$errors        = array_slice( $errors, 0, self::MAX_ISSUES );
		$warnings      = array_slice( $warnings, 0, self::MAX_ISSUES );
		if ( $more_errors ) {
			$errors[] = array(
				'message' => sprintf(
					/* translators: %d: Number of additional problems. */
					__( '…and %d more problems.', 'easy-email-builder-lite' ),
					$more_errors
				),
				'line'    => null,
			);
		}

		if ( $more_warnings ) {
			$warnings[] = array(
				'message' => sprintf(
					/* translators: %d: Number of additional notes. */
					__( '…and %d more notes.', 'easy-email-builder-lite' ),
					$more_warnings
				),
				'line'    => null,
			);
		}
		return array(
			'valid'    => empty( $errors ),
			'errors'   => $errors,
			'warnings' => $warnings,
			'stats'    => $stats,
		);
	}

	/**
	 * Scans an HTML document to validate its structure and element syntax.
	 *
	 * Tokenizes the document in a single pass, processing comments,
	 * declarations, processing instructions, opening and closing tags,
	 * attributes, and raw-text elements. Maintains an element stack to detect
	 * mismatched or unclosed tags and tracks required document elements and
	 * metadata used to generate validation warnings.
	 *
	 * Reports structural errors and compatibility warnings through the
	 * supplied callback while updating document validation statistics.
	 *
	 * @param string   $html     HTML document content to scan.
	 * @param array    $errors   Validation errors collected by reference.
	 * @param array    $warnings Validation warnings collected by reference.
	 * @param array    $stats    Document validation statistics updated by reference.
	 * @param callable $add      Callback used to record validation issues.
	 * @return void
	 */
	private static function scan_structure( $html, &$errors, &$warnings, &$stats, $add ) {
		$len   = strlen( $html );
		$i     = 0;
		$stack = array();
		$seen  = array(
			'html' => 0,
			'head' => 0,
			'body' => 0,
		);
		$flags = array(
			'viewport' => false,
			'title'    => false,
			'charset'  => false,
		);

		while ( $i < $len ) {
			$lt = strpos( $html, '<', $i );
			if ( false === $lt ) {
				break;
			}
			$i = $lt;

			if ( 0 === substr_compare( $html, '<!--', $i, 4 ) ) {
				$end = strpos( $html, '-->', $i + 4 );
				if ( false === $end ) {
					$add( $errors, __( 'A comment is never closed (missing "-->").', 'easy-email-builder-lite' ), $i );
					break;
				}
				$i = $end + 3;
				continue;
			}

			if ( 0 === substr_compare( $html, '<![CDATA[', $i, 9 ) ) {
				$end = strpos( $html, ']]>', $i + 9 );
				if ( false === $end ) {
					$add( $errors, __( 'A CDATA section is never closed (missing "]]>").', 'easy-email-builder-lite' ), $i );
					break;
				}
				$i = $end + 3;
				continue;
			}

			if ( '!' === ( $html[ $i + 1 ] ?? '' ) ) {
				$end = strpos( $html, '>', $i );
				if ( false === $end ) {
					$add( $errors, __( 'A declaration (<!…>) is never closed.', 'easy-email-builder-lite' ), $i );
					break;
				}
				if ( 0 === strncasecmp( substr( $html, $i, 9 ), '<!DOCTYPE', 9 ) ) {
					$stats['has_doctype'] = true;
				}
				$i = $end + 1;
				continue;
			}

			if ( '?' === ( $html[ $i + 1 ] ?? '' ) ) {
				if ( 0 === strncasecmp( substr( $html, $i, 5 ), '<?php', 5 ) || 0 === strncmp( substr( $html, $i, 3 ), '<?=', 3 ) ) {
					$add( $errors, __( 'PHP code is not allowed in an email template.', 'easy-email-builder-lite' ), $i );
				}
				$end = strpos( $html, '>', $i );
				if ( false === $end ) {
					$add( $errors, __( 'A processing instruction (<?…?>) is never closed.', 'easy-email-builder-lite' ), $i );
					break;
				}
				$i = $end + 1;
				continue;
			}

			if ( '/' === ( $html[ $i + 1 ] ?? '' ) ) {
				if ( ! preg_match( '/\G<\/([a-zA-Z][a-zA-Z0-9:_-]*)\s*>/', $html, $m, 0, $i ) ) {
					$add( $errors, __( 'Malformed closing tag.', 'easy-email-builder-lite' ), $i );
					$end = strpos( $html, '>', $i );
					if ( false === $end ) {
						break;
					}
					$i = $end + 1;
					continue;
				}
				self::handle_close( strtolower( $m[1] ), $i, $stack, $errors, $add );
				$i += strlen( $m[0] );
				continue;
			}

			if ( preg_match( '/\G<([a-zA-Z][a-zA-Z0-9:_-]*)/', $html, $m, 0, $i ) ) {
				$name      = strtolower( $m[1] );
				$tag_at    = $i;
				$j         = $i + strlen( $m[0] );
				$attrs     = array();
				$selfclose = false;
				$closed    = false;

				while ( $j < $len ) {
					$j += strspn( $html, " \t\r\n\f", $j );
					if ( $j >= $len ) {
						break;
					}
					$ch = $html[ $j ];
					if ( '>' === $ch ) {
						$closed = true;
						++$j;
						break;
					}
					if ( '/' === $ch ) {
						if ( '>' === ( $html[ $j + 1 ] ?? '' ) ) {
							$selfclose = true;
							$closed    = true;
							$j        += 2;
							break;
						}
						++$j;
						continue;
					}
					if ( '<' === $ch ) {
						break;
					}
					$nlen = strcspn( $html, " \t\r\n\f\"'>/=<", $j );
					if ( 0 === $nlen ) {
						++$j;
						continue;
					}
					$aname  = strtolower( substr( $html, $j, $nlen ) );
					$j     += $nlen;
					$j     += strspn( $html, " \t\r\n\f", $j );
					$avalue = null;
					if ( '=' === ( $html[ $j ] ?? '' ) ) {
						++$j;
						$j += strspn( $html, " \t\r\n\f", $j );
						$q  = $html[ $j ] ?? '';
						if ( '"' === $q || "'" === $q ) {
							$endq = strpos( $html, $q, $j + 1 );
							if ( false === $endq ) {
								$add(
									$errors,
									sprintf(
										/* translators: %s: HTML attribute name. */
										__( 'The value of the "%s" attribute is missing its closing quote.', 'easy-email-builder-lite' ),
										$aname
									),
									$tag_at
								);

								$j = $len;

								break;
							}
							$avalue = substr( $html, $j + 1, $endq - $j - 1 );
							$j      = $endq + 1;
						} else {
							$vlen   = strcspn( $html, " \t\r\n\f>", $j );
							$avalue = substr( $html, $j, $vlen );
							$j     += $vlen;
						}
					}
					if ( array_key_exists( $aname, $attrs ) ) {
						$add(
							$warnings,
							sprintf(
								/* translators: 1: HTML attribute name. 2: HTML tag name. */
								__( 'Duplicate "%1$s" attribute on <%2$s>.', 'easy-email-builder-lite' ),
								$aname,
								$name
							),
							$tag_at
						);
					}
					$attrs[ $aname ] = $avalue;
				}

				if ( ! $closed ) {
					$add( $errors, sprintf( /* translators: %s: HTML tag name. */ __( 'The <%s> tag is never closed (missing ">").', 'easy-email-builder-lite' ), $name ), $tag_at );
					$i = ( $j > $tag_at ) ? $j : $tag_at + 1;
					continue;
				}

				self::check_tag( $name, $attrs, $tag_at, $errors, $warnings, $stats, $flags, $add );

				if ( isset( $seen[ $name ] ) ) {
					++$seen[ $name ];
					if ( $seen[ $name ] > 1 ) {
						$add( $errors, sprintf( /* translators: %s: HTML tag name. */ __( 'The document contains more than one <%s> tag.', 'easy-email-builder-lite' ), $name ), $tag_at );
					}
					$parent = $stack ? $stack[ count( $stack ) - 1 ][0] : '';
					if ( ( 'head' === $name || 'body' === $name ) && 'html' !== $parent ) {
						$add( $errors, sprintf( /* translators: %s: HTML tag name. */ __( '<%s> must be a direct child of <html>.', 'easy-email-builder-lite' ), $name ), $tag_at );
					}
					if ( 'html' === $name && $stack ) {
						$add( $errors, __( '<html> must be the outermost element.', 'easy-email-builder-lite' ), $tag_at );
					}
				}

				$is_void = in_array( $name, self::$void, true );

				if ( ! $is_void && ! $selfclose ) {
					self::apply_implied_end( $name, $stack );
					$stack[] = array( $name, $tag_at );
				}

				$i = $j;

				if ( ! $is_void && ! $selfclose && in_array( $name, self::$raw_text, true ) ) {
					if ( ! preg_match( '/<\/' . preg_quote( $name, '/' ) . '\s*>/i', $html, $em, PREG_OFFSET_CAPTURE, $i ) ) {
						$add( $errors, sprintf( /* translators: %s: tag name */ __( 'The <%s> element is never closed.', 'easy-email-builder-lite' ), $name ), $tag_at );
						array_pop( $stack );
						break;
					}
					$content = substr( $html, $i, $em[0][1] - $i );
					if ( 'style' === $name ) {
						self::check_css( $content, $tag_at, $errors, $warnings, $add );
					}
					if ( 'title' === $name && '' !== trim( $content ) ) {
						$flags['title'] = true;
					}
					$i = $em[0][1];
				}
				continue;
			}

			$add( $warnings, __( 'A "<" character in the text should be written as &lt;.', 'easy-email-builder-lite' ), $i );
			++$i;
		}

		foreach ( $stack as $open ) {
			if ( in_array( $open[0], self::$optional_end, true ) ) {
				continue;
			}
			$add( $errors, sprintf( /* translators: %s: HTML tag name. */ __( 'The <%s> tag is opened here but never closed.', 'easy-email-builder-lite' ), $open[0] ), $open[1] );
		}

		if ( 0 === $seen['html'] ) {
			$add( $errors, __( 'Not a complete HTML document: the <html> tag is missing.', 'easy-email-builder-lite' ) );
		}
		if ( 0 === $seen['body'] ) {
			$add( $errors, __( 'Not a complete HTML document: the <body> tag is missing.', 'easy-email-builder-lite' ) );
		}
		if ( 0 === $seen['head'] ) {
			$add( $warnings, __( 'There is no <head> section (charset, title and viewport meta tags normally live there).', 'easy-email-builder-lite' ) );
		}
		if ( ! $stats['has_doctype'] ) {
			$add( $warnings, __( 'There is no <!DOCTYPE html> declaration at the top.', 'easy-email-builder-lite' ) );
		}
		if ( $seen['head'] && ! $flags['viewport'] ) {
			$add( $warnings, __( 'There is no viewport meta tag, so the email may not scale properly on phones.', 'easy-email-builder-lite' ) );
		}
		if ( $seen['head'] && ! $flags['charset'] ) {
			$add( $warnings, __( 'There is no charset declaration (<meta charset="UTF-8">), so accented characters may display incorrectly.', 'easy-email-builder-lite' ) );
		}
		if ( $seen['head'] && ! $flags['title'] ) {
			$add( $warnings, __( 'There is no <title>.', 'easy-email-builder-lite' ) );
		}
		if ( 0 === $stats['images'] ) {
			$add( $warnings, __( 'The email does not contain any <img> tags.', 'easy-email-builder-lite' ) );
		}
	}

	/**
	 * Applies implied end-tag rules before adding a new HTML element.
	 *
	 * Automatically removes eligible elements from the stack when the
	 * opening of another element implicitly closes them, including list
	 * items, definition list items, options, table cells, table rows,
	 * table sections, and paragraphs.
	 *
	 * @param string $name  Name of the HTML element being opened.
	 * @param array  $stack HTML element stack, updated by reference.
	 * @return void
	 */
	private static function apply_implied_end( $name, &$stack ) {
		$top = function () use ( &$stack ) {
			return $stack ? $stack[ count( $stack ) - 1 ][0] : '';
		};
		switch ( $name ) {
			case 'li':
				if ( 'li' === $top() ) {
					array_pop( $stack );
				}
				break;
			case 'dt':
			case 'dd':
				if ( in_array( $top(), array( 'dt', 'dd' ), true ) ) {
					array_pop( $stack );
				}
				break;
			case 'option':
				if ( 'option' === $top() ) {
					array_pop( $stack );
				}
				break;
			case 'td':
			case 'th':
				if ( in_array( $top(), array( 'td', 'th' ), true ) ) {
					array_pop( $stack );
				}
				break;
			case 'tr':
				while ( in_array( $top(), array( 'td', 'th', 'tr' ), true ) ) {
					array_pop( $stack );
				}
				break;
			case 'tbody':
			case 'thead':
			case 'tfoot':
				while ( in_array( $top(), array( 'td', 'th', 'tr', 'tbody', 'thead', 'tfoot' ), true ) ) {
					array_pop( $stack );
				}
				break;
		}
		if ( in_array( $name, self::$closes_p, true ) && 'p' === $top() ) {
			array_pop( $stack );
		}
	}

	/**
	 * Validates and processes a closing HTML tag.
	 *
	 * Checks whether the closing tag is allowed, locates its matching opening
	 * tag in the element stack, and reports errors for unmatched closing tags
	 * or unclosed non-optional elements nested within the matching element.
	 * Removes the matched element and all elements nested above it from the
	 * stack once the closing tag has been processed.
	 *
	 * @param string   $name    Name of the closing HTML element.
	 * @param int      $offset  Character offset of the closing tag in the HTML document.
	 * @param array    $stack   HTML element stack, updated by reference.
	 * @param array    $errors  Validation errors collected by reference.
	 * @param callable $add     Callback used to record validation errors.
	 * @return void
	 */
	private static function handle_close( $name, $offset, &$stack, &$errors, $add ) {
		if ( in_array( $name, self::$void, true ) ) {
			$add( $errors, sprintf( /* translators: %s: tag name */ __( '</%1$s> is not a valid closing tag — <%2$s> never has one.', 'easy-email-builder-lite' ), $name, $name ), $offset );
			return;
		}

		$found = -1;
		for ( $k = count( $stack ) - 1; $k >= 0; $k-- ) {
			if ( $stack[ $k ][0] === $name ) {
				$found = $k;
				break;
			}
		}
		if ( -1 === $found ) {
			$add( $errors, sprintf( /* translators: %s: HTML tag name. */ __( 'Unexpected closing tag </%s> — there is no matching opening tag.', 'easy-email-builder-lite' ), $name ), $offset );
			return;
		}

		for ( $k = count( $stack ) - 1; $k > $found; $k-- ) {
			if ( ! in_array( $stack[ $k ][0], self::$optional_end, true ) ) {
				$add(
					$errors,
					sprintf(
						/* translators: 1: opened tag name. 2: closing tag name. */
						__( 'The <%1$s> tag opened here is not closed before </%2$s>.', 'easy-email-builder-lite' ),
						$stack[ $k ][0],
						$name
					),
					$stack[ $k ][1]
				);
			}
		}
		array_splice( $stack, $found );
	}

	/**
	 * Validates an HTML element and its attributes.
	 *
	 * Checks for forbidden, risky, and non-standard elements; validates
	 * metadata and link elements; and inspects attributes for event handlers,
	 * unsafe URLs, and potentially problematic CSS. Also validates image
	 * sources and alternative text, checks links for missing destinations,
	 * updates element statistics, and records validation errors and warnings.
	 *
	 * @param string   $name     Name of the HTML element.
	 * @param array    $attrs    Associative array of HTML attributes and their values.
	 * @param int      $offset   Character offset of the element in the HTML document.
	 * @param array    $errors   Validation errors collected by reference.
	 * @param array    $warnings Validation warnings collected by reference.
	 * @param array    $stats    HTML element statistics updated by reference.
	 * @param array    $flags    Document metadata flags updated by reference.
	 * @param callable $add      Callback used to record validation issues.
	 * @return void
	 */
	private static function check_tag( $name, $attrs, $offset, &$errors, &$warnings, &$stats, &$flags, $add ) {
		$forbidden = self::forbidden_tags();
		$risky     = self::risky_tags();
		if ( isset( $forbidden[ $name ] ) ) {
			$add( $errors, sprintf( /* translators: 1: HTML tag name. 2: explanation. */ __( '<%1$s> is not allowed: %2$s.', 'easy-email-builder-lite' ), $name, $forbidden[ $name ] ), $offset );
		} elseif ( isset( $risky[ $name ] ) ) {
			$add( $warnings, sprintf( /* translators: 1: HTML tag name. 2: explanation. */ __( '<%1$s>: %2$s.', 'easy-email-builder-lite' ), $name, $risky[ $name ] ), $offset );
		} elseif ( false === strpos( $name, ':' ) && ! in_array( $name, self::$known, true ) ) {
			$add( $warnings, sprintf( /* translators: %s: HTML tag name. */ __( '<%s> is not a standard HTML element and will be ignored by most email clients.', 'easy-email-builder-lite' ), $name ), $offset );
		}

		if ( 'meta' === $name ) {
			$http_equiv = strtolower( trim( (string) ( $attrs['http-equiv'] ?? '' ) ) );
			if ( 'refresh' === $http_equiv ) {
				$add( $errors, __( '<meta http-equiv="refresh"> is not allowed.', 'easy-email-builder-lite' ), $offset );
			}
			if ( 'viewport' === strtolower( (string) ( $attrs['name'] ?? '' ) ) ) {
				$flags['viewport'] = true;
			}
			if ( isset( $attrs['charset'] ) || ( 'content-type' === $http_equiv && false !== stripos( (string) ( $attrs['content'] ?? '' ), 'charset' ) ) ) {
				$flags['charset'] = true;
			}
		}

		if ( 'link' === $name ) {
			$rel = strtolower( (string) ( $attrs['rel'] ?? '' ) );
			if ( false !== strpos( $rel, 'import' ) ) {
				$add( $errors, __( '<link rel="import"> is not allowed.', 'easy-email-builder-lite' ), $offset );
			} elseif ( false !== strpos( $rel, 'stylesheet' ) ) {
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- this is a human-readable validation notice, not emitted markup.
				$add( $warnings, __( 'External stylesheets (<link rel="stylesheet">) are stripped by most email clients — inline the CSS instead.', 'easy-email-builder-lite' ), $offset );
			}
		}

		foreach ( $attrs as $aname => $avalue ) {
			if ( 0 === strpos( $aname, 'on' ) && strlen( $aname ) > 2 && ctype_alpha( $aname[2] ) ) {
				$add( $errors, sprintf( /* translators: 1: HTML attribute name. 2: HTML tag name. */ __( 'The "%1$s" event handler on <%2$s> is not allowed.', 'easy-email-builder-lite' ), $aname, $name ), $offset );
				continue;
			}
			if ( null === $avalue ) {
				continue;
			}
			if ( 'style' === $aname ) {
				self::check_css( $avalue, $offset, $errors, $warnings, $add );
			}
			if ( in_array( $aname, array( 'href', 'src', 'action', 'formaction', 'background', 'poster', 'xlink:href', 'data', 'cite', 'longdesc', 'srcset' ), true ) ) {
				$clean = self::normalize_url( $avalue );
				if ( preg_match( '/^(javascript|vbscript|livescript):/i', $clean ) ) {
					$add( $errors, sprintf( /* translators: 1: HTML attribute name. 2: HTML tag name. */ __( 'A scripting URL in the "%1$s" attribute of <%2$s> is not allowed.', 'easy-email-builder-lite' ), $aname, $name ), $offset );
				} elseif ( 'href' === $aname && preg_match( '/^data:/i', $clean ) ) {
					$add( $errors, __( 'data: URLs are not allowed in links.', 'easy-email-builder-lite' ), $offset );
				} elseif ( 'href' === $aname && preg_match( '/^file:/i', $clean ) ) {
					$add( $errors, __( 'Links to local files (file://) are not allowed.', 'easy-email-builder-lite' ), $offset );
				}
			}
		}

		if ( 'img' === $name ) {
			++$stats['images'];
			$src = isset( $attrs['src'] ) ? trim( html_entity_decode( (string) $attrs['src'], ENT_QUOTES, 'UTF-8' ) ) : '';
			if ( '' === $src ) {
				$add( $errors, __( 'An <img> tag has no src — every image needs a source URL.', 'easy-email-builder-lite' ), $offset );
			} else {
				$clean = self::normalize_url( $src );
				if ( preg_match( '/^file:/i', $clean ) ) {
					$add( $errors, sprintf( /* translators: %s: image address. */ __( 'Image "%s" points to a local file, which recipients cannot load.', 'easy-email-builder-lite' ), self::shorten( $src ) ), $offset );
				} elseif ( preg_match( '/^data:image\/svg/i', $clean ) ) {
					$add( $warnings, __( 'An SVG image is embedded as a data: URL — Gmail and Outlook will not display it.', 'easy-email-builder-lite' ), $offset );
				} elseif ( preg_match( '/^data:image\//i', $clean ) ) {
					$add( $warnings, __( 'An image is embedded as a data: URL — Gmail and Outlook block these. Replace it with a Media Library image.', 'easy-email-builder-lite' ), $offset );
				} elseif ( preg_match( '/^http:\/\//i', $clean ) ) {
					$add( $warnings, sprintf( /* translators: %s: image address. */ __( 'Image "%s" uses http:// — many clients block insecure images. Use https://.', 'easy-email-builder-lite' ), self::shorten( $src ) ), $offset );
				} elseif ( ! preg_match( '/^(https:\/\/|\/\/|cid:|\{\{)/i', $clean ) ) {
					$add( $warnings, sprintf( /* translators: %s: image address. */  __( 'Image "%s" is a relative path and will not load in an email. Replace it with a Media Library image after importing.', 'easy-email-builder-lite' ), self::shorten( $src ) ), $offset );
				}
			}
			if ( ! isset( $attrs['alt'] ) ) {
				$add( $warnings, sprintf( /* translators: %s: image address. */ __( 'Image "%s" has no alt attribute.', 'easy-email-builder-lite' ), self::shorten( $src ) ), $offset );
			}
		}

		if ( 'a' === $name ) {
			++$stats['links'];
			if ( ! isset( $attrs['href'] ) || '' === trim( (string) $attrs['href'] ) ) {
				$add( $warnings, __( 'A link (<a>) has no href.', 'easy-email-builder-lite' ), $offset );
			}
		}
	}

	/**
	 * Validates CSS for unsafe constructs and unsupported import rules.
	 *
	 * Removes CSS comments and normalizes the remaining content before
	 * checking for scripting-related constructs that could pose a security
	 * risk. Adds warnings for CSS @import rules that may not be supported
	 * by common email clients.
	 *
	 * @param string   $css      CSS content to validate.
	 * @param int      $offset   Character offset of the CSS in the HTML document.
	 * @param array    $errors   Validation errors collected by reference.
	 * @param array    $warnings Validation warnings collected by reference.
	 * @param callable $add      Callback used to record validation issues.
	 * @return void
	 */
	private static function check_css( $css, $offset, &$errors, &$warnings, $add ) {
		$flat = preg_replace( '/\/\*.*?\*\//s', '', $css );
		$flat = self::normalize_url( $flat );
		if ( preg_match( '/expression\s*\(|behaviou?r\s*:|-moz-binding|javascript\s*:|vbscript\s*:/i', $flat ) ) {
			$add( $errors, __( 'The CSS contains a scripting construct (expression(), behavior, -moz-binding or javascript:), which is not allowed.', 'easy-email-builder-lite' ), $offset );
		}
		if ( preg_match( '/@import\b/i', $flat ) ) {
			$add( $warnings, __( 'CSS @import is not supported by most email clients.', 'easy-email-builder-lite' ), $offset );
		}
	}

	/**
	 * Decodes HTML entities and removes whitespace and control characters from a value.
	 *
	 * Normalizes a URL or other attribute value before security checks so
	 * potentially unsafe schemes cannot be concealed using HTML entities,
	 * whitespace, or control characters.
	 *
	 * @param string $value Value to normalize.
	 * @return string Normalized value.
	 */
	private static function normalize_url( $value ) {
		$decoded = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return preg_replace( '/[\x00-\x20\x7f]+/', '', $decoded );
	}

	/**
	 * Truncates a string when it exceeds the specified maximum length.
	 *
	 * Appends an ellipsis to shortened strings while keeping the resulting
	 * string within the configured maximum length.
	 *
	 * @param string $s   String to shorten.
	 * @param int    $max Maximum permitted string length. Default 60.
	 * @return string Original or shortened string.
	 */
	private static function shorten( $s, $max = 60 ) {
		$s = (string) $s;
		return strlen( $s ) > $max ? substr( $s, 0, $max - 1 ) . '…' : $s;
	}

	/**
	 * Validates merge-tag syntax and conditional template blocks in HTML.
	 *
	 * Ignores merge-tag-like content inside style elements, rejects unsupported
	 * template-language syntax such as {% ... %}, and checks merge tags against
	 * the plugin's supported syntax and known tags. Also validates the balance
	 * of conditional IF and ENDIF blocks and records validation issues and
	 * statistics.
	 *
	 * @param string   $html     HTML content to scan for merge tags and template logic.
	 * @param array    $errors   Validation errors collected by reference.
	 * @param array    $warnings Validation warnings collected by reference.
	 * @param array    $stats    Validation statistics updated by reference.
	 * @param callable $add      Callback used to record validation issues.
	 * @return void
	 */
	private static function scan_merge_tags( $html, &$errors, &$warnings, &$stats, $add ) {
		$scan = preg_replace_callback(
			'/<style\b[^>]*>.*?<\/style\s*>/is',
			function ( $m ) {
				return str_repeat( ' ', strlen( $m[0] ) );
			},
			$html
		);

		if ( preg_match( '/\{%.*?%\}/s', $scan, $m, PREG_OFFSET_CAPTURE ) ) {
			$add( $errors, __( 'Template logic like {% … %} is not supported. Use {{group.key}} merge tags and <!-- IF condition --> blocks instead.', 'easy-email-builder-lite' ), $m[0][1] );
		}

		$known = self::known_tags();
		$pos   = 0;
		$found = array();
		while ( true ) {
			$open = strpos( $scan, '{{', $pos );
			if ( false === $open ) {
				break;
			}
			$close = strpos( $scan, '}}', $open + 2 );
			if ( false === $close ) {
				$add( $errors, __( 'A merge tag is opened with "{{" but never closed with "}}".', 'easy-email-builder-lite' ), $open );
				break;
			}
			$inner = substr( $scan, $open + 2, $close - $open - 2 );
			if ( false !== strpos( $inner, '{{' ) || false !== strpos( $inner, "\n" ) ) {
				$add( $errors, __( 'Malformed merge tag: "{{" is not closed before the next tag or line break.', 'easy-email-builder-lite' ), $open );
				$pos = $open + 2;
				continue;
			}
			if ( preg_match( '/^\s*([a-zA-Z0-9_]+)\.([a-zA-Z0-9_]+)\s*(\|[^{}]*)?$/', $inner, $tm ) ) {
				$tag           = strtolower( $tm[1] . '.' . $tm[2] );
				$found[ $tag ] = true;
				if ( ! in_array( $tag, $known, true ) ) {
					$add( $warnings, sprintf( /* translators: %s: merge tag. */ __( 'Unknown merge tag {{%s}} — it will be removed when the email is sent unless your code supplies a value for it.', 'easy-email-builder-lite' ), $tag ), $open );
				}
			} else {
				$add( $errors, sprintf( /* translators: %s: merge tag. */ __( 'Unsupported merge tag "{{%s}}". Tags must look like {{group.key}} (for example {{customer.first_name}}).', 'easy-email-builder-lite' ), self::shorten( trim( $inner ), 40 ) ), $open );
			}
			$pos = $close + 2;
		}
		$stray = strpos( preg_replace( '/\{\{.*?\}\}/s', '', $scan ), '}}' );
		if ( false !== $stray ) {
			$add( $errors, __( 'A stray "}}" was found without a matching "{{".', 'easy-email-builder-lite' ) );
		}
		$stats['tags'] = array_keys( $found );

		$ifs    = preg_match_all( '/<!--\s*IF\s+.+?-->/s', $html, $unused_a );
		$endifs = preg_match_all( '/<!--\s*ENDIF\s*-->/', $html, $unused_b );
		if ( $ifs !== $endifs ) {
			$add( $errors, __( 'The <!-- IF … --> and <!-- ENDIF --> markers are not balanced.', 'easy-email-builder-lite' ) );
		}
	}
}
