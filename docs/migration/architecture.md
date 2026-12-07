# Architecture cible et modèles proposés

## React, Vite et Next.js

Vite convient très bien à une interface privée. Une SPA publique nécessite du
travail supplémentaire pour fournir le contenu, les métadonnées, statuts HTTP et
liens de partage au premier rendu. Next.js fournit une base React avec rendu côté
serveur et composants interactifs. Proposition : **un frontend Next.js** pour
éviter deux chaînes frontend, avec `/atelier/` et `/studio/` protégés, plutôt
qu'ajouter un frontend Vite seulement pour l'administration.

Django reste seul propriétaire du métier et de la publication. Le frontend ne
duplique ni autorisations, ni calculs de prix/stock. Pages publiques rendues depuis
la révision publiée ; pages privées et prévisualisations sans cache public. Les
versions exactes seront épinglées après vérification de leur compatibilité et
support au démarrage de la V2, pas déduites des versions WordPress.

Références : [React : démarrer avec un framework](https://react.dev/learn/creating-a-react-app),
[Next : composants serveur et client](https://nextjs.org/docs/app/getting-started/server-and-client-components),
[transactions Django](https://docs.djangoproject.com/en/stable/topics/db/transactions/).

## Séparation des environnements

```text
V1 existante : WordPress + MySQL + volumes + tunnel actuels (inchangés)

V2 privée : Nginx V2 → Next.js → API Django → PostgreSQL V2
                          └──────────────→ API publique publiée
              médias publics V2 / documents privés V2
```

Projet Compose `djilali-v2`, chemins et volumes préfixés, réseau distinct, services
non publiés par défaut. Si nécessaire pour le test, un seul port loopback choisi
après inventaire des ports. Accès distant par SSH ; aucune route V2 ajoutée au
tunnel V1. Emails interceptés localement, clés de test séparées, tâches métier et
webhooks externes désactivés tant que l'environnement n'est pas validé.

La V2 ne montera jamais les volumes V1 en écriture. L'import consomme un export
figé dans un dossier privé ; aucun service V2 n'utilise la base MySQL en direct.

## Modèles et invariants

| Modèles | Contenu et règle essentielle |
|---|---|
| `ImportRun`, `SourceRecord` | Source, lot, type, ancien ID, empreinte, brut privé, cible ; unicité `(source, type, ancien_id)` |
| `Artwork`, `ArtworkTranslation` | Prix décimal/devise, dimensions, technique, année, état éditorial, vente/exposition, politique et quantité de stock ; une œuvre physique partagée entre langues |
| `TaxonomyTerm`, `ArtworkTerm` | Type de classement, ancien ID, traduction, ordre ; pas de rapprochement par libellé seul |
| `MediaAsset`, `ArtworkImage` | Chemin relatif, SHA-256, type MIME validé, taille, dimensions, texte alternatif, rôle et ordre ; original distinct des dérivés |
| `Page`, `PageTranslation`, `ContentRevision` | URL exacte, langue, blocs structurés, brut d'origine privé, état, auteur, version, pointeur publié |
| `Article`, `ArticleTranslation` | Même principe, catégories, dates et brouillons ; parcours prévu malgré zéro article actuel |
| `PublicRoute`, `Redirect`, `SeoMetadata` | Route historique unique, type de cible, langue, canonical/robots et redirections ; prévenir boucles et collisions |
| `Account`, `Role`, `AuditEvent` | Administrateur Adam / artiste Djilali ; permissions appliquées par Django, pas seulement menus masqués |
| `ContactMessage` | Type, corps, contact, lu, source et qualification inconnue/légitime/spam ; données privées, rétention |
| `ChangeRequest`, `Contribution`, `ContributionFile` | Demande, cible stable, pièces jointes privées, statut, auteur, historique |
| `Service`, `ServiceTranslation`, `BookingServiceLink` | Distinguer présentation publique et service réservable Amelia ; correspondance explicite |
| `Provider`, `AvailabilityRule`, `Booking`, `BookingParticipant` | Horaires/fuseau, exceptions, début/fin, participants et statuts ; prévenir doubles réservations |
| `Order`, `OrderLine`, `OrderAddress`, `PaymentRecord`, `Refund` | Historique immuable des montants et libellés, numéro historique distinct de la PK Django |
| `DesignSession`, `DesignVariant`, `DesignRevision` | Variante/brouillon, valeurs typées par identifiant de composant, notes, comparaison et journal |

Conserver aussi les champs métier non encore normalisés dans un brut privé lié à
`SourceRecord`, sans importer toutes les options WordPress comme configuration
active. Aucun secret Stripe/SMTP dans ce brut général ou les exports publics.

## Édition native et publication

Définir un registre des composants (`home.hero.title`, `gallery.grid`,
`artwork.detail.image`) avec schéma de texte/image/styles autorisés et bornes.
`EditableText` lit un champ de révision, `EditableImage` référence un média, et
`EditableSection` expose seulement ses propriétés prévues. Aucun HTML/script ou
CSS arbitraire enregistré depuis le navigateur.

Le studio affiche les **vrais composants** dans une révision de prévisualisation.
Sélection, réglages, texte, média, notes et undo/redo alimentent une session de
travail. Une variante est une révision enregistrée côté serveur ; le stockage local
seul ne suffit pas pour la retrouver sur un autre ordinateur.

La publication valide schémas, permissions et version attendue, puis change le
pointeur publié dans une transaction. Une modification concurrente retourne 409,
pas un écrasement silencieux. Après commit, invalider seulement les caches concernés.
Une ancienne révision permet de revenir en arrière, sans remettre le stock ou les
commandes dans le passé. Les brouillons ne sont jamais servis par l'API publique,
les sitemaps ou le cache Next.js.

## Authentification et sécurité à reconstruire

Session Django, cookies sécurisés HttpOnly et CSRF, même origine via Nginx ; pas de
jeton permanent dans localStorage. Contrôles objet pour toutes les routes privées,
2FA administrateur, quotas de connexion et formulaires, journaux sans corps de
message ni clés. Ne pas migrer sessions ou secrets 2FA WordPress. Prévoir des
comptes de test V2 indépendants puis une activation/réinitialisation contrôlée à la
bascule, sans réutiliser un mot de passe de démonstration public.

Les apports et documents sont servis après contrôle d'accès, hors du dossier
public. Valider taille, extension et MIME ; refuser fichiers exécutables et SVG non
nettoyés. Ne jamais suivre une URL arbitraire fournie à l'importateur : seuls les
chemins du manifeste local et les identifiants connus sont acceptés.

Stripe reste désactivé. À sa future ouverture : prix relus côté serveur,
réservation transactionnelle de l'œuvre, montant/devise vérifiés sur événement
signé, identifiant d'événement unique et reprise après erreur. Un retour navigateur
« succès » ne marque jamais seul une commande payée.
