# Travailler sur galerie-djilali-kadid.com

## Direction V2 — demande du 7 décembre 2026

La V2 est centrée uniquement sur la peinture. Ne jamais générer de texte éditorial,
de slogan ou de présentation pour le site : reprendre les textes de Djilali dans
l'ancienne version, sans les réécrire. Garder l'accueil très peu bavard, avec les
peintures grandes, en mosaïque serrée et large, sans numérotation. Les titres des
œuvres apparaissent au survol ou au focus clavier. Les prix restent invisibles.
Les libellés nécessaires à la navigation et à l'atelier ne sont pas de la rédaction
éditoriale. La V2 reste un aperçu privé tant qu'une bascule n'a pas été décidée.

Site WordPress + WooCommerce d'un peintre, Djilali Kadid. Il est **en production**,
visité, et son client s'en sert tous les jours depuis une interface simplifiée faite
sur mesure. Ce n'est pas un bac à sable : une erreur se voit en ligne dans la minute.

Ce document rassemble ce qu'on ne devine pas en lisant le code, et surtout les pièges
qui ont déjà cassé le site une fois.

---

## 1. La règle absolue

> **Le token du tunnel Cloudflare ne doit JAMAIS apparaître dans une conversation.**
> Il vit dans `docker/.env.prod` sur le serveur, sous `CLOUDFLARE_TUNNEL_TOKEN`.
> Pour le remplacer : l'utilisateur clique « copy » dans le dashboard Cloudflare, et
> on le transfère du presse-papier vers `.env.prod` via stdin SSH, sans jamais
> l'afficher ni le lire.

Même traitement pour les clés Stripe et les mots de passe de base.

---

## 2. Où tourne le site

| | |
|---|---|
| Serveur | Ubuntu, `192.168.1.44`, accès `ssh -i ~/.ssh/id_ed25519 pascuans@192.168.1.44` |
| Dépôt sur le serveur | `/home/pascuans/roadToDev/pascuans/site-wordpress-woocommerce` |
| Compose | `docker/docker-compose.prod.yml` + `docker/.env.prod` |
| Conteneurs | `djilali-kadid-wordpress-1`, `-db-1`, `-nginx-1` (127.0.0.1:8082), `-cloudflared-1` |
| Exposition | Tunnel Cloudflare dédié au projet. Aucun port ouvert dans UFW à part SSH. |

WordPress 7.x, WooCommerce avec HPOS (`wp_wc_orders`), thème Kadence + enfant,
Polylang (fr/en), Rank Math, Wordfence, WP Super Cache.

---

## 3. Déployer

**Le thème et les extensions vivent dans un volume Docker nommé, pas dans un bind mount.**
Éditer le dépôt ne change rien au site. Il faut copier dans le conteneur.

```bash
# 1. envoyer sur le serveur
scp -i ~/.ssh/id_ed25519 <fichier> pascuans@192.168.1.44:/tmp/

# 2. contrôler la syntaxe AVANT d'écraser quoi que ce soit
docker cp /tmp/<fichier> djilali-kadid-wordpress-1:/tmp/f.php
docker exec djilali-kadid-wordpress-1 php -l /tmp/f.php

# 3. sauvegarder, poser, remettre les droits
docker exec djilali-kadid-wordpress-1 bash -c "
  cp <cible> <cible>.avant-<ce-qu-on-change>
  cp /tmp/f.php <cible>
  chown www-data:www-data <cible> && chmod 644 <cible>"

# 4. vider le cache
docker exec -u www-data djilali-kadid-wordpress-1 wp cache flush --allow-root
```

Chemins dans le conteneur :

- thème enfant : `/var/www/html/wp-content/themes/kadence-child/`
- extensions : `/var/www/html/wp-content/plugins/djilali-suggestions/`

`docker compose up` n'est nécessaire que pour changer une image, un port ou une
variable d'environnement. Le déploiement courant ne redémarre rien et ne coupe pas
le site.

**Toujours laisser une sauvegarde `.avant-<quelque-chose>` à côté du fichier remplacé.**

---

## 4. Les pièges qui ont déjà coûté cher

### 4.1 `wp_update_post()` détruit les `<style>` des pages

Dès que l'utilisateur courant n'a pas `unfiltered_html` — et le client ne l'a pas —
`wp_update_post()` repasse **tout** le contenu du post dans `wp_filter_post_kses`.
Les pages de ce site sont du HTML écrit à la main avec des `<style>` en ligne : une
simple correction de titre a effacé la feuille de style de la page À propos, qui
s'est alors affichée en texte au milieu du contenu.

> Passer par `djs_enregistrer_post()` (`inc/textes.php`), qui met les filtres kses de
> côté le temps de l'écriture. C'est sûr parce que le fragment venant du client est
> déjà filtré en amont par `wp_kses()` avec une liste blanche stricte.

### 4.2 Ne jamais relire-réécrire le contenu d'une page avec DOMDocument

libxml ne connaît pas les balises HTML5. Mesuré sur ce site : un aller-retour
`loadHTML()` / `saveHTML()` perd **228 octets** sur la page Prestations et produit
cinq `Tag section invalid`.

> Pour modifier un morceau de page, repérer ses **bornes en octets** dans la chaîne
> brute et faire un `substr_replace()`. C'est ce que font `djs_scanner()` (textes) et
> `djs_emplacements_contenu()` (images). Le reste de la page reste identique au bit près.

### 4.3 Les pages ne sont pas des blocs Gutenberg

Accueil n'a aucun bloc. À propos et Prestations sont chacune **un seul bloc `core/html`**
contenant du HTML écrit à la main. Ne pas supposer qu'on peut manipuler `parse_blocks()`
pour atteindre un paragraphe.

### 4.4 Ajouter une page au mode client sans la déclarer

`admin-simplify.php` a un garde-fou sur `admin_init` qui renvoie le client vers son
tableau de bord pour toute page hors liste blanche. **Ajouter l'entrée dans
`$allowed_pages`** en même temps que le `add_submenu_page()`, sinon la page est
inerte sans aucun message d'erreur.

### 4.5 Les capacités du rôle client sont réappliquées à chaque `init`

`galerie_client_ensure_role()` repose les capacités sur chaque chargement. Modifier le
rôle en base ne sert à rien : la modification est écrasée au prochain hit. **Changer la
source**, dans `galerie_client_caps_revoquees()`.

### 4.6 `$wpdb` renvoie des chaînes

`in_array($post->ID, $ids, true)` avec des identifiants venant d'une requête SQL ne
matche jamais. Ça a failli faire supprimer 32 images utilisées. Caster les deux côtés.

### 4.7 Détection d'usage des médias

Elle compare le **chemin complet** (`2026/06/nom.ext`, tailles dérivées acceptées), pas
le nom de fichier en sous-chaîne. L'ancienne version considérait comme utilisée toute
image dont le nom est un mot courant, et ratait les images citées par URL en dur.

---

## 5. Carte du code

### Thème enfant — `setup/kadence-child/`

| Fichier | Rôle |
|---|---|
| `functions.php` | Point d'entrée, inclut les modules client, aides de gabarit |
| `admin-simplify.php` | Le mode client : rôle, capacités, liste blanche, tableau de bord, formulaires œuvre/article |
| `client-gestion.php` | Médias, commandes, messages reçus, demandes de modification |
| `client-textes.php` | Page « Les textes du site », navigation à deux volets |
| `client-apports.php` | Page « Ce que je veux ajouter » (dépôts de fichiers + notes) |
| `client-emplacements.php` | Bloc des emplacements de photo, en tête de « Mes photos » |
| `woocommerce/single-product.php` | Fiche œuvre et fiche prestation |

### Extension — `docker/plugins/djilali-suggestions/`

| Fichier | Rôle |
|---|---|
| `djilali-suggestions.php` | Enregistrement, mode édition front, routes REST des suggestions |
| `inc/textes.php` | Analyseur de texte par bornes, écriture, journal, annotation, routes REST |
| `inc/images.php` | Emplacements de photo des pages et des prestations |
| `inc/apports.php` | Dépôts du client (type de contenu `djs_apport`) |
| `assets/editeur.js` | Mode édition sur le site public |

`djilali-stripe-checkout` gère le paiement (Stripe Checkout Sessions, webhook
`/wp-json/djilali/v1/stripe-webhook`), le SMTP Brevo et l'enregistrement des messages
de contact.

### Le système de repères

Chaque texte ou image modifiable porte une référence stable. C'est la colonne
vertébrale du mode édition et des pages d'administration :

| Forme | Désigne | Écriture |
|---|---|---|
| `p15-7` | 7ᵉ unité de texte dans le contenu de la page 15 | `substr_replace` par bornes |
| `titre:15` | `post_title` | `djs_enregistrer_post` |
| `menu:401` | libellé d'une entrée de menu | `djs_enregistrer_post` |
| `extrait:442` | description courte d'un produit | `djs_enregistrer_post` |
| `theme:oeuvre_livraison` | phrase écrite dans un gabarit | option `djs_textes_theme` |
| `imgp:10:0` | 1ʳᵉ image citée dans le contenu de la page 10 | `substr_replace` par bornes |
| `vignette:331` | photo principale d'une prestation | `set_post_thumbnail` |

Chaque écriture vérifie une **empreinte** du contenu actuel et refuse si le texte a
bougé entre l'affichage et l'enregistrement.

---

## 6. Vérifier son travail

### Exécuter du PHP dans le contexte WordPress

```bash
scp -i ~/.ssh/id_ed25519 test.php pascuans@192.168.1.44:/tmp/
ssh -i ~/.ssh/id_ed25519 pascuans@192.168.1.44 \
  "docker cp /tmp/test.php djilali-kadid-wordpress-1:/tmp/ && \
   docker exec -u www-data djilali-kadid-wordpress-1 wp eval-file /tmp/test.php --allow-root"
```

### Ce que `wp eval-file` ne peut PAS tester

Trois choses ont donné des faux négatifs ; ne pas conclure trop vite :

- **`in_the_loop()` / `is_main_query()`** sont faux hors rendu réel. Les filtres de
  contenu ne se déclenchent pas.
- **`media_handle_upload()`** exige `is_uploaded_file()`. Impossible hors vraie
  requête HTTP multipart.
- **Les accroches posées par le navigateur** (`DJS.ancrages`) n'existent pas dans le
  HTML brut.

Pour ces cas, faire une vraie requête authentifiée : fabriquer les cookies avec
`wp_generate_auth_cookie()`, puis `curl -b`. **Le front se contente de
`LOGGED_IN_COOKIE` ; `wp-admin` exige en plus `AUTH_COOKIE` et `SECURE_AUTH_COOKIE`**,
sans quoi tout répond 302. Révoquer le jeton de session après le test.

### Après chaque déploiement

```bash
for u in / /a-propos/ /prestations/ /contact/ /galerie/ /product/aube-venitienne/; do
  curl -s -o /dev/null -w "%{http_code} $u\n" "https://galerie-djilali-kadid.com$u"
done
```

Et vérifier qu'**aucun `data-djs-ref` ne fuit** vers un visiteur anonyme : le balisage
du mode édition ne doit apparaître que pour un utilisateur connecté.

---

## 7. Conventions

- **Français partout**, y compris les noms de fonctions et de variables des modules
  récents (`djs_appliquer_texte`, `galerie_client_textes_page`).
- **Commentaires sans accents** dans le code PHP ; **textes affichés avec accents**.
  Attention : une valeur par défaut sans accents dans le code s'est retrouvée telle
  quelle sur le site public.
- Les commentaires expliquent **pourquoi**, pas quoi. Le code dit déjà ce qu'il fait.
- Le mode client est fait pour un homme d'environ 80 ans, peu à l'aise avec
  l'informatique : libellés explicites, aucune notion technique, confirmation avant
  toute suppression définitive.

---

## 8. Ne pas faire

- Écraser un fichier sans sauvegarde `.avant-*`.
- Déployer sans `php -l`.
- Supprimer un média sans vérifier son usage (trois images du site ont déjà disparu
  de cette façon ; deux restent introuvables).
- Toucher aux commandes WooCommerce : ce sont des ventes réelles.
- Modifier `docker-compose.prod.yml` ou `.env.prod` sans demander.
- Ajouter une extension. Le site a été compromis en juillet 2026 ; la surface est
  volontairement réduite.

---

## 9. État au 7 décembre 2026

Le dépôt local, GitHub et le dépôt serveur sont synchronisés sur `master`.
Le thème enfant et les deux extensions personnalisées sont identiques aux sources
locales contrôlées dans le conteneur de production. Le Design Lab reste local ;
son aperçu a été actualisé depuis les pages publiques le 7 décembre.

Les versions installées sont recensées dans `setup/versions-production.json`.
WordPress est en 7.1.5 ; les onze mises à jour d'extensions et la mise à jour de
Kadence ont été testées en copie isolée puis appliquées en production. Les
empreintes des commandes, prix et stocks sont identiques avant/après.

Les anciennes modifications non enregistrées du dépôt serveur ont été conservées
hors du web dans le dossier privé `djilali-synchro-20261207`, ainsi que dans un
stash local au serveur. Ne pas appliquer ce stash en bloc : le code correspondant
est déjà déployé et intégré dans GitHub.

Points encore à finaliser :

- Stripe reste en **mode test**. La passerelle est à jour ; cela ne signifie pas
  que les paiements commerciaux sont ouverts ou validés de bout en bout.
- Les coordonnées légales de l'hébergement et les conditions commerciales
  restent à compléter ; ne pas inventer de SIRET ou publier une adresse privée.
- Des images historiques sont manquantes ; une ressource manque encore lors de
  la capture locale. Ne pas supprimer de média sans vérifier son usage.
- Les pages en brouillon ne sont pas publiées automatiquement.
- La clé SSH historique reste à renouveler avec une voie de récupération.

Le compte rendu du 14 octobre dans `SECURITY-FINALISATION.md` reste un historique,
à lire avec cet état récent pour les versions et l'adresse du serveur.

## Mise en ligne V2 — 15 décembre 2026

La bascule publique a été explicitement demandée et effectuée. Next.js sert
l'accueil, la galerie, les fiches, la biographie, le contact et `/admin/`.
L'administration est une interface dédiée : peintures, photos du site et messages,
avec stockage Django. Le mot de passe historique est vérifié lors de la première
connexion puis haché dans Django ; les comptes avec double authentification
conservent provisoirement la vérification WordPress. Aucun mot de passe n'est publié.
WordPress conserve provisoirement les documents légaux, anciennes commandes,
archives et ce relais de connexion ; l'objectif explicite est son retrait complet.

Le Nginx historique est relié au réseau `djilali-v2_apercu` et relaie le nouveau
site. Après une recréation de ce conteneur, rétablir cette liaison réseau avant
la vérification publique. Ne pas modifier le compose de production implicitement.
Sauvegarde de la configuration précédente :
`docker/nginx/default.conf.avant-v2-20261215T143734Z` sur le serveur.
La copie dans le fichier monté doit préserver son inode (écriture en place).

Les 39 tests Django passent aussi sur PostgreSQL. Les 25 fiches et les routes
publiques ont été vérifiées. Le SMTP est joignable ; aucun nouveau message réel
n'a été envoyé pendant cette publication. La connexion avec le vrai compte reste
à essayer par le propriétaire, dont le mot de passe n'a pas été demandé.
La sauvegarde chiffrée inclut PostgreSQL, médias, import, sources et configuration
privée V2 ; son déchiffrement a été vérifié et sa copie Windows synchronisée.