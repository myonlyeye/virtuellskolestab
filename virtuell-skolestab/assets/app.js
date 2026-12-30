/**
 * Virtuell skolestab – grensesnittet i blokken.
 *
 * Nettleseren styrer arbeidsgangen: den spør serveren hvilke steg som kan kjøres,
 * starter dem (flere rådgivere samtidig) og følger med til alt er ferdig.
 * Hvert steg kjører på serveren, så saken fortsetter der den slapp hvis fanen lukkes.
 */
( function () {
	'use strict';

	var K = window.sksKonfig;
	if ( ! K ) {
		return;
	}

	/* ------------------------------------------------------------------ */
	/* Hjelpefunksjoner                                                    */
	/* ------------------------------------------------------------------ */

	function h( tag, attr ) {
		var node = document.createElement( tag );
		attr = attr || {};
		Object.keys( attr ).forEach( function ( k ) {
			var v = attr[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'class' ) {
				node.className = v;
			} else if ( k.indexOf( 'on' ) === 0 && typeof v === 'function' ) {
				node.addEventListener( k.slice( 2 ), v );
			} else if ( k === 'html' ) {
				node.innerHTML = v; // Brukes bare med HTML fra md() som er escapet.
			} else if ( v === true ) {
				node.setAttribute( k, '' );
			} else {
				node.setAttribute( k, v );
			}
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			leggTil( node, arguments[ i ] );
		}
		return node;
	}

	function leggTil( node, barn ) {
		if ( barn === null || barn === undefined || barn === false ) {
			return;
		}
		if ( Array.isArray( barn ) ) {
			barn.forEach( function ( b ) {
				leggTil( node, b );
			} );
		} else if ( barn instanceof Node ) {
			node.appendChild( barn );
		} else {
			node.appendChild( document.createTextNode( String( barn ) ) );
		}
	}

	function url( sti, query ) {
		var u = K.rot + sti;
		if ( query ) {
			u += ( u.indexOf( '?' ) === -1 ? '?' : '&' ) + query;
		}
		return u;
	}

	function api( sti, valg ) {
		valg = valg || {};
		var init = {
			method: valg.metode || 'GET',
			credentials: 'same-origin',
			headers: { 'X-SKS-Klient': '1' },
		};
		if ( K.nonce ) {
			init.headers[ 'X-WP-Nonce' ] = K.nonce;
		}
		if ( valg.json ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( valg.json );
		}
		return fetch( url( sti, valg.query ), init ).then( function ( svar ) {
			return svar.text().then( function ( tekst ) {
				var data = null;
				try {
					data = tekst ? JSON.parse( tekst ) : null;
				} catch ( e ) {
					data = null;
				}
				if ( ! svar.ok ) {
					var feil = new Error( ( data && data.message ) || 'Serveren svarte med feil ' + svar.status + '.' );
					feil.status = svar.status;
					feil.kode = data && data.code;
					throw feil;
				}
				return data;
			} );
		} );
	}

	function esc( s ) {
		return String( s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	/** Enkel og trygg Markdown til HTML. All tekst escapes før formatering. */
	function md( kilde ) {
		var linjer = String( kilde || '' ).replace( /\r\n?/g, '\n' ).split( '\n' );
		var ut = [];
		var avsnitt = [];
		var liste = null;

		function inline( t ) {
			t = esc( t );
			t = t.replace( /`([^`]+)`/g, '<code>$1</code>' );
			t = t.replace( /\*\*(.+?)\*\*/g, '<strong>$1</strong>' );
			t = t.replace( /__(.+?)__/g, '<strong>$1</strong>' );
			t = t.replace( /(^|[^\w*])\*(?!\s)(.+?)\*(?![\w*])/g, '$1<em>$2</em>' );
			t = t.replace( /(^|[^\w])_(?!\s)(.+?)_(?![\w])/g, '$1<em>$2</em>' );
			t = t.replace( /\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, function ( m, tekst, lenke ) {
				return '<a href="' + lenke + '" target="_blank" rel="noopener noreferrer">' + tekst + '</a>';
			} );
			return t;
		}
		function tomAvsnitt() {
			if ( avsnitt.length ) {
				ut.push( '<p>' + avsnitt.map( inline ).join( '<br>' ) + '</p>' );
				avsnitt = [];
			}
		}
		function lukkListe() {
			if ( liste ) {
				ut.push( '</' + liste + '>' );
				liste = null;
			}
		}
		function celler( l ) {
			return l.trim().replace( /^\||\|$/g, '' ).split( '|' ).map( function ( c ) {
				return c.trim();
			} );
		}
		// En celle kan begynne med {{lav}}, {{middels}} eller {{hoy}}. Det er fargen for risikonivået i
		// risikotabellene fra eldre ROS-saker, og den beholdes så de sakene fortsatt vises riktig.
		function celle( tag, c ) {
			var f = c.match( /^\{\{(lav|middels|hoy)\}\}/ );
			if ( f ) {
				c = c.slice( f[ 0 ].length );
			}
			var klasser = ( f ? 'sks-risiko-' + f[ 1 ] : '' ) + ( c.length && c.length <= 4 ? ' sks-smal' : '' );
			return '<' + tag + ( klasser.trim() ? ' class="' + klasser.trim() + '"' : '' ) + '>' + c.split( /<br\s*\/?>/i ).map( inline ).join( '<br>' ) + '</' + tag + '>';
		}

		for ( var i = 0; i < linjer.length; i++ ) {
			var l = linjer[ i ];
			var t = l.trim();
			var m;
			if ( ! t ) {
				tomAvsnitt();
				lukkListe();
				continue;
			}
			if ( t === '<<<SIDESKIFT>>>' ) {
				continue;
			}
			if ( t.indexOf( '```' ) === 0 ) {
				tomAvsnitt();
				lukkListe();
				var kode = [];
				i++;
				while ( i < linjer.length && linjer[ i ].trim().indexOf( '```' ) !== 0 ) {
					kode.push( esc( linjer[ i ] ) );
					i++;
				}
				ut.push( '<pre><code>' + kode.join( '\n' ) + '</code></pre>' );
				continue;
			}
			if ( ( m = t.match( /^(#{1,6})\s+(.*?)\s*#*$/ ) ) ) {
				tomAvsnitt();
				lukkListe();
				var n = Math.min( 6, m[ 1 ].length + 1 );
				ut.push( '<h' + n + '>' + inline( m[ 2 ] ) + '</h' + n + '>' );
				continue;
			}
			if ( /^([-*_])(\s*\1){2,}$/.test( t ) ) {
				tomAvsnitt();
				lukkListe();
				ut.push( '<hr>' );
				continue;
			}
			if ( t.charAt( 0 ) === '|' && i + 1 < linjer.length && /^\|?\s*:?-{2,}/.test( linjer[ i + 1 ].trim() ) ) {
				tomAvsnitt();
				lukkListe();
				var tab = '<div class="sks-tabell"><table><thead><tr>' + celler( t ).map( function ( c ) {
					return celle( 'th', c );
				} ).join( '' ) + '</tr></thead><tbody>';
				i += 2;
				while ( i < linjer.length && linjer[ i ].trim().charAt( 0 ) === '|' ) {
					tab += '<tr>' + celler( linjer[ i ] ).map( function ( c ) {
						return celle( 'td', c );
					} ).join( '' ) + '</tr>';
					i++;
				}
				i--;
				ut.push( tab + '</tbody></table></div>' );
				continue;
			}
			if ( t.charAt( 0 ) === '>' ) {
				tomAvsnitt();
				lukkListe();
				ut.push( '<blockquote>' + inline( t.replace( /^>\s?/, '' ) ) + '</blockquote>' );
				continue;
			}
			if ( ( m = l.match( /^(\s*)([-*+•]|\d+[.)])\s+(.*)$/ ) ) ) {
				tomAvsnitt();
				var type = /\d/.test( m[ 2 ] ) ? 'ol' : 'ul';
				if ( liste !== type ) {
					lukkListe();
					ut.push( '<' + type + '>' );
					liste = type;
				}
				var klasse = m[ 1 ].length >= 2 ? ' class="sks-niva2"' : '';
				ut.push( '<li' + klasse + '>' + inline( m[ 3 ] ) + '</li>' );
				continue;
			}
			lukkListe();
			avsnitt.push( t );
		}
		tomAvsnitt();
		lukkListe();
		return ut.join( '\n' );
	}

	/* Elementer som kan rulles, og en nøkkel som er lik fra én tegning til den neste. */
	var RULLBARE = '.sks-notat, .sks-papir, .sks-planboks, .sks-diff-tekst, .sks-tabell, .sks-md pre, textarea';
	function rulleNokkel( el ) {
		if ( el.getAttribute( 'data-rulle' ) ) {
			return el.getAttribute( 'data-rulle' );
		}
		var forelder = el.parentElement ? el.parentElement.closest( '[data-rulle]' ) : null;
		var omrade = forelder || el.ownerDocument;
		var like = Array.prototype.filter.call( omrade.querySelectorAll( el.tagName ), function ( x ) {
			return x.className === el.className;
		} );
		return ( forelder ? forelder.getAttribute( 'data-rulle' ) : '' ) + '|' + el.tagName + '.' + el.className + '|' + like.indexOf( el );
	}

	function storrelse( b ) {
		if ( b < 1024 ) {
			return b + ' B';
		}
		if ( b < 1024 * 1024 ) {
			return Math.round( b / 1024 ) + ' kB';
		}
		return ( b / 1024 / 1024 ).toFixed( 1 ).replace( '.', ',' ) + ' MB';
	}

	function varighet( sek ) {
		sek = Math.max( 0, Math.round( sek ) );
		var m = Math.floor( sek / 60 );
		var s = sek % 60;
		return m + ':' + ( s < 10 ? '0' : '' ) + s;
	}

	function dato( iso ) {
		try {
			return new Date( iso ).toLocaleString( 'nb-NO', { dateStyle: 'medium', timeStyle: 'short' } );
		} catch ( e ) {
			return iso;
		}
	}

	function tall( n ) {
		return ( n || 0 ).toLocaleString( 'nb-NO' );
	}

	function initialer( navn ) {
		var ord = String( navn ).split( /\s+/ ).filter( function ( o ) {
			return o.length > 2 || o === o.toUpperCase();
		} );
		return ( ( ord[ 0 ] || '?' ).charAt( 0 ) + ( ord[ 1 ] ? ord[ 1 ].charAt( 0 ) : '' ) ).toUpperCase();
	}

	/* ------------------------------------------------------------------ */
	/* Sammenligning av versjoner                                          */
	/* ------------------------------------------------------------------ */

	/** Lengste felles delfølge som en liste med operasjoner: ['=', a, b], ['-', a], ['+', b]. */
	function lcs( a, b ) {
		var n = a.length;
		var m = b.length;
		var dp = [];
		for ( var i = 0; i <= n; i++ ) {
			dp.push( new Int32Array( m + 1 ) );
		}
		for ( i = n - 1; i >= 0; i-- ) {
			for ( var j = m - 1; j >= 0; j-- ) {
				dp[ i ][ j ] = a[ i ] === b[ j ] ? dp[ i + 1 ][ j + 1 ] + 1 : Math.max( dp[ i + 1 ][ j ], dp[ i ][ j + 1 ] );
			}
		}
		var ops = [];
		i = 0;
		j = 0;
		while ( i < n && j < m ) {
			if ( a[ i ] === b[ j ] ) {
				ops.push( [ '=', a[ i ], b[ j ] ] );
				i++;
				j++;
			} else if ( dp[ i + 1 ][ j ] >= dp[ i ][ j + 1 ] ) {
				ops.push( [ '-', a[ i++ ] ] );
			} else {
				ops.push( [ '+', b[ j++ ] ] );
			}
		}
		while ( i < n ) {
			ops.push( [ '-', a[ i++ ] ] );
		}
		while ( j < m ) {
			ops.push( [ '+', b[ j++ ] ] );
		}
		return ops;
	}

	/** Endringer innenfor ett avsnitt, ord for ord. */
	function ordDiff( fra, til ) {
		var a = fra.split( /(\s+)/ );
		var b = til.split( /(\s+)/ );
		var node = h( 'p', {} );
		if ( a.length * b.length > 400000 ) {
			node.append( h( 'del', {}, fra ), ' ', h( 'ins', {}, til ) );
			return node;
		}
		lcs( a, b ).forEach( function ( op ) {
			if ( op[ 0 ] === '=' ) {
				node.append( op[ 1 ] );
			} else {
				node.append( h( op[ 0 ] === '-' ? 'del' : 'ins', {}, op[ 1 ] ) );
			}
		} );
		return node;
	}

	/** Sammenligner to versjoner avsnitt for avsnitt, og ord for ord i avsnitt som er endret. */
	function tegnDiff( fra, til ) {
		var avsnitt = function ( t ) {
			return String( t ).replace( /\r\n?/g, '\n' ).split( /\n\s*\n/ ).map( function ( x ) {
				return x.trim();
			} ).filter( Boolean );
		};
		var ops = lcs( avsnitt( fra ), avsnitt( til ) );
		var ut = h( 'div', {} );
		var teller = { endret: 0, nye: 0, borte: 0 };
		var like = [];
		// Lange strekk med uendrede avsnitt vises som en linje, med ett avsnitt på hver side.
		function tomLike( vedSlutt ) {
			if ( ! like.length ) {
				return;
			}
			var vedStart = ! ut.childNodes.length;
			if ( like.length <= 3 ) {
				like.forEach( function ( l ) {
					ut.append( h( 'p', { class: 'sks-diff-lik' }, l ) );
				} );
			} else {
				var skjult = like.length - ( vedStart ? 0 : 1 ) - ( vedSlutt ? 0 : 1 );
				if ( ! vedStart ) {
					ut.append( h( 'p', { class: 'sks-diff-lik' }, like[ 0 ] ) );
				}
				ut.append( h( 'p', { class: 'sks-diff-hopp' }, '… ' + skjult + ' avsnitt uten endringer …' ) );
				if ( ! vedSlutt ) {
					ut.append( h( 'p', { class: 'sks-diff-lik' }, like[ like.length - 1 ] ) );
				}
			}
			like = [];
		}
		for ( var i = 0; i < ops.length; i++ ) {
			var op = ops[ i ];
			if ( op[ 0 ] === '=' ) {
				like.push( op[ 1 ] );
				continue;
			}
			tomLike( false );
			// Par sammen fjernede og nye avsnitt som står ved siden av hverandre.
			var borte = [];
			var nye = [];
			while ( i < ops.length && ops[ i ][ 0 ] !== '=' ) {
				( ops[ i ][ 0 ] === '-' ? borte : nye ).push( ops[ i ][ 1 ] );
				i++;
			}
			i--;
			var par = Math.min( borte.length, nye.length );
			for ( var k = 0; k < par; k++ ) {
				ut.append( h( 'div', { class: 'sks-diff-endret' }, ordDiff( borte[ k ], nye[ k ] ) ) );
				teller.endret++;
			}
			borte.slice( par ).forEach( function ( t ) {
				ut.append( h( 'div', { class: 'sks-diff-borte' }, h( 'p', {}, h( 'del', {}, t ) ) ) );
				teller.borte++;
			} );
			nye.slice( par ).forEach( function ( t ) {
				ut.append( h( 'div', { class: 'sks-diff-ny' }, h( 'p', {}, h( 'ins', {}, t ) ) ) );
				teller.nye++;
			} );
		}
		tomLike( true );
		var sammendrag = [];
		if ( teller.endret ) {
			sammendrag.push( teller.endret + ' avsnitt endret' );
		}
		if ( teller.nye ) {
			sammendrag.push( teller.nye + ' nye' );
		}
		if ( teller.borte ) {
			sammendrag.push( teller.borte + ' fjernet' );
		}
		return h( 'div', {},
			h( 'p', { class: 'sks-hjelp' }, sammendrag.length ? sammendrag.join( ', ' ) + '. Ny tekst er grønn, fjernet tekst er rød og gjennomstreket.' : 'Ingen forskjeller.' ),
			h( 'div', { class: 'sks-diff-tekst' }, ut )
		);
	}

	var STATUSTEKST = {
		venter: 'Venter',
		kjorer: 'Arbeider',
		ferdig: 'Ferdig',
		feil: 'Stoppet',
	};

	/* ------------------------------------------------------------------ */
	/* Appen                                                               */
	/* ------------------------------------------------------------------ */

	function App( rot ) {
		this.rot = rot;
		this.visning = 'liste';
		this.sakId = null;
		this.tilstand = null;
		this.iGang = new Set();
		this.provIgjen = new Set();
		this.apne = new Set();
		this.tekster = {};
		this.filer = [];
		this.tidsforskjell = 0;
		this.vekker = null;
		this.drivNr = 0;
		this.endringSamtale = [];
		this.sporUtkast = '';
		this.sporRolle = 'skolesjef';
		this.sporVenter = null;

		var self = this;
		window.addEventListener( 'hashchange', function () {
			self.fraAdresse();
		} );
		setInterval( function () {
			self.oppdaterKlokker();
		}, 1000 );
		this.fraAdresse();
	}

	App.prototype.fraAdresse = function () {
		var m = window.location.hash.match( /^#sak-(\d+)$/ );
		if ( m ) {
			this.visSak( parseInt( m[ 1 ], 10 ), true );
		} else if ( window.location.hash === '#ny-sak' ) {
			this.visNy( true );
		} else {
			this.visListe( true );
		}
	};

	App.prototype.settAdresse = function ( hash ) {
		if ( window.location.hash !== hash ) {
			history.pushState( null, '', hash || window.location.pathname + window.location.search );
		}
	};

	App.prototype.tegn = function ( innhold ) {
		var self = this;
		// Ingen overskrift på siden. Fra en sak eller fra skjemaet kommer man tilbake til listen.
		var topp = this.visning !== 'liste' ? h(
			'div',
			{ class: 'sks-topp' },
			h( 'button', { type: 'button', class: 'sks-lenkeknapp', onclick: function () {
				self.visListe();
			} }, '← Mine saker' )
		) : null;
		var varsel = null;
		if ( ! K.harNokkel ) {
			varsel = h(
				'div',
				{ class: 'sks-varsel sks-varsel-feil' },
				K.nokkelTekst + ' ',
				K.erAdmin ? h( 'a', { href: K.innstillingerUrl }, 'Åpne innstillingene for skolestaben.' ) : 'Kontakt en administrator.'
			);
		}
		var gjest = null;
		if ( K.gjest && this.visning === 'liste' ) {
			gjest = h( 'p', { class: 'sks-gjestemelding' },
				'Du er ikke logget inn. Sakene dine er knyttet til denne nettleseren' + ( K.slettDager > 0 ? ' og slettes etter ' + K.slettDager + ' dager' : '' ) + '. ',
				h( 'a', { href: K.loggInnUrl }, 'Logg inn' ),
				' hvis du vil bruke staben fra flere enheter.'
			);
		}
		// Saken tegnes på nytt mens staben arbeider. Rulleposisjonen i tekstfeltene og
		// markøren i feltet man skriver i, tas vare på, slik at man ikke hopper til toppen.
		var rulle = {};
		Array.prototype.forEach.call( this.rot.querySelectorAll( RULLBARE ), function ( el ) {
			if ( el.scrollTop || el.scrollLeft ) {
				rulle[ rulleNokkel( el ) ] = [ el.scrollTop, el.scrollLeft ];
			}
		} );
		var aktiv = document.activeElement;
		var fokus = null;
		if ( aktiv && aktiv !== document.body && this.rot.contains( aktiv ) && /^(TEXTAREA|INPUT|SELECT)$/.test( aktiv.tagName ) ) {
			fokus = {
				nokkel: rulleNokkel( aktiv ),
				verdi: aktiv.value,
				start: aktiv.selectionStart,
				slutt: aktiv.selectionEnd,
				rulle: aktiv.scrollTop,
			};
		}
		this.rot.replaceChildren( topp || '', varsel || '', gjest || '', innhold );
		Array.prototype.forEach.call( this.rot.querySelectorAll( RULLBARE ), function ( el ) {
			var r = rulle[ rulleNokkel( el ) ];
			if ( r ) {
				el.scrollTop = r[ 0 ];
				el.scrollLeft = r[ 1 ];
			}
		} );
		if ( fokus ) {
			var felt = Array.prototype.filter.call( this.rot.querySelectorAll( 'textarea, input, select' ), function ( el ) {
				return rulleNokkel( el ) === fokus.nokkel;
			} )[ 0 ];
			if ( felt && felt.value === fokus.verdi ) {
				felt.focus( { preventScroll: true } );
				try {
					if ( fokus.start !== null && fokus.start !== undefined ) {
						felt.setSelectionRange( fokus.start, fokus.slutt );
					}
				} catch ( e ) {
					// Noen felttyper har ikke markør.
				}
				felt.scrollTop = fokus.rulle;
			}
		}
	};

	/* ---------------------------- Saksliste ---------------------------- */

	App.prototype.visListe = function ( fraAdresse ) {
		var self = this;
		this.visning = 'liste';
		this.sakId = null;
		if ( ! fraAdresse ) {
			this.settAdresse( '' );
		}
		var boks = h( 'div', { class: 'sks-liste' }, h( 'p', { class: 'sks-laster' }, 'Henter sakene dine …' ) );
		this.tegn( boks );
		api( 'saker' ).then( function ( saker ) {
			var ny = h( 'button', { type: 'button', class: 'sks-knapp sks-hoved', onclick: function () {
				self.visNy();
			} }, 'Ny sak til skolesjefen' );
			if ( ! saker.length ) {
				boks.replaceChildren(
					h( 'div', { class: 'sks-tom' },
						h( 'p', {}, 'Du har ingen saker ennå. Last opp sakens dokumenter, gi skolesjefen et oppdrag, og la staben utrede saken.' ),
						ny
					)
				);
				return;
			}
			var rader = saker.map( function ( s ) {
				return h( 'tr', {},
					h( 'td', {}, h( 'a', { href: '#sak-' + s.id }, s.tittel ) ),
					h( 'td', {}, s.leveranse ),
					h( 'td', {}, dato( s.opprettet ) ),
					h( 'td', {}, h( 'span', { class: 'sks-merke ' + ( /^Stoppet/.test( s.fase ) ? 'sks-feil' : /^Venter/.test( s.fase ) ? 'sks-venter' : /^Ferdig/.test( s.fase ) ? 'sks-ferdig' : 'sks-kjorer' ) }, s.fase ) )
				);
			} );
			boks.replaceChildren(
				h( 'div', { class: 'sks-radhandling' }, h( 'h3', {}, 'Mine saker' ), ny ),
				h( 'div', { class: 'sks-tabell' }, h( 'table', {},
					h( 'thead', {}, h( 'tr', {}, h( 'th', {}, 'Sak' ), h( 'th', {}, 'Leveranse' ), h( 'th', {}, 'Opprettet' ), h( 'th', {}, 'Status' ) ) ),
					h( 'tbody', {}, rader )
				) )
			);
		} ).catch( function ( e ) {
			boks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, e.message ) );
		} );
	};

	/* ---------------------------- Ny sak ------------------------------- */

	App.prototype.visNy = function ( fraAdresse ) {
		var self = this;
		this.visning = 'ny';
		this.sakId = null;
		this.filer = [];
		if ( ! fraAdresse ) {
			this.settAdresse( '#ny-sak' );
		}

		function felt( etikett, kontroll, hjelp ) {
			return h( 'label', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, etikett ), kontroll, hjelp ? h( 'span', { class: 'sks-hjelp' }, hjelp ) : null );
		}

		var skjema = h( 'form', { class: 'sks-skjema', novalidate: true } );
		var filliste = h( 'ul', { class: 'sks-filliste' } );
		var filvelger = h( 'input', { type: 'file', multiple: true, accept: K.filtyper.map( function ( e ) {
			return '.' + e;
		} ).join( ',' ), class: 'sks-skjult' } );

		function visFiler() {
			filliste.replaceChildren.apply( filliste, self.filer.map( function ( f, i ) {
				return h( 'li', {},
					h( 'span', { class: 'sks-filnavn' }, f.name ),
					h( 'span', { class: 'sks-filstr' }, storrelse( f.size ) ),
					h( 'button', { type: 'button', class: 'sks-lenkeknapp', 'aria-label': 'Fjern ' + f.name, onclick: function () {
						self.filer.splice( i, 1 );
						visFiler();
					} }, 'Fjern' )
				);
			} ) );
		}
		function leggTilFiler( liste ) {
			var avvist = [];
			Array.prototype.forEach.call( liste, function ( f ) {
				var ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
				if ( K.filtyper.indexOf( ext ) === -1 ) {
					avvist.push( f.name + ' (filtypen støttes ikke)' );
				} else if ( f.size > K.maksByte ) {
					avvist.push( f.name + ' (større enn ' + storrelse( K.maksByte ) + ')' );
				} else if ( self.filer.length >= K.maksFiler ) {
					avvist.push( f.name + ' (høyst ' + K.maksFiler + ' filer)' );
				} else if ( ! self.filer.some( function ( g ) {
					return g.name === f.name && g.size === f.size;
				} ) ) {
					self.filer.push( f );
				}
			} );
			visFiler();
			feilboks.replaceChildren( avvist.length ? h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Ikke lagt til: ' + avvist.join( ', ' ) ) : '' );
		}
		filvelger.addEventListener( 'change', function () {
			leggTilFiler( filvelger.files );
			filvelger.value = '';
		} );

		var slippsone = h( 'div', { class: 'sks-slipp', tabindex: '0', role: 'button', onclick: function () {
			filvelger.click();
		}, onkeydown: function ( e ) {
			if ( e.key === 'Enter' || e.key === ' ' ) {
				e.preventDefault();
				filvelger.click();
			}
		} },
		h( 'strong', {}, 'Dra sakens dokumenter hit, eller klikk for å velge' ),
		h( 'span', {}, 'PDF, Word, Excel, PowerPoint, OpenDocument, tekst og bilder. Høyst ' + K.maksFiler + ' filer på inntil ' + storrelse( K.maksByte ) + '.' )
		);
		[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
			slippsone.addEventListener( ev, function ( e ) {
				e.preventDefault();
				slippsone.classList.add( 'sks-aktiv' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( ev ) {
			slippsone.addEventListener( ev, function ( e ) {
				e.preventDefault();
				slippsone.classList.remove( 'sks-aktiv' );
			} );
		} );
		slippsone.addEventListener( 'drop', function ( e ) {
			leggTilFiler( e.dataTransfer.files );
		} );

		// En sak som lages fra en samtale med staben (se «Gjør samtalen til en sak»).
		var fra = this.fraSamtale || null;
		this.fraSamtale = null;

		var leveranse = h( 'select', { name: 'leveranse' }, K.leveranser.map( function ( l ) {
			return h( 'option', { value: l }, l );
		} ) );

		// Sakstype: en vanlig sak, en samtale med staben eller en kontroll av kildene i en tekst.
		var sakstype = 'sak';
		function typevalg( verdi, tittel, tekst ) {
			return h( 'label', { class: 'sks-typevalg' },
				h( 'input', { type: 'radio', name: 'sakstype_valg', value: verdi, checked: verdi === 'sak', onchange: function () {
					settType( verdi );
				} } ),
				h( 'span', {}, h( 'strong', {}, tittel ), h( 'span', { class: 'sks-hjelp' }, tekst ) )
			);
		}

		// Rådgivere.
		var utredere = Object.keys( K.roller ).filter( function ( id ) {
			return K.roller[ id ].type === 'kjerne' || K.roller[ id ].type === 'spesialist';
		} );
		var valgModus = 'auto';
		var avkrysning = h( 'div', { class: 'sks-radgivervalg sks-skjult' },
			[ [ 'kjerne', 'Kjernestaben' ], [ 'spesialist', 'Spesialister' ] ].map( function ( gruppe ) {
				return h( 'fieldset', {}, h( 'legend', {}, gruppe[ 1 ] ),
					utredere.filter( function ( id ) {
						return K.roller[ id ].type === gruppe[ 0 ];
					} ).map( function ( id ) {
						return h( 'label', { class: 'sks-avkryss', title: K.roller[ id ].beskrivelse },
							h( 'input', { type: 'checkbox', name: 'radgivere', value: id } ),
							h( 'span', {}, K.roller[ id ].navn )
						);
					} )
				);
			} )
		);
		function radio( verdi, tekst, valgt ) {
			return h( 'label', { class: 'sks-avkryss' },
				h( 'input', { type: 'radio', name: 'valgmodus', value: verdi, checked: valgt, onchange: function () {
					valgModus = verdi;
					avkrysning.classList.toggle( 'sks-skjult', verdi !== 'selv' );
				} } ),
				h( 'span', {}, tekst )
			);
		}
		var autoTekst = h( 'span', {}, 'La skolesjefen velge (høyst ' + K.maksRadgivere + ')' );
		var selvTekst = h( 'span', {}, 'Velg rådgiverne selv' );
		var radioer = h( 'div', {}, radio( 'auto', autoTekst, true ), radio( 'selv', selvTekst, false ) );

		var feilboks = h( 'div', { class: 'sks-feilboks', 'aria-live': 'polite' } );
		var framdrift = h( 'div', { class: 'sks-framdrift sks-skjult' }, h( 'div', { class: 'sks-stolpe' }, h( 'span', {} ) ), h( 'p', {} ) );
		var send = h( 'button', { type: 'submit', class: 'sks-knapp sks-hoved' }, 'Gi skolesjefen oppdraget' );
		var godkjenn = h( 'input', { type: 'checkbox', name: 'godkjenn_plan', value: '1', checked: K.stoppEtterPlan } );
		var ingress = h( 'p', { class: 'sks-ingress' } );

		var pragmatiker = h( 'select', { name: 'pragmatiker' },
			h( 'option', { value: 'auto' }, 'Når personvern eller informasjonssikkerhet er med i staben' ),
			h( 'option', { value: 'ja' }, 'Alltid' ),
			h( 'option', { value: 'nei' }, 'Ikke i denne saken' )
		);

		var sakFelt = h( 'div', { class: 'sks-gruppe' },
			felt( 'Sakstittel', h( 'input', { type: 'text', name: 'tittel', maxlength: '200', placeholder: 'For eksempel: Søknad om godkjenning av Montessoriskole' } ) ),
			felt( 'Oppdraget til skolesjefen', h( 'textarea', { name: 'oppdrag', rows: '6', placeholder: 'Hva skal utredes, og hva vil du ha svar på?' } ), 'Skriv det du ville sagt til en skolesjef som skal ta saken. Alt staben trenger å vite, må stå her eller i dokumentene.' ),
			h( 'div', { class: 'sks-to' },
				felt( 'Leveranse', leveranse ),
				felt( 'Mottaker', h( 'input', { type: 'text', name: 'mottaker', placeholder: 'For eksempel: Hovedutvalg for oppvekst og kommunestyret' } ) )
			),
			felt( 'Administrasjonens foreløpige standpunkt', h( 'textarea', { name: 'standpunkt', rows: '3', placeholder: 'Valgfritt' } ) )
		);
		var pragmatikerFelt = felt( 'Pragmatikeren leser utkastet', pragmatiker, 'Pragmatikeren foreslår hva som kan strykes eller forenkles, og hvor arbeidet er godt nok. Lovkrav skal alltid stå.' );
		var samtaleFelt = h( 'div', { class: 'sks-gruppe sks-skjult' },
			felt( 'Hva vil du drøfte?', h( 'input', { type: 'text', name: 'samtale_tittel', maxlength: '200', placeholder: 'For eksempel: Ny ordning for leksehjelp på mellomtrinnet' } ) ),
			felt( 'Bakgrunn', h( 'textarea', { name: 'samtale_bakgrunn', rows: '4', placeholder: 'Valgfritt: det staben bør vite om saken, hva som er bestemt, og hva du lurer på.' } ), 'Bakgrunnen følger med i hele samtalen, slik at du slipper å gjenta den.' ),
			felt( 'Det første spørsmålet ditt til skolesjefen', h( 'textarea', { name: 'samtale_forste', rows: '3', maxlength: '3000', placeholder: 'For eksempel: Hvilke modeller bør vi vurdere, og hva må vi avklare før vi kan velge?' } ), 'Skolesjefen henter selv inn rådgivere når spørsmålet trenger det. Du kan stille så mange spørsmål du vil etterpå.' )
		);
		// Kildekontroll av en tekst staben ikke har skrevet.
		var kontrollfil = h( 'input', { type: 'file', name: 'kontrollfil_valg', accept: K.filtyper.map( function ( e ) {
			return '.' + e;
		} ).join( ',' ) } );
		var kilderFelt = h( 'div', { class: 'sks-gruppe sks-skjult' },
			K.nettsok ? null : h( 'div', { class: 'sks-varsel' }, 'Nettsøk er slått av i innstillingene. Kildekontrolløren kan derfor bare kontrollere teksten mot dokumentene du laster opp.' ),
			felt( 'Teksten som skal kontrolleres', h( 'textarea', { name: 'kontrolltekst', rows: '10', placeholder: 'Lim inn teksten her, med lovhenvisninger, tall, sitater og kildeliste.' } ) ),
			felt( 'Eller last opp teksten som fil', kontrollfil, 'PDF, Word eller et annet dokument. Filen brukes bare når feltet over er tomt.' ),
			felt( 'Navn på kontrollen', h( 'input', { type: 'text', name: 'kontroll_tittel', maxlength: '200', placeholder: 'Valgfritt' } ) ),
			felt( 'Noe kildekontrolløren bør vite', h( 'textarea', { name: 'kontroll_bakgrunn', rows: '2', placeholder: 'Valgfritt, for eksempel: Teksten er fra 2024. Se særlig på tallene i kapittel 3.' } ) )
		);
		var fristFelt = felt( 'Frist og møtedato', h( 'input', { type: 'text', name: 'frist' } ) );
		var godkjennFelt = h( 'label', { class: 'sks-avkryss' }, godkjenn, h( 'span', {}, 'Stopp etter arbeidsplanen, så jeg kan svare på spørsmål fra skolesjefen og se over rådgiverne og oppdragene' ) );
		var klarFelt = h( 'label', { class: 'sks-avkryss' }, h( 'input', { type: 'checkbox', name: 'klarsprak', value: '1' } ), h( 'span', {}, 'La klarspråkrådgiveren gå gjennom språket til slutt' ) );
		var kildeFelt = h( 'label', { class: 'sks-avkryss' }, h( 'input', { type: 'checkbox', name: 'kildekontroll', value: '1', checked: true } ),
			h( 'span', {}, 'La kildekontrolløren slå opp kildene i det ferdige dokumentet', h( 'span', { class: 'sks-hjelp' },
				'Den kan stanse dokumentet hvis en kilde ikke finnes eller sier noe annet. Saken tar da lengre tid.' + ( K.nettsok ? '' : ' Nettsøk er slått av i innstillingene, så bare det som står i sakens dokumenter, kan kontrolleres.' ) ) ) );
		var kommuneFelt = felt( 'Kommune', h( 'input', { type: 'text', name: 'kommune' } ) );
		var dokumentHjelp = h( 'span', { class: 'sks-hjelp' } );
		var radgiverFelt = h( 'div', { class: 'sks-felt' },
			h( 'span', { class: 'sks-etikett' }, 'Rådgivere' ),
			radioer,
			avkrysning
		);
		var fraMerknad = fra ? h( 'div', { class: 'sks-varsel' }, 'Saken lages fra samtalen «' + fra.tittel + '». Samtalen følger med som avklaringer' + ( fra.dokumenter.length ? ', og dokumentene følger med: ' + fra.dokumenter.join( ', ' ) : '' ) + '. Du kan legge til flere dokumenter.' ) : null;

		function settType( t ) {
			sakstype = t;
			var samtale = t === 'samtale';
			var kilder = t === 'kildekontroll';
			sakFelt.classList.toggle( 'sks-skjult', t !== 'sak' );
			samtaleFelt.classList.toggle( 'sks-skjult', ! samtale );
			kilderFelt.classList.toggle( 'sks-skjult', ! kilder );
			kildeFelt.classList.toggle( 'sks-skjult', t !== 'sak' );
			kommuneFelt.classList.toggle( 'sks-skjult', kilder );
			radgiverFelt.classList.toggle( 'sks-skjult', kilder );
			dokumentHjelp.textContent = kilder ? 'Valgfritt: kilder du har selv, for eksempel rapporter teksten viser til. Da slipper kildekontrolløren å lete etter dem.' : '';
			pragmatikerFelt.classList.toggle( 'sks-skjult', t !== 'sak' );
			fristFelt.classList.toggle( 'sks-skjult', t !== 'sak' );
			godkjennFelt.classList.toggle( 'sks-skjult', t !== 'sak' );
			klarFelt.classList.toggle( 'sks-skjult', t !== 'sak' );
			autoTekst.textContent = samtale ? 'Hele staben kan delta (skolesjefen henter inn høyst 3 per svar)' : 'La skolesjefen velge (høyst ' + K.maksRadgivere + ')';
			selvTekst.textContent = samtale ? 'Velg hvem i staben som kan delta' : 'Velg rådgiverne selv';
			send.textContent = samtale ? 'Start samtalen' : kilder ? 'Kontroller kildene' : 'Gi skolesjefen oppdraget';
			ingress.textContent = kilder
				? 'Kildekontrolløren slår opp lovhenvisninger, tall, sitater og rapporter i en tekst og ser om kildene finnes og sier det teksten bruker dem til. Du får en rapport. Teksten blir ikke endret.'
				: samtale
				? 'Drøft et spørsmål med skolesjefen og staben uten at det skrives noe dokument. Skolesjefen henter inn rådgivere når spørsmålet trenger det, og du kan stille så mange oppfølgingsspørsmål du vil. Når du vet nok, kan du gjøre samtalen om til en sak.'
				: 'Beskriv saken og last opp dokumentene. Skolesjefen lager en arbeidsplan, gir rådgiverne oppdrag og skriver dokumentet. Kontrollørene leser utkastet før det blir ferdig.';
			var bokser = avkrysning.querySelectorAll( 'input[name=radgivere]' );
			Array.prototype.forEach.call( bokser, function ( b ) {
				b.checked = false;
			} );
			valgModus = 'auto';
			skjema.querySelector( 'input[name=valgmodus][value=auto]' ).checked = true;
			avkrysning.classList.add( 'sks-skjult' );
			godkjenn.checked = K.stoppEtterPlan;
		}

		skjema.append(
			// En sak som lages fra en samtale, kan bare være en vanlig sak. Da trengs ikke valget.
			fra ? '' : h( 'div', { class: 'sks-typer', role: 'radiogroup', 'aria-label': 'Sakstype' },
				typevalg( 'sak', 'Sak eller dokument', 'Saksframlegg, uttalelse, høringssvar eller notat' ),
				typevalg( 'samtale', 'Samtal med staben', 'Drøft et spørsmål uten at det skrives noe dokument' ),
				typevalg( 'kildekontroll', 'Kontroller kilder', 'Få slått opp kildene i en tekst du har fra før' )
			),
			fraMerknad || '',
			ingress,
			sakFelt,
			samtaleFelt,
			kilderFelt,
			h( 'div', { class: 'sks-tre' },
				kommuneFelt,
				fristFelt,
				felt( 'Målform', h( 'select', { name: 'malform' }, h( 'option', { value: 'bokmål' }, 'Bokmål' ), h( 'option', { value: 'nynorsk' }, 'Nynorsk' ) ) )
			),
			h( 'div', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, 'Dokumenter' ), dokumentHjelp, slippsone, filvelger, filliste ),
			radgiverFelt,
			pragmatikerFelt,
			godkjennFelt,
			kildeFelt,
			klarFelt,
			h( 'label', { class: 'sks-avkryss sks-personvern' }, h( 'input', { type: 'checkbox', name: 'personvern', value: '1', required: true } ),
				h( 'span', {}, 'Jeg bekrefter at dokumentene ikke inneholder personopplysninger om enkeltelever eller enkeltansatte, eller at det er avklart at de kan sendes til språkmodellen.' )
			),
			feilboks,
			framdrift,
			h( 'div', { class: 'sks-handlinger' }, send )
		);
		settType( 'sak' );
		if ( fra ) {
			skjema.querySelector( 'input[name=tittel]' ).value = fra.tittel;
			skjema.querySelector( 'textarea[name=oppdrag]' ).value = fra.oppdrag;
			skjema.querySelector( 'input[name=kommune]' ).value = fra.kommune || '';
			skjema.querySelector( 'select[name=malform]' ).value = fra.malform || 'bokmål';
		}

		skjema.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var inn = new FormData( skjema );
			var samtale = sakstype === 'samtale';
			var kilder = sakstype === 'kildekontroll';
			var kfil = kilder && ! String( inn.get( 'kontrolltekst' ) || '' ).trim() ? kontrollfil.files[ 0 ] || null : null;
			var verdi = function ( n ) {
				return String( inn.get( n ) || '' ).trim();
			};
			var mangler = [];
			if ( samtale ) {
				if ( ! verdi( 'samtale_tittel' ) ) {
					mangler.push( 'hva du vil drøfte' );
				}
				if ( ! verdi( 'samtale_forste' ) ) {
					mangler.push( 'det første spørsmålet' );
				}
			} else if ( kilder ) {
				if ( ! verdi( 'kontrolltekst' ) && ! kfil ) {
					mangler.push( 'teksten som skal kontrolleres' );
				}
			} else {
				if ( ! verdi( 'tittel' ) ) {
					mangler.push( 'sakstittel' );
				}
				if ( ! verdi( 'oppdrag' ) ) {
					mangler.push( 'oppdrag' );
				}
			}
			if ( ! inn.get( 'personvern' ) ) {
				mangler.push( 'bekreftelsen om personopplysninger' );
			}
			var valgte = inn.getAll( 'radgivere' );
			if ( valgModus === 'selv' && ! valgte.length ) {
				mangler.push( 'minst én rådgiver' );
			}
			if ( mangler.length ) {
				feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Fyll ut ' + mangler.join( ', ' ) + '.' ) );
				return;
			}
			var filer = self.filer.slice();
			if ( kfil ) {
				var ext = ( kfil.name.split( '.' ).pop() || '' ).toLowerCase();
				if ( K.filtyper.indexOf( ext ) === -1 || kfil.size > K.maksByte ) {
					feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, kfil.name + ( kfil.size > K.maksByte ? ' er større enn ' + storrelse( K.maksByte ) : ' har en filtype som ikke støttes' ) + '.' ) );
					return;
				}
				// Ligger filen også blant kildene, sendes den bare én gang.
				filer = [ kfil ].concat( filer.filter( function ( f ) {
					return f.name !== kfil.name;
				} ) );
			}
			if ( filer.length > K.maksFiler ) {
				feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Du kan laste opp høyst ' + K.maksFiler + ' filer.' ) );
				return;
			}
			var total = filer.reduce( function ( s, f ) {
				return s + f.size;
			}, 0 );
			if ( total > K.maksForesporsel ) {
				feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Dokumentene er til sammen ' + storrelse( total ) + ', men serveren tar imot høyst ' + storrelse( K.maksForesporsel ) + ' om gangen.' ) );
				return;
			}

			// Bare feltene som hører til sakstypen, sendes.
			var data = new FormData();
			[ 'kommune', 'frist', 'malform', 'klarsprak', 'kildekontroll', 'personvern' ].forEach( function ( n ) {
				if ( inn.get( n ) !== null ) {
					data.set( n, inn.get( n ) );
				}
			} );
			data.set( 'godkjenn_plan', godkjenn.checked ? '1' : '0' );
			if ( samtale ) {
				data.set( 'sakstype', 'samtale' );
				data.set( 'tittel', verdi( 'samtale_tittel' ) );
				data.set( 'oppdrag', verdi( 'samtale_bakgrunn' ) );
				data.set( 'forste', verdi( 'samtale_forste' ) );
				data.delete( 'klarsprak' );
				data.set( 'godkjenn_plan', '0' );
			} else if ( kilder ) {
				data.set( 'sakstype', 'kildekontroll' );
				data.set( 'tittel', verdi( 'kontroll_tittel' ) );
				data.set( 'oppdrag', verdi( 'kontroll_bakgrunn' ) );
				if ( kfil ) {
					data.set( 'kontrollfil', kfil.name );
				} else {
					data.set( 'tekst', String( inn.get( 'kontrolltekst' ) ) );
				}
			} else {
				[ 'tittel', 'oppdrag', 'leveranse', 'mottaker', 'standpunkt', 'pragmatiker' ].forEach( function ( n ) {
					data.set( n, verdi( n ) );
				} );
			}
			if ( valgModus === 'selv' ) {
				data.append( 'radgivere', valgte.join( ',' ) );
			}
			if ( fra && sakstype !== 'samtale' ) {
				data.set( 'fra_samtale', String( fra.id ) );
			}
			filer.forEach( function ( f ) {
				data.append( 'dokumenter[]', f, f.name );
			} );
			feilboks.replaceChildren();
			send.disabled = true;
			framdrift.classList.remove( 'sks-skjult' );
			self.lastOpp( data, framdrift ).then( function ( sak ) {
				self.tilstand = sak;
				self.visSak( sak.id );
			} ).catch( function ( err ) {
				send.disabled = false;
				framdrift.classList.add( 'sks-skjult' );
				feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, err.message ) );
			} );
		} );

		this.tegn( skjema );
	};

	App.prototype.lastOpp = function ( data, framdrift ) {
		var stolpe = framdrift.querySelector( '.sks-stolpe span' );
		var tekst = framdrift.querySelector( 'p' );
		var harPdf = this.filer.some( function ( f ) {
			return /\.(pdf|png|jpe?g|webp)$/i.test( f.name );
		} );
		return new Promise( function ( ok, feil ) {
			var xhr = new XMLHttpRequest();
			xhr.open( 'POST', url( 'saker' ) );
			xhr.setRequestHeader( 'X-SKS-Klient', '1' );
			if ( K.nonce ) {
				xhr.setRequestHeader( 'X-WP-Nonce', K.nonce );
			}
			xhr.upload.addEventListener( 'progress', function ( e ) {
				if ( e.lengthComputable ) {
					var p = Math.round( ( e.loaded / e.total ) * 100 );
					stolpe.style.width = p + '%';
					tekst.textContent = 'Laster opp dokumentene … ' + p + ' %';
					if ( p >= 100 ) {
						tekst.textContent = harPdf ? 'Skolesjefen tar imot saken og sender PDF-ene til Gemini …' : 'Skolesjefen tar imot saken …';
					}
				}
			} );
			xhr.addEventListener( 'load', function () {
				var svar = null;
				try {
					svar = JSON.parse( xhr.responseText );
				} catch ( e ) {
					svar = null;
				}
				if ( xhr.status >= 200 && xhr.status < 300 && svar ) {
					ok( svar );
				} else {
					feil( new Error( ( svar && svar.message ) || 'Opplastingen feilet (' + xhr.status + ').' ) );
				}
			} );
			xhr.addEventListener( 'error', function () {
				feil( new Error( 'Opplastingen feilet. Sjekk nettforbindelsen.' ) );
			} );
			stolpe.style.width = '0%';
			tekst.textContent = 'Laster opp dokumentene …';
			xhr.send( data );
		} );
	};

	/* ---------------------------- En sak ------------------------------- */

	App.prototype.visSak = function ( id, fraAdresse ) {
		if ( ! fraAdresse ) {
			this.settAdresse( '#sak-' + id );
		}
		if ( this.sakId !== id ) {
			this.apne = new Set();
			this.tekster = {};
			this.provIgjen = new Set();
			this.endringSamtale = [];
			this.endringUtkast = '';
			this.kildeRad = '';
			this.sporUtkast = '';
			this.sporRolle = 'skolesjef';
			this.sporVenter = null;
			if ( ! this.tilstand || this.tilstand.id !== id ) {
				this.tilstand = null;
			}
		}
		this.visning = 'sak';
		this.sakId = id;
		if ( this.tilstand ) {
			this.tegnSak();
		} else {
			this.tegn( h( 'p', { class: 'sks-laster' }, 'Henter saken …' ) );
		}
		this.driv();
	};

	/** Hovedløkken: hent status, start steg som kan kjøres, vent, gjenta. */
	App.prototype.driv = function () {
		var self = this;
		var id = this.sakId;
		var nr = ++this.drivNr;

		function aktiv() {
			return self.visning === 'sak' && self.sakId === id && self.drivNr === nr;
		}

		function runde() {
			if ( ! aktiv() ) {
				return;
			}
			api( 'saker/' + id ).then( function ( s ) {
				if ( ! aktiv() ) {
					return;
				}
				self.tilstand = s;
				self.tidsforskjell = s.naa * 1000 - Date.now();
				var oppgaver = self.oppgaveKart();
				var noeKjorer = Object.keys( oppgaver ).some( function ( k ) {
					return oppgaver[ k ].status === 'kjorer';
				} ) || ( s.samtale || [] ).some( function ( e ) {
					return e.status === 'kjorer';
				} );
				if ( s.ferdig && ! s.neste.length && ! noeKjorer && ! self.iGang.size ) {
					self.tegnSak();
					return;
				}
				var startbare = s.neste.filter( function ( n ) {
					var st = oppgaver[ n ] ? oppgaver[ n ].status : 'venter';
					return ! self.iGang.has( n ) && ( st === 'venter' || ( st === 'feil' && self.provIgjen.has( n ) ) );
				} );
				// Den første rådgiveren starter litt før de andre. Da har leverandøren rukket å bufre
				// dokumentene, og de neste rådgiverne betaler mindre for dem.
				var erRadgiver = function ( n ) {
					return n.indexOf( 'radgiver:' ) === 0;
				};
				var radgiverStartet = Object.keys( oppgaver ).some( function ( n ) {
					return erRadgiver( n ) && oppgaver[ n ].status !== 'venter';
				} ) || Array.from( self.iGang ).some( erRadgiver );
				var forste = startbare.filter( erRadgiver );
				var naa = Date.now();
				var klare = startbare.filter( function ( n ) {
					return ! erRadgiver( n ) || naa >= ( self.ikkeFor || 0 );
				} );
				if ( ! radgiverStartet && forste.length > 1 ) {
					klare = klare.filter( function ( n ) {
						return ! erRadgiver( n ) || n === forste[ 0 ];
					} );
					self.ikkeFor = naa + 7000;
				}
				var ledige = Math.max( 0, K.parallelle - self.iGang.size );
				klare.slice( 0, ledige ).forEach( function ( n ) {
					self.start( id, n );
				} );
				self.tegnSak();
				var venter = self.iGang.size > 0 || noeKjorer || startbare.length > 0;
				if ( venter ) {
					self.vent( noeKjorer || self.iGang.size ? 4000 : 800 ).then( runde );
				}
				// Ellers har noe stoppet, og vi venter på at brukeren trykker «Prøv igjen».
			} ).catch( function ( e ) {
				if ( ! aktiv() ) {
					return;
				}
				if ( e.status === 404 || e.status === 403 ) {
					self.tegn( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Fant ikke saken. Den kan være slettet.' ) );
					return;
				}
				self.melding = 'Mistet kontakten med serveren. Prøver igjen …';
				if ( self.tilstand ) {
					self.tegnSak();
				}
				self.vent( 8000 ).then( runde );
			} );
		}
		runde();
	};

	App.prototype.vent = function ( ms ) {
		var self = this;
		return new Promise( function ( ok ) {
			var t = setTimeout( ferdig, ms );
			function ferdig() {
				clearTimeout( t );
				if ( self.vekker === ferdig ) {
					self.vekker = null;
				}
				ok();
			}
			self.vekker = ferdig;
		} );
	};

	App.prototype.vekk = function () {
		if ( this.vekker ) {
			this.vekker();
		}
	};

	App.prototype.start = function ( id, nokkel ) {
		var self = this;
		this.iGang.add( nokkel );
		this.provIgjen.delete( nokkel );
		this.melding = null;
		api( 'saker/' + id + '/kjor', { metode: 'POST', json: { oppgave: nokkel } } )
			.catch( function ( e ) {
				// Brutt forbindelse eller tidsavbrudd i en mellomtjener: steget fortsetter på serveren.
				if ( e.status === 409 && e.kode !== 'sks_opptatt' ) {
					self.melding = e.message;
				}
			} )
			.then( function () {
				self.iGang.delete( nokkel );
				self.vekk();
			} );
	};

	App.prototype.oppgaveKart = function () {
		var kart = {};
		( this.tilstand ? this.tilstand.faser : [] ).forEach( function ( f ) {
			f.oppgaver.forEach( function ( o ) {
				kart[ o.nokkel ] = o;
			} );
		} );
		var so = this.tilstand && this.tilstand.samtale_oppgaver;
		if ( so && ! Array.isArray( so ) ) {
			Object.keys( so ).forEach( function ( n ) {
				kart[ n ] = so[ n ];
			} );
		}
		return kart;
	};

	/** Samler oppgavene per rolle til kortene i svermen. */
	App.prototype.kort = function () {
		var roller = {};
		var rekkefolge = [];
		this.tilstand.faser.forEach( function ( f ) {
			f.oppgaver.forEach( function ( o ) {
				if ( o.type === 'dokumenter' || o.type === 'godkjenning' ) {
					return;
				}
				if ( ! roller[ o.rolle ] ) {
					roller[ o.rolle ] = { rolle: o.rolle, navn: o.rollenavn, oppgaver: [] };
					rekkefolge.push( o.rolle );
				}
				roller[ o.rolle ].oppgaver.push( o );
			} );
		} );
		return rekkefolge.map( function ( r ) {
			var k = roller[ r ];
			var s = k.oppgaver.map( function ( o ) {
				return o.status;
			} );
			k.status = s.indexOf( 'kjorer' ) !== -1 ? 'kjorer' : s.indexOf( 'feil' ) !== -1 ? 'feil' : s.every( function ( x ) {
				return x === 'ferdig';
			} ) ? 'ferdig' : 'venter';
			k.aktiv = k.oppgaver.filter( function ( o ) {
				return o.status === 'kjorer';
			} )[ 0 ] || k.oppgaver.filter( function ( o ) {
				return o.status === 'feil';
			} )[ 0 ] || null;
			k.notater = k.oppgaver.filter( function ( o ) {
				return o.fil;
			} );
			return k;
		} );
	};

	App.prototype.tegnSak = function () {
		var self = this;
		var s = this.tilstand;
		if ( ( s.bestilling || {} ).sakstype === 'samtale' ) {
			this.tegnSamtaleSak();
			return;
		}
		// Steg som nettleseren nettopp har startet, vises som i arbeid med én gang.
		var naa = Math.round( ( Date.now() + this.tidsforskjell ) / 1000 );
		s.faser.forEach( function ( f ) {
			f.oppgaver.forEach( function ( o ) {
				if ( o.status === 'venter' && self.iGang.has( o.nokkel ) ) {
					o.status = 'kjorer';
					o.start = o.start || naa;
				}
			} );
		} );
		var b = s.bestilling || {};
		var kort = this.kort();
		var sjef = kort.filter( function ( k ) {
			return k.rolle === 'skolesjef';
		} )[ 0 ];
		var stab = kort.filter( function ( k ) {
			return k.rolle !== 'skolesjef';
		} );
		var egenKontroll = b.sakstype === 'kildekontroll';
		var planFerdig = egenKontroll || s.faser[ 0 ].oppgaver[ 0 ].status === 'ferdig';

		// Fasene.
		var faser = h( 'ol', { class: 'sks-faser' }, s.faser.map( function ( f ) {
			var st = f.oppgaver.map( function ( o ) {
				return o.status;
			} );
			var status = ! st.length ? 'venter' : st.indexOf( 'feil' ) !== -1 ? 'feil' : st.indexOf( 'kjorer' ) !== -1 ? 'kjorer' : st.every( function ( x ) {
				return x === 'ferdig';
			} ) ? 'ferdig' : 'venter';
			var antall = f.oppgaver.length > 1 ? ' (' + st.filter( function ( x ) {
				return x === 'ferdig';
			} ).length + ' av ' + st.length + ')' : '';
			return h( 'li', { class: 'sks-fase sks-' + status }, h( 'span', { class: 'sks-ikon', 'aria-hidden': 'true' } ), h( 'span', {}, f.tittel + antall ) );
		} ) );

		// Svermen.
		var svermen = h( 'div', { class: 'sks-sverm' },
			sjef ? this.tegnKort( sjef, true ) : null,
			h( 'div', { class: 'sks-stab' },
				planFerdig ? stab.map( function ( k ) {
					return self.tegnKort( k, false );
				} ) : h( 'p', { class: 'sks-hjelp' }, 'Skolesjefen leser saken og velger hvilke rådgivere som skal utrede den …' )
			)
		);

		var merke = /^Stoppet/.test( s.fase ) ? 'sks-feil' : s.venter_pa ? 'sks-venter' : ( s.ferdig && ! s.endring_pagar ) ? 'sks-ferdig' : 'sks-kjorer';
		var deler = [
			h( 'div', { class: 'sks-sakshode' },
				h( 'h3', {}, s.tittel ),
				h( 'p', { class: 'sks-meta' }, [ b.leveranse, b.mottaker, b.malform ].filter( Boolean ).join( ' · ' ) ),
				h( 'span', { class: 'sks-merke ' + merke }, s.fase )
			),
			this.melding ? h( 'div', { class: 'sks-varsel' }, this.melding ) : null,
		];

		if ( s.venter_pa === 'plan' && s.plan ) {
			deler.push( this.tegnGodkjenning() );
		}
		if ( s.venter_pa === 'kilder' ) {
			deler.push( this.tegnKildestans() );
		}
		if ( s.ferdig ) {
			deler.push( this.tegnResultat() );
		}

		deler.push(
			h( 'div', { class: 'sks-kolonner' },
				h( 'section', { class: 'sks-panel' }, h( 'h4', {}, 'Arbeidsgangen' ), faser ),
				h( 'section', { class: 'sks-panel sks-panel-bred' }, h( 'h4', {}, egenKontroll ? 'Kontrollen' : 'Staben' ), svermen )
			),
			this.tegnBestilling(),
			h( 'div', { class: 'sks-bunn' },
				h( 'button', { type: 'button', class: 'sks-lenkeknapp sks-farlig', onclick: function () {
					self.slett();
				} }, 'Slett saken' )
			)
		);
		this.tegn( h( 'div', { class: 'sks-sak' }, deler ) );
		this.oppdaterKlokker();
	};

	/* ------------------------- Godkjenning av planen ------------------------- */

	App.prototype.tegnGodkjenning = function () {
		var self = this;
		var s = this.tilstand;
		var plan = s.plan;
		var signatur = s.id + ':' + ( s.faser[ 0 ].oppgaver[ 0 ].slutt || 0 );
		if ( ! this.planUtkast || this.planUtkast.signatur !== signatur ) {
			this.planUtkast = {
				signatur: signatur,
				svar: plan.sporsmal.map( function () {
					return '';
				} ),
				kommentar: '',
				radgivere: plan.radgivere.map( function ( r ) {
					return { rolle: r.rolle, med: true, oppdrag: r.oppdrag, begrunnelse: r.begrunnelse };
				} ),
			};
		}
		var u = this.planUtkast;
		var feilboks = h( 'div', { 'aria-live': 'polite' } );
		var rader = h( 'div', { class: 'sks-planrader' } );
		function tegnRader() {
			rader.replaceChildren.apply( rader, u.radgivere.map( function ( r ) {
				var rolle = K.roller[ r.rolle ] || { navn: r.rolle };
				var felt = h( 'textarea', { rows: '4', 'aria-label': 'Oppdraget til ' + rolle.navn, disabled: ! r.med } );
				felt.value = r.oppdrag;
				felt.addEventListener( 'input', function () {
					r.oppdrag = felt.value;
				} );
				return h( 'div', { class: 'sks-planrad' + ( r.med ? '' : ' sks-uten' ) },
					h( 'label', { class: 'sks-avkryss' },
						h( 'input', { type: 'checkbox', checked: r.med, onchange: function ( e ) {
							r.med = e.target.checked;
							tegnRader();
						} } ),
						h( 'strong', {}, rolle.navn )
					),
					r.begrunnelse ? h( 'p', { class: 'sks-hjelp' }, r.begrunnelse ) : null,
					felt
				);
			} ) );
		}
		tegnRader();

		var ledige = Object.keys( K.roller ).filter( function ( id ) {
			var t = K.roller[ id ].type;
			return ( t === 'kjerne' || t === 'spesialist' ) && ! u.radgivere.some( function ( r ) {
				return r.rolle === id;
			} );
		} );
		var leggTil = ledige.length ? h( 'select', { 'aria-label': 'Legg til rådgiver', onchange: function ( e ) {
			if ( ! e.target.value ) {
				return;
			}
			u.radgivere.push( { rolle: e.target.value, med: true, oppdrag: '', begrunnelse: 'Lagt til av deg.' } );
			self.tegnSak();
		} }, h( 'option', { value: '' }, '+ Legg til rådgiver …' ), ledige.map( function ( id ) {
			return h( 'option', { value: id }, K.roller[ id ].navn );
		} ) ) : null;

		var sporsmal = plan.sporsmal.length ? h( 'div', { class: 'sks-sporsmalsliste' },
			h( 'h5', {}, 'Skolesjefen spør' ),
			plan.sporsmal.map( function ( q, i ) {
				var felt = h( 'textarea', { rows: '2', placeholder: 'Ditt svar (valgfritt)' } );
				felt.value = u.svar[ i ] || '';
				felt.addEventListener( 'input', function () {
					u.svar[ i ] = felt.value;
				} );
				return h( 'label', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, q ), felt );
			} )
		) : null;

		var kommentar = h( 'textarea', { rows: '2', placeholder: 'For eksempel: Legg mer vekt på elevenes skolevei.' } );
		kommentar.value = u.kommentar;
		kommentar.addEventListener( 'input', function () {
			u.kommentar = kommentar.value;
		} );

		function send( handling, knapp ) {
			var valgte = u.radgivere.filter( function ( r ) {
				return r.med;
			} );
			if ( handling === 'godkjenn' && ! valgte.length ) {
				feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Velg minst én rådgiver.' ) );
				return;
			}
			knapp.disabled = true;
			api( 'saker/' + s.id + '/plan', { metode: 'POST', json: {
				handling: handling,
				svar: u.svar,
				kommentar: u.kommentar,
				radgivere: valgte.map( function ( r ) {
					return { rolle: r.rolle, oppdrag: r.oppdrag };
				} ),
			} } ).then( function ( ny ) {
				self.planUtkast = null;
				self.tilstand = ny;
				self.driv();
			} ).catch( function ( e ) {
				knapp.disabled = false;
				feilboks.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, e.message ) );
			} );
		}
		var godkjenn = h( 'button', { type: 'button', class: 'sks-knapp sks-hoved', onclick: function () {
			send( 'godkjenn', godkjenn );
		} }, 'Godkjenn og sett i gang staben' );
		var nyPlan = h( 'button', { type: 'button', class: 'sks-knapp', onclick: function () {
			send( 'ny-plan', nyPlan );
		} }, 'Be om ny arbeidsplan' );

		return h( 'section', { class: 'sks-godkjenning' },
			h( 'h4', {}, 'Skolesjefen har laget en arbeidsplan' ),
			h( 'p', {}, 'Se over planen før staben settes i gang. Du kan svare på spørsmålene, endre oppdragene og ta bort eller legge til rådgivere.' ),
			h( 'div', { class: 'sks-md sks-planboks', html: md( plan.arbeidsplan ) + ( plan.merknad ? '<blockquote>' + esc( plan.merknad ) + '</blockquote>' : '' ) } ),
			sporsmal,
			h( 'h5', {}, 'Rådgiverne og oppdragene' ),
			rader,
			leggTil,
			h( 'label', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, 'Kommentar til skolesjefen (valgfritt)' ), kommentar ),
			feilboks,
			h( 'div', { class: 'sks-handlinger sks-mellomrom' }, nyPlan, godkjenn ),
			h( 'p', { class: 'sks-hjelp' }, 'Svarene og kommentaren går til rådgiverne når du godkjenner. Ber du om en ny plan, får skolesjefen dem først.' )
		);
	};

	/* ------------------------- Når kildekontrollen stanser dokumentet ------------------------- */

	App.prototype.tegnKildestans = function () {
		var self = this;
		var s = this.tilstand;
		var k = s.kilder;
		var feil = h( 'div', { 'aria-live': 'polite' } );
		var felt = h( 'textarea', { rows: '3', name: 'kilderad', 'data-rulle': 'kilderad', placeholder: 'For eksempel: Stryk henvisningen til rapporten. Det riktige elevtallet er 112, se vedlegg 2.' } );
		felt.value = this.kildeRad || '';
		felt.addEventListener( 'input', function () {
			self.kildeRad = felt.value;
		} );
		function send( handling, knapp ) {
			knapp.disabled = true;
			api( 'saker/' + s.id + '/kilder', { metode: 'POST', json: { handling: handling, rad: felt.value } } ).then( function ( ny ) {
				self.kildeRad = '';
				self.tilstand = ny;
				self.driv();
			} ).catch( function ( e ) {
				knapp.disabled = false;
				feil.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, e.message ) );
			} );
		}
		var runde = h( 'button', { type: 'button', class: 'sks-knapp sks-hoved', onclick: function () {
			if ( ! felt.value.trim() ) {
				feil.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Skriv hva skolesjefen skal gjøre med opplysningene.' ) );
				return;
			}
			send( 'ny-runde', runde );
		} }, 'Rett og kontroller på nytt' );
		var slipp = h( 'button', { type: 'button', class: 'sks-knapp', onclick: function () {
			if ( window.confirm( 'Feilene kildekontrolløren fant, blir stående i dokumentet. Vil du lage det likevel?' ) ) {
				send( 'slipp', slipp );
			}
		} }, 'Lag dokumentet likevel' );
		return h( 'section', { class: 'sks-godkjenning sks-kildestans' },
			h( 'h4', {}, 'Kildekontrollen har stanset dokumentet' ),
			h( 'p', {}, 'Skolesjefen har rettet dokumentet, men etter ' + k.runder + ' kontroller er det fortsatt opplysninger som ikke stemmer med kildene, eller kilder som ikke er funnet. Nå må du bestemme hva som skal skje.' ),
			h( 'h5', {}, 'Må rettes' ),
			h( 'div', { class: 'sks-md sks-planboks', 'data-rulle': 'kilderettes', html: md( k.rettes || 'Se merknadene fra kildekontrolløren.' ) } ),
			this.utvidbar( 'kildenotat', 'Alle merknadene fra kildekontrolløren', function () {
				return self.tekstboks( 'notater/kontroll-kilder.md', k.runder );
			} ),
			this.utvidbar( 'kildedokument', 'Dokumentet slik det står nå', function () {
				return self.tekstboks( 'dokument.md', 'kilder-' + k.runder );
			} ),
			h( 'label', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, 'Hva skal skolesjefen gjøre med opplysningene?' ), felt ),
			feil,
			h( 'div', { class: 'sks-handlinger sks-mellomrom' }, slipp, runde )
		);
	};

	/* ------------------------- Samtale med staben ------------------------- */

	/** Hvor langt skolesjefen har kommet med et svar der staben kan hentes inn. */
	App.prototype.samtaleFramdrift = function ( e ) {
		var self = this;
		var o = this.oppgaveKart();
		var pre = 'samtale:' + e.nr + ':';
		var naa = Math.round( ( Date.now() + this.tidsforskjell ) / 1000 );
		// Steg nettleseren nettopp har startet, vises som i arbeid med én gang.
		Object.keys( o ).forEach( function ( n ) {
			if ( n.indexOf( pre ) === 0 && o[ n ].status === 'venter' && self.iGang.has( n ) ) {
				o[ n ] = { status: 'kjorer', start: o[ n ].start || naa };
			}
		} );
		var linje = function ( tekst, status, start ) {
			return h( 'li', { class: 'sks-steg sks-' + status },
				h( 'span', { class: 'sks-prikk', 'aria-hidden': 'true' } ),
				' ' + tekst,
				status === 'kjorer' && start ? [ ' · ', h( 'span', { class: 'sks-klokke', 'data-start': start } ) ] : null
			);
		};
		var vurder = o[ pre + 'vurder' ] || { status: 'kjorer', start: e.start };
		var rader = [];
		if ( ! e.vurdert ) {
			rader.push( linje( 'Skolesjefen leser spørsmålet og vurderer om staben trengs', vurder.status === 'venter' ? 'kjorer' : vurder.status, vurder.start || e.start ) );
		} else {
			( e.innspill || [] ).forEach( function ( i ) {
				var k = o[ pre + 'innspill:' + i.rolle ] || i;
				var st = k.status === 'ferdig' ? 'ferdig' : k.status === 'kjorer' ? 'kjorer' : k.status === 'feil' ? 'feil' : 'venter';
				rader.push( linje( st === 'ferdig' ? i.rollenavn + ' har gitt innspill' : i.rollenavn + ' gir innspill', st, k.start || i.start ) );
			} );
			var svar = o[ pre + 'svar' ];
			if ( svar ) {
				rader.push( linje( 'Skolesjefen skriver svaret', svar.status === 'venter' ? 'venter' : svar.status, svar.start ) );
			}
		}
		return h( 'ul', { class: 'sks-samtale-steg' }, rader );
	};

	App.prototype.tegnSamtaleSak = function () {
		var self = this;
		var s = this.tilstand;
		var b = s.bestilling || {};
		var merke = /^Stoppet/.test( s.fase ) ? 'sks-feil' : s.fase === 'Samtale' ? 'sks-ferdig' : 'sks-kjorer';
		var ferdige = ( s.samtale || [] ).filter( function ( e ) {
			return e.status === 'ferdig';
		} );
		var opptatt = ( s.samtale || [] ).some( function ( e ) {
			return e.status === 'kjorer';
		} ) || !! this.sporVenter;
		var tilSak = h( 'section', { class: 'sks-tilsak' },
			h( 'div', {},
				h( 'strong', {}, 'Vet du nok til å la staben skrive?' ),
				h( 'p', { class: 'sks-hjelp' }, 'Gjør samtalen til en sak. Dokumentene følger med, og samtalen blir en del av bestillingen, slik at skolesjefen bygger på det dere har drøftet. Samtalen blir stående som den er.' )
			),
			h( 'button', { type: 'button', class: 'sks-knapp', disabled: ! ferdige.length || opptatt, onclick: function () {
				self.fraSamtale = {
					id: s.id,
					tittel: s.tittel,
					oppdrag: b.oppdrag || ( ferdige[ 0 ] ? ferdige[ 0 ].sporsmal : '' ),
					kommune: b.kommune,
					malform: b.malform,
					dokumenter: s.dokumenter.map( function ( d ) {
						return d.navn;
					} ),
				};
				self.visNy();
			} }, 'Gjør samtalen til en sak' )
		);
		this.tegn( h( 'div', { class: 'sks-sak' },
			h( 'div', { class: 'sks-sakshode' },
				h( 'h3', {}, s.tittel ),
				h( 'p', { class: 'sks-meta' }, [ 'Samtale med staben', b.kommune, b.malform ].filter( Boolean ).join( ' · ' ) ),
				h( 'span', { class: 'sks-merke ' + merke }, s.fase )
			),
			this.melding ? h( 'div', { class: 'sks-varsel' }, this.melding ) : null,
			b.oppdrag ? h( 'div', { class: 'sks-samtale-bakgrunn' }, h( 'span', { class: 'sks-etikett' }, 'Bakgrunn' ), h( 'p', { class: 'sks-pre' }, b.oppdrag ) ) : null,
			this.tegnSamtale(),
			tilSak,
			this.tegnBestilling(),
			h( 'div', { class: 'sks-bunn' },
				h( 'button', { type: 'button', class: 'sks-lenkeknapp sks-farlig', onclick: function () {
					self.slett();
				} }, 'Slett samtalen' )
			)
		) );
		this.oppdaterKlokker();
	};

	/* ------------------------- Spørsmål til staben ------------------------- */

	App.prototype.tegnSamtale = function () {
		var self = this;
		var s = this.tilstand;
		var erSamtale = ( s.bestilling || {} ).sakstype === 'samtale';
		var roller = s.samtale_roller || [];
		if ( ! roller.length ) {
			return null;
		}
		var naa = Math.round( ( Date.now() + this.tidsforskjell ) / 1000 );
		var liste = ( s.samtale || [] ).slice();
		// Spørsmålet nettleseren nettopp har sendt, vises med én gang.
		if ( this.sporVenter && ! liste.some( function ( e ) {
			return e.status === 'kjorer';
		} ) ) {
			liste.push( {
				nr: 0,
				rolle: this.sporVenter.rolle,
				rollenavn: this.sporVenter.rollenavn,
				sporsmal: this.sporVenter.sporsmal,
				status: 'kjorer',
				start: this.sporVenter.start || naa,
			} );
		}
		var gjeldende = ( s.versjoner || [] ).filter( function ( v ) {
			return v.gjeldende;
		} )[ 0 ];

		function innlegg( e ) {
			var innhold;
			if ( e.status === 'kjorer' ) {
				innhold = erSamtale && e.rolle === 'skolesjef' ? self.samtaleFramdrift( e ) : h( 'p', { class: 'sks-arbeider sks-hjelp' },
					h( 'span', { class: 'sks-prikk', 'aria-hidden': 'true' } ),
					' ' + e.rollenavn + ( erSamtale ? ' svarer · ' : ' leser saken og svarer · ' ),
					h( 'span', { class: 'sks-klokke', 'data-start': e.start } )
				);
			} else if ( e.status === 'feil' ) {
				innhold = h( 'div', { class: 'sks-varsel sks-varsel-feil' },
					h( 'p', {}, e.feil || 'Spørsmålet stoppet.' ),
					h( 'div', { class: 'sks-handlinger' },
						h( 'button', { type: 'button', class: 'sks-lenkeknapp sks-farlig', onclick: function () {
							self.slettSporsmal( e.nr );
						} }, 'Fjern spørsmålet' ),
						h( 'button', { type: 'button', class: 'sks-knapp', onclick: function () {
							if ( e.feil_nokkel ) {
								self.provIgjen.add( e.feil_nokkel );
								self.driv();
							} else {
								self.spor( e.rolle, e.sporsmal );
							}
						} }, e.feil_nokkel ? 'Prøv igjen' : 'Spør igjen' )
					)
				);
			} else {
				var brukt = self.endringSamtale.indexOf( e.nr ) !== -1;
				var innspill = ( e.innspill || [] ).filter( function ( i ) {
					return i.svar;
				} );
				innhold = h( 'div', {},
					h( 'div', { class: 'sks-md sks-samtale-svar', 'data-rulle': 'svar:' + e.nr, html: md( e.svar ) } ),
					innspill.length ? self.utvidbar( 'innspill:' + e.nr, 'Innspill fra ' + innspill.map( function ( i ) {
						return i.rollenavn;
					} ).join( ', ' ), function () {
						return h( 'div', { class: 'sks-innspill' }, innspill.map( function ( i ) {
							return h( 'div', {},
								h( 'h6', {}, i.rollenavn ),
								h( 'p', { class: 'sks-hjelp' }, 'Skolesjefen spurte: ' + i.sporsmal ),
								h( 'div', { class: 'sks-md', html: md( i.svar ) } )
							);
						} ) );
					} ) : null,
					! erSamtale && gjeldende && e.versjon !== gjeldende.nr ? h( 'p', { class: 'sks-hjelp' }, 'Svaret gjelder versjon ' + e.versjon + '. Dokumentet er endret siden.' ) : null,
					h( 'div', { class: 'sks-handlinger' },
						erSamtale ? null : h( 'button', { type: 'button', class: 'sks-lenkeknapp', disabled: brukt || s.endring_pagar, onclick: function () {
							self.brukSomEndring( e );
						} }, brukt ? 'Brukt i endringen' : 'Bruk som endring' ),
						h( 'button', { type: 'button', class: 'sks-lenkeknapp sks-farlig', onclick: function () {
							self.slettSporsmal( e.nr );
						} }, 'Fjern' )
					)
				);
			}
			return h( 'li', { class: 'sks-samtale-innlegg', id: e.nr ? 'sks-svar-' + e.nr : null },
				h( 'p', { class: 'sks-samtale-sporsmal' },
					h( 'span', { class: 'sks-meta' }, ( e.nr ? 'Spørsmål ' + e.nr + ' til ' : 'Til ' ) + e.rollenavn.toLowerCase() ),
					h( 'span', {}, e.sporsmal )
				),
				innhold
			);
		}
		// De tre siste vises åpne. Eldre spørsmål og svar legges i en sammenfoldet del.
		var apne = erSamtale ? 6 : 3;
		var eldre = liste.length > apne ? liste.slice( 0, liste.length - apne ) : [];
		var nyere = liste.slice( eldre.length );
		var trad = liste.length ? h( 'div', {},
			eldre.length ? this.utvidbar( 'samtale-eldre', 'Vis ' + eldre.length + ' tidligere spørsmål og svar', function () {
				return h( 'ol', { class: 'sks-samtale-trad' }, eldre.map( innlegg ) );
			} ) : null,
			h( 'ol', { class: 'sks-samtale-trad' }, nyere.map( innlegg ) )
		) : null;

		if ( ! roller.some( function ( r ) {
			return r.rolle === self.sporRolle;
		} ) ) {
			this.sporRolle = 'skolesjef';
		}
		var grupper = [
			[ 'Skolesjefen', [ 'skolesjef' ] ],
			[ 'Rådgiverne', [ 'radgiver', 'klarsprak' ] ],
			[ 'Kontrollørene', [ 'kontroll' ] ],
		];
		var navn = function ( r ) {
			return erSamtale && r.type === 'skolesjef' ? 'Skolesjefen (henter inn staben ved behov)' : r.navn;
		};
		var velger = h( 'select', { 'aria-label': 'Hvem vil du spørre?', 'data-rulle': 'sporrolle', onchange: function ( ev ) {
			self.sporRolle = ev.target.value;
			self.tegnSak();
		} }, grupper.map( function ( g ) {
			var med = roller.filter( function ( r ) {
				return g[ 1 ].indexOf( r.type ) !== -1;
			} );
			if ( ! med.length ) {
				return null;
			}
			var valg = med.map( function ( r ) {
				return h( 'option', { value: r.rolle, selected: r.rolle === self.sporRolle }, navn( r ) );
			} );
			return g[ 0 ] === 'Skolesjefen' ? valg : h( 'optgroup', { label: g[ 0 ] }, valg );
		} ) );

		var eksempler = erSamtale ? {
			skolesjef: 'Still et oppfølgingsspørsmål, svar på det skolesjefen spurte om, eller si hva du er uenig i.',
			radgiver: 'For eksempel: Hva sier regelverket om dette?',
			kontroll: 'For eksempel: Hvordan vil en motpart lese forslaget vårt?',
		} : {
			skolesjef: 'For eksempel: Hvorfor anbefaler du alternativ B og ikke A?',
			radgiver: 'For eksempel: Hvor sikker er du på at vedtakspunkt 2 er innenfor kommunens myndighet?',
			kontroll: 'For eksempel: Hva er det svakeste punktet som står igjen etter revisjonen?',
			klarsprak: 'For eksempel: Hvilke formuleringer var du usikker på?',
		};
		var valgt = roller.filter( function ( r ) {
			return r.rolle === self.sporRolle;
		} )[ 0 ] || roller[ 0 ];
		var felt = h( 'textarea', { rows: '3', 'data-rulle': 'sporfelt', maxlength: '3000', placeholder: eksempler[ valgt.type ] || '' } );
		felt.value = this.sporUtkast;
		felt.addEventListener( 'input', function () {
			self.sporUtkast = felt.value;
		} );
		var hindring = this.sporVenter ? 'Vent til svaret er kommet.' : s.kan_sporre;
		var feil = h( 'div', { 'aria-live': 'polite' } );
		var knapp = h( 'button', { type: 'button', class: 'sks-knapp sks-hoved', disabled: !! hindring, onclick: function () {
			if ( ! felt.value.trim() ) {
				feil.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Skriv spørsmålet ditt.' ) );
				return;
			}
			self.spor( self.sporRolle, felt.value );
		} }, erSamtale ? 'Send' : 'Spør' );

		return h( 'section', { class: 'sks-samtale' + ( erSamtale ? ' sks-samtale-hel' : '' ), 'data-rulle': 'samtale' },
			erSamtale ? null : h( 'h5', {}, 'Spør staben' ),
			erSamtale ? null : h( 'p', { class: 'sks-hjelp' }, 'Still skolesjefen, en rådgiver eller en kontrollør spørsmål om arbeidet. Svarene endrer ikke dokumentet. Vil du at noe skal endres, kan du bruke et svar som grunnlag for en endring.' ),
			trad,
			! erSamtale && valgt.type === 'skolesjef' ? h( 'p', { class: 'sks-hjelp sks-merknad' }, 'Skolesjefen husker ikke hva den tenkte da den skrev. Når du spør hvorfor den valgte noe, leser den arbeidsplanen og notatene på nytt og begrunner valget i ettertid.' ) : null,
			h( 'div', { class: 'sks-spor' },
				h( 'label', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, erSamtale ? 'Til' : 'Spør' ), velger ),
				h( 'label', { class: 'sks-felt sks-spor-tekst' }, h( 'span', { class: 'sks-etikett' }, erSamtale ? 'Ditt svar eller spørsmål' : 'Spørsmålet ditt' ), felt )
			),
			h( 'div', { class: 'sks-handlinger sks-mellomrom' },
				( s.samtale || [] ).some( function ( e ) {
					return e.status === 'ferdig';
				} ) ? h( 'a', { class: 'sks-lenkeknapp', href: s.samtale_md, download: 'sporsmal-til-staben.md' }, '⤓ Last ned samtalen (.md)' ) : h( 'span' ),
				knapp
			),
			hindring && ! this.sporVenter ? h( 'p', { class: 'sks-hjelp' }, hindring ) : null,
			feil
		);
	};

	App.prototype.spor = function ( rolle, sporsmal ) {
		var self = this;
		var s = this.tilstand;
		var id = s.id;
		var r = ( s.samtale_roller || [] ).filter( function ( x ) {
			return x.rolle === rolle;
		} )[ 0 ];
		this.sporVenter = {
			rolle: rolle,
			rollenavn: r ? r.navn : rolle,
			sporsmal: sporsmal,
			start: Math.round( ( Date.now() + this.tidsforskjell ) / 1000 ),
		};
		this.sporUtkast = '';
		this.melding = null;
		this.tegnSak();
		api( 'saker/' + id + '/sporsmal', { metode: 'POST', json: { rolle: rolle, sporsmal: sporsmal } } ).then( function ( ny ) {
			self.sporVenter = null;
			if ( self.sakId === id ) {
				self.tilstand = ny;
				self.tegnSak();
				if ( ( ny.bestilling || {} ).sakstype === 'samtale' ) {
					// Stegene i svaret kjøres av nettleseren.
					self.driv();
					return;
				}
				var siste = ( ny.samtale || [] ).slice( -1 )[ 0 ];
				var el = siste ? document.getElementById( 'sks-svar-' + siste.nr ) : null;
				if ( el && el.scrollIntoView ) {
					el.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
				}
			}
		} ).catch( function ( e ) {
			self.sporVenter = null;
			if ( self.sakId !== id ) {
				return;
			}
			if ( e.status === 409 || e.status === 400 ) {
				// Serveren tok ikke imot spørsmålet. Teksten legges tilbake i feltet.
				if ( e.kode !== 'sks_opptatt' ) {
					self.sporUtkast = sporsmal;
				}
				self.melding = e.message;
				self.tegnSak();
				return;
			}
			// Brutt forbindelse eller tidsavbrudd: svaret kommer på serveren, og vi følger med.
			self.driv();
		} );
	};

	App.prototype.slettSporsmal = function ( nr ) {
		var self = this;
		if ( ! window.confirm( 'Vil du fjerne spørsmål ' + nr + ' og svaret fra samtalen?' ) ) {
			return;
		}
		api( 'saker/' + this.sakId + '/sporsmal/' + nr, { metode: 'DELETE' } ).then( function ( ny ) {
			self.tilstand = ny;
			self.tegnSak();
		} ).catch( function ( e ) {
			self.melding = e.message;
			self.tegnSak();
		} );
	};

	App.prototype.brukSomEndring = function ( e ) {
		if ( this.endringSamtale.indexOf( e.nr ) === -1 ) {
			this.endringSamtale.push( e.nr );
		}
		var setning = 'Gjør endringene ' + e.rollenavn.toLowerCase() + ' foreslår i svaret på spørsmål ' + e.nr + '.';
		var utkast = ( this.endringUtkast || '' ).trim();
		this.endringUtkast = utkast ? utkast + '\n' + setning : setning;
		this.tegnSak();
		var felt = this.rot.querySelector( '[data-rulle="endringsfelt"]' );
		if ( felt ) {
			felt.focus( { preventScroll: true } );
			felt.setSelectionRange( felt.value.length, felt.value.length );
			if ( felt.scrollIntoView ) {
				felt.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			}
		}
	};

	/* ------------------------- Endringer og versjoner ------------------------- */

	App.prototype.tegnEndring = function () {
		var self = this;
		var s = this.tilstand;
		if ( s.endring_pagar ) {
			var o = this.oppgaveKart();
			var aktiv = Object.keys( o ).filter( function ( n ) {
				return n.indexOf( 'endring:' ) === 0 && o[ n ].status !== 'ferdig';
			} ).map( function ( n ) {
				return o[ n ];
			} )[ 0 ];
			if ( aktiv && aktiv.status === 'feil' ) {
				return h( 'div', { class: 'sks-varsel sks-varsel-feil' },
					h( 'p', {}, aktiv.tittel + ': ' + ( aktiv.feil || 'Ukjent feil.' ) ),
					h( 'button', { type: 'button', class: 'sks-knapp', onclick: function () {
						self.provIgjen.add( aktiv.nokkel );
						self.driv();
					} }, 'Prøv igjen' )
				);
			}
			return h( 'div', { class: 'sks-varsel sks-arbeider' },
				h( 'span', { class: 'sks-prikk', 'aria-hidden': 'true' } ),
				' Skolesjefen arbeider med ' + ( aktiv ? aktiv.tittel.toLowerCase() : 'endringene' ) + ' · ',
				aktiv && aktiv.start ? h( 'span', { class: 'sks-klokke', 'data-start': aktiv.start } ) : null
			);
		}
		var felt = h( 'textarea', { rows: '3', 'data-rulle': 'endringsfelt', placeholder: 'For eksempel: Gjør vurderingen kortere, og skriv forslaget til vedtak nøytralt.' } );
		felt.value = this.endringUtkast || '';
		felt.addEventListener( 'input', function () {
			self.endringUtkast = felt.value;
		} );
		var klar = h( 'input', { type: 'checkbox', checked: !! ( s.bestilling || {} ).klarsprak } );
		var kilde = h( 'input', { type: 'checkbox', name: 'endring_kildekontroll', checked: !! ( s.bestilling || {} ).kildekontroll } );
		var feil = h( 'div', { 'aria-live': 'polite' } );
		var knapp = h( 'button', { type: 'button', class: 'sks-knapp sks-hoved', onclick: function () {
			if ( ! felt.value.trim() ) {
				feil.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, 'Skriv hva skolesjefen skal endre.' ) );
				return;
			}
			knapp.disabled = true;
			api( 'saker/' + s.id + '/endring', { metode: 'POST', json: { instruks: felt.value, klarsprak: klar.checked, kildekontroll: kilde.checked, samtale: self.endringSamtale } } ).then( function ( ny ) {
				self.endringUtkast = '';
				self.endringSamtale = [];
				self.tilstand = ny;
				self.driv();
			} ).catch( function ( e ) {
				knapp.disabled = false;
				feil.replaceChildren( h( 'div', { class: 'sks-varsel sks-varsel-feil' }, e.message ) );
			} );
		} }, 'Send til skolesjefen' );
		var finnes = ( s.samtale || [] ).map( function ( e ) {
			return e.nr;
		} );
		this.endringSamtale = this.endringSamtale.filter( function ( nr ) {
			return finnes.indexOf( nr ) !== -1;
		} );
		var viser = this.endringSamtale.length ? h( 'div', { class: 'sks-vistil' },
			h( 'span', { class: 'sks-hjelp' }, 'Skolesjefen får med svarene du viser til:' ),
			this.endringSamtale.map( function ( nr ) {
				var e = s.samtale.filter( function ( x ) {
					return x.nr === nr;
				} )[ 0 ];
				return h( 'span', { class: 'sks-brikke' },
					'Svar ' + nr + ' fra ' + e.rollenavn.toLowerCase(),
					h( 'button', { type: 'button', class: 'sks-lenkeknapp', 'aria-label': 'Ikke vis til svar ' + nr, onclick: function () {
						self.endringSamtale = self.endringSamtale.filter( function ( x ) {
							return x !== nr;
						} );
						self.tegnSak();
					} }, '×' )
				);
			} )
		) : null;
		return h( 'div', { class: 'sks-endring' },
			h( 'label', { class: 'sks-felt' }, h( 'span', { class: 'sks-etikett' }, 'Be skolesjefen om endringer' ), felt ),
			viser,
			h( 'div', { class: 'sks-handlinger sks-mellomrom' },
				h( 'div', {},
					h( 'label', { class: 'sks-avkryss' }, kilde, h( 'span', {}, 'La kildekontrolløren kontrollere den nye versjonen' ) ),
					h( 'label', { class: 'sks-avkryss' }, klar, h( 'span', {}, 'La klarspråkrådgiveren gå gjennom språket igjen' ) )
				),
				knapp
			),
			feil
		);
	};

	App.prototype.tegnVersjoner = function () {
		var self = this;
		var s = this.tilstand;
		if ( ! s.versjoner || s.versjoner.length < 2 ) {
			return null;
		}
		var liste = s.versjoner.slice().reverse();
		return h( 'div', { class: 'sks-versjoner' },
			h( 'h5', {}, 'Versjoner' ),
			h( 'ol', { class: 'sks-versjonsliste', reversed: true }, liste.map( function ( v ) {
				var forrige = s.versjoner.filter( function ( x ) {
					return x.nr < v.nr;
				} ).pop();
				var beskrivelse = v.type === 'original' ? 'Det første ferdige dokumentet' : v.instruks;
				return h( 'li', { class: v.gjeldende ? 'sks-gjeldende' : '' },
					h( 'div', { class: 'sks-versjonshode' },
						h( 'strong', {}, 'Versjon ' + v.nr ),
						v.gjeldende ? h( 'span', { class: 'sks-merke sks-ferdig' }, 'Gjeldende' ) : null,
						h( 'span', { class: 'sks-hjelp' }, dato( v.tid ) )
					),
					h( 'p', {}, beskrivelse ),
					v.endringer ? h( 'div', { class: 'sks-md sks-hjelp', html: md( v.endringer ) } ) : null,
					h( 'div', { class: 'sks-versjonsknapper' },
						h( 'a', { class: 'sks-lenkeknapp', href: v.word }, 'Last ned Word' ),
						v.markdown ? h( 'a', { class: 'sks-lenkeknapp', href: v.markdown }, 'Last ned Markdown' ) : null,
						! v.gjeldende ? h( 'button', { type: 'button', class: 'sks-lenkeknapp', onclick: function ( e ) {
							e.target.disabled = true;
							api( 'saker/' + s.id + '/versjoner/' + v.nr + '/gjenopprett', { metode: 'POST' } ).then( function ( ny ) {
								self.tilstand = ny;
								self.tegnSak();
							} ).catch( function ( err ) {
								e.target.disabled = false;
								window.alert( err.message );
							} );
						} }, 'Gjør til gjeldende' ) : null
					),
					forrige ? self.utvidbar( 'diff:' + forrige.nr + ':' + v.nr, 'Sammenlign med versjon ' + forrige.nr, function () {
						return self.diffBoks( forrige.nr, v.nr );
					} ) : null
				);
			} ) )
		);
	};

	App.prototype.hentVersjon = function ( nr ) {
		var self = this;
		var nokkel = 'versjon:' + nr;
		if ( this.tekster[ nokkel ] !== undefined ) {
			return Promise.resolve( this.tekster[ nokkel ] );
		}
		return api( 'saker/' + this.sakId + '/tekst', { query: 'fil=' + encodeURIComponent( 'versjoner/v' + nr + '.md' ) } ).then( function ( r ) {
			self.tekster[ nokkel ] = r.tekst;
			return r.tekst;
		} );
	};

	App.prototype.diffBoks = function ( fra, til ) {
		var boks = h( 'div', { class: 'sks-diff' }, 'Henter versjonene …' );
		Promise.all( [ this.hentVersjon( fra ), this.hentVersjon( til ) ] ).then( function ( t ) {
			boks.replaceChildren( tegnDiff( t[ 0 ], t[ 1 ] ) );
		} ).catch( function ( e ) {
			boks.textContent = e.message;
		} );
		return boks;
	};

	App.prototype.tegnKort = function ( k, erSjef ) {
		var self = this;
		var rolle = K.roller[ k.rolle ];
		var aktiv = k.aktiv;
		var detaljer = [];
		var status = STATUSTEKST[ k.status ];
		var klokke = null;

		if ( aktiv && aktiv.status === 'kjorer' ) {
			status = erSjef ? 'Arbeider: ' + aktiv.tittel.toLowerCase() : 'Arbeider';
			klokke = h( 'span', { class: 'sks-klokke', 'data-start': aktiv.start } );
		} else if ( k.status === 'ferdig' ) {
			var sum = k.oppgaver.reduce( function ( acc, o ) {
				return acc + ( o.slutt && o.start ? o.slutt - o.start : 0 );
			}, 0 );
			klokke = h( 'span', { class: 'sks-klokke' }, varighet( sum ) );
		}

		var radgiverOppg = k.oppgaver.filter( function ( o ) {
			return o.type === 'radgiver';
		} )[ 0 ];
		if ( radgiverOppg && radgiverOppg.oppdrag ) {
			detaljer.push( this.utvidbar( 'oppdrag:' + k.rolle, 'Oppdraget fra skolesjefen', function () {
				return h( 'div', { class: 'sks-md', html: ( radgiverOppg.begrunnelse ? '<p><em>' + esc( radgiverOppg.begrunnelse ) + '</em></p>' : '' ) + md( radgiverOppg.oppdrag ) } );
			} ) );
		}
		k.oppgaver.filter( function ( o ) {
			return o.type === 'oppfolging' && o.sporsmal;
		} ).forEach( function ( o ) {
			detaljer.push( h( 'p', { class: 'sks-sporsmal' }, h( 'strong', {}, 'Oppfølgingsspørsmål: ' ), o.sporsmal ) );
		} );
		// Unike notatfiler (rådgiver og oppfølging deler fil).
		var sett = {};
		k.notater.forEach( function ( o ) {
			if ( sett[ o.fil ] ) {
				return;
			}
			sett[ o.fil ] = true;
			detaljer.push( self.utvidbar( 'fil:' + o.fil, 'Les: ' + o.tittel.toLowerCase(), function () {
				return self.tekstboks( o.fil, o.slutt );
			} ) );
		} );
		k.oppgaver.filter( function ( o ) {
			return o.status === 'feil';
		} ).forEach( function ( o ) {
			detaljer.push( h( 'div', { class: 'sks-varsel sks-varsel-feil' },
				h( 'p', {}, o.tittel + ': ' + ( o.feil || 'Ukjent feil.' ) ),
				h( 'button', { type: 'button', class: 'sks-knapp', onclick: function () {
					self.provIgjen.add( o.nokkel );
					self.driv();
				} }, 'Prøv igjen' )
			) );
		} );

		return h( 'article', { class: 'sks-kort sks-' + k.status + ( erSjef ? ' sks-sjef' : '' ) },
			h( 'div', { class: 'sks-korthode' },
				h( 'span', { class: 'sks-avatar', 'aria-hidden': 'true' }, erSjef ? 'SS' : initialer( k.navn ) ),
				h( 'div', { class: 'sks-kortnavn' },
					h( 'strong', {}, k.navn ),
					h( 'span', { class: 'sks-kortrolle' }, erSjef ? 'Leder staben og skriver dokumentet' : ( rolle && rolle.type === 'kontroll' ? 'Kontrollør' : 'Rådgiver' ) )
				),
				h( 'span', { class: 'sks-kortstatus' }, h( 'span', { class: 'sks-prikk', 'aria-hidden': 'true' } ), status, klokke ? ' · ' : '', klokke )
			),
			detaljer
		);
	};

	App.prototype.utvidbar = function ( nokkel, tittel, innhold ) {
		var self = this;
		var apen = this.apne.has( nokkel );
		var d = h( 'details', { class: 'sks-utvid', open: apen, 'data-rulle': 'utvid:' + nokkel }, h( 'summary', {}, tittel ) );
		if ( apen ) {
			d.appendChild( innhold() );
		}
		d.addEventListener( 'toggle', function () {
			if ( d.open ) {
				self.apne.add( nokkel );
				if ( d.children.length === 1 ) {
					d.appendChild( innhold() );
				}
			} else {
				self.apne.delete( nokkel );
			}
		} );
		return d;
	};

	App.prototype.tekstboks = function ( fil, versjon ) {
		var self = this;
		var nokkel = fil + '@' + versjon;
		var boks = h( 'div', { class: 'sks-md sks-notat' } );
		if ( this.tekster[ nokkel ] !== undefined ) {
			boks.innerHTML = md( this.tekster[ nokkel ] );
			return boks;
		}
		boks.textContent = 'Henter teksten …';
		api( 'saker/' + this.sakId + '/tekst', { query: 'fil=' + encodeURIComponent( fil ) } ).then( function ( r ) {
			self.tekster[ nokkel ] = r.tekst;
			boks.innerHTML = md( r.tekst );
		} ).catch( function ( e ) {
			boks.textContent = e.message;
		} );
		return boks;
	};

	App.prototype.tegnResultat = function () {
		var s = this.tilstand;
		var b = s.bruk || {};
		var gjeldende = ( s.versjoner || [] ).filter( function ( v ) {
			return v.gjeldende;
		} )[ 0 ];
		var forbruk = 'Forbruk: ' + tall( b.inn ) + ' tokens inn og ' + tall( b.ut + b.tenk ) + ' ut' + ( b.sok ? ', ' + tall( b.sok ) + ' nettsøk' : '' ) + '.';
		if ( ( s.bestilling || {} ).sakstype === 'kildekontroll' ) {
			var utfall = {
				stanset: 'Kildekontrolløren fant feil, eller kilder som ikke finnes. Rett dem før du bruker teksten.',
				forbehold: 'Kildekontrolløren fant ingen feil, men noen opplysninger må du kontrollere selv.',
				klar: 'Kildekontrolløren fant støtte i kildene for alle opplysningene den slo opp.',
			}[ ( s.kilder || {} ).konklusjon ];
			return h( 'section', { class: 'sks-resultat' + ( ( s.kilder || {} ).konklusjon === 'klar' ? '' : ' sks-resultat-varsel' ) },
				h( 'h4', {}, 'Kontrollen er ferdig' ),
				h( 'p', {}, utfall ),
				h( 'div', { class: 'sks-nedlasting' }, s.utfiler.map( function ( f ) {
					return h( 'span', { class: 'sks-nedlastingspar' }, h( 'a', { class: 'sks-knapp sks-hoved', href: f.url, download: f.navn }, '⤓ ' + f.etikett ),
						f.md ? h( 'a', { class: 'sks-lenkeknapp', href: f.md.url, download: f.md.navn, title: 'Last ned som Markdown-fil' }, '.md' ) : null );
				} ) ),
				h( 'div', { class: 'sks-md sks-papir', 'data-rulle': 'kilderapport', html: md( s.dokument || '' ) } ),
				h( 'p', { class: 'sks-hjelp' }, 'Kildekontrolløren er en språkmodell og kan overse feil. Ta stikkprøver av det som betyr mest. ', forbruk )
			);
		}
		return h( 'section', { class: 'sks-resultat' },
			h( 'h4', {}, gjeldende && gjeldende.nr > 1 ? 'Ferdig – versjon ' + gjeldende.nr : 'Ferdig' ),
			s.melding ? h( 'div', { class: 'sks-melding-sjef' }, h( 'strong', {}, 'Melding fra skolesjefen' ), h( 'div', { class: 'sks-md', html: md( s.melding ) } ) ) : null,
			h( 'div', { class: 'sks-nedlasting' }, s.utfiler.map( function ( f, i ) {
				var word = h( 'a', { class: 'sks-knapp' + ( i === 0 ? ' sks-hoved' : '' ), href: f.url, download: f.navn }, '⤓ ' + f.etikett );
				if ( ! f.md ) {
					return word;
				}
				return h( 'span', { class: 'sks-nedlastingspar' }, word,
					h( 'a', { class: 'sks-lenkeknapp', href: f.md.url, download: f.md.navn, title: 'Last ned som Markdown-fil' }, '.md' )
				);
			} ) ),
			s.dokument ? this.utvidbar( 'forhandsvis', 'Forhåndsvis dokumentet', function () {
				return h( 'div', { class: 'sks-md sks-papir', html: md( s.dokument ) } );
			} ) : null,
			this.tegnSamtale(),
			this.tegnEndring(),
			this.tegnVersjoner(),
			h( 'p', { class: 'sks-hjelp' },
				'Kontroller alltid tall, lovhenvisninger og sitater før saken sendes ut. ',
				forbruk
			)
		);
	};

	App.prototype.tegnBestilling = function () {
		var s = this.tilstand;
		var b = s.bestilling || {};
		var self = this;
		return this.utvidbar( 'bestilling', 'Bestillingen og dokumentene', function () {
			var valgte = ( b.radgivere || [] ).map( function ( r ) {
				return K.roller[ r ] ? K.roller[ r ].navn : r;
			} );
			return h( 'div', { class: 'sks-bestilling' },
				h( 'dl', {},
					h( 'dt', {}, b.sakstype === 'samtale' ? 'Bakgrunn' : b.sakstype === 'kildekontroll' ? 'Opplysninger til kildekontrolløren' : 'Oppdraget' ), h( 'dd', { class: 'sks-pre' }, b.oppdrag || 'Ingen' ),
					b.brukere ? [ h( 'dt', {}, 'Brukere, trinn og fag' ), h( 'dd', { class: 'sks-pre' }, b.brukere ) ] : null,
					b.kjent ? [ h( 'dt', {}, 'Innlogging, integrasjoner og opplysninger' ), h( 'dd', { class: 'sks-pre' }, b.kjent ) ] : null,
					b.standpunkt ? [ h( 'dt', {}, 'Foreløpig standpunkt' ), h( 'dd', { class: 'sks-pre' }, b.standpunkt ) ] : null,
					b.mal ? [ h( 'dt', {}, 'Kommunens mal' ), h( 'dd', {}, b.mal ) ] : null,
					b.kommune ? [ h( 'dt', {}, 'Kommune' ), h( 'dd', {}, b.kommune ) ] : null,
					b.frist ? [ h( 'dt', {}, 'Frist og møtedato' ), h( 'dd', {}, b.frist ) ] : null,
					b.kontrollfil ? [ h( 'dt', {}, 'Teksten som er kontrollert' ), h( 'dd', {}, b.kontrollfil ) ] : null,
					b.sakstype === 'kildekontroll' ? null : [ h( 'dt', {}, 'Rådgivere' ), h( 'dd', {}, valgte.length ? valgte.join( ', ' ) : ( b.sakstype === 'samtale' ? 'Hele staben' : 'Skolesjefen velger' ) ) ],
					b.sakstype === 'sak' ? [ h( 'dt', {}, 'Kildekontroll' ), h( 'dd', {}, b.kildekontroll ? 'Ja' : 'Nei' ) ] : null,
					( s.dialog || [] ).length ? [ h( 'dt', {}, 'Avklaringer' ), h( 'dd', {}, h( 'ul', {}, s.dialog.map( function ( d ) {
						if ( d.type === 'samtale' ) {
						return h( 'li', {}, 'Saken er laget fra ', h( 'a', { href: '#sak-' + d.fra }, 'en samtale med staben' ), '. Samtalen følger med som avklaringer.' );
					}
					return h( 'li', {}, d.type === 'svar' ? [ h( 'em', {}, d.sporsmal ), ' ', d.svar ] : 'Kommentar: ' + d.tekst );
					} ) ) ) ] : null,
					h( 'dt', {}, 'Dokumenter' ),
					h( 'dd', {}, s.dokumenter.length ? h( 'ul', {}, s.dokumenter.map( function ( d ) {
						return h( 'li', {}, d.navn + ' (' + storrelse( d.storrelse ) + ')' );
					} ) ) : 'Ingen' )
				),
				b.sakstype === 'kildekontroll' && ! b.kontrollfil ? self.utvidbar( 'fil:dokument.md', 'Teksten som er kontrollert', function () {
					return self.tekstboks( 'dokument.md', 1 );
				} ) : null,
				b.sakstype !== 'kildekontroll' && self.tilstand.faser[ 0 ] && self.tilstand.faser[ 0 ].oppgaver[ 0 ].fil ? self.utvidbar( 'fil:arbeidsplan.md', 'Skolesjefens arbeidsplan', function () {
					var plan = self.tilstand.faser.reduce( function ( acc, f ) {
						return acc.concat( f.oppgaver.filter( function ( o ) {
							return o.fil === 'arbeidsplan.md';
						} ) );
					}, [] );
					var sist = plan.reduce( function ( m, o ) {
						return Math.max( m, o.slutt || 0 );
					}, 0 );
					return self.tekstboks( 'arbeidsplan.md', sist );
				} ) : null
			);
		} );
	};

	App.prototype.oppdaterKlokker = function () {
		var naa = ( Date.now() + this.tidsforskjell ) / 1000;
		var klokker = this.rot.querySelectorAll( '.sks-klokke[data-start]' );
		for ( var i = 0; i < klokker.length; i++ ) {
			klokker[ i ].textContent = varighet( naa - parseInt( klokker[ i ].getAttribute( 'data-start' ), 10 ) );
		}
	};

	App.prototype.slett = function () {
		var self = this;
		if ( ! window.confirm( 'Vil du slette saken med alle dokumenter og notater? Dette kan ikke angres.' ) ) {
			return;
		}
		var id = this.sakId;
		this.visning = 'sletter';
		api( 'saker/' + id, { metode: 'DELETE' } ).then( function () {
			self.tilstand = null;
			self.visListe();
		} ).catch( function ( e ) {
			window.alert( e.message );
			self.visSak( id );
		} );
	};

	function start() {
		document.querySelectorAll( '.sks-app' ).forEach( function ( rot ) {
			if ( ! rot.sksApp ) {
				rot.sksApp = new App( rot );
			}
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
