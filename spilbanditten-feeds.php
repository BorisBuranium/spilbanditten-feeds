<?php
/**
 * Plugin Name: Spilbanditten Feeds
 * Description: Henter partnernes produktfeeds (Partner-ads og Adtraction) én gang i døgnet, gemmer prishistorik og henter produktbilleder fra feedet til mediebiblioteket. Kortkoden [sb_priser] viser en prissammenligning ud fra feedene.
 * Version: 1.9.0
 * Author: Spilbanditten
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * Feeds gemmes som JSON i wp-content/uploads/sb-feeds/<butik>.json med fælles felter (produktnavn, pris,
 * lager, url, ean, billedurl, kategori, fragt), uanset netværk (Partner-ads eller Adtraction).
 * Feed-URL'erne indtastes under Indstillinger > Spilbanditten Feeds og gemmes kun i databasen; de
 * skrives aldrig i status, fejlbeskeder eller REST-svar. Prishistorik: sb-feeds/historik/AAAA-MM.csv.
 *
 * REST (kræver login):
 *   POST /wp-json/sb/v1/feeds/refresh  (manage_options)  planlægger hentning nu i baggrunden (evt. ?shop=proshop)
 *   GET  /wp-json/sb/v1/feeds/status   (manage_options)  status for seneste hentning
 *   POST /wp-json/sb/v1/probe          (upload_files)    tester, om serveren kan hente et billede (gemmer intet)
 *   POST /wp-json/sb/v1/sideload       (upload_files)    henter et billede til mediebiblioteket
 *   GET  /wp-json/sb/v1/diag/rank-math (manage_options)  viser filerne i uploads/rank-math (kun læsning)
 *   GET  /wp-json/sb/v1/diag/feed?shop=proshop (manage_options)  feltnavne, eksempelprodukt og kategorier (uden feed-URL)
 *   GET|POST /wp-json/sb/v1/historik/ean (manage_options)  EAN'erne, der gemmes prishistorik for
 *   GET  /wp-json/sb/v1/priser?ean=... (edit_posts)  forhåndsvisning af prissammenligningen (samme HTML som kortkoden)
 *
 * Kortkode: [sb_priser ean="6430018272702"] (flere EAN'er adskilt af komma) viser butikker, pris og fragt fra
 * feedene i en sammenfoldet tabel, sorteret efter pris inkl. fragt. Kun match på EAN, kun varer der ikke er meldt
 * udsolgt, og kun butikker hvis feed er hentet inden for 48 timer. Linkene er feedets egne klik-links.
 * Opdatering: installerer kun udgivelser (GitHub release med tag som v1.6.1) fra det offentlige repo
 * BorisBuranium/spilbanditten-feeds, uden token. Advarsler (feedfejl, gamle feeds, store prisfald) sendes
 * som mail til adressen i indstillingerne.
 * Udelukkelsesliste og navnetjek (1.6.2): rækker på EAN + butik i udelukkelseslisten vises aldrig. Tyder butikkens
 * produktnavn på en anden udgave (engelsk, udvidelse, andet spilnavn), sættes rækken på pause, og der sendes en mail.
 * Godkendt-listen (EAN + butik) springer navnetjekket over. Begge lister redigeres under Indstillinger.
 * Kortkode (1.7.0): [sb_prisliste spil="<nøgle>"] er et diskret prisoverblik til listeartikler: én linje pr. butik med varen på lager
 * "{pris} kr. hos {butik}" sorteret efter varepris, ud fra en manuelt godkendt mapping (nøgle -> butik + EAN/URL/navn),
 * som sættes via POST /sb/v1/prisliste/mapping. Butikker med under 50 produkter eller en hentning over 3 døgn springes over.
 * GET /sb/v1/feeds/search?q= (manage_options) søger i de gemte feeds (navn eller EAN).
 * 1.7.3: [sb_priser ean="..." spil="..."]gammel linje[/sb_priser] viser den gamle linje, hvis ingen butik har en gyldig
 * række (til køb-linje-mønstrene). [sb_annonce] uden ean nævner alle butikker, der optræder på siden (også i mønstre).
 * 1.8.13: [sb_kampagne id="..." url="..."] viser en kampagneboks, der forsvinder af sig selv ved sluttid (tekst, butik, kode,
 *         tilladt vært og sluttid i sb_kampagner(); linket står i kortkoden, fordi repoet er offentligt). [sb_annonce] nævner
 *         butikken, kun mens boksen vises. Engangs-cron ved sluttid purger LiteSpeed og W3 Total Cache, hvis de findes.
 * 1.9.0: hreflang til søstersiderne (NO/SE). Tabellen ligger i option sb_hreflang og sættes via GET|POST /sb/v1/hreflang
 *        (manage_options). wp_head skriver <link rel="alternate"> for den aktuelle side plus x-default = den danske side.
 *         Jollyroom er fjernet fra feeds og pristabeller (programmets vilkår: feedet må ikke bruges af contentsider), og en
 *         gemt jollyroom.json slettes.
 * 1.8.12: den første pristabel ([sb_priser]) på en side får id="priser". Et link til #priser (fx fra spilvælgeren)
 *         åbner tabellen via "fold ved hop"; uden ankeret er den stadig sammenfoldet.
 * 1.8.11: nye butikker SpilEntusiasten (Partner-ads, ISO-8859-1), Jollyroom og Saxo (Adtraction, kun brætspil/kortspil via
 *         kategori-regex eller kendte EAN'er). Billeddomæner for SpilEntusiasten og Jollyroom.
 *         Adtraction-pris: sale_price/saleprice bruges før price, når feltet har en værdi (Jollyroom angiver vejledende pris i price).
 * 1.8.10: ny butik Juleby (Partner-ads, domæne juleby.dk, filter 'alle' med udelukkelsen).
 * 1.8.9: ny butik Jule-Sweaters (Partner-ads, domæne jule-sweaters.dk, filter 'alle': alle varer undtagen udelukkelsen).
 * 1.8.8: den gamle linje i [sb_priser] skjules, når varen er meldt udsolgt hos linjens butik ("Udsolgt hos vores partnere lige nu (dato)");
 *   butikken tælles så heller ikke med i [sb_annonce]. En reservelinje kan angive egne EAN'er med data-sb-ean.
 * 1.8.7: Coolstuff gemmer også Billige Gaver, Billig Julegave, Gave under 100 kr, Sjove Gaver, Spiseligt og Mandelgave.
 * 1.8.6: udelukkelsen fanger også forspil, drink/drinks/drinkmix, flaskeprop, f*ck og fuck.
 * 1.8.5: kategorier sammenlignes med samlede mellemrum; Coolstuff: Juleshop kun Juleslik og Gaveæsker;
 *   alt med "kalender" i kategori eller navn frasorteres.
 * 1.8.4: Coolstuff gemmer også "Interesser > Fest", "Juleshop" og "Højtider > Jul", men ikke kalendere (kategori_udelad);
 *   diag viser de enkelte
 *   kategorier (kategori_dele, top 300).
 * 1.8.3: domænefilter for alle butikker (status: fremmed_domaene). Rækker, hvis pris er faldet over 50 % fra dagen
 *   før, skjules, indtil prisen er godkendt (liste prisok) eller har været stabil i 2 dage.
 *   Værn: falder en butiks medianpris over 50 % fra dag til dag, sættes butikken på pause (alle tabeller og
 *   automatiske køb-linjer) og der sendes mail. GET|POST /sb/v1/feeds/pause. Spilskabet: kun produkter fra spilskabet.dk
 *   (feedet blandede despeelkast.nl i euro og spelskapet.se ind 11/11 2026).
 * 1.8.2: rækker uden kendt fragt sorteres nederst og viser "Se butik"; udelukkelsen fanger også baileys, madeira, likør,
 *   champagne, prosecco, cava og sparkling.
 * 1.8.1: cdn.coolstuff.com som billeddomæne; udelukkelsen fanger alkohol bredt (øl og sammensætninger, vin, snaps, gin, rom,
 *   vodka, whisky, cocktail, shots, beer, wine).
 * 1.8.0: Coolstuff (Adtraction) som ny butik: kun kategorier med "Leg & Spil" eller "Pakkeleg" (filter 'tekst') eller kendte EAN'er.
 *   Feedet har ingen fragt: cellen er tom, og rækken sorteres på pris. Fast udelukkelse af drukspil, alkohol og
 *   voksenprodukter for alle butikker (sb_feeds_udelukket_regex()). dot.coolstuff.dk -> Coolstuff i [sb_annonce].
 * 1.7.5: ankerklik åbner folden i selve klikket (temaets bløde scroll udløser ikke hashchange).
 * 1.7.4: [sb_annonce kort="1"] (én linje), [sb_priser placering="..."], folder åbnes ved anker, scroll-margin, GA4-events
 *   toc_klik, regel_aaben og intern_klik (spil, placering) på alle enkeltindlæg.
 *   sb_feeds_tilladte_domaener() var faldet ud i 1.2.0, så /sb/v1/probe og /sb/v1/sideload gav en kritisk fejl.
 * Genindsat, nu også med bog-ide.dk og proshop.dk.
 * Kortkode: [sb_annonce ean="..."] er annonceoplysningen øverst på siden med navnene på de butikker, tabellen viser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SB_FEEDS_OPTION   = 'sb_feeds_urls';
const SB_FEEDS_STATUS   = 'sb_feeds_status';
const SB_FEEDS_DIAG     = 'sb_feeds_diag';
const SB_FEEDS_HIST_EAN = 'sb_feeds_historik_ean';
const SB_FEEDS_CRON     = 'sb_feeds_hent';
const SB_FEEDS_JOB      = 'sb_feeds_hent_butik';
const SB_FEEDS_META     = '_sb_kilde_url';
const SB_FEEDS_MAIL     = 'sb_feeds_mail';
const SB_FEEDS_TJEK     = 'sb_feeds_tjek';
const SB_FEEDS_REPO     = 'BorisBuranium/spilbanditten-feeds';
const SB_PRISER_MIN     = 20;

/**
 * Butikkerne, i den rækkefølge de hentes og vises. De store blandede feeds hentes sidst, så deres filter
 * kan bruge EAN'erne fra spilbutikkernes feeds.
 *   filter:   'prefix' = behold kun kategorier, der starter med 'kategori_prefix', eller kendte EAN'er.
 *             'regex'  = behold kun brætspil/kortspil (sb_feeds_kategori_regex()) eller kendte EAN'er.
 *             'tekst'  = behold kun kategorier, der indeholder en af 'kategori_tekst', eller kendte EAN'er.
 *   encoding: feedets tegnsæt, hvis det ikke er UTF-8 (bruges, selv om XML-erklæringen siger andet).
 *   timeout:  sekunder til hentningen (Adtraction kan bruge over 45 sekunder på at lave feedet).
 */
function sb_feeds_butikker() {
	return array(
		// 1.8.3: 'domaene' = butikkens eget domæne. Kun varer med vareurl/link dér gemmes (Spilskabets feed blandede despeelkast.nl i euro og spelskapet.se ind 11/11 2026).
		'spilskabet'    => array( 'navn' => 'Spilskabet', 'net' => 'partner-ads', 'domaene' => 'spilskabet.dk' ),
		'lad-os-spille' => array( 'navn' => 'Lad-os-Spille', 'net' => 'partner-ads', 'domaene' => 'lad-os-spille.dk' ),
		'nordisk-spil'  => array( 'navn' => 'Nordisk Spil', 'net' => 'partner-ads', 'domaene' => 'nordiskspil.dk' ),
		'kelz0r'        => array( 'navn' => 'Kelz0r', 'net' => 'partner-ads', 'domaene' => 'kelz0r.dk' ),
		'bog-og-ide'    => array( 'navn' => 'Bog & idé (feedet "andet")', 'vis' => 'Bog & idé', 'net' => 'partner-ads', 'filter' => 'prefix', 'kategori_prefix' => 'Spil', 'encoding' => 'ISO-8859-1', 'domaene' => 'bog-ide.dk' ),
		'juleby'        => array( 'navn' => 'Juleby', 'net' => 'partner-ads', 'filter' => 'alle', 'domaene' => 'juleby.dk' ),
		'jule-sweaters' => array( 'navn' => 'Jule-Sweaters', 'net' => 'partner-ads', 'filter' => 'alle', 'domaene' => 'jule-sweaters.dk' ),
		// 1.8.11: SpilEntusiasten er en ren spilbutik, så hele feedet gemmes (som Spilskabet). Feedet er ISO-8859-1.
		'spilentusiasten' => array( 'navn' => 'SpilEntusiasten', 'net' => 'partner-ads', 'encoding' => 'ISO-8859-1', 'domaene' => 'spilentusiasten.dk' ),
		'proshop'       => array( 'navn' => 'Proshop (Adtraction)', 'vis' => 'Proshop', 'net' => 'adtraction', 'filter' => 'regex', 'timeout' => 900, 'domaene' => 'proshop.dk' ),
		// 1.8.11: Jollyroom (børn) og Saxo (bøger og medier) har store feeds; kun brætspil/kortspil eller kendte EAN'er gemmes.
		// 1.8.13: Jollyroom fjernet. Programmets vilkår tillader ikke, at produktfeedet bruges af contentsider (kun kampagnebokse).
		'saxo'          => array( 'navn' => 'Saxo (Adtraction)', 'vis' => 'Saxo', 'net' => 'adtraction', 'filter' => 'regex', 'timeout' => 900, 'domaene' => 'saxo.com' ),
		// Coolstuff (1.8.0): feedet har ingen fragt, så fragten vises som ukendt (tom), og rækken sorteres på pris.
		'coolstuff'     => array( 'navn' => 'Coolstuff (Adtraction)', 'vis' => 'Coolstuff', 'net' => 'adtraction', 'filter' => 'tekst', 'kategori_tekst' => array( 'Leg & Spil', 'Pakkeleg', 'Interesser > Fest', 'Juleshop > Juleslik', 'Juleshop > Gaveæsker', 'Højtider > Jul', 'Gaver > Gaver efter tema > Billige Gaver', 'Julegaver > Julegaver efter tema > Billig Julegave', 'Gaver > Gaver efter tema > Gave under 100 kr', 'Gaver > Gaver efter tema > Sjove Gaver', 'Spiseligt', 'Højtider > Jul > Mandelgave' ), 'kategori_udelad' => array( 'kalender' ), 'timeout' => 900, 'domaene' => 'coolstuff.dk' ),
	);
}

/**
 * Feltmapping pr. netværk: vores felt => feltnavne i feedet (små bogstaver, uden navnerum som "g:").
 * Det første felt med en værdi vinder. Ret her, når diagnosen (/sb/v1/diag/feed) viser de rigtige navne.
 */
function sb_feeds_feltmapping( $net ) {
	$m = array(
		'partner-ads' => array(
			'produktnavn' => array( 'produktnavn' ),
			'pris'        => array( 'nypris' ),
			'lager'       => array( 'lagerantal' ),
			'url'         => array( 'vareurl' ),
			'ean'         => array( 'ean' ),
			'billedurl'   => array( 'billedurl' ),
			'kategori'    => array( 'kategorinavn' ),
			'fragt'       => array( 'fragtomk' ),
		),
		'adtraction'  => array(
			'produktnavn' => array( 'name', 'productname', 'product_name', 'title' ),
			'pris'        => array( 'sale_price', 'saleprice', 'currentprice', 'price' ), // 1.8.11: tilbudspris før vejledende pris (Google-feeds)
			'lager'       => array( 'instock', 'in_stock', 'stock', 'availability', 'stockstatus' ),
			'url'         => array( 'trackingurl', 'tracking_url', 'deeplink', 'producturl', 'product_url', 'link' ),
			'ean'         => array( 'ean', 'gtin', 'ean13', 'gtin13' ),
			'billedurl'   => array( 'imageurl', 'image_url', 'image', 'image_link', 'imagelink' ),
			'kategori'    => array( 'category', 'categoryname', 'category_name', 'product_type', 'google_product_category' ),
			'fragt'       => array( 'shipping', 'shippingcost', 'shipping_cost', 'shippingprice', 'deliverycost' ),
		),
	);
	return isset( $m[ $net ] ) ? $m[ $net ] : $m['partner-ads'];
}

/** Kategorier, der tæller som brætspil/kortspil ved filtrering (regex, uden skelnen mellem store og små bogstaver). */
function sb_feeds_kategori_regex() {
	return '/br(æ|ae|a)tspil|kortspil|selskabsspil|familiespil|strategispil|partyspil|board ?games?|card ?games?|brettspill|brädspel|sällskapsspel|gesellschaftsspiel|brettspiel/iu';
}

/** Billed-domæner, serveren må hente fra. Underdomæner er tilladt (fx www.kelz0r.dk). */
function sb_feeds_tilladte_domaener() {
	return array( 'kelz0r.dk', 'spilskabet.dk', 'lad-os-spille.dk', 'nordiskspil.dk', 'cdn.shopify.com', 'bog-ide.dk', 'proshop.dk', 'coolstuff.dk', 'cdn.coolstuff.com', 'spilentusiasten.dk' );
}

/**
 * Produkter, der aldrig vises på sitet, uanset butik og kategori (1.8.0): drukspil, alkohol og voksenprodukter.
 * Ret listen her. Matches mod produktnavnet (og kategorien ved hentning).
 */
function sb_feeds_udelukket_regex() {
	return '/(*UCP)\\b(?:drikke\\w*|drukspil\\w*|drinking|beer\\w*|øl\\w*|(?:jule|påske|special|hvede|lys|mørk|fad|dåse)øl\\w*|vin|vine|vinen|vinene|vinglas\\w*|vinkalender\\w*|vinsmagning\\w*|(?:rød|hvid|rosé|jule)vin\\w*|wine\\w*|snaps\\w*|gin|(?<!-)rom|vodka|whiske?y|cocktail\\w*|shots?|shotglas\\w*|alkohol\\w*|baileys|madeira|likør\\w*|champagne\\w*|prosecco|cava|sparkling|forspil\\w*|drinks?|drinkmix\\w*|flaskeprop\\w*|f\\*ck\\w*|fuck\\w*|erotisk\\w*|sex|sexy|kamasutra|vibrator\\w*|bdsm)\\b|don.?t break the bottle/iu';
}

/** Faste værter for annoncelinks, der ikke kan udledes af feedenes produkt-URL'er. */
function sb_annonce_faste_vaerter() {
	return array( 'dot.coolstuff.dk' => 'Coolstuff', 'coolstuff.dk' => 'Coolstuff', 'www.coolstuff.dk' => 'Coolstuff',
		'jule-sweaters.dk' => 'Jule-Sweaters', 'www.jule-sweaters.dk' => 'Jule-Sweaters', 'juleby.dk' => 'Juleby', 'www.juleby.dk' => 'Juleby' );
}

function sb_feeds_dir() {
	$up = wp_upload_dir();
	return array(
		'path' => trailingslashit( $up['basedir'] ) . 'sb-feeds',
		'url'  => trailingslashit( $up['baseurl'] ) . 'sb-feeds',
	);
}

/** Fjerner feed-URL'en (og dens værtsnavn med sti) fra en tekst, så den aldrig havner i status, logs eller REST-svar. */
function sb_feeds_skjul( $tekst, $url ) {
	$tekst = (string) $tekst;
	if ( $url ) {
		$tekst = str_replace( array( $url, rawurlencode( $url ), esc_url( $url ), html_entity_decode( $url ) ), '[feed-URL]', $tekst );
		$p     = wp_parse_url( $url );
		if ( ! empty( $p['query'] ) ) {
			$tekst = str_replace( $p['query'], '[skjult]', $tekst );
		}
	}
	return $tekst;
}

/* ---------- Aktivering og cron ---------- */

register_activation_hook( __FILE__, function () {
	if ( ! wp_next_scheduled( SB_FEEDS_CRON ) ) {
		wp_schedule_event( time() + 300, 'daily', SB_FEEDS_CRON );
	}
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( SB_FEEDS_CRON );
	wp_clear_scheduled_hook( SB_FEEDS_JOB );
	wp_clear_scheduled_hook( SB_FEEDS_TJEK );
} );

add_action( SB_FEEDS_CRON, 'sb_feeds_hent_alle' );
add_action( SB_FEEDS_JOB, 'sb_feeds_hent_butik' );

/* ---------- Hentning af feeds ---------- */

/**
 * Planlægger én baggrundsjob (WP-Cron) pr. butik med feed-URL, med 60 sekunders mellemrum, så et
 * langsomt feed (Proshop) hverken får admin-siden til at hænge eller stopper de andre.
 * Returnerer listen over planlagte butikker.
 */
function sb_feeds_hent_alle( $kun = '' ) {
	$urls = (array) get_option( SB_FEEDS_OPTION, array() );
	$plan = array();
	$i    = 0;
	foreach ( sb_feeds_butikker() as $key => $b ) {
		if ( ( $kun && $kun !== $key ) || empty( $urls[ $key ] ) ) {
			continue;
		}
		if ( ! wp_next_scheduled( SB_FEEDS_JOB, array( $key ) ) ) {
			wp_schedule_single_event( time() + 60 * $i, SB_FEEDS_JOB, array( $key ) );
		}
		sb_feeds_saet_status( $key, array( 'ok' => null, 'planlagt' => gmdate( 'c', time() + 60 * $i ) ), true );
		$plan[] = $key;
		$i++;
	}
	if ( function_exists( 'spawn_cron' ) ) {
		spawn_cron();
	}
	return array( 'planlagt' => $plan );
}

/** Opdaterer status for én butik. Med $behold bevares sidste resultat ved siden af den nye planlægning. */
function sb_feeds_saet_status( $key, $s, $behold = false ) {
	$status = (array) get_option( SB_FEEDS_STATUS, array() );
	if ( ! isset( $status['butikker'] ) ) {
		$status['butikker'] = array();
	}
	if ( $behold && isset( $status['butikker'][ $key ] ) ) {
		$s = array_merge( $status['butikker'][ $key ], $s );
	}
	$status['butikker'][ $key ] = $s;
	$status['tid']              = gmdate( 'c' );
	update_option( SB_FEEDS_STATUS, $status, false );
}

/** Baggrundsjobbet: henter én butiks feed, gemmer det og tager dagens prishistorik for butikken. */
function sb_feeds_hent_butik( $key ) {
	$alle = sb_feeds_butikker();
	$urls = (array) get_option( SB_FEEDS_OPTION, array() );
	if ( ! isset( $alle[ $key ] ) ) {
		return;
	}
	if ( get_transient( 'sb_feeds_laas_' . $key ) ) {
		return; // Kører allerede.
	}
	set_transient( 'sb_feeds_laas_' . $key, 1, 30 * MINUTE_IN_SECONDS );
	@set_time_limit( 0 );
	@ignore_user_abort( true );

	$dir = sb_feeds_dir();
	$url = isset( $urls[ $key ] ) ? trim( $urls[ $key ] ) : '';
	$start = time();
	if ( ! wp_mkdir_p( $dir['path'] ) ) {
		$s = array( 'ok' => false, 'fejl' => 'Kunne ikke oprette mappen sb-feeds' );
	} elseif ( '' === $url ) {
		$s = array( 'ok' => false, 'fejl' => 'ingen feed-URL' );
	} else {
		if ( ! file_exists( $dir['path'] . '/index.php' ) ) {
			file_put_contents( $dir['path'] . '/index.php', "<?php\n// Stille.\n" );
		}
		$s = sb_feeds_hent_en( $key, $alle[ $key ], $url, $dir['path'], sb_feeds_kendte_ean( $dir['path'] ) );
		if ( ! empty( $s['ok'] ) ) {
			sb_feeds_gem_historik( $dir['path'], $key );
			sb_feeds_tjek_prisfald( $dir['path'], $key );
			sb_priser_purge();
			sb_priser_tjek_navne();
		}
	}
	$s['hentet']   = gmdate( 'c' );
	$s['sekunder'] = time() - $start;
	sb_feeds_saet_status( $key, $s );
	delete_transient( 'sb_feeds_laas_' . $key );
	if ( empty( $s['ok'] ) ) {
		sb_feeds_advar( 'Feedet fra ' . $alle[ $key ]['navn'] . ' fejlede', 'Fejl: ' . sb_feeds_skjul( isset( $s['fejl'] ) ? $s['fejl'] : 'ukendt', $url ) );
	}
}

/** EAN'erne i spilbutikkernes seneste feeds (dem uden filter). Bruges til at filtrere de store feeds. */
function sb_feeds_kendte_ean( $path ) {
	$kendte = array();
	foreach ( sb_feeds_butikker() as $key => $b ) {
		$fil = $path . '/' . $key . '.json';
		if ( ! empty( $b['filter'] ) || ! file_exists( $fil ) ) {
			continue;
		}
		$data = json_decode( (string) file_get_contents( $fil ), true );
		foreach ( (array) ( isset( $data['produkter'] ) ? $data['produkter'] : array() ) as $p ) {
			if ( ! empty( $p['ean'] ) ) {
				$kendte[ sb_feeds_ean( $p['ean'] ) ] = true;
			}
		}
	}
	return $kendte;
}

function sb_feeds_hent_en( $key, $b, $url, $path, $kendte_ean ) {
	$tmp = wp_tempnam( 'sb-feed-' . $key );
	$res = wp_remote_get( $url, array(
		'timeout'  => isset( $b['timeout'] ) ? (int) $b['timeout'] : 300,
		'stream'   => true,
		'filename' => $tmp,
	) );
	if ( is_wp_error( $res ) ) {
		@unlink( $tmp );
		return array( 'ok' => false, 'fejl' => sb_feeds_skjul( $res->get_error_message(), $url ) );
	}
	$kode = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $kode ) {
		@unlink( $tmp );
		return array( 'ok' => false, 'http' => $kode, 'fejl' => 'HTTP ' . $kode );
	}

	$filter = null;
	if ( ! empty( $b['filter'] ) ) {
		$filter = array(
			'type'   => $b['filter'],
			'prefix' => isset( $b['kategori_prefix'] ) ? $b['kategori_prefix'] : '',
			'tekst'  => isset( $b['kategori_tekst'] ) ? (array) $b['kategori_tekst'] : array(),
			'udelad' => isset( $b['kategori_udelad'] ) ? (array) $b['kategori_udelad'] : array(),
			'ean'    => $kendte_ean,
		);
	}
	$res = sb_feeds_parse( $tmp, $b['net'], $filter, isset( $b['encoding'] ) ? $b['encoding'] : null );
	@unlink( $tmp );
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'http' => $kode, 'fejl' => sb_feeds_skjul( $res->get_error_message(), $url ) );
	}

	// 1.8.3: kun produkter fra butikkens eget domæne (feedet kan blande søsterbutikker i andre valutaer ind).
	$fremmed = 0;
	if ( ! empty( $b['domaene'] ) ) {
		$d    = strtolower( $b['domaene'] );
		$egne = array();
		foreach ( $res['produkter'] as $p ) {
			$h = strtolower( (string) strtok( sb_prisliste_url( $p['url'] ?? '' ), '/' ) );
			if ( $h === $d || substr( $h, -strlen( '.' . $d ) ) === '.' . $d ) {
				$egne[] = $p;
			} else {
				$fremmed++;
			}
		}
		$res['produkter'] = $egne;
	}
	// 1.8.3: værn mod valuta- og formatfejl. Falder medianprisen over 50 % fra én dag til den næste, sættes hele butikken på pause.
	$median = sb_feeds_median_pris( $res['produkter'] );
	sb_feeds_median_vaern( $key, $b, $median );

	$diag         = (array) get_option( SB_FEEDS_DIAG, array() );
	$diag[ $key ] = $res['diag'];
	update_option( SB_FEEDS_DIAG, $diag, false );

	$data = array(
		'butik'     => $b['navn'],
		'hentet'    => gmdate( 'c' ),
		'antal'     => count( $res['produkter'] ),
		'produkter' => $res['produkter'],
	);
	$fil = $path . '/' . $key . '.json';
	if ( false === file_put_contents( $fil, wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ) {
		return array( 'ok' => false, 'fejl' => 'kunne ikke skrive ' . basename( $fil ) );
	}
	$s = array( 'ok' => true, 'http' => $kode, 'antal' => count( $res['produkter'] ), 'median' => $median );
	$s['fremmed_domaene'] = $fremmed; // frasorteret, fordi vareurl/link ikke ligger på butikkens eget domæne
	$pause = sb_feeds_pauser();
	if ( isset( $pause[ $key ] ) ) {
		$s['pause'] = $pause[ $key ]['grund'];
	}
	if ( null !== $filter ) {
		$s['gemt']        = $res['gemt'];
		$s['frasorteret'] = $res['frasorteret'];
	}
	return $s;
}

/** Medianprisen i et feed (kun priser over 0). */
function sb_feeds_median_pris( $produkter ) {
	$p = array();
	foreach ( $produkter as $x ) {
		$v = sb_priser_tal( $x['pris'] ?? '' );
		if ( $v > 0 ) {
			$p[] = $v;
		}
	}
	if ( ! $p ) {
		return null;
	}
	sort( $p );
	$n = count( $p );
	return $n % 2 ? $p[ intdiv( $n, 2 ) ] : ( $p[ $n / 2 - 1 ] + $p[ $n / 2 ] ) / 2;
}

/** Butikker på pause (vises ikke i pristabeller og automatiske køb-linjer): key => array( tid, grund ). */
function sb_feeds_pauser() {
	return (array) get_option( 'sb_feeds_pause', array() );
}

function sb_feeds_saet_pause( $key, $grund ) {
	$p         = sb_feeds_pauser();
	$p[ $key ] = array( 'tid' => gmdate( 'c' ), 'grund' => $grund );
	update_option( 'sb_feeds_pause', $p, false );
	sb_priser_purge();
}

/**
 * Sammenligner dagens medianpris med den seneste median fra en tidligere dag. Falder den over 50 %, sættes butikken på
 * pause, og der sendes mail. Pausen ophæves kun manuelt (POST /sb/v1/feeds/pause med pause=false).
 */
function sb_feeds_median_vaern( $key, $b, $median ) {
	if ( null === $median ) {
		return;
	}
	$alle  = (array) get_option( 'sb_feeds_median', array() );
	$i_dag = gmdate( 'Y-m-d' );
	$f     = $alle[ $key ] ?? array();
	// Sammenlign med medianen fra den seneste tidligere dag (ikke en tidligere hentning samme dag).
	$forrige = ( isset( $f['dato'] ) && $f['dato'] !== $i_dag ) ? $f['median'] : ( $f['forrige_median'] ?? null );
	if ( $forrige && $median < 0.5 * $forrige ) {
		$grund = sprintf( 'medianprisen faldt fra %s til %s', sb_priser_kr( $forrige ), sb_priser_kr( $median ) );
		sb_feeds_saet_pause( $key, $grund );
		sb_feeds_advar( 'Butik sat på pause: ' . ( $b['vis'] ?? $b['navn'] ),
			( $b['vis'] ?? $b['navn'] ) . " er sat på pause i alle pristabeller, fordi $grund fra den ene dag til den næste. "
			. "Det tyder på en fejl i feedet (fx valuta). Feedet hentes stadig. Ophæv pausen, når priserne er tjekket." );
	}
	$alle[ $key ] = array(
		'dato'           => $i_dag,
		'median'         => $median,
		'forrige_median' => ( isset( $f['dato'] ) && $f['dato'] !== $i_dag ) ? $f['median'] : ( $f['forrige_median'] ?? null ),
	);
	update_option( 'sb_feeds_median', $alle, false );
}

function sb_feeds_ean( $ean ) {
	$e = preg_replace( '/\D/', '', (string) $ean );
	return ltrim( $e, '0' );
}

/** Normaliserer ét produkt (rå felter => vores felter) med netværkets mapping. */
function sb_feeds_normaliser( $raa, $net ) {
	$p = array();
	foreach ( sb_feeds_feltmapping( $net ) as $felt => $kandidater ) {
		foreach ( $kandidater as $k ) {
			if ( isset( $raa[ $k ] ) && '' !== $raa[ $k ] ) {
				$p[ $felt ] = $raa[ $k ];
				break;
			}
		}
	}
	return $p;
}

/**
 * Læser et feed (XML eller CSV) produkt for produkt, så store feeds ikke fylder hukommelsen.
 * XML: produkterne er børn af rodelementet (eller <item> i <channel>). CSV: første linje er feltnavne.
 * Med $filter (type 'prefix' eller 'regex', prefix, ean => kendte EAN'er) gemmes kun spil eller kendte EAN'er.
 * $encoding: feedets tegnsæt, hvis det ikke er UTF-8 (fx ISO-8859-1). Alt gemmes som UTF-8.
 * Returnerer array( produkter, diag, gemt, frasorteret ) eller WP_Error.
 */
function sb_feeds_parse( $fil, $net, $filter = null, $encoding = null ) {
	$fh    = fopen( $fil, 'rb' );
	$start = $fh ? ltrim( (string) fread( $fh, 512 ), "\xEF\xBB\xBF \t\r\n" ) : '';
	if ( $fh ) {
		fclose( $fh );
	}
	if ( '' === $start ) {
		return new WP_Error( 'sb_feed', 'feedet er tomt' );
	}
	$ud   = array( 'produkter' => array(), 'gemt' => 0, 'frasorteret' => 0 );
	$diag = array( 'format' => '', 'felter' => array(), 'eksempel' => null, 'kategorier' => array(), 'kategori_dele' => array(), 'antal_raa' => 0 );

	$haandter = function ( $raa ) use ( $net, $filter, &$ud, &$diag ) {
		$diag['antal_raa']++;
		if ( $diag['antal_raa'] <= 200 ) {
			foreach ( $raa as $k => $v ) {
				$diag['felter'][ $k ] = isset( $diag['felter'][ $k ] ) ? $diag['felter'][ $k ] + 1 : 1;
			}
		}
		if ( null === $diag['eksempel'] ) {
			$diag['eksempel'] = array_map( function ( $v ) { return mb_substr( (string) $v, 0, 300 ); }, $raa );
		}
		$p = sb_feeds_normaliser( $raa, $net );
		if ( ! empty( $p['kategori'] ) ) {
			$kat = mb_substr( $p['kategori'], 0, 120 );
			$diag['kategorier'][ $kat ] = isset( $diag['kategorier'][ $kat ] ) ? $diag['kategorier'][ $kat ] + 1 : 1;
			foreach ( preg_split( '/"\s*,\s*"/', trim( $p['kategori'], '" ' ) ) as $del ) {
				$del = trim( preg_replace( '/\s+/', ' ', $del ) );
				if ( '' !== $del && count( $diag['kategori_dele'] ) < 2000 ) {
					$diag['kategori_dele'][ $del ] = ( $diag['kategori_dele'][ $del ] ?? 0 ) + 1;
				}
			}
		}
		if ( empty( $p['produktnavn'] ) ) {
			return;
		}
		if ( null !== $filter ) {
			$kat = isset( $p['kategori'] ) ? $p['kategori'] : '';
			$kat_n = preg_replace( '/\s+/u', ' ', $kat ); // 1.8.5: feeds skriver "A  >  B"
			if ( 'alle' === $filter['type'] ) {
				$ok = true; // 1.8.9: alle varer, men udelukkelsen gælder stadig
			} elseif ( 'prefix' === $filter['type'] ) {
				$ok = '' !== $filter['prefix'] && 0 === stripos( $kat, $filter['prefix'] );
			} elseif ( 'tekst' === $filter['type'] ) {
				$ok = false;
				foreach ( $filter['tekst'] as $t ) {
					$ok = $ok || ( '' !== $t && false !== mb_stripos( $kat_n, preg_replace( '/\s+/u', ' ', $t ) ) );
				}
			} else {
				$ok = '' !== $kat && preg_match( sb_feeds_kategori_regex(), $kat );
			}
			$ok  = $ok || ( ! empty( $p['ean'] ) && isset( $filter['ean'][ sb_feeds_ean( $p['ean'] ) ] ) );
			foreach ( $filter['udelad'] ?? array() as $t ) { // fx kalendere, også i produktnavnet
				$ok = $ok && ! ( '' !== $t && false !== mb_stripos( $p['produktnavn'] . ' ' . $kat_n, $t ) );
			}
			$ok  = $ok && ! preg_match( sb_feeds_udelukket_regex(), $p['produktnavn'] . ' ' . $kat );
			if ( ! $ok ) {
				$ud['frasorteret']++;
				return;
			}
			$ud['gemt']++;
		}
		$ud['produkter'][] = $p;
	};

	if ( '<' === $start[0] ) {
		$diag['format'] = 'xml';
		$fejl           = sb_feeds_laes_xml( $fil, $haandter, $encoding );
	} else {
		$diag['format'] = 'csv';
		$fejl           = sb_feeds_laes_csv( $fil, $haandter, $encoding );
	}
	if ( is_wp_error( $fejl ) ) {
		return $fejl;
	}
	if ( ! $diag['antal_raa'] ) {
		return new WP_Error( 'sb_feed', 'ingen produkter fundet i feedet (' . $diag['format'] . ')' );
	}
	arsort( $diag['kategorier'] );
	$diag['kategorier'] = array_slice( $diag['kategorier'], 0, 40, true );
	// 1.8.4: også de enkelte kategorier (Google-feeds har flere i ét felt, adskilt af ", "), top 300.
	arsort( $diag['kategori_dele'] );
	$diag['kategori_dele'] = array_slice( $diag['kategori_dele'], 0, 300, true );
	arsort( $diag['felter'] );
	$ud['diag'] = $diag;
	return $ud;
}

function sb_feeds_laes_xml( $fil, $haandter, $encoding = null ) {
	if ( ! class_exists( 'XMLReader' ) ) {
		return new WP_Error( 'sb_xml', 'XMLReader findes ikke på serveren' );
	}
	$r = new XMLReader();
	// Med $encoding læses filen i det tegnsæt (libxml konverterer til UTF-8), også hvis erklæringen mangler.
	if ( ! $r->open( $fil, $encoding, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT ) ) {
		return new WP_Error( 'sb_xml', 'feedet kunne ikke åbnes som XML' );
	}
	$niveau = 1;
	$videre = @$r->read();
	while ( $videre ) {
		$element = XMLReader::ELEMENT === $r->nodeType;
		if ( $element && 1 === $r->depth && 'channel' === strtolower( $r->localName ) ) {
			$niveau = 2; // RSS: produkterne er <item> i <channel>.
		}
		$er_produkt = $element && $r->depth === $niveau
			&& ( 1 === $niveau || in_array( strtolower( $r->localName ), array( 'item', 'entry' ), true ) );
		if ( ! $er_produkt ) {
			$videre = @$r->read();
			continue;
		}
		// expand() bevarer navnerum (fx g:title i RSS), som readOuterXML() mister.
		$node   = @$r->expand();
		$videre = @$r->next();
		if ( ! $node ) {
			continue;
		}
		$raa = array();
		foreach ( $node->childNodes as $barn ) {
			if ( XML_ELEMENT_NODE === $barn->nodeType ) {
				$raa[ strtolower( $barn->localName ) ] = trim( $barn->textContent );
			}
		}
		if ( $node->attributes ) {
			foreach ( $node->attributes as $att ) {
				$raa[ '@' . strtolower( $att->localName ) ] = trim( $att->value );
			}
		}
		$haandter( $raa );
	}
	$r->close();
	return true;
}

function sb_feeds_laes_csv( $fil, $haandter, $encoding = null ) {
	$fh = fopen( $fil, 'rb' );
	if ( ! $fh ) {
		return new WP_Error( 'sb_csv', 'feedet kunne ikke åbnes' );
	}
	$foerste = (string) fgets( $fh );
	$foerste = preg_replace( '/^\xEF\xBB\xBF/', '', $foerste );
	$tegn    = array( ';' => substr_count( $foerste, ';' ), ',' => substr_count( $foerste, ',' ), "\t" => substr_count( $foerste, "\t" ), '|' => substr_count( $foerste, '|' ) );
	arsort( $tegn );
	$sep    = key( $tegn );
	$hoved  = array_map( function ( $h ) { return strtolower( trim( preg_replace( '/^.*:/', '', $h ) ) ); }, str_getcsv( trim( $foerste ), $sep ) );
	while ( false !== ( $linje = fgetcsv( $fh, 0, $sep ) ) ) {
		if ( count( $linje ) < 2 ) {
			continue;
		}
		$raa = array();
		foreach ( $hoved as $i => $h ) {
			$v         = isset( $linje[ $i ] ) ? trim( $linje[ $i ] ) : '';
			$raa[ $h ] = $encoding ? mb_convert_encoding( $v, 'UTF-8', $encoding ) : $v;
		}
		$haandter( $raa );
	}
	fclose( $fh );
	return true;
}

/* ---------- Prishistorik ---------- */

/**
 * Gemmer ét snapshot pr. dag pr. butik pr. EAN for de EAN'er, der står i SB_FEEDS_HIST_EAN
 * (sættes via POST /sb/v1/historik/ean ud fra affiliate/mapping.json). Én CSV pr. måned:
 * sb-feeds/historik/AAAA-MM.csv med kolonnerne dato,butik,ean,pris,lager.
 */
function sb_feeds_gem_historik( $path, $kun = '' ) {
	$liste = (array) get_option( SB_FEEDS_HIST_EAN, array() );
	if ( ! $liste ) {
		return;
	}
	$ean_set = array();
	foreach ( $liste as $e ) {
		$ean_set[ sb_feeds_ean( $e ) ] = true;
	}
	$hdir = $path . '/historik';
	if ( ! wp_mkdir_p( $hdir ) ) {
		return;
	}
	if ( ! file_exists( $hdir . '/index.php' ) ) {
		file_put_contents( $hdir . '/index.php', "<?php\n// Stille.\n" );
	}
	$dato = gmdate( 'Y-m-d' );
	$fil  = $hdir . '/' . gmdate( 'Y-m' ) . '.csv';
	$har  = array();
	if ( file_exists( $fil ) ) {
		foreach ( (array) file( $fil, FILE_IGNORE_NEW_LINES ) as $l ) {
			$c = str_getcsv( $l );
			if ( isset( $c[2] ) && $c[0] === $dato ) {
				$har[ $c[1] . '|' . $c[2] ] = true;
			}
		}
	}
	$fh = fopen( $fil, 'ab' );
	if ( ! $fh ) {
		return;
	}
	if ( 0 === filesize( $fil ) ) {
		fputcsv( $fh, array( 'dato', 'butik', 'ean', 'pris', 'lager' ) );
	}
	foreach ( sb_feeds_butikker() as $key => $b ) {
		if ( $kun && $kun !== $key ) {
			continue;
		}
		$feed = $path . '/' . $key . '.json';
		if ( ! file_exists( $feed ) ) {
			continue;
		}
		$data = json_decode( (string) file_get_contents( $feed ), true );
		foreach ( (array) ( isset( $data['produkter'] ) ? $data['produkter'] : array() ) as $p ) {
			$e = isset( $p['ean'] ) ? sb_feeds_ean( $p['ean'] ) : '';
			if ( '' === $e || ! isset( $ean_set[ $e ] ) || isset( $har[ $key . '|' . $e ] ) ) {
				continue;
			}
			$har[ $key . '|' . $e ] = true;
			fputcsv( $fh, array( $dato, $key, $e, isset( $p['pris'] ) ? $p['pris'] : '', isset( $p['lager'] ) ? $p['lager'] : '' ) );
		}
	}
	fclose( $fh );
}

/* ---------- Indstillinger ---------- */

add_action( 'admin_menu', function () {
	add_options_page( 'Spilbanditten Feeds', 'Spilbanditten Feeds', 'manage_options', 'sb-feeds', 'sb_feeds_side' );
} );

add_action( 'admin_init', function () {
	foreach ( array( 'sb_priser_udelukket', 'sb_priser_godkendt' ) as $l ) {
		register_setting( 'sb_feeds', $l, array( 'type' => 'array', 'sanitize_callback' => 'sb_priser_rens_liste', 'default' => array() ) );
	}
	register_setting( 'sb_feeds', SB_FEEDS_MAIL, array(
		'type'              => 'string',
		'sanitize_callback' => 'sanitize_email',
		'default'           => '',
	) );
	register_setting( 'sb_feeds', SB_FEEDS_OPTION, array(
		'type'              => 'array',
		'sanitize_callback' => function ( $v ) {
			$ud = array();
			foreach ( sb_feeds_butikker() as $key => $b ) {
				$ud[ $key ] = isset( $v[ $key ] ) ? esc_url_raw( trim( $v[ $key ] ) ) : '';
			}
			return $ud;
		},
		'default'           => array(),
	) );
} );

add_action( 'admin_post_sb_feeds_hent_nu', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Ingen adgang' );
	}
	check_admin_referer( 'sb_feeds_hent_nu' );
	sb_feeds_hent_alle(); // Planlægger baggrundsjob; siden venter ikke på hentningen.
	wp_safe_redirect( admin_url( 'options-general.php?page=sb-feeds&hentet=1' ) );
	exit;
} );

function sb_feeds_side() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$urls   = (array) get_option( SB_FEEDS_OPTION, array() );
	$status = get_option( SB_FEEDS_STATUS, array() );
	?>
	<div class="wrap">
		<h1>Spilbanditten Feeds</h1>
		<p>Indsæt feed-URL'en fra Partner-ads (og Adtraction for Proshop) for hver butik. Feeds hentes automatisk én gang i døgnet i baggrunden. URL'erne vises kun her.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'sb_feeds' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( sb_feeds_butikker() as $key => $b ) : ?>
					<tr>
						<th scope="row"><label for="sb-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $b['navn'] ); ?></label></th>
						<td><input type="url" class="large-text" id="sb-<?php echo esc_attr( $key ); ?>"
							name="<?php echo esc_attr( SB_FEEDS_OPTION . '[' . $key . ']' ); ?>"
							value="<?php echo esc_attr( isset( $urls[ $key ] ) ? $urls[ $key ] : '' ); ?>"></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<h2>Pristabeller og advarsler</h2>
			<table class="form-table" role="presentation">
				<?php foreach ( array( 'sb_priser_udelukket' => 'Udelukket fra pristabeller', 'sb_priser_godkendt' => 'Godkendt trods navnetjek' ) as $l => $tekst ) : ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $l ); ?>"><?php echo esc_html( $tekst ); ?></label></th>
					<td><textarea class="large-text code" rows="3" id="<?php echo esc_attr( $l ); ?>" name="<?php echo esc_attr( $l ); ?>"><?php echo esc_textarea( implode( "\n", (array) get_option( $l, array() ) ) ); ?></textarea>
						<p class="description">Én pr. linje: EAN og butik, fx <code>8594156311285 proshop</code>. Butikker: <?php echo esc_html( implode( ', ', array_keys( sb_feeds_butikker() ) ) ); ?>.</p></td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="sb-mail">Advarsler sendes til</label></th>
					<td><input type="email" class="regular-text" id="sb-mail" name="<?php echo esc_attr( SB_FEEDS_MAIL ); ?>"
						value="<?php echo esc_attr( get_option( SB_FEEDS_MAIL, '' ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
						<p class="description">Tom = sitets admin-mail.</p></td>
				</tr>
			</table>
			<?php submit_button( 'Gem' ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sb_feeds_hent_nu">
			<?php wp_nonce_field( 'sb_feeds_hent_nu' ); ?>
			<?php submit_button( 'Hent feeds nu', 'secondary' ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sb_feeds_tjek_opdatering">
			<?php wp_nonce_field( 'sb_feeds_tjek_opdatering' ); ?>
			<?php submit_button( 'Søg efter opdatering nu', 'secondary', 'submit', false ); ?>
			<?php $u = get_option( 'sb_feeds_opdatering', array() ); ?>
			<span class="description"><?php echo esc_html( empty( $u['tid'] ) ? '' : 'Seneste tjek ' . $u['tid'] . ': ' . ( empty( $u['fejl'] ) ? 'seneste udgivelse er ' . $u['version'] : $u['fejl'] ) ); ?></span>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sb_feeds_testmail">
			<?php wp_nonce_field( 'sb_feeds_testmail' ); ?>
			<?php submit_button( 'Send testmail', 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( isset( $_GET['mail'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-info"><p><?php echo '1' === $_GET['mail'] ? 'Testmailen er sendt.' : 'Testmailen kunne ikke sendes. Tjek WP Mail SMTP.'; // phpcs:ignore ?></p></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['hentet'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-info"><p>Hentningen er startet i baggrunden, én butik ad gangen. Opdatér siden om et par minutter.</p></div>
		<?php endif; ?>
		<?php if ( ! empty( $status['butikker'] ) ) : ?>
			<h2>Status</h2>
			<ul>
				<?php foreach ( sb_feeds_butikker() as $key => $b ) : ?>
					<?php
					if ( ! isset( $status['butikker'][ $key ] ) ) {
						continue;
					}
					$st = $status['butikker'][ $key ];
					if ( ! empty( $st['ok'] ) ) {
						$tekst = 'OK, ' . $st['antal'] . ' produkter' . ( isset( $st['frasorteret'] ) ? ' gemt, ' . $st['frasorteret'] . ' frasorteret' : '' );
					} elseif ( isset( $st['ok'] ) && false === $st['ok'] ) {
						$tekst = 'FEJL: ' . ( isset( $st['fejl'] ) ? $st['fejl'] : '' );
					} else {
						$tekst = 'venter';
					}
					if ( ! empty( $st['hentet'] ) ) {
						$tekst .= ' (hentet ' . $st['hentet'] . ( isset( $st['sekunder'] ) ? ', ' . $st['sekunder'] . ' sek.' : '' ) . ')';
					}
					if ( ! empty( $st['planlagt'] ) && ( empty( $st['hentet'] ) || $st['planlagt'] > $st['hentet'] ) ) {
						$tekst .= ', ny hentning planlagt ' . $st['planlagt'];
					}
					?>
					<li><strong><?php echo esc_html( $b['navn'] ); ?>:</strong> <?php echo esc_html( $tekst ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

/* ---------- Diagnose (kun læsning) ---------- */

/** Lister filerne i uploads/rank-math (Rank Maths statiske sitemap-kopier) med størrelse og tidspunkt. */
function sb_feeds_diag_rank_math() {
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'rank-math';
	$ud  = array(
		'mappe'          => $dir,
		'findes'         => is_dir( $dir ),
		'skrivbar'       => is_dir( $dir ) && wp_is_writable( $dir ),
		'enable_caching' => (bool) apply_filters( 'rank_math/sitemap/enable_caching', true ),
		'filer'          => array(),
	);
	if ( $ud['findes'] ) {
		foreach ( (array) scandir( $dir ) as $f ) {
			if ( '.' === $f || '..' === $f ) {
				continue;
			}
			$sti = $dir . '/' . $f;
			$ud['filer'][] = array(
				'navn'     => $f,
				'bytes'    => is_file( $sti ) ? filesize( $sti ) : null,
				'aendret'  => gmdate( 'c', filemtime( $sti ) ),
				'skrivbar' => wp_is_writable( $sti ),
			);
		}
	}
	return $ud;
}

/* ---------- Billeder ---------- */

/** Tjekker, at URL'en er https/http og hører til et af partnernes billed-domæner. */
function sb_feeds_url_tilladt( $url ) {
	$p = wp_parse_url( $url );
	if ( empty( $p['host'] ) || empty( $p['scheme'] ) || ! in_array( $p['scheme'], array( 'http', 'https' ), true ) ) {
		return false;
	}
	$host = strtolower( $p['host'] );
	foreach ( sb_feeds_tilladte_domaener() as $d ) {
		if ( $host === $d || substr( $host, -strlen( '.' . $d ) ) === '.' . $d ) {
			return true;
		}
	}
	return false;
}

/** Billedtype ud fra filens første bytes. */
function sb_feeds_signatur( $bytes ) {
	if ( "\xFF\xD8\xFF" === substr( $bytes, 0, 3 ) ) {
		return 'image/jpeg';
	}
	if ( "\x89PNG\r\n\x1a\n" === substr( $bytes, 0, 8 ) ) {
		return 'image/png';
	}
	if ( 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
		return 'image/webp';
	}
	if ( in_array( substr( $bytes, 0, 6 ), array( 'GIF87a', 'GIF89a' ), true ) ) {
		return 'image/gif';
	}
	return '';
}

/**
 * Henter et billede. Returnerer array( body, mime ) eller WP_Error.
 * Afviser alt, hvor Content-Type ikke starter med image/, eller hvor filen ikke er JPEG/PNG/WebP/GIF.
 */
function sb_feeds_hent_billede( $url ) {
	if ( ! sb_feeds_url_tilladt( $url ) ) {
		return new WP_Error( 'sb_domaene', 'domænet er ikke på listen over partnere', array( 'status' => 400 ) );
	}
	$res = wp_remote_get( $url, array( 'timeout' => 60, 'redirection' => 3, 'limit_response_size' => 15 * MB_IN_BYTES ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'sb_hent', $res->get_error_message(), array( 'status' => 502 ) );
	}
	$kode  = (int) wp_remote_retrieve_response_code( $res );
	$ctype = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $res, 'content-type' ) )[0] ) );
	$body  = wp_remote_retrieve_body( $res );
	if ( 200 !== $kode ) {
		return new WP_Error( 'sb_http', 'HTTP ' . $kode, array( 'status' => 502, 'http' => $kode, 'content_type' => $ctype ) );
	}
	if ( 0 !== strpos( $ctype, 'image/' ) ) {
		return new WP_Error( 'sb_type', 'Content-Type ' . ( $ctype ? $ctype : 'mangler' ) . ', ikke et billede', array( 'status' => 422, 'http' => $kode, 'content_type' => $ctype ) );
	}
	$mime = sb_feeds_signatur( $body );
	if ( '' === $mime ) {
		return new WP_Error( 'sb_signatur', 'indholdet er ikke JPEG, PNG, WebP eller GIF', array( 'status' => 422, 'http' => $kode, 'content_type' => $ctype ) );
	}
	return array( 'body' => $body, 'mime' => $mime, 'http' => $kode, 'content_type' => $ctype );
}

function sb_feeds_eksisterende( $url ) {
	$q = get_posts( array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'meta_key'       => SB_FEEDS_META,
		'meta_value'     => $url,
	) );
	return $q ? (int) $q[0] : 0;
}

function sb_feeds_svar_medie( $id, $status ) {
	$meta = wp_get_attachment_metadata( $id );
	return array(
		'id'     => $id,
		'status' => $status,
		'url'    => wp_get_attachment_url( $id ),
		'width'  => isset( $meta['width'] ) ? (int) $meta['width'] : null,
		'height' => isset( $meta['height'] ) ? (int) $meta['height'] : null,
	);
}

function sb_feeds_rest_probe( WP_REST_Request $req ) {
	$url = (string) $req->get_param( 'url' );
	$b   = sb_feeds_hent_billede( $url );
	if ( is_wp_error( $b ) ) {
		$d = (array) $b->get_error_data();
		return array( 'ok' => false, 'fejl' => $b->get_error_message(), 'http' => isset( $d['http'] ) ? $d['http'] : null, 'content_type' => isset( $d['content_type'] ) ? $d['content_type'] : null );
	}
	return array( 'ok' => true, 'http' => $b['http'], 'content_type' => $b['content_type'], 'mime' => $b['mime'], 'bytes' => strlen( $b['body'] ), 'findes_som' => sb_feeds_eksisterende( $url ) ?: null );
}

function sb_feeds_rest_sideload( WP_REST_Request $req ) {
	$url     = (string) $req->get_param( 'url' );
	$post_id = (int) $req->get_param( 'post_id' );
	$alt     = sanitize_text_field( (string) $req->get_param( 'alt' ) );
	$filnavn = sanitize_file_name( (string) $req->get_param( 'filnavn' ) );
	$featured = (bool) $req->get_param( 'set_featured' );

	if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'sb_adgang', 'ingen adgang til indlægget', array( 'status' => 403 ) );
	}

	$id = sb_feeds_eksisterende( $url );
	$status = 'findes';
	if ( ! $id ) {
		$b = sb_feeds_hent_billede( $url );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' );
		$stam = $filnavn ? pathinfo( $filnavn, PATHINFO_FILENAME ) : 'produktbillede';
		$tmp  = wp_tempnam( $stam );
		file_put_contents( $tmp, $b['body'] );
		$id = media_handle_sideload( array( 'name' => $stam . '.' . $ext[ $b['mime'] ], 'tmp_name' => $tmp ), $post_id );
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp );
			return new WP_Error( 'sb_sideload', $id->get_error_message(), array( 'status' => 500 ) );
		}
		update_post_meta( $id, SB_FEEDS_META, esc_url_raw( $url ) );
		$status = 'uploadet';
	}
	if ( $alt ) {
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	}
	if ( $featured && $post_id ) {
		set_post_thumbnail( $post_id, $id );
	}
	return sb_feeds_svar_medie( $id, $status );
}

add_action( 'rest_api_init', function () {
	$admin  = function () { return current_user_can( 'manage_options' ); };
	$upload = function () { return current_user_can( 'upload_files' ); };
	$url    = array( 'required' => true, 'type' => 'string', 'format' => 'uri' );

	register_rest_route( 'sb/v1', '/feeds/refresh', array(
		'methods'             => 'POST',
		'callback'            => function ( WP_REST_Request $req ) { return sb_feeds_hent_alle( sanitize_key( (string) $req->get_param( 'shop' ) ) ); },
		'permission_callback' => $admin,
	) );
	register_rest_route( 'sb/v1', '/diag/feed', array(
		'methods'             => 'GET',
		'callback'            => function ( WP_REST_Request $req ) {
			$shop = sanitize_key( (string) $req->get_param( 'shop' ) );
			$alle = sb_feeds_butikker();
			if ( ! isset( $alle[ $shop ] ) ) {
				return new WP_Error( 'sb_shop', 'ukendt butik', array( 'status' => 404 ) );
			}
			$diag = (array) get_option( SB_FEEDS_DIAG, array() );
			return array(
				'shop'        => $shop,
				'net'         => $alle[ $shop ]['net'],
				'feltmapping' => sb_feeds_feltmapping( $alle[ $shop ]['net'] ),
				'diag'        => isset( $diag[ $shop ] ) ? $diag[ $shop ] : null,
			);
		},
		'permission_callback' => $admin,
		'args'                => array( 'shop' => array( 'required' => true, 'type' => 'string' ) ),
	) );
	register_rest_route( 'sb/v1', '/historik/ean', array(
		array(
			'methods'             => 'GET',
			'callback'            => function () { return array( 'ean' => array_values( (array) get_option( SB_FEEDS_HIST_EAN, array() ) ) ); },
			'permission_callback' => $admin,
		),
		array(
			'methods'             => 'POST',
			'callback'            => function ( WP_REST_Request $req ) {
				$liste = array();
				foreach ( (array) $req->get_param( 'ean' ) as $e ) {
					$e = sb_feeds_ean( $e );
					if ( strlen( $e ) >= 8 ) {
						$liste[ $e ] = $e;
					}
				}
				update_option( SB_FEEDS_HIST_EAN, array_values( $liste ), false );
				return array( 'antal' => count( $liste ) );
			},
			'permission_callback' => $admin,
			'args'                => array( 'ean' => array( 'required' => true, 'type' => 'array', 'items' => array( 'type' => 'string' ) ) ),
		),
	) );
	register_rest_route( 'sb/v1', '/diag/rank-math', array(
		'methods'             => 'GET',
		'callback'            => 'sb_feeds_diag_rank_math',
		'permission_callback' => $admin,
	) );
	register_rest_route( 'sb/v1', '/priser', array(
		'methods'             => 'GET',
		'callback'            => function ( WP_REST_Request $req ) {
			list( $rk, $pause ) = sb_priser_gyldige( $req['ean'], sb_priser_spilnavn( (string) $req['spil'] ) );
			$uden_url = function ( $r ) { unset( $r['url'] ); return $r; };
			return array( 'raekker' => array_map( $uden_url, $rk ), 'pause' => array_map( $uden_url, $pause ),
				'html' => sb_priser_html( $req['ean'], (string) $req['spil'] ), 'annonce' => sb_annonce_html( $req['ean'], (string) $req['spil'] ) );
		},
		'permission_callback' => function () { return current_user_can( 'edit_posts' ); },
		'args'                => array( 'ean' => array( 'type' => 'string', 'required' => true ), 'spil' => array( 'type' => 'string', 'default' => '' ) ),
	) );
	register_rest_route( 'sb/v1', '/prisliste/mapping', array(
		array(
			'methods'             => 'GET',
			'callback'            => function () { return (array) get_option( 'sb_prisliste_mapping', array() ); },
			'permission_callback' => $admin,
		),
		array(
			'methods'             => 'POST',
			'callback'            => function ( WP_REST_Request $req ) {
				$m = sb_prisliste_rens_mapping( $req->get_json_params() );
				update_option( 'sb_prisliste_mapping', $m, false );
				return array( 'antal' => count( $m ), 'mapping' => $m );
			},
			'permission_callback' => $admin,
		),
	) );
	register_rest_route( 'sb/v1', '/prisliste/vis', array(
		'methods'             => 'GET',
		'callback'            => function ( WP_REST_Request $req ) {
			$rk = sb_prisliste_raekker( (string) $req['spil'] );
			return array( 'raekker' => array_map( function ( $r ) { unset( $r['url'] ); return $r; }, $rk ), 'html' => sb_prisliste_html( (string) $req['spil'] ) );
		},
		'permission_callback' => function () { return current_user_can( 'edit_posts' ); },
		'args'                => array( 'spil' => array( 'type' => 'string', 'required' => true ) ),
	) );
	register_rest_route( 'sb/v1', '/feeds/search', array(
		'methods'             => 'GET',
		'callback'            => function ( WP_REST_Request $req ) { return sb_feeds_soeg( (string) $req['q'], (string) $req['butik'] ); },
		'permission_callback' => $admin,
		'args'                => array( 'q' => array( 'type' => 'string', 'required' => true ), 'butik' => array( 'type' => 'string', 'default' => '' ) ),
	) );
	register_rest_route( 'sb/v1', '/priser/lister', array(
		array(
			'methods'             => 'GET',
			'callback'            => function () { return sb_priser_lister(); },
			'permission_callback' => $admin,
		),
		array(
			'methods'             => 'POST',
			'callback'            => function ( WP_REST_Request $req ) {
				foreach ( array( 'udelukket', 'godkendt', 'prisok' ) as $l ) {
					if ( null !== $req->get_param( $l ) ) {
						update_option( 'sb_priser_' . $l, sb_priser_rens_liste( $req->get_param( $l ) ), false );
					}
				}
				return sb_priser_lister();
			},
			'permission_callback' => $admin,
		),
	) );
	register_rest_route( 'sb/v1', '/feeds/pause', array(
		array(
			'methods'             => 'GET',
			'callback'            => function () { return array( 'pause' => sb_feeds_pauser(), 'median' => get_option( 'sb_feeds_median', array() ) ); },
			'permission_callback' => $admin,
		),
		array(
			'methods'             => 'POST',
			'callback'            => function ( WP_REST_Request $req ) {
				$key = sanitize_key( (string) $req->get_param( 'shop' ) );
				if ( ! isset( sb_feeds_butikker()[ $key ] ) ) {
					return new WP_Error( 'sb_shop', 'ukendt butik', array( 'status' => 400 ) );
				}
				if ( rest_sanitize_boolean( $req->get_param( 'pause' ) ) ) {
					sb_feeds_saet_pause( $key, sanitize_text_field( (string) ( $req->get_param( 'grund' ) ?: 'sat på pause manuelt' ) ) );
				} else {
					$p = sb_feeds_pauser();
					unset( $p[ $key ] );
					update_option( 'sb_feeds_pause', $p, false );
					sb_priser_purge();
				}
				return array( 'pause' => sb_feeds_pauser() );
			},
			'permission_callback' => $admin,
		),
	) );
	register_rest_route( 'sb/v1', '/feeds/status', array(
		'methods'             => 'GET',
		'callback'            => function () {
			$d = sb_feeds_dir();
			$u = get_option( 'sb_feeds_opdatering', array() );
			return array(
				'status'     => get_option( SB_FEEDS_STATUS, array() ),
				'mappe'      => $d['url'],
				'naeste'     => wp_next_scheduled( SB_FEEDS_CRON ),
				'naeste_tjek' => wp_next_scheduled( SB_FEEDS_TJEK ),
				'version'    => sb_feeds_version(),
				'opdatering' => array( 'github_version' => $u['version'] ?? '', 'tjekket' => $u['tid'] ?? '', 'fejl' => $u['fejl'] ?? '' ),
			);
		},
		'permission_callback' => $admin,
	) );
	register_rest_route( 'sb/v1', '/probe', array(
		'methods'             => 'POST',
		'callback'            => 'sb_feeds_rest_probe',
		'permission_callback' => $upload,
		'args'                => array( 'url' => $url ),
	) );
	register_rest_route( 'sb/v1', '/sideload', array(
		'methods'             => 'POST',
		'callback'            => 'sb_feeds_rest_sideload',
		'permission_callback' => $upload,
		'args'                => array(
			'url'          => $url,
			'post_id'      => array( 'type' => 'integer', 'default' => 0 ),
			'alt'          => array( 'type' => 'string', 'default' => '' ),
			'filnavn'      => array( 'type' => 'string', 'default' => '' ),
			'set_featured' => array( 'type' => 'boolean', 'default' => false ),
		),
	) );
} );

/* ---------- Prissammenligning: [sb_priser ean="..."] ---------- */

/** "229.95", "1.299,00", "213 DKK" og "DK 39 DKK" => tal (float) eller null. */
function sb_priser_tal( $v ) {
	if ( ! preg_match_all( '/\d[\d.,]*/', (string) $v, $m ) ) {
		return null;
	}
	$s = end( $m[0] );
	if ( preg_match( '/,\d{1,2}$/', $s ) ) {
		$s = str_replace( array( '.', ',' ), array( '', '.' ), $s );
	} else {
		$s = str_replace( ',', '', $s );
	}
	return is_numeric( $s ) ? (float) $s : null;
}

function sb_priser_kr( $v ) {
	return number_format( $v, floor( $v ) == $v ? 0 : 2, ',', '.' ) . ' kr.';
}

function sb_priser_udsolgt( $lager ) {
	$l = strtolower( trim( (string) $lager ) );
	return in_array( $l, array( 'out of stock', 'out_of_stock', 'outofstock', 'no', 'nej', 'false', '0', 'sold out', 'udsolgt' ), true );
}

/** Rækker (én pr. butik) for EAN'erne, billigste først. Caches, til et feed bliver hentet igen. */
function sb_priser_raekker( $eans ) {
	$eans = array_filter( array_map( 'sb_feeds_ean', explode( ',', (string) $eans ) ) );
	if ( ! $eans ) {
		return array();
	}
	$dir   = sb_feeds_dir();
	$noegle = implode( ',', $eans );
	foreach ( array_keys( sb_feeds_butikker() ) as $key ) {
		$f       = $dir['path'] . '/' . $key . '.json';
		$noegle .= '|' . ( file_exists( $f ) ? filemtime( $f ) : 0 );
	}
	$noegle .= '|p' . implode( ',', array_keys( sb_feeds_pauser() ) );
	$noegle .= '|o' . md5( implode( ',', (array) get_option( 'sb_priser_prisok', array() ) ) . gmdate( 'Y-m-d' ) ); // prisfald-tjekket afhænger af dato og godkendelser
	$cache = 'sb_priser2_' . md5( $noegle ); // 2: rækkerne har key og ean (1.6.2).
	$rk    = get_transient( $cache );
	if ( is_array( $rk ) ) {
		return sb_priser_friske( $rk );
	}
	$rk    = array();
	$pause = sb_feeds_pauser();
	foreach ( sb_feeds_butikker() as $key => $b ) {
		if ( isset( $pause[ $key ] ) ) {
			continue; // 1.8.3: butik på pause.
		}
		$f = $dir['path'] . '/' . $key . '.json';
		$data = file_exists( $f ) ? json_decode( file_get_contents( $f ), true ) : null;
		if ( empty( $data['produkter'] ) ) {
			continue;
		}
		$bedst = null;
		$hist  = sb_feeds_historik_for( $dir['path'], $key );
		$ok    = (array) get_option( 'sb_priser_prisok', array() );
		foreach ( $data['produkter'] as $p ) {
			if ( ! in_array( sb_feeds_ean( $p['ean'] ?? '' ), $eans, true ) || preg_match( sb_feeds_udelukket_regex(), (string) ( $p['produktnavn'] ?? '' ) ) ) {
				continue;
			}
			$url   = $p['url'] ?? ( $p['vareurl'] ?? '' );
			$pris  = sb_priser_tal( $p['pris'] ?? ( $p['nypris'] ?? '' ) );
			$lager = $p['lager'] ?? ( $p['lagerantal'] ?? '' );
			if ( ! $url || ! $pris || $pris < SB_PRISER_MIN || sb_priser_udsolgt( $lager ) || ! wp_http_validate_url( $url ) ) {
				continue;
			}
			$e = sb_feeds_ean( $p['ean'] ?? '' );
			if ( ! in_array( $e . '|' . $key, $ok, true ) && sb_priser_prisfald( $hist, $e, $pris ) ) {
				continue; // 1.8.3: prisen er faldet over 50 % og er hverken godkendt eller stabil i 2 dage.
			}
			if ( ! $bedst || $pris < $bedst['pris'] ) {
				$fragt = ( isset( $p['fragt'] ) || isset( $p['fragtomk'] ) ) ? sb_priser_tal( $p['fragt'] ?? $p['fragtomk'] ) : null;
				$bedst = array(
					'key'     => $key,
					'ean'     => sb_feeds_ean( $p['ean'] ?? '' ),
					'butik'   => $b['vis'] ?? $b['navn'],
					'pris'    => $pris,
					'fragt'   => $fragt,
					'url'     => $url,
					'produkt' => (string) ( $p['produktnavn'] ?? '' ),
					'hentet'  => (string) ( $data['hentet'] ?? '' ),
				);
			}
		}
		if ( $bedst ) {
			$rk[] = $bedst;
		}
	}
	$rk = sb_priser_uden_prisfejl( $rk );
	usort( $rk, 'sb_priser_sammenlign' );
	set_transient( $cache, $rk, DAY_IN_SECONDS );
	return sb_priser_friske( $rk );
}

/** Fjerner prisfejl: rækker over 10 gange medianen for samme EAN (priser under 20 kr. er sorteret fra ved udvælgelsen). */
function sb_priser_uden_prisfejl( $rk ) {
	$priser = array_column( $rk, 'pris' );
	if ( count( $priser ) < 2 ) {
		return $rk;
	}
	sort( $priser );
	$n      = count( $priser );
	$median = $n % 2 ? $priser[ intdiv( $n, 2 ) ] : ( $priser[ $n / 2 - 1 ] + $priser[ $n / 2 ] ) / 2;
	return array_values( array_filter( $rk, function ( $r ) use ( $median ) {
		return $r['pris'] <= 10 * $median;
	} ) );
}

/** Pris inkl. fragt (fragt ukendt = kun varepris). */
/** Sortering (1.8.2): rækker med kendt fragt efter pris inkl. fragt, rækker uden kendt fragt altid nederst (efter pris). */
function sb_priser_sammenlign( $a, $b ) {
	$ua = ! isset( $a['fragt'] ) || null === $a['fragt'];
	$ub = ! isset( $b['fragt'] ) || null === $b['fragt'];
	return array( $ua, sb_priser_total( $a ) ) <=> array( $ub, sb_priser_total( $b ) );
}

/**
 * 1.8.3: true, hvis prisen er faldet over 50 % i forhold til butikkens egen pris før faldet, og den nye pris endnu ikke
 * har stået stabilt (inden for 5 %) i prishistorikken i 2 tidligere dage. Kun EAN'er i prishistorikken kan tjekkes.
 */
function sb_priser_prisfald( $hist, $ean, $pris ) {
	$dage = array();
	foreach ( $hist as $d => $p ) {
		if ( $d < gmdate( 'Y-m-d' ) && isset( $p[ $ean ] ) && $p[ $ean ] > 0 ) {
			$dage[ $d ] = $p[ $ean ];
		}
	}
	krsort( $dage );
	$stabil = 0;
	foreach ( $dage as $v ) {
		if ( abs( $v - $pris ) <= 0.05 * $pris ) {
			$stabil++;
			if ( $stabil >= 2 ) {
				return false;
			}
			continue;
		}
		return $pris < 0.5 * $v;
	}
	return false;
}

function sb_priser_total( $r ) {
	return $r['pris'] + ( null === $r['fragt'] ? 0 : $r['fragt'] );
}

/** Skjuler rækker, hvis butikkens feed er hentet for over 48 timer siden (eller tidspunktet mangler). */
function sb_priser_friske( $rk ) {
	return array_values( array_filter( $rk, function ( $r ) {
		$t = strtotime( $r['hentet'] );
		return $t && time() - $t <= 48 * HOUR_IN_SECONDS;
	} ) );
}

/** Liste som ["8594156311285|proshop", ...] ud fra tekst ("EAN butik" pr. linje) eller array. Ukendte butikker droppes. */
function sb_priser_rens_liste( $v ) {
	$linjer = is_array( $v ) ? $v : preg_split( '/[\r\n]+/', (string) $v );
	$navne  = array();
	foreach ( sb_feeds_butikker() as $key => $b ) {
		$navne[ $key ] = $key;
		$navne[ sb_priser_norm( $b['vis'] ?? $b['navn'] ) ] = $key;
	}
	$ud = array();
	foreach ( $linjer as $l ) {
		if ( ! preg_match( '/^\s*(\d{8,14})\s*[|, ]\s*(.+?)\s*$/u', (string) $l, $m ) ) {
			continue;
		}
		$b = strtolower( trim( $m[2] ) );
		$k = $navne[ $b ] ?? ( $navne[ sb_priser_norm( $b ) ] ?? '' );
		if ( $k ) {
			$ud[] = sb_feeds_ean( $m[1] ) . '|' . $k;
		}
	}
	return array_values( array_unique( $ud ) );
}

function sb_priser_lister() {
	return array( 'udelukket' => (array) get_option( 'sb_priser_udelukket', array() ), 'godkendt' => (array) get_option( 'sb_priser_godkendt', array() ),
		'prisok' => (array) get_option( 'sb_priser_prisok', array() ) );
}

/** Små bogstaver, é -> e, Europa -> Europe, kun bogstaver, tal, kolon og mellemrum. */
function sb_priser_norm( $s ) {
	$s = mb_strtolower( html_entity_decode( (string) $s ), 'UTF-8' );
	$s = strtr( $s, array( 'é' => 'e', 'è' => 'e', 'ü' => 'u', 'europa' => 'europe' ) );
	$s = preg_replace( '/[^\p{L}\p{N}: ]+/u', ' ', $s );
	return trim( preg_replace( '/\s+/', ' ', $s ) );
}

/**
 * Navnetjek: tyder butikkens produktnavn på en anden udgave end spillet på siden? Returnerer grunden eller ''.
 * Engelsk udgave (ENG, English, engelsk, uden dansk/nordisk ved siden af), udvidelse, variant (Junior, Duel, Kids ...), undertitel efter spilnavnet
 * ("Codenames: Back to Hogwarts") eller et produktnavn, der ikke indeholder alle ord i spilnavnet.
 */
function sb_priser_navnetjek( $produkt, $spil ) {
	$p = sb_priser_norm( preg_replace( '/\([^)]*\)/', ' ', $produkt ) );
	$r = mb_strtolower( (string) $produkt, 'UTF-8' );
	$s = sb_priser_norm( preg_replace( '/\([^)]*\)/', ' ', $spil ) );
	if ( '' === $s ) {
		return '';
	}
	$ord_p = preg_split( '/[\s:]+/u', $p );
	foreach ( preg_split( '/[\s:]+/u', $s ) as $o ) {
		if ( '' !== $o && ! in_array( $o, $ord_p, true ) ) {
			return 'andet spilnavn';
		}
	}
	// Flersprogede udgaver med dansk/nordisk ("Dansk/Engelsk", "Nordic/ENG/DE") er ikke engelske udgaver.
	if ( preg_match( '/\b(eng|english|engelsk|engelska|englisch)\b/u', $r ) && ! preg_match( '/\b(dansk|danske|dk|nordic|nordisk|skandinavisk)\b/u', $r )
		&& ! preg_match( '/\b(eng|english|engelsk)\b/u', mb_strtolower( $spil, 'UTF-8' ) ) ) {
		return 'engelsk udgave';
	}
	if ( preg_match( '/\b(udvidelse|udvidelsespakke|expansion|exp|tillæg|add on|addon|erweiterung|extension)\b/u', $p ) ) {
		return 'udvidelse';
	}
	foreach ( array( 'junior', 'duel', 'duet', 'kids', 'børn', 'travel', 'rejse', 'rejsespil', 'pocket', 'mini', 'legacy', 'deluxe', 'big box', 'harry potter', 'disney', 'marvel', 'pictures', 'undercover', 'hogwarts', 'jubilæum', 'collectors' ) as $v ) {
		if ( preg_match( '/\b' . preg_quote( $v, '/' ) . '\b/u', $p ) && ! preg_match( '/\b' . preg_quote( $v, '/' ) . '\b/u', $s ) ) {
			return 'anden udgave (' . $v . ')';
		}
	}
	$i = mb_strpos( $p, $s );
	if ( false !== $i && preg_match( '/^\s*:\s*\S/u', mb_substr( $p, $i + mb_strlen( $s ) ) ) ) {
		return 'anden udgave (undertitel)';
	}
	return '';
}

/** Rækker der må vises, og rækker på pause: [gyldige, pause]. Pause-rækker har 'grund'. */
function sb_priser_gyldige( $eans, $spil ) {
	$ud     = (array) get_option( 'sb_priser_udelukket', array() );
	$ok     = (array) get_option( 'sb_priser_godkendt', array() );
	$navne  = array();
	foreach ( sb_feeds_butikker() as $key => $b ) {
		$navne[ $b['vis'] ?? $b['navn'] ] = $key;
	}
	$vis   = array();
	$pause = array();
	foreach ( sb_priser_raekker( $eans ) as $r ) {
		$udelukket = false;
		$godkendt  = false;
		foreach ( explode( ',', (string) $eans ) as $e ) {
			$k = sb_feeds_ean( $e ) . '|' . ( $r['key'] ?? ( $navne[ $r['butik'] ] ?? '' ) );
			$udelukket = $udelukket || in_array( $k, $ud, true );
			$godkendt  = $godkendt || in_array( $k, $ok, true );
		}
		if ( $udelukket ) {
			continue;
		}
		$grund = $godkendt ? '' : sb_priser_navnetjek( $r['produkt'], $spil );
		if ( $grund ) {
			$r['grund'] = $grund;
			$pause[]    = $r;
		} else {
			$vis[] = $r;
		}
	}
	return array( $vis, $pause );
}

/** Spilnavnet fra [sb_priser spil="..."] i det aktuelle indlæg (bruges af [sb_annonce], så oplysningen følger tabellen). */
function sb_priser_spil_fra_indhold( $indhold = null ) {
	if ( null === $indhold ) {
		$post    = function_exists( 'get_post' ) ? get_post() : null;
		$indhold = $post ? $post->post_content : '';
	}
	return preg_match( '/\[sb_priser\b[^\]]*\bspil="([^"]*)"/', (string) $indhold, $m ) ? html_entity_decode( $m[1] ) : '';
}

/** Efter hentning: mail om rækker, navnetjekket har sat på pause (højst én mail pr. række pr. døgn). */
function sb_priser_tjek_navne() {
	global $wpdb;
	$sider = $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE '%[sb\\_priser%'" );
	$fundet = array();
	foreach ( (array) $sider as $s ) {
		if ( ! preg_match_all( '/\[sb_priser\b([^\]]*)\]/', $s->post_content, $mm ) ) {
			continue;
		}
		foreach ( $mm[1] as $attr ) {
			$a    = shortcode_parse_atts( $attr );
			$spil = ! empty( $a['spil'] ) ? $a['spil'] : trim( preg_replace( '/\s+brætspil$/iu', '', preg_split( '/\s[–-]\s/u', $s->post_title )[0] ) );
			foreach ( sb_priser_gyldige( $a['ean'] ?? '', $spil )[1] as $r ) {
				$fundet[] = $r;
				sb_feeds_advar( 'Pristabel: ' . $r['butik'] . ' sat på pause for ' . $spil,
					'Navnetjekket har sat en række på pause på ' . get_permalink( $s->ID ) . "\n\nButik: " . $r['butik'] . "\nProdukt i feedet: " . $r['produkt']
					. "\nEAN: " . ( $r['ean'] ?? '' ) . "\nGrund: " . $r['grund']
					. "\n\nEr det den rigtige udgave, så tilføj \"" . ( $r['ean'] ?? '' ) . ' ' . ( $r['key'] ?? '' ) . "\" under \"Godkendt trods navnetjek\". Er det forkert, så tilføj den under \"Udelukket fra pristabeller\"." );
			}
		}
	}
	return $fundet;
}

/** "22. okt. 2026" */
function sb_priser_kort_dato( $t ) {
	$m = array( 'jan.', 'feb.', 'mar.', 'apr.', 'maj', 'jun.', 'jul.', 'aug.', 'sep.', 'okt.', 'nov.', 'dec.' );
	return wp_date( 'j', $t ) . '. ' . $m[ (int) wp_date( 'n', $t ) - 1 ] . ' ' . wp_date( 'Y', $t );
}

/** Spillets navn til klikmålingen: kortkodens spil="", ellers indlæggets titel før " – ". */
function sb_priser_spilnavn( $spil ) {
	if ( '' !== $spil ) {
		return $spil;
	}
	$titel = function_exists( 'get_the_title' ) ? wp_strip_all_tags( html_entity_decode( (string) get_the_title() ) ) : '';
	$titel = preg_split( '/\s[–-]\s/u', $titel )[0];
	return trim( preg_replace( '/\s+brætspil$/iu', '', $titel ) );
}

/** Ét link med data til klikmålingen (GA4-event pris_klik). */
function sb_priser_link( $r, $spil, $placering, $tekst ) {
	return '<a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="sponsored noopener" data-sb-butik="' . esc_attr( $r['butik'] )
		. '" data-sb-spil="' . esc_attr( $spil ) . '" data-sb-placering="' . esc_attr( $placering ) . '"' . ( in_array( $placering, array( 'koeb-linje-auto', 'prisliste-kob' ), true )
		? ' style="color:#d4621a;font-weight:600;text-decoration:none"' : '' ) . '>' . $tekst . '</a>';
}

function sb_priser_html( $eans, $spil = '', $placering = '' ) {
	$spil = sb_priser_spilnavn( $spil );
	$rk   = sb_priser_gyldige( $eans, $spil )[0];
	if ( ! $rk ) {
		return '';
	}
	if ( 1 === count( $rk ) ) {
		// Kun én butik med gyldig pris: den almindelige køb-linje (skabelonen i CLAUDE.md) med automatisk pris og dato.
		$r = $rk[0];
		return '<p class="sb-kob" style="font-size:14px;line-height:1.5;color:#666;margin:-0.4em 0 1.6em;padding:0">'
			. esc_html( sb_priser_kr( $r['pris'] ) ) . ' <span style="font-size:12px;color:#999">(' . esc_html( sb_priser_kort_dato( strtotime( $r['hentet'] ) ) ) . ')</span> · '
			. sb_priser_link( $r, $spil, '' !== $placering ? $placering : 'koeb-linje-auto', 'Se pris hos ' . esc_html( $r['butik'] ) . ' &rarr;' )
			. ' · <span style="font-size:12px;color:#999">Annoncelink</span></p>';
	}
	$dato = '';
	foreach ( $rk as $r ) {
		$t = strtotime( $r['hentet'] );
		if ( $t && ( ! $dato || $t < $dato ) ) {
			$dato = $t;
		}
	}
	$css = '.sb-priser{margin:-0.4em 0 1.6em;font-size:14px;line-height:1.5;color:#444}'
		. '.sb-priser summary{cursor:pointer;color:#d4621a;font-weight:600;list-style:none}'
		. '.sb-priser summary::-webkit-details-marker{display:none}'
		. '.sb-priser summary::after{content:" \25BE";font-size:12px}.sb-priser[open] summary::after{content:" \25B4"}'
		. '.sb-priser table{width:100%;max-width:560px;border-collapse:collapse;margin:.6em 0 0;border:0}'
		. '.sb-priser th,.sb-priser td{padding:6px 8px 6px 0;border:0;border-bottom:1px solid #eee;text-align:left;vertical-align:middle;background:none}'
		. '.sb-priser th{font-size:12px;font-weight:600;color:#999;text-transform:uppercase;letter-spacing:.04em}'
		. '.sb-priser td.pris{font-weight:700;color:#1a2a1a;white-space:nowrap}.sb-priser td.fragt{color:#666;white-space:nowrap}'
		. '.sb-priser td.butik{line-height:1.3}'
		. '.sb-priser a{color:#d4621a;font-weight:600;text-decoration:none;white-space:nowrap}'
		. '.sb-priser .al{display:block;font-size:11px;color:#999}'
		. '.sb-priser .note{font-size:12px;color:#999;margin:.5em 0 0;max-width:560px}';
	static $sb_priser_nr = 0; // 1.8.12: første tabel på siden får et fast anker
	$h  = '<details class="sb-priser"' . ( 0 === $sb_priser_nr++ ? ' id="priser"' : '' ) . '><style>' . $css . '</style><summary>Sammenlign priser hos ' . count( $rk ) . ' ' . ( 1 === count( $rk ) ? 'butik' : 'butikker' ) . '</summary>'
		. '<table><thead><tr><th>Butik</th><th>Pris</th><th>Fragt</th></tr></thead><tbody>';
	foreach ( $rk as $r ) {
		$fragt = null === $r['fragt'] ? 'Se butik' : ( $r['fragt'] > 0 ? sb_priser_kr( $r['fragt'] ) : 'Fri fragt' ); // ukendt fragt (Coolstuff)
		// Butiksnavnet er linket (og bærer klikmålingen), med "Annoncelink" under.
		$h    .= '<tr><td class="butik">' . sb_priser_link( $r, $spil, '' !== $placering ? $placering : 'tabel', esc_html( $r['butik'] ) ) . '<span class="al">Annoncelink</span></td>'
			. '<td class="pris">' . esc_html( sb_priser_kr( $r['pris'] ) ) . '</td><td class="fragt">' . esc_html( $fragt ) . '</td></tr>';
	}
	$h .= '</tbody></table><p class="note">Sorteret efter pris inkl. fragt. Priser fra vores partnerbutikker, inkl. moms.'
		. ( $dato ? ' Opdateret ' . esc_html( date_i18n( 'j. F Y', $dato ) ) . '.' : '' ) . '</p></details>';
	return $h;
}

/** Butiksnavne som "A, B og C". */
function sb_priser_liste( $navne ) {
	$sidste = array_pop( $navne );
	return $navne ? implode( ', ', $navne ) . ' og ' . $sidste : (string) $sidste;
}

/** Annonceoplysningen øverst på siden, med de butikker prissammenligningen viser (samme stil som mønster 1054). */
function sb_annonce_html( $eans, $spil = '', $kort = false ) {
	$navne = '' === trim( (string) $eans ) ? sb_annonce_butikker_paa_siden()
		: array_column( sb_priser_gyldige( $eans, sb_priser_spilnavn( '' !== $spil ? $spil : sb_priser_spil_fra_indhold() ) )[0], 'butik' );
	$hvem  = $navne ? 'reklame gennem affiliate links for ' . esc_html( sb_priser_liste( $navne ) ) : 'annoncelinks til danske webshops';
	if ( $kort ) {
		// Én linje (1.7.4): stadig øverst og med annoncørernes navne (Proshops krav).
		return '<p class="sb-annonce sb-annonce-kort" style="font-size:13px;line-height:1.5;color:#666;margin:0 0 1.2rem">'
			. '<strong>Annoncelinks:</strong> Siden indeholder ' . $hvem . '. <a href="/annoncelinks/">Sådan tjener vi penge</a>.</p>';
	}
	return '<div class="sb-annonce" style="background:#f3f5f1;border:1px solid #dfe4dc;border-radius:10px;padding:12px 16px;margin:0 0 1.5rem;font-size:13.5px;line-height:1.55;color:#333">'
		. '<strong>Annoncelinks:</strong> Denne side indeholder ' . $hvem . '. Køber du via et link, får vi en lille provision. Det koster dig ikke noget ekstra. '
		. 'Vi vælger spillene først og finder butikkerne bagefter. <a href="/annoncelinks/">Sådan tjener vi penge</a>.</div>';
}

add_shortcode( 'sb_annonce', function ( $atts ) {
	$a = shortcode_atts( array( 'ean' => '', 'spil' => '', 'kort' => '' ), $atts, 'sb_annonce' );
	return sb_annonce_html( $a['ean'], $a['spil'], '' !== $a['kort'] && '0' !== $a['kort'] );
} );

add_shortcode( 'sb_priser', function ( $atts, $indhold = null ) {
	$a    = shortcode_atts( array( 'ean' => '', 'spil' => '', 'placering' => '' ), $atts, 'sb_priser' );
	$html = sb_priser_html( $a['ean'], $a['spil'], sanitize_key( $a['placering'] ) );
	// Ingen gyldige rækker: vis den gamle linje, der står mellem [sb_priser] og [/sb_priser] (køb-linje-mønstrene),
	// men ikke hvis varen er meldt udsolgt hos linjens butik (1.8.8).
	return '' === $html && null !== $indhold ? sb_priser_gammel_linje( $a['ean'], do_shortcode( $indhold ) ) : $html;
} );

/** Butiksnøgle ud fra en annonce-URL (partner-ads htmlurl, Adtraction url= eller direkte), via 'domaene'. */
function sb_priser_butik_for_url( $href ) {
	$h = strtolower( (string) strtok( sb_prisliste_url( html_entity_decode( (string) $href ) ), '/' ) );
	$h = preg_replace( '/^(www\.|dot\.)/', '', $h );
	foreach ( sb_feeds_butikker() as $k => $b ) {
		if ( ! empty( $b['domaene'] ) && $h === $b['domaene'] ) {
			return $k;
		}
	}
	return '';
}

/**
 * 1.8.8 (Joris 13/11 2026): den gamle linje skjules, hvis spillets EAN findes i feedet hos linjens butik, og alle varer
 * med EAN'et dér er meldt udsolgt. Så vises "Udsolgt hos vores partnere lige nu (dato)" uden link. Findes EAN'et ikke
 * i butikkens feed, vises linjen som før (lagerfeltet er upålideligt i flere feeds).
 */
function sb_priser_gammel_linje( $ean_attr, $linje ) {
	if ( ! preg_match( '/<a\b[^>]*\brel="[^"]*sponsored[^"]*"[^>]*\bhref="([^"]*)"|<a\b[^>]*\bhref="([^"]*)"[^>]*\brel="[^"]*sponsored/i', $linje, $m ) ) {
		return $linje;
	}
	$shop = sb_priser_butik_for_url( $m[1] ? $m[1] : $m[2] );
	$f    = $shop ? sb_feeds_dir()['path'] . '/' . $shop . '.json' : '';
	if ( ! $f || ! file_exists( $f ) ) {
		return $linje;
	}
	// En reservelinje (fx engelsk udgave) kan angive sine egne EAN'er med data-sb-ean="...".
	if ( preg_match( '/\bdata-sb-ean="([^"]+)"/', $linje, $de ) ) {
		$ean_attr = $de[1];
	}
	$eans = array_filter( array_map( 'sb_feeds_ean', explode( ',', (string) $ean_attr ) ) );
	$data = json_decode( (string) file_get_contents( $f ), true );
	$set  = false;
	foreach ( (array) ( $data['produkter'] ?? array() ) as $p ) {
		if ( empty( $p['ean'] ) || ! in_array( sb_feeds_ean( $p['ean'] ), $eans, true ) ) {
			continue;
		}
		$set = true;
		if ( ! sb_priser_udsolgt( $p['lager'] ?? ( $p['lagerantal'] ?? '' ) ) ) {
			return $linje;
		}
	}
	if ( ! $set ) {
		return $linje;
	}
	return '<p class="sb-kob sb-udsolgt" style="font-size:14px;line-height:1.5;color:#666;margin:-0.4em 0 1.6em;padding:0">Udsolgt hos vores partnere lige nu ('
		. esc_html( sb_priser_kort_dato( time() ) ) . ')</p>';
}

/* ---------- Planlægning (også efter en opdatering, hvor aktiveringen ikke kører igen) ---------- */

add_action( 'init', function () {
	if ( ! wp_next_scheduled( SB_FEEDS_CRON ) ) {
		wp_schedule_event( time() + 300, 'daily', SB_FEEDS_CRON );
	}
	if ( ! wp_next_scheduled( SB_FEEDS_TJEK ) ) {
		wp_schedule_event( time() + 600, 'hourly', SB_FEEDS_TJEK );
	}
} );

/* ---------- Advarsler på mail ---------- */

function sb_feeds_modtager() {
	$m = get_option( SB_FEEDS_MAIL, '' );
	return is_email( $m ) ? $m : get_option( 'admin_email' );
}

/** Sender en advarsel, højst én gang i døgnet pr. emne. Returnerer true, hvis mailen blev sendt. */
function sb_feeds_advar( $emne, $tekst ) {
	$noegle = 'sb_feeds_advaret_' . md5( $emne );
	if ( get_transient( $noegle ) ) {
		return false;
	}
	$ok = wp_mail( sb_feeds_modtager(), '[Spilbanditten Feeds] ' . $emne, $tekst . "\n\n" . admin_url( 'options-general.php?page=sb-feeds' ) );
	if ( $ok ) {
		set_transient( $noegle, 1, DAY_IN_SECONDS );
	}
	return $ok;
}

add_action( SB_FEEDS_TJEK, 'sb_feeds_tjek_alder' );

/** Hver time: advarer, hvis en butiks seneste vellykkede hentning er over 36 timer gammel. */
function sb_feeds_tjek_alder() {
	$urls   = (array) get_option( SB_FEEDS_OPTION, array() );
	$status = (array) get_option( SB_FEEDS_STATUS, array() );
	$gamle  = array();
	foreach ( sb_feeds_butikker() as $key => $b ) {
		if ( empty( $urls[ $key ] ) ) {
			continue;
		}
		$f = sb_feeds_dir()['path'] . '/' . $key . '.json';
		$t = file_exists( $f ) ? filemtime( $f ) : 0;
		if ( time() - $t > 36 * HOUR_IN_SECONDS ) {
			$gamle[] = $b['navn'] . ': ' . ( $t ? 'seneste vellykkede hentning ' . wp_date( 'j. F Y H:i', $t ) : 'aldrig hentet' )
				. ( isset( $status['butikker'][ $key ]['fejl'] ) ? ' (seneste fejl: ' . sb_feeds_skjul( $status['butikker'][ $key ]['fejl'], $urls[ $key ] ) . ')' : '' );
		}
	}
	if ( $gamle ) {
		sb_feeds_advar( 'Feeds er over 36 timer gamle', "Disse feeds er ikke hentet i over 36 timer, så deres priser vises ikke efter 48 timer:\n\n" . implode( "\n", $gamle )
			. "\n\nTjek, at GitHub Action'en wp-cron i repoet spilbanditten kører (hver 3. time)." );
	}
	return $gamle;
}

/** Læser prishistorikken (denne og sidste måned) for én butik: [dato][ean] => pris. */
function sb_feeds_historik_for( $path, $key ) {
	$ud = array();
	foreach ( array( gmdate( 'Y-m', strtotime( 'first day of last month' ) ), gmdate( 'Y-m' ) ) as $mdr ) {
		$fil = $path . '/historik/' . $mdr . '.csv';
		if ( ! file_exists( $fil ) ) {
			continue;
		}
		foreach ( (array) file( $fil, FILE_IGNORE_NEW_LINES ) as $l ) {
			$c = str_getcsv( $l );
			if ( isset( $c[3] ) && $c[1] === $key ) {
				$ud[ $c[0] ][ $c[2] ] = sb_priser_tal( $c[3] );
			}
		}
	}
	return $ud;
}

/** Efter hentning: mail, hvis en pris er faldet over 50 % i forhold til butikkens egen pris dagen før. */
function sb_feeds_tjek_prisfald( $path, $key ) {
	$h   = sb_feeds_historik_for( $path, $key );
	$i_dag = gmdate( 'Y-m-d' );
	$i_gaar = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
	if ( empty( $h[ $i_dag ] ) || empty( $h[ $i_gaar ] ) ) {
		return array();
	}
	$fald = array();
	foreach ( $h[ $i_dag ] as $ean => $ny ) {
		$gl = isset( $h[ $i_gaar ][ $ean ] ) ? $h[ $i_gaar ][ $ean ] : null;
		if ( $gl && $ny && $ny < 0.5 * $gl ) {
			$fald[] = 'EAN ' . $ean . ': ' . sb_priser_kr( $gl ) . ' i går, ' . sb_priser_kr( $ny ) . ' i dag';
		}
	}
	if ( $fald ) {
		$navn = sb_feeds_butikker()[ $key ]['navn'];
		sb_feeds_advar( 'Stort prisfald hos ' . $navn . ' ' . $i_dag, "Priser, der er faldet over 50 % siden i går. De er skjult i pristabellerne, indtil prisen er godkendt (\"EAN|butik\" under prisok, POST /sb/v1/priser/lister) eller har stået stabilt i 2 dage:\n\n" . implode( "\n", $fald ) );
	}
	return $fald;
}

add_action( 'admin_post_sb_feeds_testmail', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Ingen adgang' );
	}
	check_admin_referer( 'sb_feeds_testmail' );
	$ok = wp_mail( sb_feeds_modtager(), '[Spilbanditten Feeds] Testmail', 'Advarsler fra Spilbanditten Feeds kommer frem.' );
	wp_safe_redirect( admin_url( 'options-general.php?page=sb-feeds&mail=' . ( $ok ? '1' : '0' ) ) );
	exit;
} );

/* ---------- Cache: purge sider med pristabel efter hentning ---------- */

/** Purger sider med [sb_priser] eller [sb_annonce] i LiteSpeed Cache (gør intet, hvis LiteSpeed ikke cacher). */
function sb_priser_purge() {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND ( post_content LIKE '%[sb\\_priser%' OR post_content LIKE '%[sb\\_annonce%' OR post_content LIKE '%[sb\\_prisliste%' )" );
	foreach ( (array) $ids as $id ) {
		clean_post_cache( (int) $id );
		do_action( 'litespeed_purge_post', (int) $id );
	}
	return array_map( 'intval', (array) $ids );
}

/* ---------- Klikmåling: GA4-event pris_klik ---------- */

/**
 * Sender pris_klik (butik, spil, placering) til sitets eksisterende GA4 (gtag fra Site Kit), når nogen klikker et
 * annoncelink: pristabellen (placering "tabel"), den automatiske køb-linje ("koeb-linje-auto") og de gamle
 * køb-linjer ("koeb-linje", butik og spil læses fra teksten og nærmeste overskrift). Intet sendes uden gtag.
 */
add_action( 'wp_footer', function () {
	if ( is_admin() || ! is_singular() ) {
		return;
	}
	?>
<script>
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[rel~="sponsored"]');if(!a||typeof window.gtag!=='function')return;
var d=a.dataset,b=d.sbButik,s=d.sbSpil,p=d.sbPlacering||'koeb-linje';
if(!b){var m=a.textContent.match(/hos\s+(.+?)\s*→/);b=m?m[1]:a.hostname;}
if(!s){var h=null;document.querySelectorAll('h1,h2,h3,h4').forEach(function(x){if(x.compareDocumentPosition(a)&Node.DOCUMENT_POSITION_FOLLOWING)h=x;});s=h?h.textContent.split(/\s[–-]\s/)[0].replace(/^\d+\.\s*/,'').trim():'';}
window.gtag('event','pris_klik',{butik:b,spil:s,placering:p});},true);
</script>
	<?php
}, 99 );

/* ---------- Anker ind i folder og målinger af indholdsfortegnelse, folder og interne links (1.7.4) ---------- */

/** Overskrifter med id må ikke gemme sig under kanten, når man hopper til dem. Headeren er ikke fast (80 px høj), så lidt luft er nok. */
add_action( 'wp_head', function () {
	if ( is_admin() || ! is_singular( 'post' ) ) {
		return;
	}
	echo '<style id="sb-anker">.entry-content [id]{scroll-margin-top:24px}</style>' . "\n";
} );

/**
 * Åbner en lukket fold (details), når adressen peger på den eller på noget inde i den, ved indlæsning, hashchange
 * og klik på et ankerlink. Sender til GA4 med samme mekanisme og samtykke som pris_klik (kun hvis gtag findes):
 *   toc_klik     placering = ankerets id (links i nav.indholdsfortegnelse)
 *   regel_aaben  placering = foldens id (brugeren åbner en fold; åbning fra et anker tæller ikke)
 *   intern_klik  placering = proev-ogsaa | hurtige-svar | faq | brodtekst
 * spil = sidens spil (samme navn som pris_klik bruger).
 */
add_action( 'wp_footer', function () {
	if ( is_admin() || ! is_singular( 'post' ) ) {
		return;
	}
	$spil = sb_priser_spilnavn( '' );
	?>
<script>
(function(){var S=<?php echo wp_json_encode( $spil ); ?>;
function g(n,p){if(typeof window.gtag==='function')window.gtag('event',n,{spil:S,placering:p});}
function aabnId(id){var t=id&&document.getElementById(id);if(!t)return null;
var d=t.closest('details'),r=false;while(d){if(!d.open){d.open=true;r=true;}d=d.parentElement&&d.parentElement.closest('details');}return r?t:null;}
function aabn(){var id;try{id=decodeURIComponent(location.hash.slice(1));}catch(e){return;}var t=aabnId(id);if(t)t.scrollIntoView();}
document.addEventListener('DOMContentLoaded',aabn);window.addEventListener('hashchange',aabn);
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href]');
var sm=e.target.closest&&e.target.closest('summary');
if(sm&&!a){var d=sm.parentElement;if(d&&d.tagName==='DETAILS'&&!d.open&&!d.classList.contains('sb-priser'))g('regel_aaben',d.id||sm.textContent.trim().slice(0,60));return;}
if(!a||!a.closest('.entry-content')||/(^|\s)sponsored(\s|$)/.test(a.rel))return;
var h=a.getAttribute('href');
if(h.charAt(0)==='#'){var id;try{id=decodeURIComponent(h.slice(1));}catch(x){id=h.slice(1);}aabnId(id);
if(a.closest('nav.indholdsfortegnelse'))g('toc_klik',id);return;}
if(a.closest('nav.indholdsfortegnelse'))return;
if(a.hostname!==location.hostname)return;
var p='brodtekst';if(a.closest('.sb-alt'))p='proev-ogsaa';else if(a.closest('.sb-hurtige'))p='hurtige-svar';
else{var f=document.getElementById('faq');if(f&&(f.compareDocumentPosition(a)&Node.DOCUMENT_POSITION_FOLLOWING))p='faq';}
g('intern_klik',p);},true);})();
</script>
	<?php
}, 99 );

/* ---------- Opdatering fra GitHub-udgivelser ---------- */

/*
 * Det offentlige repo BorisBuranium/spilbanditten-feeds laver en udgivelse, når der pushes et tag som v1.6.1
 * (GitHub Action i repoet). Udgivelsen har to filer: spilbanditten-feeds.zip og spilbanditten-feeds.json
 * ({"version": "1.6.1"}). Plugin'et henter json'en fra "seneste udgivelse" (kladder og pre-releases tæller ikke)
 * via github.com's download-links, ikke API'et, så der ikke rammes rate limits. Push uden tag gør intet.
 */

function sb_feeds_basename() {
	return plugin_basename( __FILE__ );
}

function sb_feeds_release_url( $fil, $version = '' ) {
	return 'https://github.com/' . SB_FEEDS_REPO . '/releases/' . ( $version ? 'download/v' . $version : 'latest/download' ) . '/' . $fil;
}

/** Versionen i seneste udgivelse, eller null. Caches 6 timer. */
function sb_feeds_github_version( $frisk = false ) {
	$u = get_option( 'sb_feeds_opdatering', array() );
	if ( ! $frisk && ! empty( $u['tjekket'] ) && time() - $u['tjekket'] < 6 * HOUR_IN_SECONDS ) {
		return empty( $u['version'] ) ? null : $u['version'];
	}
	$u    = array( 'tjekket' => time(), 'tid' => wp_date( 'j. F Y H:i' ), 'version' => '', 'fejl' => '' );
	$svar = wp_remote_get( sb_feeds_release_url( 'spilbanditten-feeds.json' ), array( 'timeout' => 15 ) );
	if ( is_wp_error( $svar ) ) {
		$u['fejl'] = 'GitHub svarede ikke: ' . $svar->get_error_message();
	} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $svar ) ) {
		$kode      = (int) wp_remote_retrieve_response_code( $svar );
		$u['fejl'] = 404 === $kode ? 'Ingen udgivelse på GitHub endnu' : 'GitHub svarede ' . $kode;
	} else {
		$j = json_decode( wp_remote_retrieve_body( $svar ), true );
		if ( isset( $j['version'] ) && preg_match( '/^\d+(\.\d+)*$/', $j['version'] ) ) {
			$u['version'] = $j['version'];
		} else {
			$u['fejl'] = 'Udgivelsen har ingen gyldig spilbanditten-feeds.json';
		}
	}
	update_option( 'sb_feeds_opdatering', $u, false );
	return $u['version'] ? $u['version'] : null;
}

function sb_feeds_version() {
	return get_file_data( __FILE__, array( 'v' => 'Version' ) )['v'];
}

/** Melder en ny version til WordPress' opdateringssystem. Zip'en hentes fra udgivelsen med netop den version. */
add_filter( 'pre_set_site_transient_update_plugins', function ( $transient ) {
	if ( ! is_object( $transient ) ) {
		return $transient;
	}
	$ny   = sb_feeds_github_version();
	$item = (object) array(
		'id'          => SB_FEEDS_REPO,
		'slug'        => 'spilbanditten-feeds',
		'plugin'      => sb_feeds_basename(),
		'new_version' => $ny ? $ny : sb_feeds_version(),
		'url'         => 'https://github.com/' . SB_FEEDS_REPO,
		'package'     => $ny ? sb_feeds_release_url( 'spilbanditten-feeds.zip', $ny ) : '',
	);
	if ( $ny && version_compare( $ny, sb_feeds_version(), '>' ) ) {
		$transient->response[ sb_feeds_basename() ] = $item;
	} else {
		unset( $transient->response[ sb_feeds_basename() ] );
		$item->package = '';
		$transient->no_update[ sb_feeds_basename() ] = $item;
	}
	return $transient;
} );

/** Automatisk opdatering for netop dette plugin. */
add_filter( 'auto_update_plugin', function ( $opdater, $item ) {
	return ( isset( $item->plugin ) && sb_feeds_basename() === $item->plugin ) ? true : $opdater;
}, 10, 2 );

add_action( 'admin_post_sb_feeds_tjek_opdatering', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Ingen adgang' );
	}
	check_admin_referer( 'sb_feeds_tjek_opdatering' );
	sb_feeds_github_version( true );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	wp_safe_redirect( admin_url( 'options-general.php?page=sb-feeds' ) );
	exit;
} );

/* ---------- Prisoverblik til listeartikler: [sb_prisliste spil="<nøgle>"] (1.7.0) ---------- */

const SB_PRISLISTE_MIN_ANT  = 50;
const SB_PRISLISTE_MAX_ALDER = 3 * DAY_IN_SECONDS;

/** Mapping: { nøgle: { spil: "Azul", butikker: [ { butik: "kelz0r", ean: "..." } | { butik, url } | { butik, navn } ] } } */
function sb_prisliste_rens_mapping( $v ) {
	$ud     = array();
	$kendte = array_keys( sb_feeds_butikker() );
	foreach ( (array) $v as $noegle => $s ) {
		$noegle = sanitize_key( $noegle );
		if ( '' === $noegle || ! is_array( $s ) ) {
			continue;
		}
		$b = array();
		foreach ( (array) ( $s['butikker'] ?? array() ) as $x ) {
			if ( ! is_array( $x ) || ! in_array( $x['butik'] ?? '', $kendte, true ) ) {
				continue;
			}
			$e = array( 'butik' => $x['butik'] );
			if ( ! empty( $x['ean'] ) ) {
				$e['ean'] = sb_feeds_ean( $x['ean'] );
			} elseif ( ! empty( $x['url'] ) ) {
				$e['url'] = esc_url_raw( $x['url'] );
			} elseif ( ! empty( $x['navn'] ) ) {
				$e['navn'] = sanitize_text_field( $x['navn'] );
			} else {
				continue;
			}
			$b[] = $e;
		}
		$ud[ $noegle ] = array( 'spil' => sanitize_text_field( $s['spil'] ?? $noegle ), 'butikker' => $b );
	}
	return $ud;
}

/** Feedfilen for én butik, læst én gang pr. sidevisning. null, hvis den mangler, har under 50 produkter eller er over 3 døgn gammel. */
function sb_prisliste_feed( $key ) {
	static $cache = array();
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	$f    = sb_feeds_dir()['path'] . '/' . $key . '.json';
	$data = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
	$t    = $data ? strtotime( (string) ( $data['hentet'] ?? '' ) ) : 0;
	if ( ! $data || count( (array) ( $data['produkter'] ?? array() ) ) < SB_PRISLISTE_MIN_ANT || ! $t || time() - $t > SB_PRISLISTE_MAX_ALDER ) {
		$data = null;
	}
	return $cache[ $key ] = $data;
}

/** Gyldige rækker for én nøgle: én pr. butik (billigste match på lager), sorteret efter varepris (alle butikker med varen på lager, Joris 22/10 2026). */
function sb_prisliste_raekker( $noegle ) {
	$map = (array) get_option( 'sb_prisliste_mapping', array() );
	if ( empty( $map[ $noegle ] ) ) {
		return array();
	}
	$s     = $map[ $noegle ];
	$cache = $noegle . wp_json_encode( $s ) . wp_json_encode( get_option( 'sb_priser_udelukket', array() ) );
	foreach ( array_keys( sb_feeds_butikker() ) as $k ) {
		$f      = sb_feeds_dir()['path'] . '/' . $k . '.json';
		$cache .= '|' . ( file_exists( $f ) ? filemtime( $f ) : 0 );
	}
	$cache = 'sb_pl2_' . md5( $cache ); // 2: rækkerne har fragt (1.7.2).
	$rk    = get_transient( $cache );
	if ( ! is_array( $rk ) ) {
		$rk = sb_prisliste_beregn( $s );
		set_transient( $cache, $rk, DAY_IN_SECONDS );
	}
	// Feeds over 3 døgn gamle tæller ikke, også selv om rækkerne ligger i cachen.
	return array_values( array_filter( $rk, function ( $r ) {
		$t = strtotime( $r['hentet'] );
		return $t && time() - $t <= SB_PRISLISTE_MAX_ALDER;
	} ) );
}

/** Beregner rækkerne for én nøgle i mappingen (uden cache). */
function sb_prisliste_beregn( $s ) {
	$navne  = sb_feeds_butikker();
	$ud     = (array) get_option( 'sb_priser_udelukket', array() );
	$bedste = array();
	foreach ( (array) $s['butikker'] as $x ) {
		$data = sb_prisliste_feed( $x['butik'] );
		if ( ! $data ) {
			continue;
		}
		foreach ( $data['produkter'] as $p ) {
			$e = sb_feeds_ean( $p['ean'] ?? '' );
			if ( isset( $x['ean'] ) ) {
				$hit = '' !== $e && $e === $x['ean'];
			} elseif ( isset( $x['url'] ) ) {
				$hit = sb_prisliste_url( $p['url'] ?? ( $p['vareurl'] ?? '' ) ) === sb_prisliste_url( $x['url'] );
			} else {
				$hit = sb_priser_norm( $p['produktnavn'] ?? '' ) === sb_priser_norm( $x['navn'] );
			}
			if ( ! $hit ) {
				continue;
			}
			$url  = $p['url'] ?? ( $p['vareurl'] ?? '' );
			$pris = sb_priser_tal( $p['pris'] ?? ( $p['nypris'] ?? '' ) );
			if ( ! $url || ! $pris || $pris < SB_PRISER_MIN || sb_priser_udsolgt( $p['lager'] ?? ( $p['lagerantal'] ?? '' ) ) || ! wp_http_validate_url( $url )
				|| in_array( $e . '|' . $x['butik'], $ud, true ) || '' !== sb_priser_navnetjek( (string) ( $p['produktnavn'] ?? '' ), $s['spil'] ) ) {
				continue;
			}
			$fragt = ( isset( $p['fragt'] ) || isset( $p['fragtomk'] ) ) ? sb_priser_tal( $p['fragt'] ?? $p['fragtomk'] ) : null;
			if ( empty( $bedste[ $x['butik'] ] ) || $pris + (float) $fragt < sb_priser_total( $bedste[ $x['butik'] ] ) ) {
				$bedste[ $x['butik'] ] = array(
					'key'     => $x['butik'],
					'fragt'   => $fragt,
					'butik'   => $navne[ $x['butik'] ]['vis'] ?? $navne[ $x['butik'] ]['navn'],
					'pris'    => $pris,
					'url'     => $url,
					'produkt' => (string) ( $p['produktnavn'] ?? '' ),
					'ean'     => $e,
					'hentet'  => (string) ( $data['hentet'] ?? '' ),
				);
			}
		}
	}
	$rk = array_values( $bedste );
	// Samme sortering som anmeldelsernes tabeller: pris inkl. fragt (Joris 24/10 2026).
	usort( $rk, 'sb_priser_sammenlign' );
	return sb_priser_uden_prisfejl( $rk );
}

/** Partner-ads' klik-link -> butikkens side; ellers vært + sti. */
function sb_prisliste_url( $u ) {
	$q = array();
	parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q );
	if ( ! empty( $q['htmlurl'] ) ) {
		$u = $q['htmlurl'];
	} elseif ( ! empty( $q['url'] ) && preg_match( '#^https?://#', $q['url'] ) ) {
		$u = $q['url']; // Adtraction: go.adt...?url=<butikkens side>
	}
	$p = wp_parse_url( $u );
	return strtolower( preg_replace( '/^www\./', '', $p['host'] ?? '' ) . rtrim( $p['path'] ?? '', '/' ) );
}

/**
 * Prisoverblikket. Flere butikker: et lukket fold-ud ("Pris fra 249 kr. i 3 butikker" + "Annoncelink"), som åbner
 * overskriften "Priser i udvalgte butikker, opdateret {dato}" og én linje pr. butik (pris + fragt), sorteret efter
 * pris inkl. fragt som anmeldelsernes tabeller. Én butik: køb-linjen direkte.
 * Datoen er den ældste af de viste butikkers seneste vellykkede hentning (feedfilens "hentet"), aldrig dagens dato.
 * Prishistorikken bruges ikke her: ingen førpriser og ingen "spar"-tekster.
 */
function sb_prisliste_html( $noegle ) {
	static $stil = false;
	$rk = sb_prisliste_raekker( $noegle );
	if ( ! $rk ) {
		return '';
	}
	$map  = (array) get_option( 'sb_prisliste_mapping', array() );
	$spil = $map[ $noegle ]['spil'] ?? $noegle;
	$dato = min( array_map( function ( $r ) { return (int) strtotime( $r['hentet'] ); }, $rk ) );
	if ( 1 === count( $rk ) ) {
		$r = $rk[0];
		return '<p class="sb-kob" style="font-size:14px;line-height:1.5;color:#666;margin:-0.4em 0 1.6em;padding:0">'
			. esc_html( sb_priser_kr( $r['pris'] ) ) . ' <span style="font-size:12px;color:#999">(' . esc_html( sb_priser_kort_dato( $dato ) ) . ')</span> · '
			. sb_priser_link( $r, $spil, 'prisliste-kob', 'Se pris hos ' . esc_html( $r['butik'] ) . ' &rarr;' )
			. ' · <span style="font-size:12px;color:#999">Annoncelink</span></p>';
	}
	$h = '';
	if ( ! $stil ) {
		$stil = true;
		$h   .= '<style>.sb-prisliste{margin:-0.4em 0 1.6em;padding:0;font-size:14px;line-height:1.6;color:#666}'
			. '.sb-prisliste summary{cursor:pointer;list-style:none;color:#d4621a;font-weight:600}'
			. '.sb-prisliste summary::-webkit-details-marker{display:none}'
			. '.sb-prisliste summary::after{content:" \25BE";font-size:12px}.sb-prisliste[open] summary::after{content:" \25B4"}'
			. '.sb-prisliste p{margin:0;padding:0}.sb-prisliste .sb-pl-hd{font-size:12px;color:#999;margin-top:.4em}'
			. '.sb-prisliste a{color:#d4621a;font-weight:500;text-decoration:none}.sb-prisliste a b{font-weight:700}'
			. '.sb-prisliste .sb-pl-al{font-size:12px;color:#999;font-weight:400}</style>';
	}
	$h .= '<details class="sb-priser sb-prisliste"><summary>Pris fra ' . esc_html( sb_priser_kr( min( array_column( $rk, 'pris' ) ) ) ) . ' i ' . count( $rk ) . ' butikker'
		. ' <span class="sb-pl-al">Annoncelink</span></summary>'
		. '<p class="sb-pl-hd">Priser i udvalgte butikker, opdateret ' . esc_html( date_i18n( 'j. F Y', $dato ) ) . '</p>';
	foreach ( $rk as $i => $r ) {
		$pris  = esc_html( sb_priser_kr( $r['pris'] ) );
		$fragt = ! isset( $r['fragt'] ) || null === $r['fragt'] ? '' : ( $r['fragt'] > 0 ? ' + ' . esc_html( sb_priser_kr( $r['fragt'] ) ) . ' fragt' : ', fri fragt' );
		$h    .= '<p>' . sb_priser_link( $r, $spil, 'prisliste', ( 0 === $i ? '<b>' . $pris . '</b>' : $pris ) . $fragt . ' hos ' . esc_html( $r['butik'] ) . ' &rarr;' )
			. ' <span class="sb-pl-al">Annoncelink</span></p>';
	}
	return $h . '</details>';
}

add_shortcode( 'sb_prisliste', function ( $atts ) {
	$a = shortcode_atts( array( 'spil' => '' ), $atts, 'sb_prisliste' );
	return sb_prisliste_html( sanitize_key( $a['spil'] ) );
} );

/** Søgning i de gemte feeds (kun læsning): navn indeholder q, eller EAN er q. Højst 25 pr. butik. */
function sb_feeds_soeg( $q, $kun = '' ) {
	$q  = trim( $q );
	$qe = sb_feeds_ean( $q );
	$qn = sb_priser_norm( $q );
	$ud = array();
	if ( mb_strlen( $q ) < 2 ) {
		return $ud;
	}
	foreach ( sb_feeds_butikker() as $key => $b ) {
		if ( $kun && $kun !== $key ) {
			continue;
		}
		$f    = sb_feeds_dir()['path'] . '/' . $key . '.json';
		$data = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		$hits = array();
		foreach ( (array) ( $data['produkter'] ?? array() ) as $p ) {
			$e = sb_feeds_ean( $p['ean'] ?? '' );
			if ( ( strlen( $qe ) >= 8 && $e === $qe ) || ( '' !== $qn && false !== mb_strpos( sb_priser_norm( $p['produktnavn'] ?? '' ), $qn ) ) ) {
				$hits[] = array(
					'produktnavn' => (string) ( $p['produktnavn'] ?? '' ),
					'ean'         => $e,
					'pris'        => (string) ( $p['pris'] ?? ( $p['nypris'] ?? '' ) ),
					'lager'       => (string) ( $p['lager'] ?? ( $p['lagerantal'] ?? '' ) ),
					'kategori'    => (string) ( $p['kategori'] ?? '' ),
					'url'         => (string) ( $p['url'] ?? ( $p['vareurl'] ?? '' ) ),
				);
				if ( count( $hits ) >= 25 ) {
					break;
				}
			}
		}
		$ud[ $key ] = array( 'antal' => count( (array) ( $data['produkter'] ?? array() ) ), 'hentet' => (string) ( $data['hentet'] ?? '' ), 'hits' => $hits );
	}
	return $ud;
}

/* ---------- Rank Math: sitemap uden fil-cache (1.7.2) ---------- */

/*
 * Rank Math cachede sitemaps som filer i uploads/rank-math (rank_math_*.xml), og de blev ikke fornyet: post- og
 * page-sitemap stod stille fra 9/10 2026. Cachen slås fra, og POST /sb/v1/rank-math/ryd-sitemap-cache sletter de
 * gamle filer. Endpointet sletter kun filer, der hedder rank_math_*.xml, i netop den mappe.
 */
add_filter( 'rank_math/sitemap/enable_caching', '__return_false' );

function sb_feeds_ryd_rank_math_cache() {
	$dir    = trailingslashit( wp_upload_dir()['basedir'] ) . 'rank-math';
	$slettet = array();
	$fejl    = array();
	if ( is_dir( $dir ) ) {
		foreach ( (array) scandir( $dir ) as $f ) {
			$sti = $dir . '/' . $f;
			if ( ! preg_match( '/^rank_math_[A-Za-z0-9_\-]*\.xml$/', $f ) || ! is_file( $sti ) || is_link( $sti ) ) {
				continue;
			}
			if ( @unlink( $sti ) ) {
				$slettet[] = $f;
			} else {
				$fejl[] = $f;
			}
		}
	}
	return array( 'slettet' => $slettet, 'fejl' => $fejl, 'enable_caching' => (bool) apply_filters( 'rank_math/sitemap/enable_caching', true ) );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sb/v1', '/rank-math/ryd-sitemap-cache', array(
		'methods'             => 'POST',
		'callback'            => 'sb_feeds_ryd_rank_math_cache',
		'permission_callback' => function () { return current_user_can( 'manage_options' ); },
	) );
} );

/* ---------- Oplysningen øverst: alle butikker på siden (1.7.3) ---------- */

/** Vært -> butiksnavn ud fra produkt-URL'erne i feedene ("proshop.dk" => "Proshop"). Caches en dag. */
function sb_annonce_vaerter() {
	$v = get_transient( 'sb_annonce_vaerter4' );
	if ( is_array( $v ) && $v ) {
		return $v;
	}
	$v = sb_annonce_faste_vaerter();
	foreach ( sb_feeds_butikker() as $key => $b ) {
		$f    = sb_feeds_dir()['path'] . '/' . $key . '.json';
		$data = file_exists( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
		foreach ( array_slice( (array) ( $data['produkter'] ?? array() ), 0, 20 ) as $p ) {
			$h = strtok( sb_prisliste_url( $p['url'] ?? ( $p['vareurl'] ?? '' ) ), '/' );
			if ( $h ) {
				$v[ $h ] = $b['vis'] ?? $b['navn'];
			}
		}
	}
	set_transient( 'sb_annonce_vaerter4', $v, DAY_IN_SECONDS );
	return $v;
}

/** Butiksnavne for annoncelinks i et stykke HTML (rel="sponsored"). */
function sb_annonce_butikker_i_html( $html ) {
	$vaerter = sb_annonce_vaerter();
	$ud      = array();
	if ( preg_match_all( '/<a\b[^>]*\brel="[^"]*sponsored[^"]*"[^>]*>/i', (string) $html, $mm ) ) {
		foreach ( $mm[0] as $a ) {
			if ( preg_match( '/\bdata-sb-butik="([^"]*)"/', $a, $m ) ) {
				$ud[] = html_entity_decode( $m[1] );
			} elseif ( preg_match( '/\bhref="([^"]*)"/', $a, $m ) ) {
				$h = strtok( sb_prisliste_url( html_entity_decode( $m[1] ) ), '/' );
				if ( isset( $vaerter[ $h ] ) ) {
					$ud[] = $vaerter[ $h ];
				}
			}
		}
	}
	return $ud;
}

/**
 * Alle butikker, der optræder på den aktuelle side: gyldige rækker i [sb_priser] (ellers butikken i den gamle linje),
 * [sb_prisliste] og øvrige annoncelinks. Mønstre (wp:block ref) læses med. Rækkefølge som i sb_feeds_butikker().
 */
function sb_annonce_butikker_paa_siden( $post = null ) {
	$post = $post ? $post : ( function_exists( 'get_post' ) ? get_post() : null );
	if ( ! $post ) {
		return array();
	}
	$indhold = (string) $post->post_content;
	if ( preg_match_all( '/<!-- wp:block \{"ref":(\d+)\} \/-->/', $indhold, $refs ) ) {
		foreach ( array_unique( $refs[1] ) as $id ) {
			$b = get_post( (int) $id );
			if ( $b && 'wp_block' === $b->post_type ) {
				$indhold .= "\n" . $b->post_content;
			}
		}
	}
	$fundet = array();
	$rest   = preg_replace_callback( '/\[sb_priser\b([^\]]*)\](?:(.*?)\[\/sb_priser\])?/s', function ( $m ) use ( &$fundet ) {
		$a    = shortcode_parse_atts( $m[1] );
		$navne = array_column( sb_priser_gyldige( $a['ean'] ?? '', sb_priser_spilnavn( $a['spil'] ?? '' ) )[0], 'butik' );
		$fundet = array_merge( $fundet, $navne ? $navne : sb_annonce_butikker_i_html( sb_priser_gammel_linje( $a['ean'] ?? '', $m[2] ?? '' ) ) );
		return '';
	}, $indhold );
	$rest = preg_replace_callback( '/\[sb_prisliste\b([^\]]*)\]/', function ( $m ) use ( &$fundet ) {
		$a      = shortcode_parse_atts( $m[1] );
		$fundet = array_merge( $fundet, array_column( sb_prisliste_raekker( sanitize_key( $a['spil'] ?? '' ) ), 'butik' ) );
		return '';
	}, $rest );
	$kampagne = sb_kampagne_butikker( $rest ); // 1.8.13: kun aktive bokse
	$rest     = preg_replace( '/\[sb_kampagne\b[^\]]*\]/', '', $rest );
	$fundet = array_unique( array_merge( $fundet, sb_annonce_butikker_i_html( $rest ) ) );
	$orden  = array();
	foreach ( sb_feeds_butikker() as $b ) {
		if ( in_array( $b['vis'] ?? $b['navn'], $fundet, true ) ) {
			$orden[] = $b['vis'] ?? $b['navn'];
		}
	}
	return array_values( array_unique( array_merge( $orden, $kampagne ) ) );
}

/* ---------- Opdatering på kommando (1.7.3) ---------- */

/**
 * POST /sb/v1/opdater-plugin (manage_options): søger efter en ny udgivelse og installerer den med det samme, ligesom
 * knappen "Søg efter opdatering nu" efterfulgt af WordPress' egen opdatering. Kun dette plugin.
 */
function sb_feeds_opdater_nu() {
	$foer = sb_feeds_version();
	$ny   = sb_feeds_github_version( true );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	if ( ! $ny || ! version_compare( $ny, $foer, '>' ) ) {
		return array( 'installeret' => $foer, 'github' => $ny, 'opdateret' => false );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$aktiv  = is_plugin_active( sb_feeds_basename() );
	$up     = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
	$result = $up->upgrade( sb_feeds_basename() );
	if ( $aktiv && ! is_plugin_active( sb_feeds_basename() ) ) {
		activate_plugin( sb_feeds_basename() );
	}
	$data = get_file_data( WP_PLUGIN_DIR . '/' . sb_feeds_basename(), array( 'v' => 'Version' ) );
	return array( 'installeret' => $data['v'], 'foer' => $foer, 'github' => $ny, 'opdateret' => true === $result,
		'fejl' => is_wp_error( $result ) ? $result->get_error_message() : '' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'sb/v1', '/opdater-plugin', array(
		'methods'             => 'POST',
		'callback'            => 'sb_feeds_opdater_nu',
		'permission_callback' => function () { return current_user_can( 'update_plugins' ); },
	) );
} );


/* ---------- Kampagnebokse med automatisk udløb (1.8.13) ---------- */

/**
 * Kampagner: tekst, butik, kode og sluttid ét sted. Linket (med vores kanal-ID) står i kortkoden på siden, fordi repoet er
 * offentligt; kun værten i 'vaert' accepteres. Efter 'slut' (Europe/Copenhagen) returnerer kortkoden en tom streng.
 */
function sb_kampagner() {
	return array(
		'jollyroom-lage2' => array(
			'butik'      => 'Jollyroom',
			'vaert'      => 'go.jollyroom.dk',
			'slut'       => '2026-12-13 08:00',
			'overskrift' => 'Mangler du mere end spil under træet?',
			'tekst'      => 'Jollyroom giver lige nu 10-20 % rabat på udvalgt LEGO, trælegetøj, dukker og figurer med koden GIFT. Tilbuddet gælder til søndag 13. december kl. 8.',
			'kode'       => 'GIFT',
			'knap'       => 'Se tilbuddene hos Jollyroom →',
		),
	);
}

function sb_kampagne_slut_ts( $k ) {
	try {
		return ( new DateTime( $k['slut'], new DateTimeZone( 'Europe/Copenhagen' ) ) )->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}

/** Aktiv kampagne med gyldigt link, ellers null. */
function sb_kampagne_aktiv( $id, $url ) {
	$alle = sb_kampagner();
	if ( ! isset( $alle[ $id ] ) ) {
		return null;
	}
	$k = $alle[ $id ];
	if ( time() >= sb_kampagne_slut_ts( $k ) ) {
		return null;
	}
	$u = wp_parse_url( (string) $url );
	if ( empty( $u['host'] ) || 'https' !== ( $u['scheme'] ?? '' ) || strtolower( $u['host'] ) !== $k['vaert'] ) {
		return null;
	}
	return $k;
}

add_shortcode( 'sb_kampagne', function ( $atts ) {
	$a = shortcode_atts( array( 'id' => '', 'url' => '' ), $atts, 'sb_kampagne' );
	$k = sb_kampagne_aktiv( sanitize_key( $a['id'] ), html_entity_decode( $a['url'] ) );
	if ( ! $k ) {
		return '';
	}
	$css = '.sb-kamp{border:1.5px solid #f1d6c2;border-radius:14px;background:#fdf6f0;padding:16px 18px;margin:1.8rem 0;box-sizing:border-box;max-width:100%;font-family:inherit}'
		. '.sb-kamp .sb-kamp-l{font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:#999;margin:0 0 6px}'
		. '.sb-kamp .sb-kamp-t{font-size:17px;font-weight:700;color:#1a2a1a;line-height:1.35;margin:0 0 8px}'
		. '.sb-kamp .sb-kamp-x{font-size:15px;line-height:1.6;color:#333;margin:0 0 12px}'
		. '.sb-kamp .sb-kamp-r{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px}'
		. '.sb-kamp .sb-kamp-k{font-size:13px;color:#555}.sb-kamp .sb-kamp-k code{display:inline-block;font-family:ui-monospace,Menlo,monospace;font-size:15px;font-weight:700;letter-spacing:.08em;color:#1a2a1a;background:#fff;border:1.5px dashed #d4621a;border-radius:8px;padding:3px 10px;margin-left:4px}'
		. '.sb-kamp a.sb-kamp-b{display:inline-block;background:#d4621a;color:#fff;font-weight:700;font-size:15px;text-decoration:none;border-radius:10px;padding:10px 16px;line-height:1.3;max-width:100%;box-sizing:border-box}'
		. '.sb-kamp a.sb-kamp-b:hover{background:#b9531a;color:#fff}';
	$naeste = wp_next_scheduled( 'sb_kampagne_udloeb', array( sanitize_key( $a['id'] ) ) );
	return '<style>' . $css . '</style><div class="sb-kamp" data-sb-kampagne="' . esc_attr( sanitize_key( $a['id'] ) ) . '">'
		. '<p class="sb-kamp-l">Annoncelink</p>'
		. '<p class="sb-kamp-t"><strong>' . esc_html( $k['overskrift'] ) . '</strong></p>'
		. '<p class="sb-kamp-x">' . esc_html( $k['tekst'] ) . '</p>'
		. '<div class="sb-kamp-r"><span class="sb-kamp-k">Kode:<code>' . esc_html( $k['kode'] ) . '</code></span>'
		. '<a class="sb-kamp-b" href="' . esc_url( html_entity_decode( $a['url'] ) ) . '" target="_blank" rel="sponsored noopener" data-sb-butik="' . esc_attr( $k['butik'] )
		. '" data-sb-spil="' . esc_attr( sanitize_key( $a['id'] ) ) . '" data-sb-placering="kampagne">' . esc_html( $k['knap'] ) . '</a></div></div>'
		. ( $naeste ? '<!-- sb_kampagne udloeb planlagt ' . esc_html( gmdate( 'c', $naeste ) ) . ' -->' : '' );
} );

/** Butikker fra aktive kampagnebokse i et stykke indhold (til [sb_annonce]). */
function sb_kampagne_butikker( $indhold ) {
	$ud = array();
	if ( preg_match_all( '/\[sb_kampagne\b([^\]]*)\]/', (string) $indhold, $mm ) ) {
		foreach ( $mm[1] as $raw ) {
			$a = shortcode_parse_atts( $raw );
			$a = is_array( $a ) ? $a : array();
			$k = sb_kampagne_aktiv( sanitize_key( $a['id'] ?? '' ), html_entity_decode( $a['url'] ?? '' ) );
			if ( $k ) {
				$ud[] = $k['butik'];
			}
		}
	}
	return array_values( array_unique( $ud ) );
}

/* Engangs-cron et minut efter sluttid: purge sidecachen, så boksen ikke hænger i en cachet side. */
add_action( 'init', function () {
	foreach ( sb_kampagner() as $id => $k ) {
		$ts = sb_kampagne_slut_ts( $k ) + 60;
		if ( $ts > time() && ! wp_next_scheduled( 'sb_kampagne_udloeb', array( $id ) ) ) {
			wp_schedule_single_event( $ts, 'sb_kampagne_udloeb', array( $id ) );
		}
	}
	// Jollyroom-feedet må ikke ligge på sitet (programmets vilkår); fjern en tidligere gemt kopi én gang.
	if ( ! get_option( 'sb_feeds_jollyroom_fjernet' ) ) {
		$f = sb_feeds_dir()['path'] . '/jollyroom.json';
		if ( file_exists( $f ) ) {
			wp_delete_file( $f );
		}
		update_option( 'sb_feeds_jollyroom_fjernet', gmdate( 'c' ), false );
	}
} );

add_action( 'sb_kampagne_udloeb', function ( $id ) {
	$gjort = array();
	if ( has_action( 'litespeed_purge_all' ) ) {
		do_action( 'litespeed_purge_all' );
		$gjort[] = 'litespeed';
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
		$gjort[] = 'w3tc';
	}
	update_option( 'sb_kampagne_udloeb_' . sanitize_key( $id ), gmdate( 'c' ) . ' ' . ( $gjort ? implode( ',', $gjort ) : 'ingen cache aktiv' ), false );
} );


// hreflang DK/NO/SE (11/12 2026). Tabellen ligger i option sb_hreflang og sættes via POST /sb/v1/hreflang (kun administrator).
// Hver gruppe: {"da": url, "nb": url, "sv": url} (mindst to). x-default = da, hvis gruppen har en dansk side.
add_action( 'rest_api_init', function () {
	$adgang = function () {
		return current_user_can( 'manage_options' );
	};
	register_rest_route( 'sb/v1', '/hreflang', array(
		array(
			'methods'             => 'GET',
			'permission_callback' => $adgang,
			'callback'            => function () {
				return array( 'grupper' => get_option( 'sb_hreflang', array() ) );
			},
		),
		array(
			'methods'             => 'POST',
			'permission_callback' => $adgang,
			'callback'            => function ( $req ) {
				$data = $req->get_json_params();
				if ( ! isset( $data['grupper'] ) || ! is_array( $data['grupper'] ) ) {
					return new WP_Error( 'sb_hreflang', 'grupper mangler', array( 'status' => 400 ) );
				}
				$ren = array();
				foreach ( $data['grupper'] as $g ) {
					if ( ! is_array( $g ) ) {
						continue;
					}
					$ny = array();
					foreach ( array( 'da', 'nb', 'sv' ) as $sprog ) {
						if ( ! empty( $g[ $sprog ] ) && is_string( $g[ $sprog ] ) ) {
							$ny[ $sprog ] = esc_url_raw( $g[ $sprog ] );
						}
					}
					if ( count( $ny ) >= 2 ) {
						$ren[] = $ny;
					}
				}
				update_option( 'sb_hreflang', $ren, true );
				return array( 'antal' => count( $ren ) );
			},
		),
	) );
} );

add_action( 'wp_head', function () {
	if ( is_front_page() ) {
		$url = home_url( '/' );
	} elseif ( is_singular() ) {
		$url = get_permalink();
	} else {
		return;
	}
	foreach ( (array) get_option( 'sb_hreflang', array() ) as $g ) {
		if ( ! is_array( $g ) || ! in_array( $url, $g, true ) ) {
			continue;
		}
		foreach ( $g as $sprog => $u ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( $sprog ), esc_url( $u ) );
		}
		if ( ! empty( $g['da'] ) ) {
			printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( $g['da'] ) );
		}
		break;
	}
}, 5 );
