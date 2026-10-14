(() => {
    'use strict';
    const form = document.getElementById('djilali-contact-form');
    if (!form) return;
    const button = form.querySelector('button[type="submit"]');
    const message = form.querySelector('#djilali-contact-msg');
    const label = button.textContent.trim();
    const english = document.documentElement.lang.startsWith('en');
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled || !form.reportValidity()) return;
        button.disabled = true;
        button.textContent = english ? 'Sending…' : 'Envoi en cours…';
        message.hidden = true;
        try {
            const response = await fetch(form.dataset.url, {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(form)))});
            const result = await response.json();
            const success = response.ok && result.success;
            message.classList.toggle('djilali-formulaire__message--succes', success);
            message.textContent = success ? (english ? 'Thank you, your message has been sent.' : 'Merci, votre message a bien été envoyé.') : (result.message || (english ? 'Please try again later.' : 'Merci de réessayer plus tard.'));
            if (success) form.reset();
        } catch {
            message.classList.remove('djilali-formulaire__message--succes');
            message.textContent = english ? 'Network error. Please try again.' : 'Erreur réseau. Merci de réessayer.';
        } finally {
            message.hidden = false;
            button.disabled = false;
            button.textContent = label;
        }
    });
})();
