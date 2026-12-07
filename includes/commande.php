<?php
/**
 * Passage de commande et affichage du retrait (récap, e-mails, compte client, admin).
 * Métas de commande : `_pickupslot_date` (Y-m-d) et `_pickupslot_location` (nom du lieu).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* =========================================================================
 * Passage de commande
 * ========================================================================= */

add_action( 'woocommerce_before_order_notes', function () {
	$r          = pickupslot_reglages();
	$lieux      = pickupslot_noms_lieux( $r );
	$par_lieu   = pickupslot_dates_par_lieu( $r );
	$plusieurs  = count( $lieux ) > 1;
	$lieu_choisi = $plusieurs ? (string) WC()->checkout()->get_value( 'pickupslot_lieu' ) : $lieux[0];
	if ( ! isset( $par_lieu[ $lieu_choisi ] ) ) {
		$lieu_choisi = '';
	}

	echo '<div id="pickupslot-retrait" class="pickupslot-retrait" data-dates="' . esc_attr( wp_json_encode( $par_lieu ) ) . '"><h3>Retrait de commande</h3>';

	if ( ! array_filter( $par_lieu ) ) {
		echo '<p class="woocommerce-info">Aucun créneau de retrait n\'est disponible pour le moment. Merci de réessayer plus tard.</p></div>';
		return;
	}

	if ( $plusieurs ) {
		woocommerce_form_field( 'pickupslot_lieu', array(
			'type'     => 'select',
			'label'    => 'Lieu de retrait',
			'required' => true,
			'options'  => array( '' => 'Choisissez un lieu' ) + array_combine( $lieux, $lieux ),
		), $lieu_choisi );
	} else {
		$l = $r['lieux'][0];
		echo '<p class="form-row form-row-wide pickupslot-lieu-unique"><label>Lieu de retrait</label><strong>' . esc_html( $l['nom'] ) . '</strong>';
		if ( $l['adresse'] ) {
			echo '<br>' . nl2br( esc_html( $l['adresse'] ) );
		}
		if ( pickupslot_itineraire( $l ) ) {
			echo '<br><a href="' . esc_url( pickupslot_itineraire( $l ) ) . '" target="_blank" rel="noopener">Itinéraire</a>';
		}
		echo '</p>';
	}

	// Les jours dépendent du lieu : sans lieu choisi, la liste attend le choix du lieu.
	$options = array( '' => $lieu_choisi ? 'Choisissez un jour' : 'Choisissez d\'abord un lieu' );
	foreach ( $lieu_choisi ? $par_lieu[ $lieu_choisi ] : array() as $d ) {
		$options[ $d[0] ] = $d[1];
	}
	woocommerce_form_field( 'pickupslot_date', array(
		'type'     => 'select',
		'label'    => 'Jour de retrait',
		'required' => true,
		'options'  => $options,
	), WC()->checkout()->get_value( 'pickupslot_date' ) );

	if ( $plusieurs ) {
		// Recalcule la liste des jours quand le lieu change (jours d'ouverture propres à chaque lieu).
		?>
		<script>
		( function () {
			var bloc = document.getElementById( 'pickupslot-retrait' );
			var lieu = document.getElementById( 'pickupslot_lieu' );
			var jour = document.getElementById( 'pickupslot_date' );
			if ( ! bloc || ! lieu || ! jour ) {
				return;
			}
			var dates = JSON.parse( bloc.getAttribute( 'data-dates' ) || '{}' );
			function majJours() {
				var avant = jour.value;
				var liste = dates[ lieu.value ] || [];
				jour.options.length = 0;
				jour.add( new Option( lieu.value ? 'Choisissez un jour' : 'Choisissez d\'abord un lieu', '' ) );
				liste.forEach( function ( d ) {
					jour.add( new Option( d[1], d[0] ) );
				} );
				jour.value = liste.some( function ( d ) { return d[0] === avant; } ) ? avant : '';
				if ( window.jQuery ) {
					window.jQuery( jour ).trigger( 'change' );
				}
			}
			if ( window.jQuery ) {
				window.jQuery( lieu ).on( 'change', majJours );
			} else {
				lieu.addEventListener( 'change', majJours );
			}
		} )();
		</script>
		<?php
	}

	echo '</div>';
} );

/**
 * Erreurs de retrait pour un lieu et un jour saisis (vide = aucune erreur).
 *
 * @param string $lieu Nom du lieu (ignoré s'il n'y a qu'un lieu).
 * @param string $date Jour au format Y-m-d.
 * @param bool   $vides Signaler aussi les champs vides (sinon WooCommerce s'en charge : champs déclarés obligatoires).
 * @return string[]
 */
function pickupslot_erreurs_retrait( $lieu, $date, $vides = true ) {
	$erreurs = array();
	$lieux   = pickupslot_noms_lieux();
	if ( count( $lieux ) > 1 ) {
		if ( '' === $lieu && ! $vides ) {
			return array();
		}
		if ( ! in_array( $lieu, $lieux, true ) ) {
			return array( '<strong>Lieu de retrait</strong> : merci de choisir un lieu dans la liste.' );
		}
	} else {
		$lieu = $lieux[0];
	}
	if ( '' === $date && ! $vides ) {
		return array();
	}
	if ( ! in_array( $date, pickupslot_dates( null, null, $lieu ), true ) ) {
		$erreurs[] = '<strong>Jour de retrait</strong> : merci de choisir un jour où ce lieu est ouvert.';
	}
	return $erreurs;
}

add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	$lieu = isset( $_POST['pickupslot_lieu'] ) ? sanitize_text_field( wp_unslash( $_POST['pickupslot_lieu'] ) ) : '';
	$date = isset( $_POST['pickupslot_date'] ) ? sanitize_text_field( wp_unslash( $_POST['pickupslot_date'] ) ) : '';
	// Champ vide : WooCommerce affiche déjà « … est un champ obligatoire » (champs déclarés plus bas).
	foreach ( pickupslot_erreurs_retrait( $lieu, $date, false ) as $i => $message ) {
		$errors->add( 'pickupslot_' . $i, $message );
	}
}, 10, 2 );

/* =========================================================================
 * Paiement express (Apple Pay, Google Pay, Link…) et Store API
 *
 * Les boutons express créent la commande par la Store API, sans envoyer le formulaire.
 * Stripe reprend les champs du formulaire à condition qu'ils soient déclarés à WooCommerce :
 * on les déclare dans un groupe « pickupslot », que les gabarits n'affichent pas
 * (l'affichage reste celui de woocommerce_before_order_notes ci-dessus).
 * ========================================================================= */

add_filter( 'woocommerce_checkout_fields', function ( $champs ) {
	if ( count( pickupslot_noms_lieux() ) > 1 ) {
		$champs['pickupslot']['pickupslot_lieu'] = array(
			'type'     => 'text',
			'label'    => 'Lieu de retrait',
			'required' => true,
		);
	}
	$champs['pickupslot']['pickupslot_date'] = array(
		'type'     => 'text',
		'label'    => 'Jour de retrait',
		'required' => true,
	);
	return $champs;
}, 20 );

/** Passage de commande en blocs : non pris en charge, on n'y bloque rien. */
function pickupslot_commande_en_blocs() {
	if ( is_callable( array( '\Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils', 'is_checkout_block_default' ) ) ) {
		return \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::is_checkout_block_default();
	}
	return has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) );
}

/**
 * Toute commande créée par la Store API (paiement express) doit avoir un lieu et un jour valides :
 * sinon elle est refusée avant le paiement. Lieu et jour viennent des données du formulaire
 * transmises par Stripe (extension « wc-stripe/express-checkout »).
 */
add_action( 'woocommerce_store_api_checkout_update_order_from_request', function ( $order, $request ) {
	if ( pickupslot_commande_en_blocs() ) {
		return;
	}
	$extensions = (array) $request->get_param( 'extensions' );
	$json       = $extensions['wc-stripe/express-checkout']['custom_checkout_data'] ?? '';
	$donnees    = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : array();
	$donnees    = is_array( $donnees ) ? $donnees : array();

	$lieu = sanitize_text_field( (string) ( $donnees['pickupslot_lieu'] ?? '' ) );
	$date = sanitize_text_field( (string) ( $donnees['pickupslot_date'] ?? '' ) );

	$erreurs = '' === $date
		? array( 'Choisissez votre lieu et votre jour de retrait sur la page de commande avant de payer.' )
		: pickupslot_erreurs_retrait( $lieu, $date );
	if ( $erreurs ) {
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
			'pickupslot_retrait',
			wp_strip_all_tags( implode( "\n", $erreurs ) ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			400,
			$donnees ? array() : array( 'link_to_checkout' => true ) // Depuis le panier : Stripe propose un lien vers la page de commande.
		);
	}

	$lieux = pickupslot_noms_lieux();
	$order->update_meta_data( '_pickupslot_date', $date );
	$order->update_meta_data( '_pickupslot_location', count( $lieux ) > 1 ? $lieu : $lieux[0] );
	// Stripe recopie aussi les champs bruts : on ne garde que nos métas.
	$order->delete_meta_data( 'pickupslot_date' );
	$order->delete_meta_data( 'pickupslot_lieu' );
}, 20, 2 );

/**
 * Page de commande : les boutons express restent inactifs tant que le lieu et le jour
 * ne sont pas choisis (un clic amène au bloc « Retrait de commande »).
 */
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
		return;
	}
	?>
	<style>
	.pickupslot-express-attente { position: relative; }
	.pickupslot-express-attente > :not(.pickupslot-express-voile):not(.pickupslot-express-info) { opacity: .4; pointer-events: none; }
	.pickupslot-express-voile { position: absolute; inset: 0; z-index: 5; cursor: pointer; }
	.pickupslot-express-info { margin: .5em 0 0; text-align: center; font-size: .9em; }
	</style>
	<script>
	( function () {
		var selecteur = '#wc-stripe-express-checkout-element';
		function champ( nom ) {
			return document.querySelector( 'form[name="checkout"] [name="' + nom + '"]' );
		}
		function choisi() {
			var jour = champ( 'pickupslot_date' );
			var lieu = champ( 'pickupslot_lieu' );
			return !! ( jour && jour.value && ( ! lieu || lieu.value ) );
		}
		function maj() {
			var bloc = document.querySelector( selecteur );
			if ( ! bloc ) {
				return;
			}
			var cadre = bloc.parentNode.classList.contains( 'pickupslot-express-cadre' ) ? bloc.parentNode : null;
			if ( ! cadre ) {
				cadre = document.createElement( 'div' );
				cadre.className = 'pickupslot-express-cadre';
				bloc.parentNode.insertBefore( cadre, bloc );
				cadre.appendChild( bloc );
				var voile = document.createElement( 'div' );
				voile.className = 'pickupslot-express-voile';
				voile.setAttribute( 'role', 'button' );
				voile.setAttribute( 'aria-label', 'Choisissez d\'abord votre lieu et votre jour de retrait' );
				voile.addEventListener( 'click', function () {
					var retrait = document.getElementById( 'pickupslot-retrait' );
					if ( retrait ) {
						retrait.scrollIntoView( { behavior: 'smooth', block: 'center' } );
						var vide = [ champ( 'pickupslot_lieu' ), champ( 'pickupslot_date' ) ].filter( function ( c ) { return c && ! c.value; } )[ 0 ];
						if ( vide ) {
							setTimeout( function () { vide.focus(); }, 400 );
						}
					}
				} );
				cadre.appendChild( voile );
				var info = document.createElement( 'p' );
				info.className = 'pickupslot-express-info';
				info.textContent = 'Choisissez d\'abord votre lieu et votre jour de retrait pour payer en un clic.';
				cadre.appendChild( info );
			}
			// Aucun bouton affiché (navigateur sans portefeuille) : pas de message.
			var attente = ! choisi();
			var visible = bloc.offsetHeight > 0;
			cadre.classList.toggle( 'pickupslot-express-attente', attente );
			cadre.querySelector( '.pickupslot-express-voile' ).style.display = attente && visible ? '' : 'none';
			cadre.querySelector( '.pickupslot-express-info' ).style.display = attente && visible ? '' : 'none';
			if ( ! bloc.pickupslotObserve && window.MutationObserver ) {
				bloc.pickupslotObserve = true;
				new MutationObserver( function () { setTimeout( maj, 50 ); } ).observe( bloc, { attributes: true, childList: true, subtree: true } );
			}
		}
		document.addEventListener( 'change', function ( e ) {
			if ( e.target && /^pickupslot_/.test( e.target.name || '' ) ) {
				maj();
			}
		} );
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'updated_checkout', maj );
			window.jQuery( document ).on( 'change', '[name^="pickupslot_"]', maj );
		}
		document.addEventListener( 'DOMContentLoaded', maj );
		window.addEventListener( 'load', maj );
	} )();
	</script>
	<?php
}, 50 );

add_action( 'woocommerce_checkout_create_order', function ( $order ) {
	if ( empty( $_POST['pickupslot_date'] ) ) {
		return;
	}
	$lieux = pickupslot_noms_lieux();
	$date  = sanitize_text_field( wp_unslash( $_POST['pickupslot_date'] ) );
	$lieu  = count( $lieux ) > 1 && isset( $_POST['pickupslot_lieu'] ) ? sanitize_text_field( wp_unslash( $_POST['pickupslot_lieu'] ) ) : $lieux[0];

	$order->update_meta_data( '_pickupslot_date', $date );
	$order->update_meta_data( '_pickupslot_location', $lieu );
} );

/* =========================================================================
 * Affichage : e-mails, page de confirmation, compte client, admin
 * ========================================================================= */

add_filter( 'woocommerce_get_order_item_totals', function ( $lignes, $order ) {
	$date = pickupslot_meta( $order, 'date' );
	if ( $date ) {
		$lignes['pickupslot_date'] = array(
			'label' => 'Jour de retrait',
			'value' => esc_html( wp_date( 'd.m.Y', strtotime( $date . ' 12:00:00' ) ) ),
		);
	}
	$lieu = pickupslot_meta( $order, 'location' );
	if ( $lieu ) {
		$lignes['pickupslot_location'] = array(
			'label' => 'Lieu de retrait',
			'value' => esc_html( $lieu ),
		);
	}
	return $lignes;
}, 10, 2 );

add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $order ) {
	$date = pickupslot_meta( $order, 'date' );
	$lieu = pickupslot_meta( $order, 'location' );
	if ( ! $date && ! $lieu ) {
		return;
	}
	?>
	<div class="pickupslot-admin" style="clear:both;padding-top:12px">
		<h3>Retrait</h3>
		<p>
			<strong><?php echo $date ? esc_html( pickupslot_libelle_long( $date ) . wp_date( ' Y', strtotime( $date . ' 12:00:00' ) ) ) : '—'; ?></strong><br>
			<?php echo esc_html( $lieu ); ?>
		</p>
		<p class="form-field form-field-wide">
			<label for="pickupslot_admin_date">Changer le jour de retrait</label>
			<input type="date" id="pickupslot_admin_date" name="pickupslot_admin_date" value="<?php echo esc_attr( $date ); ?>">
		</p>
	</div>
	<?php
} );

add_action( 'woocommerce_process_shop_order_meta', function ( $order_id ) {
	if ( empty( $_POST['pickupslot_admin_date'] ) ) {
		return;
	}
	$date  = sanitize_text_field( wp_unslash( $_POST['pickupslot_admin_date'] ) );
	$order = wc_get_order( $order_id );
	if ( ! $order || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date === pickupslot_meta( $order, 'date' ) ) {
		return;
	}
	$order->update_meta_data( '_pickupslot_date', $date );
	// Ancienne commande : le lieu passe aussi sous la nouvelle clé (l'ancienne méta reste en place).
	if ( '' === (string) $order->get_meta( '_pickupslot_location' ) && pickupslot_meta( $order, 'location' ) ) {
		$order->update_meta_data( '_pickupslot_location', pickupslot_meta( $order, 'location' ) );
	}
	$order->save();
}, 50 );

// Colonne « Retrait » dans la liste des commandes (HPOS et ancien stockage).
foreach ( array( 'manage_woocommerce_page_wc-orders_columns', 'manage_edit-shop_order_columns' ) as $pickupslot_hook ) {
	add_filter( $pickupslot_hook, function ( $colonnes ) {
		$res = array();
		foreach ( $colonnes as $cle => $libelle ) {
			$res[ $cle ] = $libelle;
			if ( 'order_status' === $cle ) {
				$res['pickupslot'] = 'Retrait';
			}
		}
		return isset( $res['pickupslot'] ) ? $res : $colonnes + array( 'pickupslot' => 'Retrait' );
	} );
}
foreach ( array( 'manage_woocommerce_page_wc-orders_custom_column', 'manage_shop_order_posts_custom_column' ) as $pickupslot_hook ) {
	add_action( $pickupslot_hook, function ( $colonne, $order ) {
		if ( 'pickupslot' !== $colonne ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		$date  = $order ? pickupslot_meta( $order, 'date' ) : '';
		echo $date ? esc_html( wp_date( 'D j M', strtotime( $date . ' 12:00:00' ) ) ) : '—';
	}, 10, 2 );
}

/* =========================================================================
 * Encart « Retrait de votre commande » : e-mails WooCommerce et page de confirmation.
 * Sans style propre : il reprend la charte des e-mails WooCommerce (titres, couleurs, liens).
 * ========================================================================= */

/**
 * @param WC_Order $order
 * @param bool     $texte Version texte brut (e-mails en texte seul).
 */
function pickupslot_encart( $order, $texte = false ) {
	$date = pickupslot_meta( $order, 'date' );
	$nom  = pickupslot_meta( $order, 'location' );
	if ( ! $date && ! $nom ) {
		return '';
	}
	$r     = pickupslot_reglages();
	$lieu  = $nom ? pickupslot_lieu( $nom, $r ) : null;
	$jour  = $date ? pickupslot_libelle_long( $date ) . wp_date( ' Y', strtotime( $date . ' 12:00:00' ) ) : '';
	$lien  = $lieu ? pickupslot_itineraire( $lieu ) : '';
	$horaires = $lieu ? pickupslot_horaires_lignes( $lieu['horaires'] ) : array();
	$titre = apply_filters( 'pickupslot_titre_encart', 'Retrait de votre commande' );

	if ( $texte ) {
		$lignes = array( mb_strtoupper( $titre ) );
		if ( $jour ) {
			$lignes[] = 'Jour : ' . $jour;
		}
		if ( $nom ) {
			$lignes[] = 'Lieu : ' . $nom;
		}
		if ( $lieu && $lieu['adresse'] ) {
			$lignes[] = $lieu['adresse'];
		}
		if ( $lien ) {
			$lignes[] = 'Itinéraire : ' . $lien;
		}
		if ( $horaires ) {
			$lignes[] = "Horaires d'ouverture :\n" . implode( "\n", $horaires );
		}
		if ( $r['consigne'] ) {
			$lignes[] = $r['consigne'];
		}
		return "\n" . implode( "\n", $lignes ) . "\n\n";
	}

	$html = '<section class="pickupslot-encart" style="margin-bottom:40px">';
	$html .= '<h2>' . esc_html( $titre ) . '</h2>';
	if ( $jour ) {
		$html .= '<p><strong>' . esc_html( $jour ) . '</strong></p>';
	}
	if ( $nom ) {
		$html .= '<p><strong>' . esc_html( $nom ) . '</strong>';
		if ( $lieu && $lieu['adresse'] ) {
			$html .= '<br>' . nl2br( esc_html( $lieu['adresse'] ) );
		}
		if ( $lien ) {
			$html .= '<br><a href="' . esc_url( $lien ) . '" target="_blank" rel="noopener">Itinéraire</a>';
		}
		$html .= '</p>';
	}
	if ( $horaires ) {
		$html .= '<p>Horaires d\'ouverture :<br>' . implode( '<br>', array_map( 'esc_html', $horaires ) ) . '</p>';
	}
	if ( $r['consigne'] ) {
		$html .= '<p>' . nl2br( esc_html( $r['consigne'] ) ) . '</p>';
	}
	return $html . '</section>';
}

add_action( 'woocommerce_email_after_order_table', function ( $order, $sent_to_admin, $plain_text ) {
	if ( $order instanceof WC_Order ) {
		echo pickupslot_encart( $order, (bool) $plain_text ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans pickupslot_encart()
	}
}, 15, 3 );

// Page de confirmation et détail de la commande dans le compte client.
add_action( 'woocommerce_order_details_after_order_table', function ( $order ) {
	if ( $order instanceof WC_Order ) {
		echo pickupslot_encart( $order ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans pickupslot_encart()
	}
} );
