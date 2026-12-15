# V2 — la peinture, tout simplement

Next.js/React pour la présentation, Django pour le catalogue et les variantes,
PostgreSQL sur le serveur. Cette branche reste un **aperçu privé** : WordPress et
ses ventes continuent indépendamment.

## Utiliser le site aujourd’hui

- **En rendez-vous, sur ce PC** : double-cliquer sur `lancer-rendez-vous.bat` à la
  racine du dépôt. Le site ouvre <http://127.0.0.1:8798/>. Les dépendances et la
  copie des peintures sont déjà préparées ; Internet et le serveur ne sont plus
  nécessaires pour consulter les œuvres et conserver des propositions.
- **Copie du serveur** : `lancer-v2.bat`, puis <http://127.0.0.1:8797/>. Le serveur
  doit être accessible sur le réseau local, via SSH.

Les deux ateliers ont leurs propres variantes : une modification sur le PC ne
modifie pas automatiquement la copie du serveur. Aucun des deux ne publie sur
WordPress. Le formulaire de contact envoie un message à Djilali depuis le site,
avec la peinture sélectionnée dans le sujet. Le lien email reste disponible.

## Direction visuelle

Accueil sans texte éditorial ajouté, avec peinture originale en grand, collection des 25 peintures publiées,
mosaïque respectant les proportions, filtres verticaux/horizontaux, fiches avec
agrandissement, page consacrée au peintre et contact autour d’une œuvre.
Les prix sont absents de l’interface et de l’API publique. Les montants existants
restent conservés dans la base privée. Aucune prestation n’est présentée.

Typographie éditoriale, papier clair, palettes Sable/Nuit, mouvements verticaux
légers et apparition progressive. Les préférences de réduction des animations
sont respectées. Les polices sont locales. Aucun achat n’est activé.

## L’atelier de présentation

Cliquer sur **Atelier de présentation** en bas de l’écran, ou ouvrir `/atelier/`.

1. Essayer une palette, les espacements, la peinture d’accueil ou l’absence d’animation.
2. Utiliser **Annuler**, **Rétablir** et **Comparer** pendant la discussion.
3. Nommer et **Enregistrer** une proposition : elle reste une variante.
4. **Appliquer à l’aperçu** conserve son apparence après rechargement. Une version
   concurrente est refusée plutôt qu’écrasée.
5. **Exporter les réglages** garde un fichier JSON à transmettre au développeur.

Le sélecteur d’élément permet de pointer la peinture ou la collection
dans la page pour atteindre son réglage. Cet atelier couvre la présentation ;
l’ajout d’œuvres et la modification de leurs notices restent à développer en V2.

Le studio est désactivé par défaut (`DJILALI_STUDIO_LOCAL=0`). Dans ces aperçus
locaux, son accès passe par Next, qui conserve la clé exclusivement côté serveur.
Le relais refuse les hôtes externes et les écritures venant d’une autre origine.
Il n’est pas destiné à une exposition publique sans authentification dédiée.

Les textes publics viennent de l’ancien site : notices des œuvres et biographie
complète transmise par Djilali dans sa demande n° 505 du 11 octobre 2026.
Le fichier `backend/migration_wp/contenus/biographie-djilali.txt` conserve ses mots,
sans le message personnel adressé à Adam. Ne pas inventer de
slogan, de poème ou de présentation. L’accueil privilégie uniquement les images.
La mosaïque occupe la largeur disponible, sans numérotation ; les titres se
révèlent au survol ou à la prise de focus au clavier.

## Copie de rendez-vous

Les peintures et les réglages locaux vivent dans
`%LOCALAPPDATA%/DjilaliRendezVous`, hors Git, avec accès limité au compte Windows.
La copie contient uniquement les 25 œuvres publiées, leurs images vérifiées et
les paragraphes consacrés à la peinture. **Aucun message, compte client, apport
privé ou prix n’y est transféré.** Les secrets locaux sont générés sur ce PC.

Le lanceur prépare SQLite et le build Next, puis démarre Django sur
`127.0.0.1:8008` et Next sur `127.0.0.1:8798`. Les journaux sont dans ce dossier.
Relancer le raccourci réutilise le site déjà ouvert. Après redémarrage, utiliser
à nouveau le lanceur.

Pour préparer une autre machine, installer Python 3.12 et Node/npm, puis placer
une archive publique `peintures-publiques.tar.gz` dans le même dossier AppData.
La première installation des dépendances nécessite Internet. L’export public se
fabrique avec `python manage.py exporter_apercu_local DOSSIER_NEUF`, depuis
l’environnement privé où les médias ont été vérifiés. Ce lot est réservé à
SQLite : l’import refuse de l’appliquer à PostgreSQL.

## Vérification

33 tests backend : import sans destruction, idempotence, conflits, chemins et
empreintes, permissions, isolation des médias privés, absence de prix publics,
export de rendez-vous sans données privées, variantes et concurrence, validation
du contact, quotas, absence de double envoi et gestion des erreurs SMTP.

## Contact et administration

Le formulaire passe par un relais Next de même origine et une clé exclusivement
côté serveur (`DJILALI_CONTACT_TOKEN`). Un jeton signé, un cookie HttpOnly, un
champ piège, des limites de taille et des quotas persistants protègent l’envoi.
Les coordonnées et le message sont conservés dans `ContactRecu`, avec leur statut.
Les anciens messages importés restent archivés et ne sont jamais réexpédiés.

Configurer le transport SMTP dans le dossier privé via les variables `EMAIL_*`
et `DJANGO_EMAIL_BACKEND=django.core.mail.backends.smtp.EmailBackend`. Les secrets
SMTP n’entrent pas dans Git ni dans le navigateur. Le conteneur API possède une
sortie réseau pour SMTP, sans port publié ; PostgreSQL reste sur le réseau privé.
Le mode de test en mémoire ne confirme jamais un envoi réel au visiteur.
La configuration locale actuelle utilise le même service que WordPress. Consulter
le site hors connexion reste possible, mais l’envoi nécessite Internet.

La V2 ne possède pas encore l’administration complète des œuvres et des messages.
`/atelier/` est uniquement l’atelier de présentation. La gestion des œuvres reste
dans WordPress jusqu’à la réalisation de son remplacement.

```powershell
python v2/backend/manage.py test migration_wp
python v2/outils/verifier-apercu.py
python v2/outils/verifier-apercu.py --base http://127.0.0.1:8798
```

Le contrôle HTTP parcourt l’accueil, la galerie et les anciennes pages 12/12/1,
les 25 fiches et images, les pages peintre/contact/atelier et les erreurs 404.
Construire le frontend avec `npm ci` puis `npm run build` depuis `v2/frontend`.
Le backend exige une `DJANGO_SECRET_KEY` locale ; installer `requirements.lock`
dans un environnement virtuel. Sans configuration PostgreSQL, il utilise SQLite.

## Serveur privé et données conservées

La copie serveur utilise `compose.yml` et `compose.apercu.yml`. Seul Next expose
un port loopback. Django/PostgreSQL restent sur un réseau Docker interne. Aucun
domaine, tunnel Cloudflare, conteneur ou volume WordPress n’a été changé.
L’aperçu porte `noindex` et ferme `robots.txt`.

L’import privé du 7 décembre conserve 3 923 enregistrements source et 364 fichiers
vérifiés, dont les messages archivés et inactifs, les anciennes prestations et
les brouillons. Il provient d’une restauration isolée ; les données WordPress
reçues depuis cet export restent à synchroniser. Les comptes importés ne sont
pas des comptes Django actifs. Le HTML original est archivé, jamais exécuté.

`outils/exporter-wordpress.php` ne s’exécute qu’en environnement staging.
`outils/preparer-export-isole.sh` utilise la restauration privée existante :
relire ses chemins avant toute réutilisation. Ne jamais placer d’export privé
dans Git, un dossier web ou un espace cloud partagé.

Avant une bascule publique : finir l’administration des œuvres, l’authentification
et la 2FA, les sauvegardes V2, les pages légales, la synchronisation finale et le
parcours commercial choisi avec Djilali. Configurer HTTPS, cookies sécurisés et
un rôle PostgreSQL applicatif dédié. Les paiements ne sont pas implémentés dans
cet aperçu. L’envoi des formulaires est opérationnel avec le SMTP configuré ;
vérifier la réception finale avec Djilali avant la bascule publique.
