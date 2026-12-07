# Inventaire vérifié et sources

Inspection du 7 décembre 2026, sur WordPress 7.1.5. Les versions des extensions
figurent dans `setup/versions-production.json`. Les nombres peuvent évoluer tant
que WordPress reste ouvert aux écritures ; un export définitif doit avoir son
propre manifeste et son horodatage cohérent.

## Données métier

| Ensemble | Volume relevé | Source et dépendances à conserver |
|---|---:|---|
| Œuvres | 25 publiées | `wp_posts` type `product`, `wp_postmeta`, taxonomies, pièces jointes |
| Prestations affichées | 3 publiées | Même type ; `_service_type=cultural_service` |
| Ancien type `artwork` | 0 | Déclaré dans le code ; le conserver dans le contrat d'import |
| Images et documents attachés | 27 | `attachment`, `_wp_attached_file`, métadonnées, uploads |
| Pages | 23 publiées + 18 brouillons | HTML brut, styles intégrés, shortcodes, statut, langue, URL |
| Articles | 0 | Types `post`, catégories et tags existent ; ne pas créer d'articles fictifs |
| Menus | 10 entrées | `nav_menu_item`, métadonnées, deux taxonomies de menus |
| Suggestions | 0 | Type `djs_suggestion`, notes, zone, URL, images, état |
| Apports | 1 | `djs_apport`, cible, statut, `_apport_fichiers` |
| Messages | 3 376, puis 3 379 | `djs_message`, corps, `_msg_*`, statut lu ; tri nécessaire |
| Comptes WordPress | 2 | Rôles et propriété des contenus ; ne pas copier les sessions |
| Révisions | 77 | Archive historique ; conversion ciblée si utile |
| Commandes HPOS et lignes | 0 | Tables `wp_wc_orders*`, `woocommerce_order_items`, métadonnées, commentaires |
| Amelia | 5 services, 2 catégories, 1 profil | 5 jours/périodes ; 0 rendez-vous, réservation client ou paiement |

Les 5 services Amelia ne correspondent pas automatiquement aux 3 prestations
publiques. Prévoir une table de correspondance explicite ; ne pas les fusionner
par titre. Les 3379 messages ne sont pas 3379 demandes commerciales validées.

Le catalogue a 28 produits marqués `available` et `instock`. Ce constat ne permet
pas d'inventer une quantité : récupérer `_manage_stock`, `_stock`, `_sold_individually`,
les reliquats et les indicateurs d'exposition séparément. La table de lookup produit
WooCommerce ne contient que 3 lignes : elle n'est pas la source de vérité pour
l'import des 28 produits. Ne pas reconstruire le catalogue depuis ce cache.

## Où chercher

- Œuvres : `_artwork_height`, `_artwork_width`, `_artwork_depth`, `_artwork_year`,
  `_artwork_certificate`, `_artwork_gallery`, `_artwork_status`, `_exhibition_only`,
  image principale, prix courant/régulier, description et extrait.
- Classement : `product_cat`, `technique`, `format_oeuvre`, `theme_oeuvre`, ordre des
  relations et métadonnées des termes. Les prix deviennent des décimaux, jamais
  des nombres flottants binaires.
- Médias : `_wp_attachment_metadata` contient tailles et éventuel `original_image`.
  Le fichier principal WordPress peut déjà être une version réduite. Vérifier
  aussi l'original indiqué par ces métadonnées et les URL intégrées aux pages/CSS.
- Langues : Polylang utilise les taxonomies `language`, `term_language`,
  `post_translations`, des descriptions sérialisées et ses options. Exporter via
  ses API les liens de traduction et `get_permalink`, pas seulement `post_name`.
- SEO : métadonnées `rank_math_*`, réglages Rank Math et redirections existantes.
  Importer title/description/canonical/robots/social sans appliquer une valeur
  par défaut par-dessus une valeur existante.
- Textes édités : options `djs_textes_theme`, `djs_journal_textes`, références
  `p15-7`, `titre:15`, `menu:401`, `extrait:442`, `theme:...`.
- Suggestions : `_djs_zone_id`, `_djs_type`, `_djs_current`, `_djs_note`,
  `_djs_page_url`, `_djs_attachment`, `_djs_attachments` ; vérifier l'état réel du
  type de contenu avant de lui attribuer un workflow V2.
- Apports : `_apport_cible`, `_apport_fichiers`, `_apport_statut`, auteur et contenu.
  Messages : `_msg_nom`, `_msg_email`, `_msg_type`, `_msg_lu` et contenu HTML.
- Commandes : HPOS est prioritaire ; vérifier également les anciens types
  `shop_order`/`shop_order_refund`. Préserver numéros affichés, montants, taxes,
  remises, devise, adresses, dates GMT, lignes, notes, remboursements et références
  de paiement. Les tables analytiques `wc_order_stats` ne suffisent pas.
- Amelia : schémas inspectés des services, profils, périodes, rendez-vous,
  réservations clients, paiements et liens. Réexporter le schéma au moment du gel :
  il dépend de la version de l'extension.

## Fonctionnalités et composants réutilisables

| Fonction | Source actuelle | Traitement V2 |
|---|---|---|
| Palette, espaces, polices locales | `setup/kadence-child/style.css`, `assets/fonts/` | Réutiliser variables, fichiers et licences ; découper les sélecteurs WordPress |
| Mosaïque et fondu | `assets/galerie-mosaique.js`, fin de `style.css` | Reproduire proportions, ordre clavier, fondu et mouvement réduit en composant |
| Fiche œuvre/prestation | `woocommerce/single-product.php` | Reproduire structure et logique à partir de données typées |
| Textes des pages | Base WordPress, parfois bloc HTML unique | Extraire vers blocs stables ; conserver le brut pour comparaison |
| Administration métier | `admin-simplify.php`, `client-*.php` | Interface React avec mêmes tâches simples et permissions serveur |
| Édition texte/image | `djilali-suggestions/inc/textes.php`, `images.php` | Convertir références fragiles vers identifiants de blocs stables |
| Demandes et documents | `djilali-suggestions.php`, `inc/apports.php` | Files privées, cibles et historique ; aucune diffusion publique automatique |
| Formulaires et SMTP | `djilali-stripe-checkout`, `inc/securite-formulaires.php` | Validation Django, quotas, honeypot, TLS, rétention, envoi après validation |
| Stripe Checkout | Extension personnalisée + passerelle tierce | Métier Django, webhook signé/idempotent, stock transactionnel ; désactivé au départ |
| Réservation | Amelia | Reprendre les données ; développer seulement le workflow effectivement retenu |
| Sauvegardes et accès | Scripts AES-GCM, Nginx, SSH | Conserver V1 ; créer sauvegarde PostgreSQL et fichiers indépendante pour V2 |
| Design Lab | `design-lab/atelier.js`, `guide.js` | Réutiliser concepts, fiches et exercices ; remplacer CSS arbitraire par schémas de composants |

Ne pas porter les tables de cache, transients, sessions, index calculés ou journaux
Wordfence comme modèles métier. Les conserver dans l'archive brute si nécessaires
à une investigation. Les 19 commentaires et leurs 13 métadonnées doivent être
classés (avis, note, autre) avant import : leur nombre seul ne décrit pas leur usage.
