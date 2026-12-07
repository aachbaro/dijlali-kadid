import json
import secrets
from django.conf import settings
from django.db import transaction
from django.http import JsonResponse
from django.views.decorators.csrf import csrf_exempt
from django.views.decorators.http import require_GET
from .models import EtatVisuel, RevisionVisuelle, ObjetCatalogue

DEFAUT={
    "titre_ligne1":"Peindre",
    "titre_ligne2":"la lumière.",
    "introduction":"Des reflets de Venise aux horizons de la Méditerranée. Entrez dans l’univers pictural de Djilali Kadid.",
    "palette":"papier","mouvement":"doux","espacement":48,"taille_titre":142,"oeuvre_accueil":0,
}

def reponse(d,status=200):
    r=JsonResponse(d,status=status)
    r["Cache-Control"]="no-store";r["X-Robots-Tag"]="noindex, nofollow"
    return r

def etat():
    e=EtatVisuel.objects.select_related("revision").filter(pk=1).first()
    return {"revision":e.revision_id if e and e.revision_id else 0,"valeurs":e.revision.valeurs if e and e.revision else DEFAUT}

def verifier(v):
    if not isinstance(v,dict) or set(v)!=set(DEFAUT):raise ValueError
    for cle,maximum in [("titre_ligne1",50),("titre_ligne2",60),("introduction",260)]:
        if not isinstance(v[cle],str) or not v[cle].strip() or len(v[cle])>maximum or any(c in v[cle]for c in "<>"):raise ValueError
    if v["palette"] not in ("papier","sable","nuit") or v["mouvement"] not in ("doux","immobile"):raise ValueError
    for cle,minimum,maximum in [("espacement",20,90),("taille_titre",82,180),("oeuvre_accueil",0,2147483647)]:
        if type(v[cle])is not int or not minimum<=v[cle]<=maximum:raise ValueError
    if v["oeuvre_accueil"] and not ObjetCatalogue.objects.filter(origine__ancien_id=str(v["oeuvre_accueil"]),nature="oeuvre",statut="publish").exists():raise ValueError
    return v

@require_GET
def public(request):
    return reponse(etat())

@csrf_exempt
def atelier(request):
    if not settings.STUDIO_LOCAL or not settings.STUDIO_KEY:return reponse({"detail":"Indisponible."},404)
    attendu="Bearer "+settings.STUDIO_KEY
    if not secrets.compare_digest(request.headers.get("Authorization","").encode(),attendu.encode()):return reponse({"detail":"Accès refusé."},403)
    if request.method=="GET":
        variantes=[{"id":r.pk,"nom":r.nom,"valeurs":r.valeurs}for r in RevisionVisuelle.objects.order_by("-pk")[:30]]
        return reponse({**etat(),"variantes":variantes})
    if request.method!="POST":return reponse({"detail":"Méthode refusée."},405)
    try:
        if len(request.body)>16384:raise ValueError
        d=json.loads(request.body)
        if not isinstance(d,dict):raise ValueError
        if d.get("action")=="enregistrer":
            v=verifier(d.get("valeurs"));nom=d.get("nom","")
            if not isinstance(nom,str)or not nom.strip()or len(nom)>80:raise ValueError
            r=RevisionVisuelle.objects.create(nom=nom.strip(),valeurs=v)
            return reponse({"id":r.pk,"nom":r.nom},201)
        if d.get("action")=="appliquer":
            if type(d.get("id"))is not int or type(d.get("version_attendue"))is not int:raise ValueError
            with transaction.atomic():
                EtatVisuel.objects.get_or_create(pk=1)
                e=EtatVisuel.objects.select_for_update().get(pk=1)
                if (e.revision_id or 0)!=d["version_attendue"]:return reponse({"detail":"L’aperçu a changé depuis votre ouverture. Rechargez avant d’appliquer."},409)
                r=RevisionVisuelle.objects.filter(pk=d["id"]).first()
                if not r:raise ValueError
                verifier(r.valeurs);e.revision=r;e.save(update_fields=["revision"])
            return reponse(etat())
        raise ValueError
    except (ValueError,TypeError):
        return reponse({"detail":"Réglages invalides."},400)
