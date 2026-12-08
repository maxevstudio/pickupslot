# Changelog

Format : [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), versions [SemVer](https://semver.org/lang/fr/).

## [Unreleased]

## [2.4.1] - 2026-12-08

- **Fermetures exceptionnelles** : une date choisie sans cliquer sur « Ajouter » était perdue à l'enregistrement (« Réglages enregistrés » affiché quand même). Elle est désormais ajoutée automatiquement au clic sur « Enregistrer » (signalé par Balicco).
- **Enregistrement jamais bloqué par le navigateur** : une date passée ou mal saisie dans les champs de fermeture, ou une heure incomplète dans les horaires (repliés, donc sans message visible), empêchait l'envoi du formulaire sans rien dire. Le formulaire n'est plus validé par le navigateur : le serveur ignore déjà les valeurs invalides.

## [2.4.0] - 2026-12-07

- **Paiement express (Apple Pay, Google Pay, Link) pris en charge** : ces boutons créent la commande par la Store API, sans envoyer le formulaire, et passaient donc sans jour ni lieu de retrait (vu sur Aurile le 2026-12-04). Le lieu et le jour sont désormais déclarés à WooCommerce comme champs obligatoires de la commande (groupe `pickupslot`, non affiché par les gabarits) : Stripe les lit dans le formulaire et les transmet avec le paiement express.
- **Garde Store API** : toute commande créée par la Store API sans lieu et jour valides est refusée avant le paiement (depuis le panier, Stripe propose alors un lien vers la page de commande). Lieu et jour sont enregistrés dans les métas habituelles ; les champs bruts recopiés par Stripe sont retirés. Rien n'est bloqué si le passage de commande en blocs est actif (non pris en charge).
- Page de commande : les boutons express restent grisés, avec « Choisissez d'abord votre lieu et votre jour de retrait pour payer en un clic », tant que le choix n'est pas fait ; un clic amène au bloc « Retrait de commande ».
- Formulaire classique : un champ vide donne le message natif de WooCommerce (« … est obligatoire »), sans doublon.

## [2.3.0] - 2026-12-01

- **Jours de retrait selon le lieu** : les horaires d'un lieu ne servent plus seulement à l'affichage. Un jour sans horaires = lieu fermé ce jour-là : il n'est pas proposé pour ce lieu. Le délai de préparation reste celui de la boutique ; le retrait tombe au premier jour où le lieu est ouvert (ex. commande le mardi, J+1, lieu fermé mardi et mercredi → jeudi). Un lieu sans aucun horaire suit les jours de retrait cochés, comme avant.
- Au passage de commande, la liste des jours se met à jour quand le client change de lieu (« Choisissez d'abord un lieu » tant qu'aucun lieu n'est choisi). La validation refuse un jour où le lieu choisi est fermé.

## [2.2.0] - 2026-11-30

- **Délais en jours ouvrés** (au choix dans le widget, « Délais comptés en ») : seuls les jours de retrait cochés comptent, hors fermetures exceptionnelles, et une commande passée un jour non coché part du jour coché suivant. Ex. du lundi au vendredi, 2 jours : vendredi → mardi, samedi et dimanche → mercredi. Par défaut, les sites existants restent en jours calendaires (comportement inchangé).
- Colonne **« Premier retrait »** dans le widget : pour chaque jour de commande, le premier jour proposé au client (ex. « Mercredi (J+2) »), recalculée en direct à chaque changement.

## [2.1.3] - 2026-11-26

- Correctif : la 2.1.2 demandait le manifeste avec l'en-tête « Accept: application/json », auquel github.com répond 404 au lieu de rediriger vers le fichier. Aucune nouvelle version n'était donc vue. Vérifié en local contre la vraie release : une 2.1.1 détecte puis installe la 2.1.2.

## [2.1.2] - 2026-11-26

- Les mises à jour ne passent plus par l'API GitHub : sur un hébergement mutualisé, l'adresse IP partagée épuise son quota de 60 appels par heure (403 constaté sur balicco.fr), et aucune mise à jour n'apparaissait. Chaque release porte désormais un manifeste `pickupslot.json`, lu sur github.com.
- Le lien « Activer / Désactiver les mises à jour auto » s'affiche toujours, même si le contrôle de version échoue.

## [2.1.1] - 2026-11-26

- Mises à jour alignées sur Onside : la nouvelle release apparaît dans le quart d'heure (cache 15 min, réponse injectée à chaque lecture de la liste des mises à jour, cache vidé par « Vérifier à nouveau »).
- Les mises à jour auto ne sont plus forcées : activées une seule fois à la première installation, puis le lien natif « Activer / Désactiver les mises à jour auto » de l'écran Extensions fait foi. Le filtre `pickupslot_auto_update` est retiré.

## [2.1.0] - 2026-11-26

- Chaque lieu de retrait a une **adresse** et des **horaires d'ouverture**, tous deux facultatifs. L'adresse donne un lien d'itinéraire Google Maps (l'ancien lien Google Maps reste utilisé tant qu'aucune adresse n'est saisie).
- Horaires **saisis jour par jour** (deux plages au plus, pour la pause de midi ; jour vide = fermé) et toujours **mis en forme pareil**, jours identiques consécutifs regroupés : « Du mardi au samedi : 8 h – 19 h 30 ».
- **Consigne de retrait** facultative (ex. « Munissez-vous de votre numéro de commande… »).
- **Encart « Retrait de votre commande »** dans les e-mails WooCommerce (HTML et texte seul) et sur la page de confirmation / le détail de commande du compte client : jour, lieu, adresse, itinéraire, horaires, consigne. Sans style propre : il reprend la charte des e-mails WooCommerce. Titre filtrable (`pickupslot_titre_encart`).
- Au passage de commande, un lieu unique affiche son adresse et le lien « Itinéraire ».

## [2.0.0] - 2026-11-26

Première version de l'extension (2.x pour la distinguer de l'essai React 1.0.x de juin 2026).

- Reprise à l'identique du MU-plugin `balicco-click-collect.php` du 2026-11-10 : widget du tableau de bord, champs jour et lieu au passage de commande, validation, affichage récap / e-mails / admin / colonne « Retrait », changement du jour dans l'admin.
- Plus aucune dépendance à CodeRockz : retrait de `bcc_actif()` et de l'écriture de `delivery_status`, `delivery_type`, `delivery_details_timestamp`.
- Préfixes propres : option `pickupslot`, métas `_pickupslot_date` / `_pickupslot_location`, champs `pickupslot_date` / `pickupslot_lieu`, filtre `pickupslot_capacite`.
- Reprise : lecture de repli de l'option `bcc_click_collect` (copiée à l'activation) et des métas `pickup_date` / `pickup_location`.
- Si l'ancien MU-plugin est encore chargé, seul le widget tourne (avec un avertissement), pour ne pas doubler les champs.
- Compatible HPOS ; déclarée incompatible avec le passage de commande en blocs.
- Mises à jour automatiques depuis les releases GitHub (`includes/maj.php`, même mécanisme que Page Lock Manager).
