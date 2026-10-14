(() => {
    'use strict';

    // Les lignes fines gardent l'ordre du catalogue et de la navigation au clavier.
    document.querySelectorAll('.woocommerce-shop ul.products, .tax-product_cat ul.products, .tax-product_tag ul.products, .home .woocommerce ul.products, .galerie-catalogue .woocommerce ul.products').forEach((grille) => {
        if (grille.closest('.mvp-home-services')) return;
        if (document.body.classList.contains('home') && !grille.querySelector('li.product.product_cat-oeuvres-originales')) return;
        grille.closest('.woocommerce')?.classList.add('galerie-oeuvres');
        grille.classList.add('galerie-mosaique');
        const cartes = Array.from(grille.children).filter((carte) => carte.matches('li.product'));
        let attente = false;
        const visibles = new WeakSet();
        const chargees = new WeakSet();
        const mouvementReduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const programmees = new WeakSet();
        let prochainFondu = performance.now() + 250;

        function apparaitre(carte) {
            if (visibles.has(carte) && chargees.has(carte) && !programmees.has(carte)) {
                programmees.add(carte);
                const maintenant = performance.now();
                const debut = mouvementReduit ? maintenant : Math.max(maintenant, prochainFondu);
                prochainFondu = debut + 240;
                // La file reste commune aux vagues et aux photos chargees a des instants differents.
                window.setTimeout(() => {
                    requestAnimationFrame(() => requestAnimationFrame(() => carte.classList.add('oeuvre-visible')));
                }, debut - maintenant);
            }
        }

        const observation = !mouvementReduit && 'IntersectionObserver' in window
            ? new IntersectionObserver((entrees) => {
                entrees.filter((entree) => entree.isIntersecting)
                    .sort((a, b) => (a.boundingClientRect.top - b.boundingClientRect.top) || (a.boundingClientRect.left - b.boundingClientRect.left))
                    .forEach((entree) => {
                    visibles.add(entree.target);
                    apparaitre(entree.target);
                    observation.unobserve(entree.target);
                });
            }, { threshold: 0.05 })
            : null;

        cartes.forEach((carte) => {
            const image = carte.querySelector('img');
            const charger = () => {
                chargees.add(carte);
                apparaitre(carte);
            };
            if (!image || image.complete) charger();
            else {
                image.addEventListener('load', charger, { once: true });
                image.addEventListener('error', charger, { once: true });
            }
            if (observation) observation.observe(carte);
            else {
                visibles.add(carte);
                apparaitre(carte);
            }
        });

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
