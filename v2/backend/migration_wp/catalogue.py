import hashlib
import os
import re
import warnings
from uuid import uuid4
from functools import lru_cache
from html.parser import HTMLParser
from pathlib import Path
from django.conf import settings
from django.db import models
from django.http import FileResponse, Http404, JsonResponse
from django.views.decorators.http import require_GET
from PIL import Image, ImageOps, UnidentifiedImageError
from .importation import fichier_sur
from .models import ObjetCatalogue, MediaImporte, EnregistrementSource, PageImportee, PhotosSite

Image.MAX_IMAGE_PIXELS = 40_000_000
FORMATS = {"JPEG":"image/jpeg","MPO":"image/jpeg","PNG":"image/png","WEBP":"image/webp","GIF":"image/gif","AVIF":"image/avif"}

class Texte(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.morceaux=[];self.masque=0
    def handle_starttag(self,balise,attrs):
        if balise in ("script","style","iframe","object"):self.masque+=1
        if not self.masque and balise in ("p","br","li","h2","h3"):self.morceaux.append("\n")
    def handle_endtag(self,balise):
        if balise in ("script","style","iframe","object") and self.masque:self.masque-=1
        if not self.masque and balise in ("p","li","h2","h3"):self.morceaux.append("\n")
    def handle_data(self,texte):
        if not self.masque:self.morceaux.append(texte)

def texte_brut(html):
    analyse=Texte();analyse.feed(html or "")
    return "\n\n".join(x.strip() for x in "".join(analyse.morceaux).splitlines() if x.strip())

def meta(objet,cle):
    return str(objet.proprietes.get(cle,objet.origine.donnees.get("meta",{}).get(cle,[""]))[0])

def identifiants_images(objet):
    valeurs=[meta(objet,"_thumbnail_id"),meta(objet,"_artwork_gallery"),meta(objet,"_product_image_gallery")]
    return list(dict.fromkeys(i for v in valeurs for i in v.split(",") if re.fullmatch(r"[1-9][0-9]*",i)))

def catalogue():
    return ObjetCatalogue.objects.select_related("origine").filter(nature="oeuvre",statut="publish").order_by("-origine__ancien_id")

def images_autorisees(source):
    ids=set()
    for objet in catalogue().filter(origine__source=source):ids.update(identifiants_images(objet))
    for apport in EnregistrementSource.objects.filter(source=source,type_objet="djs_apport"):
        for liste in apport.donnees.get("meta",{}).get("_apport_fichiers",[]):
            ids.difference_update(liste.split(","))
    return ids

@lru_cache(maxsize=256)
def examiner(chemin,sha,taille,modification):
    fichier=Path(chemin)
    if taille>32_000_000:raise ValueError("Image trop volumineuse.")
    with fichier.open("rb")as f:
        if hashlib.file_digest(f,"sha256").hexdigest()!=sha:raise ValueError("Empreinte invalide.")
    with warnings.catch_warnings():
        warnings.simplefilter("error",Image.DecompressionBombWarning)
        with Image.open(fichier)as image:
            largeur,hauteur=image.size;mime=FORMATS.get(image.format);image.verify()
    if not mime:raise ValueError("Format non autorise.")
    return largeur,hauteur,mime

def fichier_image(media):
    entree=next((f for f in media.fichiers if f["path"]==media.chemin),None)
    if not entree:raise Http404
    try:
        racine=settings.DJILALI_UPLOAD_ROOT if media.origine.type_objet=="v2_media" else settings.DJILALI_EXPORT_ROOT
        fichier=fichier_sur(Path(racine).resolve(),entree["path"])
        stat=fichier.stat()
        if stat.st_size!=entree["size"]:raise ValueError
        dimensions=examiner(str(fichier),entree["sha256"],stat.st_size,stat.st_mtime_ns)
    except (OSError,ValueError,UnidentifiedImageError,Image.DecompressionBombError,Image.DecompressionBombWarning):
        raise Http404 from None
    return fichier,dimensions,entree["sha256"]

def medias_objet(objet):
    if objet.photo_v2_id:
        d=representer_media(objet.photo_v2);d["alt"]=d["alt"]or objet.titre
        return [d]
    autorises=images_autorisees(objet.origine.source)
    resultats=[]
    for ident in identifiants_images(objet):
        if ident not in autorises:continue
        media=MediaImporte.objects.select_related("origine").filter(origine__source=objet.origine.source,origine__ancien_id=ident).first()
        if not media:continue
        try:_,(largeur,hauteur,_),_=fichier_image(media)
        except Http404:continue
        resultats.append({"id":media.pk,"url":"/medias/"+str(media.pk)+"/","alt":media.texte_alternatif or objet.titre,"largeur":largeur,"hauteur":hauteur})
    return resultats

def representer(objet):
    images=medias_objet(objet)
    return {
        "id":objet.pk,"reference":int(objet.origine.ancien_id),"titre":objet.titre,"chemin":objet.chemin,
        "image":images[0] if images else None,
    }

def reponse(donnees,statut=200):
    r=JsonResponse(donnees,status=statut)
    r["Cache-Control"]="no-store"
    r["X-Robots-Tag"]="noindex, nofollow"
    return r

@require_GET
def liste(request):
    try:
        page=int(request.GET.get("page","1"))
        if page<1:raise ValueError
    except ValueError:return reponse({"detail":"Page invalide."},400)
    objets=sorted(catalogue(),key=lambda o:int(o.origine.ancien_id),reverse=True)
    total=len(objets);pages=max(1,(total+11)//12)
    if page>pages:raise Http404
    return reponse({"total":total,"page":page,"pages":pages,"resultats":[representer(o)for o in objets[(page-1)*12:page*12]]})

@require_GET
def detail(request,slug):
    objet=catalogue().filter(chemin="/product/"+slug+"/").first()
    if not objet:raise Http404
    d=representer(objet)
    termes=EnregistrementSource.objects.filter(source=objet.origine.source,type_objet="terme",ancien_id__in=[str(t)for t in objet.origine.donnees.get("termes",[])])
    techniques=[t.donnees["name"]for t in termes if t.donnees.get("taxonomy")=="technique"]
    dimensions=[]
    for cle,libelle in [("_artwork_height","H"),("_artwork_width","L"),("_artwork_depth","P")]:
        valeur=meta(objet,cle)
        if valeur:dimensions.append(valeur+" cm ("+libelle+")")
    d.update(description=texte_brut(objet.description),extrait=texte_brut(objet.extrait),
        images=medias_objet(objet),technique=meta(objet,"_v2_technique") or ", ".join(techniques),dimensions=" × ".join(dimensions),
        annee=meta(objet,"_artwork_year"),certificat=meta(objet,"_artwork_certificate")=="1",
        statut="exposition" if objet.exposition_seule else "vendue" if objet.etat_stock=="outofstock" or objet.etat_oeuvre=="sold" else "reservee" if objet.etat_oeuvre=="reserved" else "disponible")
    return reponse(d)

@require_GET
def image(request,ident):
    media=MediaImporte.objects.select_related("origine").filter(pk=ident).first()
    if not media:raise Http404
    utilise=ObjetCatalogue.objects.filter(nature="oeuvre",statut="publish",photo_v2=media).exists()or PhotosSite.objects.filter(models.Q(accueil=media)|models.Q(peintre=media)|models.Q(contact=media)).exists()
    if not utilise and media.origine.ancien_id not in images_autorisees(media.origine.source):raise Http404
    fichier,(_,_,mime),sha=fichier_image(media)
    largeur=request.GET.get("largeur")
    if largeur is not None:
        if largeur not in ("320","640","960","1440","1920","2560"):
            return reponse({"detail":"Format invalide."},400)
        # La source reste intacte ; les copies sont partagees entre les workers.
        dossier=Path(settings.DJILALI_UPLOAD_ROOT)/".variantes"
        dossier.mkdir(parents=True,exist_ok=True)
        cible=dossier/(sha+"-w"+largeur+"-v1.webp")
        if not cible.exists():
            temporaire=dossier/(str(uuid4())+".tmp")
            try:
                with Image.open(fichier)as original:
                    icc=original.info.get("icc_profile")
                    copie=ImageOps.exif_transpose(original)
                    copie.thumbnail((int(largeur),int(largeur)*4),Image.Resampling.LANCZOS)
                    copie=copie.convert("RGBA"if "A"in copie.getbands()else "RGB")
                    options={"icc_profile":icc}if icc else {}
                    copie.save(temporaire,format="WEBP",quality=86,method=4,**options)
                os.replace(temporaire,cible)
            finally:temporaire.unlink(missing_ok=True)
        fichier=cible;mime="image/webp";sha=sha+"-w"+largeur+"-v1"
    if request.headers.get("If-None-Match")==('"'+sha+'"'):
        from django.http import HttpResponse
        r=HttpResponse(status=304)
    else:
        r=FileResponse(fichier.open("rb"),content_type=mime)
    r["Cache-Control"]="private, max-age=3600"
    r["ETag"]='"'+sha+'"'
    r["X-Content-Type-Options"]="nosniff"
    r["X-Robots-Tag"]="noindex"
    return r

@require_GET
def peintre(request):
    texte=(Path(__file__).parent/"contenus"/"biographie-djilali.txt").read_text(encoding="utf-8")
    return reponse({"paragraphes":[p.strip()for p in re.split(r"\n\s*\n",texte)if p.strip()]})

def representer_media(media):
    _,(largeur,hauteur,_),_=fichier_image(media)
    return {"id":media.pk,"url":"/medias/"+str(media.pk)+"/","alt":media.texte_alternatif,"largeur":largeur,"hauteur":hauteur}

@require_GET
def photos(request):
    choix=PhotosSite.objects.filter(pk=1).first()
    return reponse({cle:representer_media(getattr(choix,cle))if choix and getattr(choix,cle+"_id")else None for cle in ("accueil","peintre","contact")})
