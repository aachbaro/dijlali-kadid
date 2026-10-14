(() => {
    'use strict';
    const formulaire = document.getElementById('djilali-prestation-form');
    if (!formulaire) return;
    const bouton = formulaire.querySelector('#dp-submit');
    const message = formulaire.querySelector('#djilali-prestation-msg');

    function afficher(texte, succes = false) {
        message.textContent = texte;
        message.classList.toggle('djilali-formulaire__message--succes', succes);
        message.hidden = false;
    }

    formulaire.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        if (bouton.disabled || !formulaire.reportValidity()) return;
        if (!formulaire.dataset.url) {
            afficher('Le formulaire est momentanément indisponible. Merci de réessayer.');
            return;
        }
        bouton.disabled = true;
        bouton.textContent = 'Envoi en cours…';
        formulaire.setAttribute('aria-busy', 'true');
        message.hidden = true;
        try {
            const donnees = Object.fromEntries(new FormData(formulaire));
            const reponse = await fetch(formulaire.dataset.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(donnees)
            });
            const resultat = await reponse.json();
            if (reponse.ok && resultat.success) {
                afficher('Merci, votre demande a bien été envoyée. Djilali vous répondra rapidement.', true);
                formulaire.reset();
            } else {
                afficher(resultat.message || 'Une erreur est survenue. Merci de réessayer.');
            }
        } catch {
            afficher('Erreur réseau. Merci de réessayer.');
        } finally {
            bouton.disabled = false;
            bouton.textContent = 'Envoyer ma demande';
            formulaire.removeAttribute('aria-busy');
        }
    });
})();
