# Design Lab — atelier local de la galerie

Double-clique sur **lancer-design-lab.bat** à la racine du dépôt. Il ouvre
**http://127.0.0.1:8767/**. Laisse la fenêtre du lanceur ouverte pendant le
travail ; Ctrl+C arrête l’atelier. Python 3.10 ou plus récent suffit pour
lancer un aperçu déjà préparé. Docker et WordPress ne sont pas nécessaires.

## Premier essai : cinq minutes

1. Dans **Accueil**, clique sur **Sélectionner un élément**, puis sur le titre.
   Si la sélection est un `span`, remonte avec **Bloc parent ↑** jusqu’au `h1`.
   Ouvre **Styles calculés et sources** pour retrouver la règle et sa ligne.
2. Choisis **Taille du texte**, puis saisis `34px`. Tu vois l’effet en direct.
   **Ajouter à l’essai** le garde ; **Annuler l’aperçu** l’écarte.
3. Compare avec **Voir l’original**, puis teste l’écran mobile. Le **Mode
   présentation** masque les outils pour montrer la page à Djilali.
4. Dans **Variantes**, donne un nom à l’essai. Tu peux charger une autre
   version, annuler une modification, copier ou télécharger le CSS retenu.
5. Dans **Antisèche**, cherche « espacer les tableaux ». Dans **Exercices**,
   commence par « Trouve le titre de l’accueil » et n’ouvre l’indice qu’au besoin.

Le sélecteur proposé cible souvent plusieurs éléments de même type. L’outil
indique combien il en touche. **Zone** limite la portée à la page ou au type
de page, et **Écran** permet de réserver une règle au mobile. Si la valeur
calculée ne change pas, regarde les règles chargées : une autre peut l’emporter.

Les liens VS Code ciblent des fichiers du dépôt et leurs lignes. « Règle
chargée » signale une correspondance avec le CSS chargé ; « piste dans le
dépôt » signale une recherche par classe. Le texte, l’image, les réglages
Kadence et les données WooCommerce peuvent provenir de WordPress sans avoir
une ligne de code correspondante.

## Contenu et actualisation

L’atelier est un aperçu visuel local. Le mode sauvegarde reconstitue les six
zones principales et les fiches des œuvres publiées. Il reprend les contenus
publics de la sauvegarde, le CSS du thème enfant et le script de mosaïque.
L’en-tête et les formulaires sont simplifiés ; achats et envois sont inactifs.

Pour refaire une capture des six pages principales quand le site public répond :

```powershell
.\lancer-design-lab.bat --actualiser
```

Cette commande lit seulement les pages et ressources publiques. Un premier
lancement sans capture tente le site public, puis la sauvegarde locale si le
site est indisponible. Pour choisir la sauvegarde :

```powershell
.\lancer-design-lab.bat --sauvegarde
```

La reconstruction utilise le module Python `cryptography` et la dernière
sauvegarde dans `%LOCALAPPDATA%\DjilaliBackups`. Le déchiffrement se fait en
mémoire. Les identifiants, commandes et messages ne sont pas copiés dans
l’aperçu. Le dossier `design-lab/.cache/` est ignoré par Git.

Teste le lanceur Wi-Fi coupé avant le rendez-vous. Les variantes et exercices
restent dans le profil de navigateur qui les a créés, à cette adresse exacte.
Télécharge les CSS importants avant de changer de navigateur ou de profil.
Pour intégrer un choix, reporte le CSS dans le thème enfant et teste la vraie
page WordPress avant déploiement. L’atelier n’écrit pas dans le thème ni dans
la production.
