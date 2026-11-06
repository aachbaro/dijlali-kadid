window.GUIDE_ATELIER = {
  fiches: [
    ["Agrandir le titre d’accueil","taille typographie gros petit h1 mobile","font-size règle la taille ; line-height règle la hauteur des lignes. Le titre est en trois lignes, donc vérifie le résultat sur mobile.",".mvp-hero h1 { font-size: clamp(2rem, 5vw, 3.5rem); line-height: 1.08; }"],
    ["Espacer les tableaux de la mosaïque","serré écart distance respirer grille gap","Le gap horizontal se règle sur ul.products. L’écart vertical vient de --espace-oeuvre sur chaque carte. Le script recalcule la hauteur des cartes.","body.woocommerce-shop ul.products { column-gap: 1.75rem !important; }\nbody.woocommerce-shop ul.products li.product { --espace-oeuvre: 1.75rem; }"],
    ["Centrer un titre ou du texte","aligner centré gauche droite alignement","text-align aligne le texte dans son bloc. Pour déplacer le bloc lui-même, regarde ses marges ou le conteneur parent.",".mvp-hero__inner { text-align: center; }"],
    ["Aérer une section","marge padding espace espacement blanc intérieur extérieur","padding ajoute de l’espace à l’intérieur, margin à l’extérieur. Pour rendre une section moins haute, vérifie aussi son min-height.",".page-slug-prestations .mvp-section { padding-block: 2rem; }"],
    ["Rétrécir une description trop large","largeur colonne ligne lisibilité paragraphe","max-width plafonne la largeur. L’unité ch approxime la largeur d’un caractère. margin-inline: auto centre un bloc à largeur limitée.",".artwork-single__description { max-width: 62ch; }"],
    ["Changer la couleur ou le fond","couleur contraste palette texte arrière-plan background","color touche le texte ; background-color touche le fond. Une variable déclarée sur :root affecte toutes les règles qui l’utilisent.",".artwork-single__title { color: #65442f; }"],
    ["Arrondir un bouton","bouton contour bord bordure arrondi","border-radius arrondit les coins. border ajoute un contour ; n’oublie pas de tester le focus clavier et le survol.",".mvp-hero-button { border-radius: 8px; }"],
    ["Afficher l’œuvre entière","photo image ratio recadrage object fit","object-fit: contain conserve l’œuvre entière dans un cadre contraint ; cover peut rogner. Pour une hauteur naturelle, regarde aussi height et aspect-ratio.",".artwork-single__main-image img { height: auto; object-fit: contain; }"],
    ["Adapter seulement le mobile","telephone écran responsive media query","Une requête média limite le changement à une largeur de fenêtre. Compare les aperçus mobile et ordinateur avant de retenir la règle.","@media (max-width: 767px) {\n  .artwork-single__title { font-size: 2rem; }\n}"],
    ["Disposer des éléments côte à côte","flex grille colonne layout display","Flex convient à une ligne ou une colonne. Grid contrôle rangées et colonnes. Sur la mosaïque existante, changer display court-circuite son calcul.",".atelier-entete ul { display: flex; flex-wrap: wrap; gap: 1rem; }"],
    ["Comprendre pourquoi une règle ne gagne pas","important cascade barrée spécificité ordre hérité","Regarde si la déclaration est barrée, si une règle mobile l’emporte ou si la valeur est posée directement dans style. Précise le sélecteur avant de choisir !important.","body.home .mvp-hero h1 { font-size: 3rem; }"],
    ["Changer un texte, une image ou un ordre","html wordpress gutenberg balise texte contenu modifier","Le CSS change l’apparence. Pour le texte d’Accueil ou d’À propos, ouvre la page WordPress ; le titre et l’image d’une œuvre viennent de sa fiche produit. Le gabarit PHP décide de leur ordre.","<!-- Exemple : class sert à cibler une balise avec le CSS. -->\n<h1 class=\"artwork-single__title\">Titre de l’œuvre</h1>"]
  ],
  seances: [
    ["1 · Trouver d’où vient un élément", [
      ["accueil","Trouve le titre de l’accueil.","Indice : sélectionne un mot du titre, puis remonte au bloc parent H1. Ouvre les styles calculés et cherche la règle qui fixe la taille."],
      ["oeuvre","Repère le titre et la grande image d’une œuvre.","Indice : distingue le gabarit PHP qui place l’image des données WooCommerce qui choisissent le tableau."],
      ["a-propos","Distingue le texte de sa mise en page.","Indice : le paragraphe vient du contenu WordPress. Cherche ses classes et les règles actives avant de penser à modifier le HTML."]
    ]],
    ["2 · Modifier et comparer", [
      ["galerie","Prépare deux espacements de galerie.","Indice : utilise le parent de plusieurs cartes pour l’horizontal et une carte pour --espace-oeuvre. Observe le nombre d’éléments ciblés avant de valider."],
      ["accueil","Crée un titre plus discret uniquement sur mobile.","Indice : choisis le mode écran mobile et limite la règle au mobile. Passe sur ordinateur pour confirmer la portée."],
      ["oeuvre","Enregistre une variante puis retrouve l’original.","Indice : ajoute la règle à l’essai, nomme la variante et utilise le bouton de comparaison. Exporte le CSS quand tu as fini."]
    ]],
    ["3 · Répéter la visite", [
      ["prestations","Simule « Je veux que cette section respire plus ».","Indice : demande d’abord si Djilali parle de l’espace dedans ou autour. Essaie deux valeurs de padding ou de margin."],
      ["contact","Décide ce que tu ferais après le rendez-vous.","Indice : changer l’ordre des champs touche à la structure. Garde la demande dans l’outil de suggestions, sans tenter de faire passer cela pour un réglage CSS."]
    ]]
  ]
};
