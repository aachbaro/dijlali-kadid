(() => {
    'use strict';
    const formulaire = document.getElementById('djilali-prestation-form');
    if (!formulaire) return;
    const anglais = document.documentElement.lang.startsWith('en');
    const t = (fr, en) => anglais ? en : fr;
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
            afficher(t('Le formulaire est momentanément indisponible. Merci de réessayer.','The form is temporarily unavailable. Please try again.'));
            return;
        }
        bouton.disabled = true;
        bouton.textContent = t('Envoi en cours…','Sending…');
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
                afficher(t('Merci, votre demande a bien été envoyée. Djilali vous répondra rapidement.','Thank you, your request has been sent. Djilali will reply soon.'), true);
                formulaire.reset();
            } else {
                afficher(resultat.message || t('Une erreur est survenue. Merci de réessayer.','Something went wrong. Please try again.'));
            }
        } catch {
            afficher(t('Erreur réseau. Merci de réessayer.','Network error. Please try again.'));
        } finally {
            bouton.disabled = false;
            bouton.textContent = t('Envoyer ma demande','Send request');
            formulaire.removeAttribute('aria-busy');
        }
    });
})();
