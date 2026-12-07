# Récupération des données, import et restauration

## Export privé, cohérent et vérifiable

La sauvegarde WordPress complète reste l'archive de référence. Elle contient aussi
des secrets de configuration : ne pas la commiter, la servir en HTTP ou l'utiliser
comme réponse d'une API. L'export V2 est **un autre format**, minimisé et versionné.

1. Créer une sauvegarde chiffrée et son empreinte avec les outils existants, sans
   modifier `.env.prod` ni les volumes V1. Pour un point strictement cohérent entre
   base et fichiers, suspendre les écritures au gel final ; les sauvegardes courantes
   ne promettent pas une transaction commune MySQL/fichiers.
2. Restaurer l'archive dans une base MySQL isolée, sans réseau ni tâches sortantes.
   Extraire le SQL et les fichiers dans un emplacement privé. Ne jamais tester une
   restauration sur le conteneur ou le volume de production.
3. Exporter le modèle métier depuis cette copie. L'exporteur utilise les API
   WordPress/WooCommerce/Polylang quand elles normalisent une donnée, et les tables
   brutes pour ce qu'aucune API n'expose. Enregistrer les versions des extensions
   et les schémas ; aucune notification, commande ou réservation créée.
4. Produire `manifest.json` : version de format, UUID de source et lot, date de
   capture, comptes par type/statut/langue, références croisées, chemins relatifs,
   SHA-256/taille/MIME des fichiers, empreintes des ensembles métier.
5. Exporter des JSONL séparés : catalogue, traductions, pages, articles, taxonomies,
   menus, SEO/routes, médias, messages, suggestions/apports, comptes/rôles,
   commandes/lignes/adresses/remboursements et Amelia. Messages, coordonnées et
   documents restent dans le lot privé. Les statistiques publiées n'exposent ni
   corps, ni adresse email, ni nom de document privé.

Ne pas exporter toutes les options en bloc : liste blanche pour options visuelles,
menus, langues, phrases du thème et historiques utiles. Exclure clés, SMTP,
sessions, transients, licences et jetons. Les secrets V2 sont provisionnés à part.
Décoder les sérialisations PHP comme des données, sans instancier de classe.

## Import réexécutable proposé

Commande cible à développer : `manage.py importer_wordpress CHEMIN --dry-run`.
Elle n'existe pas encore ; le présent dossier définit son contrat.

- Identité : UUID de source stable pour tout le site, indépendant du lot exporté.
  Clé d'upsert `(source_uuid, type_objet, ancien_id)` ; inclure l'ancienne table
  pour les lignes Amelia et Woo dont les IDs peuvent se chevaucher.
- Deux passes : objets/identités, puis relations, traductions, images et routes.
  Une relation manquante produit un écart explicite, jamais un rattachement au hasard.
- Conserver ID WordPress, ancien numéro commercial et URL indépendamment des PK
  PostgreSQL. Un renommage ne crée pas une nouvelle œuvre physique.
- Empreinte par objet : si rien ne change, ne pas réécrire. Un second import du même
  lot produit zéro création et zéro changement ; deux langues partagent le stock.
- Import en mode migration sans signals métier sortants, emails, paiements ni
  notification de commande. Un historique payé ne déclenche pas un débit ou une facture.
- Transactions par ensemble cohérent, fichiers copiés/vérifiés d'abord dans une
  zone de préparation ; ne publier des références qu'une fois le fichier disponible.
  Django ne rend pas les opérations sur les fichiers transactionnelles avec SQL.
- Arrêt sur erreur, rapport et reprise contrôlée par lot. Un lot partiellement
  importé n'est jamais publié automatiquement. `--dry-run` ne modifie ni base,
  fichiers définitifs, ni stockage de production.
- Si l'utilisateur a modifié la V2 depuis le dernier import, comparer empreinte
  d'origine et version V2 : signaler le conflit. Ne pas écraser son travail.
- Une disparition dans l'export suivant n'entraîne aucune suppression automatique.
  Émettre une proposition d'archivage à examiner.

### Pages, textes, médias et URL

Conserver exactement le HTML brut des pages dans la source privée. Produire en
parallèle une version structurée : sections, paragraphes, listes, images et
références de catalogue. Aucune réécriture automatique des textes de Djilali.
Ne pas exécuter des scripts importés, du PHP ou des shortcodes arbitraires. Résoudre
seulement les shortcodes connus vers les composants V2 et signaler les inconnus.

Les références actuelles `p15-7` dépendent des positions du HTML. Créer à l'import
une table de correspondance vers des UUID de blocs, puis conserver ces UUID lors
des éditions. Ne pas attribuer à nouveau les IDs à chaque rendu React. Conserver
les anciens journaux comme historique ; les demandes d'images doivent pointer
vers les médias réellement importés, pas vers une URL WordPress en écriture.

Vérifier images principales, galeries, médias insérés dans le HTML/CSS, images
sociales, versions originales déclarées et fichiers d'apports. Préserver les
chemins historiques `/wp-content/uploads/...` dans le stockage V2 public, ou
fournir une correspondance exacte. Les documents privés sont une exception : leur
contrôle d'accès prime sur la conservation d'une URL publique historique.

Exporter les routes avec `get_permalink`, y compris les suffixes tels que `-2`,
les routes `/en/contact-en/`, la pagination du catalogue et les redirections
existantes. Tester les statuts HTTP, canonical/hreflang, sitemap et liens internes.
Ne pas rediriger toutes les URL inconnues vers l'accueil. Les 18 brouillons ne
deviennent pas publics au cours de l'import.

### Messages et réservations

Importer tous les messages dans l'archive privée de migration. La boîte active V2
ne doit pas être remplie sans tri des milliers de contacts reçus en décembre.
Ajouter une qualification séparée et traçable, sans effacer le brut. Définir les
règles de rétention avant la migration finale ; ne pas conserver des données
personnelles indéfiniment par simple commodité technique.

Aucun rendez-vous ou paiement Amelia relevé. Il reste nécessaire d'importer les
services, prestataire et horaires et de tester rendez-vous, participants, exceptions
et paiements sur des fixtures synthétiques, distinctes des données de production.

## Restauration testée et procédure reproductible

Le 7 décembre, l'archive du 7 décembre à 10:32:43 UTC a été contrôlée : SHA-256,
authentification AES-GCM, parcours de 25 335 fichiers et import MySQL sans réseau.
Résultat : 149 tables et 28 produits restaurés ; 0 commande. Sur 426 fichiers
uploads, 425 étaient inchangés ; le seul écart est un journal `.log` présent et
actif. Les **364 fichiers de médias/documents** comparés étaient identiques.

Le script `outils/verifier-restauration-20261207.sh` reproduit le test sur le serveur.
Il est volontairement lié au relevé de ce jour (149 tables, 28 produits attendus).
Le relire et adapter ces attentes pour un futur export. Il crée son propre
conteneur sans réseau, sans port ni volume existant, le retire en sortie et efface
SQL/configuration temporaires après succès. Si le test échoue avant ce nettoyage,
les diagnostics et fichiers temporaires restent dans le dossier privé indiqué par
le script et doivent être traités comme confidentiels.

Exécution après relecture :

```bash
bash docs/migration/outils/verifier-restauration-20261207.sh
```

L'inventaire reproductible `outils/inventaire-wordpress.php` s'exécute avec
`wp eval-file` comme les outils existants. Rediriger sa sortie vers un fichier
privé ; ne pas publier les exports détaillés dans le dépôt. Ce script n'exporte
pas encore les contenus vers Django et n'est pas l'importateur V2.

Avant la bascule, compléter ce test par le **redémarrage d'un WordPress isolé**
depuis l'archive, contrôle des pages et fichiers, mails capturés et paiements
désactivés. Un import SQL seul ne valide pas toute l'infrastructure de retour V1.
