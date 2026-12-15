import hashlib
import io
import json
import secrets
import time
from pathlib import Path
from urllib.request import Request, urlopen
from urllib.error import HTTPError, URLError
from uuid import uuid4, uuid5, NAMESPACE_URL
from django.conf import settings
from django.contrib.auth import get_user_model
from django.contrib.sessions.backends.db import SessionStore
from django.db import transaction
from django.http import FileResponse, Http404
from django.utils.text import slugify
from django.views.decorators.csrf import csrf_exempt
from PIL import Image, UnidentifiedImageError
from .catalogue import reponse, fichier_image, representer_media, medias_objet, meta, texte_brut
from .contact import quota
from .models import ObjetCatalogue, MediaImporte, PhotosSite, ProfilAdministrateur, EnregistrementSource, LotImport, ContactRecu

def verifier_ancien_compte(identifiant,mot_de_passe,code):
    if not settings.WORDPRESS_AUTH_URL or not settings.WORDPRESS_AUTH_KEY:raise ValueError("La connexion initiale doit être préparée par Adam.")
    req=Request(settings.WORDPRESS_AUTH_URL,data=json.dumps({"identifiant":identifiant,"mot_de_passe":mot_de_passe,"code":code}).encode(),headers={"Content-Type":"application/json","X-Admin-Key":settings.WORDPRESS_AUTH_KEY})
    try:
        with urlopen(req,timeout=15)as r:return json.load(r)
    except HTTPError as e:
        if e.code in (400,401,403):raise ValueError("Identifiant, mot de passe ou code de vérification incorrect.")from None
        raise ValueError("La connexion est momentanément indisponible.")from None
    except (URLError,TimeoutError):raise ValueError("La connexion est momentanément indisponible.")from None

def origine_native(type_objet):
    source=uuid5(NAMESPACE_URL,"djilali-django-natif")
    lot,_=LotImport.objects.get_or_create(identifiant=source,defaults={"source":source,"empreinte_manifeste":"natif","rapport":{}})
    o=EnregistrementSource.objects.create(source=source,type_objet=type_objet,ancien_id=str(uuid4()),donnees={},empreinte="natif",lot=lot)
    o.ancien_id=str(1000000000+o.pk);o.save(update_fields=["ancien_id"])
    return o

def connexion(request):
    d=json.loads(request.body)
    identifiant=d.get("identifiant","");pwd=d.get("mot_de_passe","");code=d.get("code","")
    if not isinstance(identifiant,str)or not isinstance(pwd,str)or not isinstance(code,str)or not identifiant or not pwd or len(identifiant)>254 or len(pwd)>1024 or len(code)>40:raise ValueError("Renseignez votre identifiant et votre mot de passe.")
    with transaction.atomic():
        plage=str(int(time.time())//900)
        empreinte=hashlib.sha256(identifiant.casefold().encode()).hexdigest()
        if not quota("admin-global:"+plage,40)or not quota("admin:"+empreinte+plage,6):return reponse({"detail":"Trop d’essais. Réessayez dans quelques minutes."},429)
    U=get_user_model()
    u=U.objects.filter(username__iexact=identifiant).first()or U.objects.filter(email__iexact=identifiant).first()
    if u and not u.is_active:raise ValueError("Ce compte est désactivé.")
    distant=not u or ProfilAdministrateur.objects.filter(utilisateur=u,verification_wordpress=True).exists()
    if distant:
        ancien=verifier_ancien_compte(identifiant,pwd,code)
        if ancien.get("autorise")is not True:raise ValueError("Connexion refusée.")
        u,_=U.objects.get_or_create(username=ancien["identifiant"])
        u.set_password(pwd);u.is_active=True;u.is_staff=True;u.first_name=ancien.get("nom","")[:150];u.email=ancien.get("email","");u.save()
        ProfilAdministrateur.objects.update_or_create(utilisateur=u,defaults={"verification_wordpress":bool(ancien.get("verification_supplementaire"))})
    elif not u.is_active or not u.is_staff or not u.check_password(pwd):raise ValueError("Identifiant ou mot de passe incorrect.")
    s=SessionStore();s["administrateur"]=u.pk;s["empreinte"]=u.get_session_auth_hash();s.set_expiry(14400);s.create()
    return reponse({"session":s.session_key,"nom":u.first_name or u.username})

def utilisateur(request):
    cle=request.headers.get("X-Admin-Session","")
    if len(cle)!=32:return None,None
    s=SessionStore(session_key=cle);u=get_user_model().objects.filter(pk=s.get("administrateur"),is_active=True,is_staff=True).first()
    if not u or not secrets.compare_digest(s.get("empreinte",""),u.get_session_auth_hash()):return None,None
    return u,s

def oeuvre_admin(o):
    images=medias_objet(o)
    if images:images[0]["url"]="/api/admin/media/"+str(images[0]["id"])+"/"
    return {"id":o.pk,"titre":o.titre,"description":texte_brut(o.description),"extrait":texte_brut(o.extrait),"statut":o.statut,"revision":o.revision,"image":images[0]if images else None,"photo_id":o.photo_v2_id,"annee":meta(o,"_artwork_year"),"hauteur":meta(o,"_artwork_height"),"largeur":meta(o,"_artwork_width"),"technique":meta(o,"_v2_technique")}

@csrf_exempt
def administration(request,action="session",ident=None):
    if not settings.ADMIN_RELAY_KEY or not secrets.compare_digest(request.headers.get("X-Admin-Key","").encode(),settings.ADMIN_RELAY_KEY.encode()):return reponse({"detail":"Accès refusé."},403)
    try:
        if action=="connexion"and request.method=="POST":
            if len(request.body)>16384:raise ValueError("Demande trop volumineuse.")
            return connexion(request)
        u,s=utilisateur(request)
        if not u:return reponse({"detail":"Connectez-vous pour continuer."},401)
        if action=="deconnexion"and request.method=="POST":s.delete();return reponse({"ok":True})
        if action=="media"and request.method=="GET":
            m=MediaImporte.objects.select_related("origine").get(pk=ident)
            f,(_,_,mime),_=fichier_image(m);r=FileResponse(f.open("rb"),content_type=mime);r["Cache-Control"]="private, no-store";return r
        if action=="session"and request.method=="GET":
            choix=PhotosSite.objects.filter(pk=1).first();images=[]
            for m in MediaImporte.objects.select_related("origine").order_by("-pk")[:250]:
                try:d=representer_media(m)
                except Http404:continue
                d["url"]="/api/admin/media/"+str(m.pk)+"/";images.append(d)
            messages=list(ContactRecu.objects.order_by("-cree_le").values("id","nom","email","sujet","message","statut","cree_le")[:50])
            return reponse({"nom":u.first_name or u.username,"oeuvres":[oeuvre_admin(o)for o in ObjetCatalogue.objects.select_related("origine","photo_v2__origine").filter(nature="oeuvre").order_by("-pk")],"medias":images,"photos":{k:getattr(choix,k+"_id")if choix else None for k in ("accueil","peintre","contact")},"messages":messages})
        if action=="upload"and request.method=="POST":
            f=request.FILES.get("photo")
            if not f or f.size>12000000:raise ValueError("Choisissez une image de moins de 12 Mo.")
            b=f.read()
            with Image.open(io.BytesIO(b))as im:
                formats={"JPEG":"jpg","PNG":"png","WEBP":"webp","AVIF":"avif"}
                extension=formats.get(im.format)
                if not extension or im.width*im.height>40000000:raise ValueError("Format d’image non pris en charge.")
                im.verify()
            relatif="files/"+str(uuid4())+"."+extension;chemin=Path(settings.DJILALI_UPLOAD_ROOT)/relatif;chemin.parent.mkdir(parents=True,exist_ok=True)
            with chemin.open("xb")as sortie:sortie.write(b)
            m=MediaImporte.objects.create(origine=origine_native("v2_media"),chemin=relatif,fichiers=[{"path":relatif,"size":len(b),"sha256":hashlib.sha256(b).hexdigest()}],texte_alternatif=request.POST.get("alt","")[:200],public=False)
            return reponse({"id":m.pk,"url":"/api/admin/media/"+str(m.pk)+"/"},201)
        if request.method!="POST":return reponse({"detail":"Méthode refusée."},405)
        if len(request.body)>32768:raise ValueError("Texte trop long.")
        d=json.loads(request.body)
        if action=="photos":
            with transaction.atomic():
                p,_=PhotosSite.objects.get_or_create(pk=1)
                for cle in ("accueil","peintre","contact"):
                    valeur=d.get(cle)
                    if valeur is not None:
                        m=MediaImporte.objects.select_related("origine").get(pk=valeur);fichier_image(m)
                    setattr(p,cle+"_id",valeur)
                p.save()
            return reponse({"ok":True})
        if action=="oeuvre":
            titre=d.get("titre","")
            if not isinstance(titre,str)or not titre.strip()or len(titre)>200:raise ValueError("Ajoutez un titre de moins de 200 caractères.")
            if d.get("statut")not in ("publish","draft"):raise ValueError("Choisissez un statut valide.")
            for champ in ("description","extrait","annee","hauteur","largeur","technique"):
                if not isinstance(d.get(champ,""),str)or len(d.get(champ,""))>(12000 if champ=="description"else 2000 if champ=="extrait"else 200):raise ValueError("Un des textes est trop long.")
            with transaction.atomic():
                if d.get("id"):
                    o=ObjetCatalogue.objects.select_for_update().select_related("origine").get(pk=d["id"],nature="oeuvre")
                    if d.get("revision")!=o.revision:return reponse({"detail":"Cette peinture a changé. Rechargez la liste avant de modifier."},409)
                else:
                    origine=origine_native("v2_oeuvre")
                    o=ObjetCatalogue(origine=origine,nature="oeuvre",statut="draft",langue="fr",chemin="/product/"+(slugify(titre)or"peinture")+"-"+str(origine.pk)+"/",devise="EUR",etat_stock="instock",etat_oeuvre="available")
                o.titre=titre.strip();o.description=d.get("description","");o.extrait=d.get("extrait","");o.statut=d["statut"]
                for cle,champ in [("_artwork_year","annee"),("_artwork_height","hauteur"),("_artwork_width","largeur"),("_v2_technique","technique")]:o.proprietes[cle]=[d.get(champ,"")]
                if d.get("photo_id"):
                    m=MediaImporte.objects.select_related("origine").get(pk=d["photo_id"]);fichier_image(m);o.photo_v2=m
                if o.statut=="publish"and not medias_objet(o):raise ValueError("Ajoutez une photo avant de rendre la peinture visible.")
                o.revision+=1;o.save()
            return reponse({"ok":True,"id":o.pk})
        return reponse({"detail":"Page introuvable."},404)
    except (ValueError,TypeError,KeyError,OSError,UnidentifiedImageError,Image.DecompressionBombError)as e:
        message=str(e)if isinstance(e,ValueError)and str(e).endswith('.')else"Vérifiez les informations et réessayez."
        return reponse({"detail":message},400)
    except (ObjetCatalogue.DoesNotExist,MediaImporte.DoesNotExist,Http404):return reponse({"detail":"Cette peinture ou cette image n’est plus disponible."},404)
