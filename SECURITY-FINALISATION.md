# Securite et finalisation — 14 octobre 2026

Etat verifie sur la production galerie-djilali-kadid.com. Ce compte rendu ne vaut pas certification de securite ni validation juridique.

## Modifications deployees

- Extensions existantes mises a jour apres essais dans une copie isolee. La passerelle Stripe reste exclue de cette intervention. Migrations WooCommerce appliquees ; empreintes des commandes et des stocks identiques avant/apres.
- Verification des empreintes officielles : coeur WordPress valide ; douze extensions verifiees, deux extensions locales sans referentiel public.
- Deux fichiers atypiques (wp-admin/false et l'extension inactive hello.php) conserves en quarantaine privee. Cela ne constitue pas une conclusion sur leur origine. wp-config-docker.php est un fichier de l'image Docker ; son acces public est desormais interdit.
- Debug et affichage des erreurs desactives. Sauvegardes de code, configuration, fichiers sensibles et execution PHP dans les uploads bloques par nginx. En-tetes de protection ajoutes.
- SMTP : verification du certificat et du nom du serveur reactivee. Connexion TLS, authentification et envoi testes ; le destinataire a confirme la reception dans sa boite principale.
- Formulaires : validation, limites de taille, piege antispam, limitation des envois par IP et email, controle des origines. La limitation couvre uniquement les formulaires, pas les webhooks de paiement.
- Formulaire de contact sorti du HTML editable ; messages de statut accessibles et information sur les donnees ajoutee. Conservation des messages du site : douze mois, puis corbeille WordPress (suppression selon les reglages WordPress).
- Polices hebergees localement. Pages legales remplacees par des informations correspondant aux outils utilises, sans SIRET fictif, fausse TVA ou ancien hebergeur. Les coordonnees personnelles de l'hebergeur n'ont pas ete publiees.
- Pages principales anglaises completees ; galerie anglaise raccordee aux memes produits WooCommerce, sans duplication des oeuvres ou des stocks. Les textes artistiques francais des pages Accueil, A propos et Prestations n'ont pas ete modifies par cette intervention.

## Sauvegardes

Script serveur : `docker/scripts/backup-site.sh`. Execution quotidienne a 03 h 15, heure du serveur. Archive AES-256-GCM authentifiee contenant base, wp-content, configuration WordPress, configuration privee Docker et nginx. Conservation sur le serveur : environ trente jours. Cle et archives dans un repertoire prive hors du web.

Copie Windows : `%LOCALAPPDATA%\DjilaliBackups`, acces limite au compte Windows. Tache « Djilali - copie des sauvegardes chiffrees », 07 h 45, rattrapage lorsque la session est ouverte et le reseau disponible. Conservation locale : soixante jours. Le PC doit pouvoir joindre le serveur sur son reseau local. Copie et empreinte SHA-256 testees avec Windows PowerShell.

La cle `key.bin` est indispensable : ne jamais la supprimer, publier ou commiter. Les fichiers `.part` sont des copies temporaires ; une archive n'est validee qu'apres verification de son empreinte.

Un essai de restauration a decrypte une archive, verifie son authentification et importe les 140 tables dans une base isolee, sans toucher a la production. Pour une restauration reelle : decrypter avec `backup_crypto.py`, extraire dans un dossier prive, importer avec MySQL `--binary-mode=1`, restaurer wp-content/configuration puis controler les pages. La configuration privee contient des secrets : ne jamais afficher son contenu dans les logs.

La copie de test des mises a jour a ete arretee ; ses fichiers restent dans un repertoire prive du serveur pour les prochains controles.

## Actions personnelles restantes

1. Double authentification : ouvrir https://galerie-djilali-kadid.com/wp-admin/admin.php?page=WFLS avec le compte administrateur. Dans Wordfence Login Security, scanner le QR avec son application, enregistrer les codes de secours en lieu prive, saisir le code temporaire puis activer. Tester une nouvelle connexion avant de fermer la session existante. Aucun secret 2FA n'a ete genere ou consulte par l'agent ; la 2FA n'est pas encore activee.
2. Mentions legales : completer les coordonnees d'hebergement applicables (adresse complete et telephone) ou celles du futur hebergeur. L'adresse personnelle n'est pas publique. Les mentions actuelles restent incompletes sur ce point.
3. Vente : clarifier le statut de l'artiste et les obligations de facturation, livraison, retours et mediation avant l'ouverture des paiements. La page CGV indique explicitement que ces conditions restent en preparation ; elle ne constitue pas des CGV definitives. Stripe reste a traiter separement.
4. Renouveler avec l'administrateur la cle SSH datant d'avant l'incident, en conservant une voie de recuperation. Confirmer dans Wordfence le niveau de protection du pare-feu et les destinataires des alertes. La verification des fichiers ne remplace pas une analyse complete d'incident.
5. Fournir les photos de prestations manquantes ; elles ne sont pas remplacees par des images inventees. Le fond d'accueil manquant reste a remplacer lors d'une intervention sur les medias.

## Validation

Pages publiques francaises et anglaises controlees : HTTP 200, aucun repere `data-djs-ref` pour les visiteurs, aucune requete de police Google dans le HTML. Galerie anglaise : 24 oeuvres, images chargees, pas de debordement horizontal au format verifie. Acces aux copies PHP et configurations : HTTP 403. PHP et JavaScript modifies : syntaxe valide.
