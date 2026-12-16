<?php
/**
 * Henter ut tekst fra Word, OpenDocument, Excel, PowerPoint og rene tekstfiler.
 * PDF-er og bilder sendes i stedet direkte til Gemini, som leser dem selv.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Tekstuttrekk {

	const MAKS_UTPAKKET = 60 * 1024 * 1024;

	public static function hent( $sti, $ext ) {
		switch ( $ext ) {
			case 'txt':
			case 'md':
			case 'csv':
				return self::utf8( (string) file_get_contents( $sti ) ); // phpcs:ignore
			case 'html':
			case 'htm':
				return self::html( self::utf8( (string) file_get_contents( $sti ) ) ); // phpcs:ignore
			case 'rtf':
				return self::rtf( (string) file_get_contents( $sti ) ); // phpcs:ignore
			case 'docx':
				return self::docx( $sti );
			case 'odt':
				return self::odt( $sti );
			case 'xlsx':
				return self::xlsx( $sti );
			case 'pptx':
				return self::pptx( $sti );
		}
		return '';
	}

	private static function utf8( $tekst ) {
		if ( 0 === strpos( $tekst, "\xEF\xBB\xBF" ) ) {
			$tekst = substr( $tekst, 3 );
		}
		if ( ! mb_check_encoding( $tekst, 'UTF-8' ) ) {
			$tekst = mb_convert_encoding( $tekst, 'UTF-8', 'Windows-1252' );
		}
		return $tekst;
	}

	private static function html( $html ) {
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '#<(br|/p|/div|/h[1-6]|/li|/tr)[^>]*>#i', "\n", $html );
		return trim( html_entity_decode( wp_strip_all_tags( $html, false ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	private static function rtf( $rtf ) {
		$tekst = preg_replace( '/\\\\par[d]?/', "\n", $rtf );
		$tekst = preg_replace_callback(
			"/\\\\'([0-9a-f]{2})/i",
			function ( $m ) {
				return mb_convert_encoding( chr( hexdec( $m[1] ) ), 'UTF-8', 'Windows-1252' );
			},
			$tekst
		);
		$tekst = preg_replace( '/\\\\[a-z]+-?\d* ?/i', '', $tekst );
		$tekst = str_replace( array( '{', '}' ), '', $tekst );
		return trim( $tekst );
	}

	/**
	 * Leser én XML-fil fra et ZIP-arkiv med grense mot zip-bomber.
	 */
	private static function zipfil( ZipArchive $zip, $navn ) {
		$stat = $zip->statName( $navn );
		if ( ! $stat || $stat['size'] > self::MAKS_UTPAKKET ) {
			return null;
		}
		$innhold = $zip->getFromName( $navn );
		return false === $innhold ? null : $innhold;
	}

	private static function apne( $sti ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new Exception( __( 'Serveren mangler PHP-utvidelsen zip, som trengs for å lese Office-filer.', 'virtuell-skolestab' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $sti ) ) {
			throw new Exception( sprintf( __( 'Klarte ikke å åpne %s. Filen kan være skadet.', 'virtuell-skolestab' ), basename( $sti ) ) );
		}
		return $zip;
	}

	private static function dom( $xml ) {
		$dom = new DOMDocument();
		$gml = libxml_use_internal_errors( true );
		$ok  = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE );
		libxml_clear_errors();
		libxml_use_internal_errors( $gml );
		return $ok ? $dom : null;
	}

	/* ---------------------------------------------------------------- */

	private static function docx( $sti ) {
		$zip = self::apne( $sti );
		$xml = self::zipfil( $zip, 'word/document.xml' );
		$fot = self::zipfil( $zip, 'word/footnotes.xml' );
		$zip->close();
		if ( ! $xml ) {
			return '';
		}
		$tekst = self::wordml( $xml );
		if ( $fot ) {
			$fottekst = trim( self::wordml( $fot ) );
			if ( '' !== $fottekst ) {
				$tekst .= "\n\nFotnoter:\n" . $fottekst;
			}
		}
		return trim( $tekst );
	}

	private static function wordml( $xml ) {
		$dom = self::dom( $xml );
		if ( ! $dom ) {
			return '';
		}
		$xp = new DOMXPath( $dom );
		$xp->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
		$body = $xp->query( '//w:body' )->item( 0 );
		$rot  = $body ? $body : $dom->documentElement;
		$ut   = array();
		foreach ( $rot->childNodes as $node ) {
			self::word_blokk( $node, $xp, $ut );
		}
		return implode( "\n", $ut );
	}

	private static function word_blokk( $node, DOMXPath $xp, array &$ut ) {
		if ( ! ( $node instanceof DOMElement ) ) {
			return;
		}
		if ( 'p' === $node->localName ) {
			$tekst = self::word_avsnitt( $node, $xp );
			$stil  = $xp->query( './w:pPr/w:pStyle/@w:val', $node )->item( 0 );
			if ( $stil && preg_match( '/(?:heading|overskrift)\s*([1-6])/i', $stil->nodeValue, $m ) && '' !== trim( $tekst ) ) {
				$tekst = str_repeat( '#', (int) $m[1] ) . ' ' . $tekst;
			} elseif ( $xp->query( './w:pPr/w:numPr', $node )->length && '' !== trim( $tekst ) ) {
				$tekst = '- ' . $tekst;
			}
			$ut[] = $tekst;
		} elseif ( 'tbl' === $node->localName ) {
			foreach ( $xp->query( './w:tr', $node ) as $rad ) {
				$celler = array();
				foreach ( $xp->query( './w:tc', $rad ) as $celle ) {
					$deler = array();
					foreach ( $xp->query( './/w:p', $celle ) as $p ) {
						$deler[] = trim( self::word_avsnitt( $p, $xp ) );
					}
					$celler[] = str_replace( '|', '/', implode( ' ', array_filter( $deler, 'strlen' ) ) );
				}
				$ut[] = '| ' . implode( ' | ', $celler ) . ' |';
			}
			$ut[] = '';
		} elseif ( in_array( $node->localName, array( 'sdt', 'sdtContent', 'customXml' ), true ) ) {
			foreach ( $node->childNodes as $barn ) {
				self::word_blokk( $barn, $xp, $ut );
			}
		}
	}

	private static function word_avsnitt( DOMElement $p, DOMXPath $xp ) {
		$tekst = '';
		foreach ( $xp->query( './/w:t | .//w:tab | .//w:br | .//w:cr', $p ) as $el ) {
			if ( 't' === $el->localName ) {
				// Hopp over slettet tekst i sporede endringer.
				if ( $xp->query( 'ancestor::w:del', $el )->length ) {
					continue;
				}
				$tekst .= $el->textContent;
			} elseif ( 'tab' === $el->localName ) {
				$tekst .= "\t";
			} else {
				$tekst .= "\n";
			}
		}
		return $tekst;
	}

	private static function odt( $sti ) {
		$zip = self::apne( $sti );
		$xml = self::zipfil( $zip, 'content.xml' );
		$zip->close();
		$dom = $xml ? self::dom( $xml ) : null;
		if ( ! $dom ) {
			return '';
		}
		$xp = new DOMXPath( $dom );
		$xp->registerNamespace( 'text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0' );
		$xp->registerNamespace( 'table', 'urn:oasis:names:tc:opendocument:xmlns:table:1.0' );
		$ut = array();
		foreach ( $xp->query( '//text:h | //text:p[not(ancestor::table:table-cell)] | //table:table-row' ) as $el ) {
			if ( 'table-row' === $el->localName ) {
				$celler = array();
				foreach ( $xp->query( './table:table-cell', $el ) as $c ) {
					$celler[] = trim( $c->textContent );
				}
				$ut[] = '| ' . implode( ' | ', $celler ) . ' |';
			} elseif ( 'h' === $el->localName ) {
				$niva = max( 1, min( 6, (int) $el->getAttributeNS( 'urn:oasis:names:tc:opendocument:xmlns:text:1.0', 'outline-level' ) ) );
				$ut[] = str_repeat( '#', $niva ) . ' ' . $el->textContent;
			} else {
				$ut[] = $el->textContent;
			}
		}
		return trim( implode( "\n", $ut ) );
	}

	private static function xlsx( $sti ) {
		$zip    = self::apne( $sti );
		$delte  = array();
		$sxml   = self::zipfil( $zip, 'xl/sharedStrings.xml' );
		if ( $sxml && ( $dom = self::dom( $sxml ) ) ) {
			$xp = new DOMXPath( $dom );
			$xp->registerNamespace( 's', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main' );
			foreach ( $xp->query( '//s:si' ) as $si ) {
				$t = '';
				foreach ( $xp->query( './/s:t', $si ) as $tt ) {
					$t .= $tt->textContent;
				}
				$delte[] = $t;
			}
		}
		// Arknavn fra workbook.xml og relasjonene.
		$ark  = array();
		$wb   = self::zipfil( $zip, 'xl/workbook.xml' );
		$rels = self::zipfil( $zip, 'xl/_rels/workbook.xml.rels' );
		$mal  = array();
		if ( $rels && ( $rd = self::dom( $rels ) ) ) {
			foreach ( $rd->getElementsByTagName( 'Relationship' ) as $rel ) {
				$mal[ $rel->getAttribute( 'Id' ) ] = $rel->getAttribute( 'Target' );
			}
		}
		if ( $wb && ( $wd = self::dom( $wb ) ) ) {
			foreach ( $wd->getElementsByTagName( 'sheet' ) as $s ) {
				$rid = $s->getAttributeNS( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id' );
				if ( isset( $mal[ $rid ] ) ) {
					$target = ltrim( $mal[ $rid ], '/' );
					$target = 0 === strpos( $target, 'xl/' ) ? $target : 'xl/' . $target;
					$ark[]  = array( $s->getAttribute( 'name' ), $target );
				}
			}
		}
		$ut = array();
		foreach ( $ark as list( $navn, $fil ) ) {
			$xml = self::zipfil( $zip, $fil );
			$dom = $xml ? self::dom( $xml ) : null;
			if ( ! $dom ) {
				continue;
			}
			$ut[]  = "## Ark: {$navn}";
			$xp    = new DOMXPath( $dom );
			$xp->registerNamespace( 's', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main' );
			$rader = 0;
			foreach ( $xp->query( '//s:sheetData/s:row' ) as $rad ) {
				if ( ++$rader > 5000 ) {
					$ut[] = '[Arket er forkortet etter 5000 rader.]';
					break;
				}
				$celler = array();
				foreach ( $xp->query( './s:c', $rad ) as $c ) {
					$type = $c->getAttribute( 't' );
					$v    = $xp->query( './s:v', $c )->item( 0 );
					if ( 's' === $type && $v ) {
						$verdi = isset( $delte[ (int) $v->textContent ] ) ? $delte[ (int) $v->textContent ] : '';
					} elseif ( 'inlineStr' === $type ) {
						$verdi = $c->textContent;
					} else {
						$verdi = $v ? $v->textContent : '';
					}
					$celler[] = str_replace( array( ';', "\n" ), array( ',', ' ' ), $verdi );
				}
				if ( implode( '', $celler ) !== '' ) {
					$ut[] = implode( ';', $celler );
				}
			}
			$ut[] = '';
		}
		$zip->close();
		return trim( implode( "\n", $ut ) );
	}

	private static function pptx( $sti ) {
		$zip    = self::apne( $sti );
		$lysbil = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$navn = $zip->getNameIndex( $i );
			if ( preg_match( '#^ppt/slides/slide(\d+)\.xml$#', $navn, $m ) ) {
				$lysbil[ (int) $m[1] ] = $navn;
			}
		}
		ksort( $lysbil );
		$ut = array();
		foreach ( $lysbil as $nr => $navn ) {
			$xml = self::zipfil( $zip, $navn );
			$dom = $xml ? self::dom( $xml ) : null;
			if ( ! $dom ) {
				continue;
			}
			$xp = new DOMXPath( $dom );
			$xp->registerNamespace( 'a', 'http://schemas.openxmlformats.org/drawingml/2006/main' );
			$ut[] = "## Lysbilde {$nr}";
			foreach ( $xp->query( '//a:p' ) as $p ) {
				$t = '';
				foreach ( $xp->query( './/a:t', $p ) as $tt ) {
					$t .= $tt->textContent;
				}
				if ( '' !== trim( $t ) ) {
					$ut[] = $t;
				}
			}
			$ut[] = '';
		}
		$zip->close();
		return trim( implode( "\n", $ut ) );
	}
}
