# V2 — première tranche : données et backend privé

Cette branche ne remplace pas WordPress. Elle fournit Django/DRF, PostgreSQL,
l'import vérifié et **la galerie Next.js avec les fiches des œuvres**.
L'administration de Djilali, les autres pages et le studio restent à développer.

## Voir la galerie privée

Sur ce PC, double-cliquer sur `lancer-v2.bat` à la racine du dépôt. Il ouvre un
tunnel SSH puis **http://127.0.0.1:8797/galerie/**. Le serveur doit être accessible
sur le réseau local. Le lanceur réutilise un aperçu déjà connecté.

Sur le serveur, depuis le dossier V2 privé et avec sa configuration existante :

```bash
docker compose -f compose.yml -f compose.apercu.yml up -d --build api frontend
```

Le frontend seul possède un port **loopback** et un réseau de passerelle. Django et
PostgreSQL restent sur le réseau interne ; le frontend ne reçoit aucun secret de
la base ou du site WordPress. Aucun domaine ou tunnel Cloudflare n'est modifié.
L'aperçu porte `noindex` et un `robots.txt` fermé. Les liens Prestations, À propos
et Contact ouvrent le site actuel ; ces pages ne sont pas encore reconstruites.

La galerie FR reprend les 25 œuvres publiées sur trois pages (12/12/1), leurs URL,
polices locales, images entières, cartels au survol et fondu. Les fiches affichent
prix, dimensions, année, technique et textes disponibles, avec agrandissement.
Les montants sont affichés en euros sans conversion de prix. Aucun achat possible.
La traduction complète de la navigation et des routes EN reste à faire.

L'API catalogue renvoie uniquement des champs explicitement publics des œuvres
publiées. Elle ne sert une image que si elle est référencée par l'une d'elles,
validée par empreinte et format raster, et absente des fichiers d'apports privés.
Les formats JPEG multivues MPO présents dans les originaux sont pris en charge.
Le chemin du fichier, les comptes, messages et documents ne sont pas exposés.

Contrôle HTTP des trois pages, 25 fiches, images et routes inconnues :

```powershell
python v2/outils/verifier-apercu.py
```

## État vérifié le 7 décembre 2026

- Export privé d'une restauration de la sauvegarde `site-20261207T103243Z.aesgcm`.
- Import PostgreSQL : **3 923 enregistrements source**, dont 28 produits
  (25 œuvres et 3 prestations), 41 pages (publiées et brouillons), 27 médias,
  3 364 messages et 1 apport. Les autres enregistrements couvrent notamment les
  taxonomies, menus, historique et tables Amelia.
- **364 fichiers** de médias/documents copiés dans le lot privé et vérifiés par
  SHA-256. Les données plus récentes reçues par WordPress restent à synchroniser.
  Le nombre de messages de ce lot n'est donc pas le compteur actuel du site.
- Second import : zéro création, zéro modification, 3 923 inchangés.
- Les messages restent archivés, à trier et inactifs. Tous les médias sont privés
  par défaut. Les comptes importés sont des archives, pas des comptes Django actifs.
- 20 tests sur SQLite et PostgreSQL : simulation sans écriture, idempotence, source modifiée, conflit V2,
  corruption, traversée de chemins, doublon, relation absente, sources distinctes,
  absence sans suppression, permissions API et accès aux médias du catalogue.

Les produits, pages, médias et messages ont une projection Django dédiée. Le reste
est conservé dans `EnregistrementSource` : les fonctionnalités métiers de ventes,
réservations et contributions restent à normaliser et développer. Le HTML original
est archivé pour comparaison ; il n'est pas publié ni exécuté.

## Démarrer en local pour développer l'import

Python 3.12. Créer un environnement virtuel **hors Git**, installer
`backend/requirements.lock`, définir un `DJANGO_SECRET_KEY` local unique puis :

```powershell
python backend/manage.py migrate
python backend/manage.py test migration_wp
python backend/manage.py importer_wordpress CHEMIN_PRIVE --dry-run
python backend/manage.py importer_wordpress CHEMIN_PRIVE
```

Sans variables PostgreSQL, SQLite sert uniquement aux essais locaux. Un export
réel contient des données personnelles : ne pas le placer dans le dépôt, un
répertoire cloud partagé ou un répertoire HTTP. Les rapports CLI ne montrent que
les compteurs. Une simulation vérifie aussi les empreintes des fichiers et les
conflits, mais n'écrit aucun lot ou objet.

## PostgreSQL isolé avec Docker

Copier `.env.example` vers `.env`, générer les deux secrets et indiquer le chemin
absolu de l'export privé. En Linux, adapter `V2_UID/GID` au propriétaire de ce dossier
pour pouvoir lire les fichiers sans élargir leurs permissions. Puis :

```bash
docker compose -f compose.yml build api
docker compose -f compose.yml up -d db
docker compose -f compose.yml run --rm api python manage.py migrate --noinput
docker compose -f compose.yml run --rm api python manage.py importer_wordpress /import --dry-run
docker compose -f compose.yml run --rm api python manage.py importer_wordpress /import
docker compose -f compose.yml run --rm api python manage.py test migration_wp
```

Le réseau Compose principal est interne, sans port publié. L'override d'aperçu
ajoute uniquement le frontend décrit plus haut. La base et le volume
`djilali-v2_postgres_v2` sont indépendants de la V1. Le lot est monté en lecture
seule. Aucune connexion MySQL de production, clé Stripe, configuration SMTP ou
configuration Cloudflare n'est fournie à Django. Les emails sont interceptés en
mémoire ; aucune route de paiement n'existe.

Pour lancer l'API sur ce réseau privé : `docker compose up -d api`. Sa seule route
privée, `/api/prive/imports/inventaire/`, exige un compte Django staff et ne renvoie
que des agrégats. Aucun compte n'est créé automatiquement ; aucun accès public ni
authentification de production n'est configuré.

## Export et limites de ce premier format

`outils/exporter-wordpress.php` ne peut s'exécuter qu'en environnement `staging`,
vers `/export`. Il exporte les objets, relations, options autorisées et fichiers,
sans sessions ou mots de passe. Les configurations opaques Amelia, caches et
journaux restent dans l'archive chiffrée, pas dans la configuration V2.

`outils/preparer-export-isole.sh` est un outil pour le serveur actuel, basé sur la
copie WordPress de test privée déjà préparée le 7 décembre. Il restaure une archive
dans un MySQL temporaire, exécute WordPress en lecture seule sur un réseau interne,
vérifie les médias contre l'archive puis retire son conteneur et son réseau. Ce
n'est pas encore un assistant d'installation portable ; relire ses chemins et
préparer la copie de test avant réutilisation.

Les données, clés et rapports privés du test vivent sur le serveur, hors du web,
dans `~/.local/share/djilali-v2-20261207/` et le dossier de migration associé.
La configuration de base est adaptée à ce test privé. Avant exposition : rôle
PostgreSQL applicatif sans privilèges de superutilisateur, HTTPS, cookies sécurisés,
2FA, gestion des comptes, stockage médias applicatif et sauvegarde V2 à ajouter.
Ne pas considérer cette tranche comme un site prêt à publier.

Prochaine tranche : autres pages et édition d'une œuvre en brouillon, avant
l'extension du studio de design et la publication.
