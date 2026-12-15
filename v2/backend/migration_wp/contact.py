import json
import logging
import secrets
from datetime import datetime, timezone
from uuid import uuid4, UUID
from django.conf import settings
from django.core import signing
from django.core.exceptions import ValidationError
from django.core.mail import EmailMessage
from django.core.validators import validate_email
from django.db import transaction
from django.http import JsonResponse
from django.utils.crypto import salted_hmac
from django.views.decorators.csrf import csrf_exempt
from .models import ContactRecu, QuotaContact

def reponse(d, statut=200):
    r=JsonResponse(d,status=statut)
    r["Cache-Control"]="no-store"
    r["X-Robots-Tag"]="noindex, nofollow"
    return r

def quota(cle, maximum):
    QuotaContact.objects.get_or_create(cle=cle)
    q=QuotaContact.objects.select_for_update().get(cle=cle)
    if q.compte>=maximum:return False
    q.compte+=1;q.save(update_fields=["compte"])
    return True

@csrf_exempt
def contact(request):
    # Seul le relais Next connait cette cle ; elle ne quitte jamais les serveurs.
    cle=request.headers.get("X-Contact-Key", "")
    if not settings.CONTACT_RELAY_KEY or not secrets.compare_digest(cle.encode(),settings.CONTACT_RELAY_KEY.encode()):
        return reponse({"detail":"Accès refusé."},403)
    if request.method=="GET":
        return reponse({"jeton":signing.dumps({"id":str(uuid4())},salt="contact-v2")})
    if request.method!="POST":return reponse({"detail":"Méthode refusée."},405)
    try:
        if len(request.body)>16384:raise ValueError
        d=json.loads(request.body)
        if not isinstance(d,dict):raise ValueError
        if d.get("societe"):raise ValueError
        ticket=signing.loads(d.get("jeton",""),salt="contact-v2",max_age=3600)
        ident=UUID(ticket["id"])
        champs={}
        for cle,minimum,maximum in [("nom",1,100),("email",3,254),("sujet",0,200),("message",10,6000)]:
            v=d.get(cle,"")
            if not isinstance(v,str) or not minimum<=len(v.strip())<=maximum:raise ValueError
            if cle!="message" and any(c in v for c in "\r\n\x00"):raise ValueError
            champs[cle]=v.strip()
        validate_email(champs["email"])
        if d.get("accord")is not True:raise ValueError
    except (ValueError,TypeError,KeyError,ValidationError,signing.BadSignature):
        return reponse({"detail":"Vérifiez les champs et réessayez."},400)
    if settings.EMAIL_BACKEND!="django.core.mail.backends.smtp.EmailBackend" and not getattr(settings,"CONTACT_TEST",False):
        return reponse({"detail":"L’envoi est momentanément indisponible. Votre texte est conservé dans le formulaire."},503)
    with transaction.atomic():
        precedent=ContactRecu.objects.filter(identifiant=ident).first()
        if precedent:
            if precedent.statut=="envoye":return reponse({"envoye":True})
            return reponse({"detail":"Ce message est déjà en cours de traitement ou n’a pas pu être envoyé."},409)
        heure=datetime.now(timezone.utc).strftime("%Y%m%d%H")
        empreinte=salted_hmac("quota-contact",champs["email"].lower()).hexdigest()
        if not quota("global:"+heure,20) or not quota(empreinte+":"+heure,3):
            return reponse({"detail":"Trop de tentatives. Merci de réessayer plus tard."},429)
        entree,cree=ContactRecu.objects.get_or_create(identifiant=ident,defaults=champs)
        if not cree:return reponse({"detail":"Ce message est déjà en cours de traitement."},409)
    try:
        mail=EmailMessage(
            subject="Contact galerie : "+(champs["sujet"]or champs["nom"]),
            body="Nom : "+champs["nom"]+"\nEmail : "+champs["email"]+"\n\n"+champs["message"],
            from_email=settings.DEFAULT_FROM_EMAIL,to=[settings.CONTACT_DESTINATAIRE],
            reply_to=[champs["email"]],
        )
        if mail.send(fail_silently=False)!=1:raise RuntimeError
    except Exception:
        # Ne pas journaliser l'exception SMTP : elle peut contenir des identifiants.
        ContactRecu.objects.filter(pk=entree.pk).update(statut="echec")
        logging.getLogger(__name__).warning("Envoi de contact indisponible.")
        return reponse({"detail":"Le message n’a pas pu être envoyé. Votre texte est conservé dans le formulaire."},503)
    ContactRecu.objects.filter(pk=entree.pk).update(statut="envoye")
    return reponse({"envoye":True})
