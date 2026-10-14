(() => {
    'use strict';

    // Les lignes fines gardent l'ordre du catalogue et de la navigation au clavier.
    document.querySelectorAll('.woocommerce-shop ul.products, .tax-product_cat ul.products, .tax-product_tag ul.products').forEach((grille) => {
        grille.classList.add('galerie-mosaique');
        const cartes = Array.from(grille.children).filter((carte) => carte.matches('li.product'));
        let attente = false;

        function disposer() {
            attente = false;
            const style = getComputedStyle(grille);
            const ligne = parseFloat(style.gridAutoRows);
            const espace = parseFloat(style.rowGap) || 0;
            if (style.display !== 'grid' || !ligne) return;

            cartes.forEach((carte) => { carte.style.gridRowEnd = 'auto'; });
            const hauteurs = cartes.map((carte) => carte.offsetHeight);
            cartes.forEach((carte, index) => {
                carte.style.gridRowEnd = `span ${Math.max(1, Math.ceil((hauteurs[index] + espace) / (ligne + espace)))}`;
            });
        }

        function programmer() {
            if (attente) return;
            attente = true;
            requestAnimationFrame(disposer);
        }

        grille.querySelectorAll('img').forEach((img) => {
            const largeur = Number(img.getAttribute('width'));
            const hauteur = Number(img.getAttribute('height'));
            if (largeur > 0 && hauteur > 0) {
                img.style.setProperty('--galerie-ratio', `${largeur} / ${hauteur}`);
            }
            img.addEventListener('load', programmer);
            img.addEventListener('error', programmer);
        });
        if ('ResizeObserver' in window) {
            let largeur = 0;
            new ResizeObserver((entrees) => {
                const nouvelle = entrees[0].contentRect.width;
                if (nouvelle !== largeur) {
                    largeur = nouvelle;
                    programmer();
                }
            }).observe(grille);
            // Les images differees et les cartels peuvent changer apres le premier rendu.
            const contenus = new ResizeObserver(programmer);
            grille.querySelectorAll('img, .product-details').forEach((contenu) => contenus.observe(contenu));
        }
        window.addEventListener('resize', programmer);
        if (document.fonts) document.fonts.ready.then(programmer);
        programmer();
    });
})();
