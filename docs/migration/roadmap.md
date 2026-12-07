# Roadmap et critères d'acceptation

Chaque étape conserve la V1 en ligne. Les critères non exécutés restent à faire ;
aucune fonctionnalité V2 n'est déclarée terminée par la seule présence de ce plan.

Avancement du premier lot : backend Django/PostgreSQL isolé et import idempotent
opérationnels, 12 tests sur SQLite et PostgreSQL. Restent notamment le frontend,
la conversion des pages en blocs éditables, les modèles métier détaillés des
commandes/réservations et l'activation des comptes. Voir `v2/README.md` pour les
limites exactes ; les étapes 1 et 2 ci-dessous ne sont pas entièrement terminées.

| Étape | Travail | Conditions de passage |
|---|---|---|
| 0 — Audit | Inventaire serveur, modèles, dépendances, comparaison React, test d'archive | **Fait** pour le cadrage : agrégats relevés, import SQL isolé et fichiers comparés ; limites documentées |
| 1 — Socle privé | `v2/backend`, `v2/frontend`, Compose et PostgreSQL propres, versions épinglées | Démarrage reproductible ; aucun volume, réseau, port public ou secret V1 repris ; mails/paiements sortants bloqués |
| 2 — Export/import | Export privé avec manifeste, modèles et commande idempotente | Comptes par type/statut/langue conformes ; 25 œuvres + 3 prestations sur ce lot ; mêmes prix et stocks ; 27 médias principaux et fichiers liés vérifiés ; réimport sans doublon ; conflits signalés |
| 3 — Site public fidèle | Accueil, galerie, fiches, À propos, prestations, contact, pages légales et EN | Textes inchangés ; proportions/images/ordre et fondu reproduits ; mobile/clavier/mouvement réduit ; aucune page publique vide ou image perdue sans écart documenté |
| 4 — Espace Djilali | Œuvres, photos, textes, articles, messages, ventes, prestations, demandes et apports | Scénarios métier complets ; aucun accès aux objets privés d'autrui ; suppression récupérable avec confirmation ; documents privés non devinables en HTTP |
| 5 — Studio et sessions | Composants identifiés, textes/images/styles typés, variantes, undo/redo, présentation et notes | Variantes retrouvées après reconnexion et sur autre poste ; aucune fuite de brouillon ; conflit concurrent refusé ; publication et retour de révision audités |
| 6 — Préparation bascule | Synchronisation finale, SEO, sauvegarde PostgreSQL/fichiers, monitoring, répétition rollback | Dernier import validé après gel ; chemins et redirections testés ; rétablissement V1 répété ; aucune écriture commerciale perdue |
| 7 — Mise en ligne | Bascule coordonnée, contrôle et observation | Validation explicite de la version et du créneau ; domaine changé seulement à cette étape ; V1 conservée pour retour arrière |

## Scénarios de validation indispensables

- Une œuvre ne peut pas être vendue deux fois ; les versions FR/EN partagent son
  stock. États vendu/réservé/exposition distincts des états de publication.
- Les montants, taxes et numéros historiques des commandes restent inchangés.
  Tester les cas absents de la production avec des fixtures : remboursements,
  variations, commandes échouées, clients supprimés et médias manquants.
- Un nouvel import ne supprime pas une modification faite par Djilali en V2.
- Le studio modifie un brouillon ; une visite anonyme ou un cache public ne peut
  pas l'afficher. Publier une présentation ne réécrit pas le stock ni les ventes.
- Un utilisateur artiste ne peut pas créer un administrateur, modifier un secret,
  changer les permissions ou lire un document privé hors de son périmètre.
- Les formulaires refusent les entrées invalides, limitent l'abus et échouent sans
  envoi partiel incohérent. Pas de test massif sur la production ni d'email réel
  depuis les fixtures. Les messages suspects sont triés sans purge automatique.
- Comparer les routes publiques V1/V2, les titres/métadonnées, les deux langues,
  les liens vers les médias et les captures desktop/mobile. Une route inexistante
  répond 404 ; une vraie redirection reste ciblée et sans boucle.
- Répéter une restauration complète V1 et une restauration V2 séparées ; mesurer
  durée et pertes potentielles. Vérifier alertes, sauvegardes et accès de secours.

## Ordre pratique pour le rendez-vous

Le premier livrable exécutable après le socle est une galerie importée avec une
fiche œuvre et son édition texte/image, puis la publication d'un brouillon.
Cette tranche verticale vérifie la chaîne de bout en bout avant d'étendre le studio.
Le Design Lab actuel peut servir au rendez-vous si cette tranche n'est pas prête.
Pas de nouveau design ni d'éditeur générique de mise en page dans ce premier lot.

La réservation complète peut venir après les fonctions artistiques si son usage
est confirmé : aucune réservation réelle n'est actuellement à reprendre. Le modèle
et l'archive restent prévus. La facturation et Stripe doivent être testés avant
ouverture commerciale ; ils ne sont pas un prérequis pour discuter d'apparence.

## Bascule et retour arrière

Avant la bascule : figer les écritures V1 dans un créneau convenu, prendre/exporter
le dernier état, importer les deltas dans une V2 privée, valider comptes/empreintes
et effectuer une sauvegarde V2. La sélection des routes du domaine n'est modifiée
qu'une fois tous les critères acceptés. Ne pas changer le token du tunnel.

Si l'observation révèle un problème avant toute écriture V2, rétablir le routage V1
inchangé. Si la V2 a reçu des messages, fichiers, commandes ou réservations, les
capturer et les réconcilier avant retour : repointer simplement le domaine ferait
perdre ces nouvelles écritures. Prévoir un gel des deux côtés et une procédure de
reprise des données ; ne jamais restaurer une vieille base par-dessus des ventes.

À ce stade, **aucune bascule n'est autorisée ou effectuée**, aucun volume V1 n'est
retiré, et aucune configuration de tunnel ou de paiement n'est modifiée.
