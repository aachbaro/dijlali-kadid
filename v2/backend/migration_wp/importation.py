import hashlib
import json
from collections import Counter
from decimal import Decimal
from pathlib import Path, PurePosixPath
from uuid import UUID, uuid5

from django.db import transaction
from django.conf import settings
from django.forms.models import model_to_dict
from .models import EnregistrementSource, LotImport, ObjetCatalogue, PageImportee, MediaImporte, MessageArchive

class ErreurImport(ValueError):
    pass

def empreinte(donnees):
    return hashlib.sha256(json.dumps(donnees,sort_keys=True,ensure_ascii=False,default=str,separators=(",",":")).encode()).hexdigest()

def fichier_sur(racine, relatif):
    if not isinstance(relatif,str) or not relatif or chr(92) in relatif:
        raise ErreurImport("Chemin de fichier invalide.")
    chemin=PurePosixPath(relatif)
    if chemin.is_absolute() or any(p in (".","..") for p in chemin.parts):
        raise ErreurImport("Chemin de fichier non autorise.")
    cible=(racine/relatif).resolve(strict=True)
    if not cible.is_relative_to(racine) or not cible.is_file():
        raise ErreurImport("Fichier hors export ou absent.")
    return cible

def hacher_fichier(fichier):
    with fichier.open("rb") as flux:
        return hashlib.file_digest(flux,"sha256").hexdigest()

def charger(dossier):
    racine=Path(dossier).resolve(strict=True)
    brut=fichier_sur(racine,"manifest.json").read_bytes()
    manifeste=json.loads(brut)
    if manifeste.get("usage")=="apercu_public_local" and settings.DATABASES["default"]["ENGINE"]!="django.db.backends.sqlite3":
        raise ErreurImport("Le lot public de rendez-vous est reserve a la copie SQLite locale.")
    if manifeste.get("format") != 1:raise ErreurImport("Version de format non prise en charge.")
    source=UUID(manifeste["source_uuid"])
    fichier=fichier_sur(racine,manifeste["records"]["path"])
    if hacher_fichier(fichier)!=manifeste["records"]["sha256"]:raise ErreurImport("Empreinte des enregistrements invalide.")
    fichiers={}
    for entree in manifeste["files"]:
        nom=entree["path"]
        if not nom.startswith("files/") or nom in fichiers:raise ErreurImport("Liste de fichiers invalide.")
        f=fichier_sur(racine,nom)
        if f.stat().st_size != entree["size"] or hacher_fichier(f)!=entree["sha256"]:raise ErreurImport("Fichier incomplet ou corrompu.")
        fichiers[nom]=entree
    lignes=[];cles=set();compte=Counter()
    with fichier.open(encoding="utf-8-sig") as flux:
        for ligne in flux:
            objet=json.loads(ligne)
            t=objet["type"];ident=objet["id"]
            if not isinstance(t,str) or len(t)>100 or not isinstance(ident,str) or not ident or len(ident)>100:raise ErreurImport("Identifiant invalide.")
            if (t,ident) in cles:raise ErreurImport("Identifiant source duplique.")
            cles.add((t,ident));compte[t]+=1;lignes.append(objet)
    if dict(compte)!=manifeste["counts"]:raise ErreurImport("Comptages differents du manifeste.")
    termes={i for t,i in cles if t=="terme"}
    pieces={i for t,i in cles if t=="attachment"}
    for objet in lignes:
        d=objet["data"]
        if not isinstance(d,dict):continue
        for terme in d.get("termes",[]):
            if str(terme) not in termes:raise ErreurImport("Relation de taxonomie absente.")
        for langue,ident in d.get("traductions",{}).items() if isinstance(d.get("traductions"),dict) else []:
            if (objet["type"],str(ident)) not in cles:raise ErreurImport("Traduction absente du lot.")
        if objet["type"]=="product":
            for ident in d.get("meta",{}).get("_thumbnail_id",[]):
                if ident and str(ident)!="0" and str(ident) not in pieces:raise ErreurImport("Image principale absente du lot.")
        if objet["type"]=="attachment":
            for nom in d["media"]["files"]:
                if nom not in fichiers:raise ErreurImport("Media reference sans fichier verifie.")
    return racine,manifeste,source,hashlib.sha256(brut).hexdigest(),lignes

def projection(objet,fichiers):
    t=objet["type"];d=objet["data"];p=d.get("post",{}) if isinstance(d,dict) else {}
    if t=="product":
        c=d["catalogue"]
        valeurs={k:c[k] for k in ("nature","devise","stock_gere","etat_stock","etat_oeuvre","exposition_seule")}
        valeurs.update(titre=p["post_title"],description=p["post_content"],extrait=p["post_excerpt"],statut=p["post_status"],
                       langue=d["langue"],chemin=d["chemin"],prix=None if c["prix"] is None else Decimal(str(c["prix"])),
                       quantite=None if c["quantite"] is None else Decimal(str(c["quantite"])),
                       proprietes={k:v for k,v in d.get("meta",{}).items() if k.startswith(("_artwork_","_service_"))})
        return ObjetCatalogue,valeurs
    if t in ("page","post"):
        return PageImportee,dict(titre=p["post_title"],html_original=p["post_content"],statut=p["post_status"],langue=d["langue"],chemin=d["chemin"])
    if t=="attachment":
        return MediaImporte,dict(chemin=d["media"]["path"],fichiers=[fichiers[p] for p in d["media"]["files"]],texte_alternatif=d["media"]["alt"],public=False)
    if t=="djs_message":
        return MessageArchive,dict(titre=p["post_title"],corps=p["post_content"],qualification="a_trier",actif=False)
    return None,None

def empreinte_cible(cible):
    return empreinte(model_to_dict(cible,exclude=["id","origine","photo_v2","revision"]))

def importer(dossier,simulation=False):
    racine,manifeste,source,sha,lignes=charger(dossier)
    rapport={"crees":0,"modifies":0,"inchanges":0,"fichiers_verifies":len(manifeste["files"]),"comptages":manifeste["counts"],"simulation":simulation}
    with transaction.atomic():
        fichiers={f["path"]:f for f in manifeste["files"]}
        existants={(x.type_objet,x.ancien_id):x for x in EnregistrementSource.objects.select_for_update().filter(source=source)}
        decisions=[]
        for objet in lignes:
            t=objet["type"];ident=objet["id"];d=objet["data"]
            e=existants.get((t,ident));modele,valeurs=projection(objet,fichiers)
            h=empreinte({"data":d,"fichiers":valeurs["fichiers"]}) if modele is MediaImporte else empreinte(d)
            cible=modele.objects.filter(origine=e).first() if modele and e else None
            if e and modele and (not cible or empreinte_cible(cible)!=e.projection):
                raise ErreurImport("Conflit : la cible V2 a ete modifiee. Aucun ecrasement effectue.")
            action="crees" if not e else "inchanges" if e.empreinte==h else "modifies"
            rapport[action]+=1;decisions.append((objet,e,h,modele,valeurs,action))
        if simulation:return rapport
        lot,cree=LotImport.objects.get_or_create(identifiant=uuid5(source,sha),defaults={"source":source,"empreinte_manifeste":sha,"rapport":rapport})
        for objet,e,h,modele,valeurs,action in decisions:
            if action=="inchanges":continue
            if e is None:e=EnregistrementSource(source=source,type_objet=objet["type"],ancien_id=objet["id"])
            e.empreinte=h;e.donnees=objet["data"];e.lot=lot;e.save()
            if modele:
                cible,_=modele.objects.update_or_create(origine=e,defaults=valeurs)
                cible.refresh_from_db()
                e.projection=empreinte_cible(cible);e.save(update_fields=["projection"])
    return rapport
