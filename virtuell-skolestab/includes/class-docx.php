<?php
/**
 * Gjør Markdown om til et Word-dokument (.docx) uten eksterne bibliotek.
 *
 * Støtter overskrifter, avsnitt, punktlister og nummererte lister i tre nivåer,
 * tabeller, sitater, kodeblokker, skillelinjer, sideskift (<<<SIDESKIFT>>>),
 * fet, kursiv, kode og lenker.
 */

defined( 'ABSPATH' ) || exit;

class SKS_Docx {

	/** @var array Relasjoner for lenker. */
	private $lenker = array();

	/** @var array Nummererte lister (hver får sin egen nummerering). */
	private $nummereringer = array();

	public static function lag( $markdown, $sti, $tittel = '' ) {
		$lager = new self();
		$lager->skriv( (string) $markdown, $sti, $tittel );
	}

	private function skriv( $markdown, $sti, $tittel ) {
		$kropp = $this->blokker( $markdown );
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new Exception( __( 'Serveren mangler PHP-utvidelsen zip, som trengs for å lage Word-filer.', 'virtuell-skolestab' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $sti, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			throw new Exception( __( 'Klarte ikke å lage Word-filen.', 'virtuell-skolestab' ) );
		}
		$zip->addFromString( '[Content_Types].xml', $this->innholdstyper() );
		$zip->addFromString( '_rels/.rels', $this->rot_relasjoner() );
		$zip->addFromString( 'docProps/core.xml', $this->kjerneegenskaper( $tittel ) );
		$zip->addFromString( 'docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Virtuell skolestab</Application></Properties>' );
		$zip->addFromString( 'word/document.xml', $this->dokument( $kropp ) );
		$zip->addFromString( 'word/styles.xml', $this->stiler() );
		$zip->addFromString( 'word/numbering.xml', $this->nummerering() );
		$zip->addFromString( 'word/settings.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:defaultTabStop w:val="709"/><w:characterSpacingControl w:val="doNotCompress"/><w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>' );
		$zip->addFromString( 'word/footer1.xml', $this->bunntekst() );
		$zip->addFromString( 'word/_rels/document.xml.rels', $this->dokument_relasjoner() );
		$zip->close();
	}

	/* ------------------------------------------------------------------ */
	/* Markdown til WordprocessingML                                       */
	/* ------------------------------------------------------------------ */

	private function blokker( $md ) {
		$md     = str_replace( array( "\r\n", "\r" ), "\n", $md );
		$linjer = explode( "\n", $md );
		$ut     = '';
		$avsnitt = array();
		$n      = count( $linjer );
		$liste_num = null;
		$i      = 0;

		$tom_avsnitt = function () use ( &$avsnitt, &$ut ) {
			if ( $avsnitt ) {
				// Linjer rett under hverandre beholder linjeskiftet (som i topptekstfeltene i malen).
				$ut     .= $this->p( implode( "\n", $avsnitt ) );
				$avsnitt = array();
			}
		};

		while ( $i < $n ) {
			$linje = $linjer[ $i ];
			$trim  = trim( $linje );

			if ( '' === $trim ) {
				$tom_avsnitt();
				$liste_num = null;
				$i++;
				continue;
			}
			if ( '<<<SIDESKIFT>>>' === $trim ) {
				$tom_avsnitt();
				$ut .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
				$i++;
				continue;
			}
			// Kodeblokk.
			if ( 0 === strpos( $trim, '```' ) ) {
				$tom_avsnitt();
				$i++;
				while ( $i < $n && 0 !== strpos( trim( $linjer[ $i ] ), '```' ) ) {
					$ut .= '<w:p><w:pPr><w:pStyle w:val="Kode"/></w:pPr>' . $this->run( $linjer[ $i ], array() ) . '</w:p>';
					$i++;
				}
				$i++;
				continue;
			}
			// Overskrift.
			if ( preg_match( '/^(#{1,6})\s+(.*?)\s*#*\s*$/u', $trim, $m ) ) {
				$tom_avsnitt();
				$niva = min( 4, strlen( $m[1] ) );
				$ut  .= '<w:p><w:pPr><w:pStyle w:val="Heading' . $niva . '"/></w:pPr>' . $this->inline( $m[2] ) . '</w:p>';
				$i++;
				continue;
			}
			// Skillelinje.
			if ( preg_match( '/^([-*_])(\s*\1){2,}$/', $trim ) ) {
				$tom_avsnitt();
				$ut .= '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="BFBFBF"/></w:pBdr></w:pPr></w:p>';
				$i++;
				continue;
			}
			// Tabell.
			if ( 0 === strpos( $trim, '|' ) && $i + 1 < $n && preg_match( '/^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', trim( $linjer[ $i + 1 ] ) ) ) {
				$tom_avsnitt();
				$rader = array( $this->celler( $trim ) );
				$i    += 2;
				while ( $i < $n && 0 === strpos( trim( $linjer[ $i ] ), '|' ) ) {
					$rader[] = $this->celler( trim( $linjer[ $i ] ) );
					$i++;
				}
				$ut .= $this->tabell( $rader );
				continue;
			}
			// Sitat.
			if ( 0 === strpos( $trim, '>' ) ) {
				$tom_avsnitt();
				$sitat = array();
				while ( $i < $n && 0 === strpos( trim( $linjer[ $i ] ), '>' ) ) {
					$sitat[] = ltrim( substr( trim( $linjer[ $i ] ), 1 ) );
					$i++;
				}
				foreach ( preg_split( '/\n\s*\n/', implode( "\n", $sitat ) ) as $del ) {
					$ut .= '<w:p><w:pPr><w:pStyle w:val="Sitat"/></w:pPr>' . $this->inline( preg_replace( '/\s*\n\s*/', ' ', $del ) ) . '</w:p>';
				}
				continue;
			}
			// Listepunkt.
			if ( preg_match( '/^(\s*)([-*+•]|\d+[.)])\s+(.*)$/u', $linje, $m ) ) {
				$tom_avsnitt();
				$innrykk = strlen( str_replace( "\t", '    ', $m[1] ) );
				$niva    = min( 2, intdiv( $innrykk, 2 ) );
				$tekst   = $m[3];
				$i++;
				// Fortsettelseslinjer som hører til punktet.
				while ( $i < $n && '' !== trim( $linjer[ $i ] ) && preg_match( '/^\s+\S/', $linjer[ $i ] ) && ! preg_match( '/^\s*([-*+•]|\d+[.)])\s+/u', $linjer[ $i ] ) ) {
					$tekst .= ' ' . trim( $linjer[ $i ] );
					$i++;
				}
				if ( ctype_digit( substr( $m[2], 0, 1 ) ) ) {
					if ( null === $liste_num ) {
						$liste_num             = 3 + count( $this->nummereringer );
						$this->nummereringer[] = $liste_num;
					}
					$num = $liste_num;
				} else {
					$num = 1;
				}
				$ut .= '<w:p><w:pPr><w:pStyle w:val="ListParagraph"/><w:numPr><w:ilvl w:val="' . $niva . '"/><w:numId w:val="' . $num . '"/></w:numPr><w:spacing w:after="60"/></w:pPr>' . $this->inline( $tekst ) . '</w:p>';
				continue;
			}
			$liste_num  = null;
			$avsnitt[] = $trim;
			$i++;
		}
		$tom_avsnitt();
		return $ut;
	}

	private function p( $tekst ) {
		return '<w:p>' . $this->inline( $tekst ) . '</w:p>';
	}

	private function celler( $linje ) {
		$linje = trim( $linje );
		$linje = preg_replace( '/^\||\|$/', '', $linje );
		$deler = preg_split( '/(?<!\\\\)\|/', $linje );
		return array_map(
			function ( $c ) {
				return trim( str_replace( '\\|', '|', $c ) );
			},
			$deler
		);
	}

	/** Farger for cellemarkørene {{lav}}, {{middels}} og {{hoy}} (risikonivå i eldre ROS-saker). */
	const FARGER = array(
		'lav'     => 'CFE8D5',
		'middels' => 'FCE7B0',
		'hoy'     => 'F8C9C4',
	);

	private static function ren_tekst( $t ) {
		$t = preg_replace( '/^\{\{(?:lav|middels|hoy)\}\}/', '', (string) $t );
		$t = str_replace( array( '**', '__', '`' ), '', $t );
		$t = preg_replace( '/\[([^\]]+)\]\([^)]+\)/', '$1', $t );
		return $t;
	}

	/**
	 * Kolonnebredder etter innholdet: korte kolonner (ID, tall) blir smale, tekstkolonner brede.
	 */
	private function bredder( array $rader, $kolonner ) {
		$total = 9070;
		$min   = array();
		$vekt  = array();
		for ( $k = 0; $k < $kolonner; $k++ ) {
			$hode      = self::ren_tekst( $rader[0][ $k ] ?? '' );
			$min[ $k ] = max( 480, min( 1500, mb_strlen( $hode ) * 115 + 240 ) );
			$sum       = 0;
			$antall    = 0;
			foreach ( array_slice( $rader, 1 ) as $rad ) {
				$linjer = preg_split( '/<br\s*\/?>|\n/', self::ren_tekst( $rad[ $k ] ?? '' ) );
				$sum   += min( 400, max( array_map( 'mb_strlen', $linjer ) ) );
				$antall++;
			}
			$vekt[ $k ] = max( 1, $antall ? $sum / $antall : mb_strlen( $hode ) );
		}
		$rest = $total - array_sum( $min );
		if ( $rest < 0 ) {
			return array_fill( 0, $kolonner, (int) floor( $total / max( 1, $kolonner ) ) );
		}
		$ut = array();
		for ( $k = 0; $k < $kolonner; $k++ ) {
			// Kvadratroten demper forskjellen mellom middels og veldig lange tekstkolonner.
			$ut[ $k ] = $min[ $k ] + (int) floor( $rest * sqrt( $vekt[ $k ] ) / array_sum( array_map( 'sqrt', $vekt ) ) );
		}
		return $ut;
	}

	private function tabell( array $rader ) {
		$kolonner = max( array_map( 'count', $rader ) );
		$bredder  = $this->bredder( $rader, $kolonner );
		$x        = '<w:tbl><w:tblPr><w:tblStyle w:val="Tabell"/><w:tblW w:w="5000" w:type="pct"/><w:tblLayout w:type="fixed"/><w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="0" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid>';
		for ( $k = 0; $k < $kolonner; $k++ ) {
			$x .= '<w:gridCol w:w="' . $bredder[ $k ] . '"/>';
		}
		$x .= '</w:tblGrid>';
		foreach ( $rader as $r => $celler ) {
			$x .= '<w:tr>' . ( 0 === $r ? '<w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>' : '<w:trPr><w:cantSplit/></w:trPr>' );
			for ( $k = 0; $k < $kolonner; $k++ ) {
				$tekst = isset( $celler[ $k ] ) ? $celler[ $k ] : '';
				$fyll  = 0 === $r ? 'DCE6F2' : null;
				if ( preg_match( '/^\{\{(lav|middels|hoy)\}\}/', $tekst, $m ) ) {
					$fyll  = self::FARGER[ $m[1] ];
					$tekst = substr( $tekst, strlen( $m[0] ) );
				}
				$x .= '<w:tc><w:tcPr><w:tcW w:w="' . $bredder[ $k ] . '" w:type="dxa"/>' . ( $fyll ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $fyll . '"/>' : '' ) . '</w:tcPr>';
				$fmt = $kolonner >= 6 ? array( 'sz' => 19 ) : array();
				if ( 0 === $r ) {
					$fmt['b'] = true;
				}
				$x .= '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr>' . $this->inline( $tekst, $fmt ) . '</w:p></w:tc>';
			}
			$x .= '</w:tr>';
		}
		return $x . '</w:tbl><w:p/>';
	}

	/**
	 * Inline-formatering: **fet**, *kursiv*, _kursiv_, `kode` og [lenker](https://…).
	 */
	private function inline( $tekst, array $fmt = array() ) {
		$tekst = str_replace( array( '<br>', '<br/>', '<br />' ), "\n", $tekst );
		$monster = '/\*\*(.+?)\*\*|__(.+?)__|\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)|`([^`]+)`|(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])|(?<![\w])_(?!\s)(.+?)(?<!\s)_(?![\w])/u';
		$ut      = '';
		$pos     = 0;
		while ( preg_match( $monster, $tekst, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			$start = $m[0][1];
			if ( $start > $pos ) {
				$ut .= $this->run( substr( $tekst, $pos, $start - $pos ), $fmt );
			}
			if ( isset( $m[1] ) && '' !== $m[1][0] && -1 !== $m[1][1] ) {
				$ut .= $this->inline( $m[1][0], $fmt + array( 'b' => true ) );
			} elseif ( isset( $m[2] ) && '' !== $m[2][0] && -1 !== $m[2][1] ) {
				$ut .= $this->inline( $m[2][0], $fmt + array( 'b' => true ) );
			} elseif ( isset( $m[3] ) && '' !== $m[3][0] && -1 !== $m[3][1] ) {
				$ut .= $this->lenke( $m[3][0], $m[4][0] );
			} elseif ( isset( $m[5] ) && '' !== $m[5][0] && -1 !== $m[5][1] ) {
				$ut .= $this->run( $m[5][0], $fmt + array( 'kode' => true ) );
			} elseif ( isset( $m[6] ) && '' !== $m[6][0] && -1 !== $m[6][1] ) {
				$ut .= $this->inline( $m[6][0], $fmt + array( 'i' => true ) );
			} elseif ( isset( $m[7] ) && '' !== $m[7][0] && -1 !== $m[7][1] ) {
				$ut .= $this->inline( $m[7][0], $fmt + array( 'i' => true ) );
			}
			$pos = $start + strlen( $m[0][0] );
		}
		if ( $pos < strlen( $tekst ) ) {
			$ut .= $this->run( substr( $tekst, $pos ), $fmt );
		}
		return $ut;
	}

	private function run( $tekst, array $fmt ) {
		if ( '' === $tekst ) {
			return '';
		}
		$rpr = '';
		if ( ! empty( $fmt['stil'] ) ) {
			$rpr .= '<w:rStyle w:val="' . $fmt['stil'] . '"/>';
		}
		if ( ! empty( $fmt['kode'] ) ) {
			$rpr .= '<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/>';
		}
		if ( ! empty( $fmt['b'] ) ) {
			$rpr .= '<w:b/><w:bCs/>';
		}
		if ( ! empty( $fmt['i'] ) ) {
			$rpr .= '<w:i/><w:iCs/>';
		}
		if ( ! empty( $fmt['sz'] ) ) {
			$rpr .= '<w:sz w:val="' . (int) $fmt['sz'] . '"/><w:szCs w:val="' . (int) $fmt['sz'] . '"/>';
		}
		$x     = '';
		$linjer = explode( "\n", $tekst );
		foreach ( $linjer as $k => $l ) {
			if ( $k > 0 ) {
				$x .= '<w:r>' . ( $rpr ? '<w:rPr>' . $rpr . '</w:rPr>' : '' ) . '<w:br/></w:r>';
			}
			if ( '' !== $l ) {
				$x .= '<w:r>' . ( $rpr ? '<w:rPr>' . $rpr . '</w:rPr>' : '' ) . '<w:t xml:space="preserve">' . self::xml( $l ) . '</w:t></w:r>';
			}
		}
		return $x;
	}

	private function lenke( $tekst, $url ) {
		$rid                  = 'rIdL' . ( count( $this->lenker ) + 1 );
		$this->lenker[ $rid ] = $url;
		return '<w:hyperlink r:id="' . $rid . '" w:history="1">' . $this->run( $tekst, array( 'stil' => 'Hyperlink' ) ) . '</w:hyperlink>';
	}

	public static function xml( $s ) {
		$s = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $s );
		return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/* ------------------------------------------------------------------ */
	/* Pakkedelene                                                         */
	/* ------------------------------------------------------------------ */

	private function dokument( $kropp ) {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<w:body>' . $kropp
			. '<w:sectPr><w:footerReference w:type="default" r:id="rIdFot"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417" w:header="708" w:footer="567" w:gutter="0"/></w:sectPr>'
			. '</w:body></w:document>';
	}

	private function bunntekst() {
		$tekst = apply_filters( 'sks_docx_bunntekst', __( 'Utarbeidet med KI-støtte i Virtuell skolestab. Kontroller fakta, tall og lovhenvisninger før bruk.', 'virtuell-skolestab' ) );
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<w:p><w:pPr><w:pStyle w:val="Footer"/><w:tabs><w:tab w:val="right" w:pos="9072"/></w:tabs></w:pPr>'
			. '<w:r><w:t xml:space="preserve">' . self::xml( $tekst ) . '</w:t></w:r><w:r><w:tab/></w:r>'
			. '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>'
			. '</w:p></w:ftr>';
	}

	private function innholdstyper() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
			. '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
			. '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
			. '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
			. '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
			. '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
			. '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
			. '</Types>';
	}

	private function rot_relasjoner() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
			. '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
			. '</Relationships>';
	}

	private function dokument_relasjoner() {
		$x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rIdStil" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '<Relationship Id="rIdNum" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/>'
			. '<Relationship Id="rIdInn" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/>'
			. '<Relationship Id="rIdFot" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>';
		foreach ( $this->lenker as $rid => $url ) {
			$x .= '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="' . self::xml( $url ) . '" TargetMode="External"/>';
		}
		return $x . '</Relationships>';
	}

	private function kjerneegenskaper( $tittel ) {
		$naa = gmdate( 'Y-m-d\TH:i:s\Z' );
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
			. '<dc:title>' . self::xml( $tittel ) . '</dc:title><dc:creator>Virtuell skolestab</dc:creator><dc:language>nb-NO</dc:language>'
			. '<dcterms:created xsi:type="dcterms:W3CDTF">' . $naa . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $naa . '</dcterms:modified>'
			. '</cp:coreProperties>';
	}

	private function nummerering() {
		$x  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">';
		$x .= '<w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="hybridMultilevel"/>';
		$tegn = array( '•', '◦', '▪' );
		foreach ( $tegn as $niva => $t ) {
			$x .= '<w:lvl w:ilvl="' . $niva . '"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="' . $t . '"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="' . ( 720 + 360 * $niva ) . '" w:hanging="360"/></w:pPr></w:lvl>';
		}
		$x .= '</w:abstractNum><w:abstractNum w:abstractNumId="1"><w:multiLevelType w:val="hybridMultilevel"/>';
		$format = array( array( 'decimal', '%1.' ), array( 'lowerLetter', '%2)' ), array( 'lowerRoman', '%3.' ) );
		foreach ( $format as $niva => $f ) {
			$x .= '<w:lvl w:ilvl="' . $niva . '"><w:start w:val="1"/><w:numFmt w:val="' . $f[0] . '"/><w:lvlText w:val="' . $f[1] . '"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="' . ( 720 + 360 * $niva ) . '" w:hanging="360"/></w:pPr></w:lvl>';
		}
		$x .= '</w:abstractNum>';
		$x .= '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num>';
		$x .= '<w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num>';
		foreach ( $this->nummereringer as $num ) {
			$x .= '<w:num w:numId="' . $num . '"><w:abstractNumId w:val="1"/>';
			for ( $niva = 0; $niva < 3; $niva++ ) {
				$x .= '<w:lvlOverride w:ilvl="' . $niva . '"><w:startOverride w:val="1"/></w:lvlOverride>';
			}
			$x .= '</w:num>';
		}
		return $x . '</w:numbering>';
	}

	private function stiler() {
		$overskrift = function ( $niva, $storrelse, $farge, $for, $kursiv = false ) {
			return '<w:style w:type="paragraph" w:styleId="Heading' . $niva . '"><w:name w:val="heading ' . $niva . '"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:uiPriority w:val="9"/><w:qFormat/>'
				. '<w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="' . $for . '" w:after="120"/><w:outlineLvl w:val="' . ( $niva - 1 ) . '"/></w:pPr>'
				. '<w:rPr><w:rFonts w:ascii="Calibri Light" w:hAnsi="Calibri Light" w:cs="Calibri Light"/><w:b/><w:bCs/>' . ( $kursiv ? '<w:i/>' : '' ) . '<w:color w:val="' . $farge . '"/><w:sz w:val="' . $storrelse . '"/><w:szCs w:val="' . $storrelse . '"/></w:rPr></w:style>';
		};
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
			. '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="nb-NO" w:eastAsia="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault>'
			. '<w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
			. '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
			. $overskrift( 1, 34, '1F3864', 240 )
			. $overskrift( 2, 27, '2F5496', 300 )
			. $overskrift( 3, 24, '2F5496', 240 )
			. $overskrift( 4, 22, '404040', 200, true )
			. '<w:style w:type="paragraph" w:styleId="ListParagraph"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/><w:uiPriority w:val="34"/><w:qFormat/><w:pPr><w:ind w:left="720"/><w:contextualSpacing/></w:pPr></w:style>'
			. '<w:style w:type="paragraph" w:customStyle="1" w:styleId="Sitat"><w:name w:val="Sitat"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:pBdr><w:left w:val="single" w:sz="18" w:space="8" w:color="BFBFBF"/></w:pBdr><w:ind w:left="567"/></w:pPr><w:rPr><w:i/><w:color w:val="404040"/></w:rPr></w:style>'
			. '<w:style w:type="paragraph" w:customStyle="1" w:styleId="Kode"><w:name w:val="Kode"/><w:basedOn w:val="Normal"/><w:pPr><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr><w:rPr><w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/><w:sz w:val="19"/></w:rPr></w:style>'
			. '<w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:after="0"/></w:pPr><w:rPr><w:color w:val="7F7F7F"/><w:sz w:val="16"/><w:szCs w:val="16"/></w:rPr></w:style>'
			. '<w:style w:type="character" w:styleId="Hyperlink"><w:name w:val="Hyperlink"/><w:rPr><w:color w:val="0563C1"/><w:u w:val="single"/></w:rPr></w:style>'
			. '<w:style w:type="table" w:customStyle="1" w:styleId="Tabell"><w:name w:val="Tabell"/><w:tblPr><w:tblBorders>'
			. '<w:top w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/><w:left w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/><w:bottom w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/><w:right w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/><w:insideH w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/>'
			. '</w:tblBorders><w:tblCellMar><w:left w:w="85" w:type="dxa"/><w:right w:w="85" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style>'
			. '</w:styles>';
	}
}
