# Migration React / Django — cadrage du 7 décembre 2026

Branche : `codex/migration-react-django`. La branche `master` reste la V1 WordPress.
Cette première étape est un audit et un plan, pas une V2 utilisable ni une bascule.

## Avancement : première tranche exécutable

Le [backend V2](../../v2/README.md) et l'importateur sont maintenant implémentés
sur cette branche. Un export privé de la sauvegarde a été importé dans une base
PostgreSQL indépendante : 3 923 enregistrements, 364 fichiers vérifiés, puis zéro
création ou modification au réimport. Les 12 tests passent sur SQLite et PostgreSQL.
Le catalogue, les pages, les médias et les messages ont des modèles dédiés ; les
autres ensembles restent archivés, à normaliser dans les prochaines tranches.
La galerie React/Next.js et les fiches œuvres sont maintenant disponibles dans
l'aperçu privé, avec 20 tests backend et un contrôle HTTP du catalogue. L'espace
artiste, le studio, les autres pages et les routes EN restent à développer.

## Avis et décisions proposées

La migration est justifiée par le besoin d'une administration métier et d'une
édition visuelle structurée. React/Django ne supprime toutefois pas le travail de
sécurité, de référencement, de stock et de maintenance assuré par WordPress.
Reconstruire le fonctionnement actuel avant de changer son apparence.

- Site public et interfaces privées : **Next.js / React / TypeScript**.
- Métier, permissions, importation et publication : **Django REST Framework**.
- Données : **PostgreSQL**, stockage distinct pour médias publics et apports privés.
- V2 dans `v2/`, projet Compose, réseau, base, volumes et secrets indépendants.
- Aucun tunnel ni domaine existant modifié pendant le développement.
- Paiements inactifs ; leur ouverture est un chantier distinct.

Ces choix sont un plan d'implémentation. Aucune dépendance V2 n'est installée et
aucun conteneur applicatif V2 n'est créé dans cette étape.

## Ce qui a été réellement contrôlé

L'inspection du serveur a trouvé **25 œuvres, 3 prestations, 27 médias principaux
présents, 23 pages publiées, 18 brouillons, 1 apport et 149 tables**. Aucun article,
suggestion, commande ou rendez-vous n'était enregistré au moment du comptage.
L'absence actuelle de données ne dispense pas de prévoir leur import.

Les messages étaient 3 376 au premier relevé, puis 3 379 lors du contrôle suivant :
tous de type contact, dont 3 364 en décembre, contre 15 en octobre/novembre.
Ce pic évoque du spam ; chaque message n'a pas été qualifié. Conserver l'archive
complète, puis trier avant import dans la boîte active. Ne rien supprimer d'office.

La sauvegarde `site-20261207T103243Z.aesgcm` a été authentifiée et restaurée dans un
MySQL temporaire sans réseau : **149 tables, 28 produits publiés, 0 commande**.
Les 364 fichiers de médias/documents comparés ont tous la même empreinte SHA-256.
Un journal `.log` actif diffère : cela ne constitue pas un média perdu. Les 27
fichiers principaux des pièces jointes existent également sur la production.
Le conteneur de restauration a été retiré ; aucun volume WordPress existant n'a
été modifié. Ce test prouve la lecture de l'archive et l'import SQL, pas un
redémarrage WordPress complet à partir de cette archive.

Les inspections ont porté sur des agrégats, les schémas et des contrôles de fichiers.
Les exports détaillés restent hors Git, dans le dossier privé serveur
`~/.local/share/djilali-migration-20261207/`. Aucun contenu de message ni secret
n'est publié dans cette documentation.

## Documents et suite

1. [Inventaire et dépendances](inventaire.md).
2. [Architecture et modèles proposés](architecture.md).
3. [Export, import et restauration](donnees.md).
4. [Roadmap et critères d'acceptation](roadmap.md).

La prochaine tranche concerne les autres pages et l'édition d'une œuvre en
brouillon. Le Design Lab existant reste utilisable pendant
la migration ; le rendez-vous avec Djilali n'exige pas d'attendre la V2.
