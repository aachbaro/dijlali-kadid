import copy
import hashlib
import html
import json
import shutil
from pathlib import Path
from uuid import NAMESPACE_URL,uuid5
from django.core.management.base import BaseCommand,CommandError
from migration_wp.catalogue import catalogue,identifiants_images,images_autorisees,fichier_image,texte_brut
from migration_wp.design import etat
from migration_wp.models import MediaImporte,EnregistrementSource,PageImportee

class Command(BaseCommand):
    help="Exporter uniquement les peintures publiques pour un rendez-vous local, sans prix ni donnees clients."
    def add_arguments(self,p):p.add_argument("destination")
    def handle(self,*args,**options):
        racine=Path(options["destination"]).resolve()
        if racine.exists():raise CommandError("Destination neuve requise.")
        sources=set(catalogue().values_list("origine__source",flat=True))
        if len(sources)!=1:raise CommandError("Une seule source de catalogue est attendue pour cet apercu.")
        racine.mkdir(parents=True,mode=0o700)
        objets=[];fichiers={};medias={};termes=set()
        for o in sorted(catalogue(),key=lambda o:int(o.origine.ancien_id)):
            d=copy.deepcopy(o.origine.donnees)
            d["post"]={k:d["post"].get(k,"")for k in ["post_title","post_content","post_excerpt","post_status"]}
            d["traductions"]={}
            publics={"_artwork_height","_artwork_width","_artwork_depth","_artwork_year","_artwork_certificate","_artwork_status","_artwork_gallery","_thumbnail_id","_product_image_gallery"}
            d["meta"]={k:v for k,v in d.get("meta",{}).items()if k in publics}
            d["catalogue"]={**d["catalogue"],"prix":None,"quantite":None,"stock_gere":False}
            autorises=images_autorisees(o.origine.source)
            for ident in identifiants_images(o):
                if ident not in autorises:continue
                m=MediaImporte.objects.filter(origine__source=o.origine.source,origine__ancien_id=ident).first()
                if not m:continue
                f,_,_=fichier_image(m)
                entree=next(e for e in m.fichiers if e["path"]==m.chemin)
                cible=racine/entree["path"];cible.parent.mkdir(parents=True,exist_ok=True)
                shutil.copyfile(f,cible)
                if hashlib.file_digest(cible.open("rb"),"sha256").hexdigest()!=entree["sha256"]:raise CommandError("Copie de media corrompue.")
                fichiers[entree["path"]]=entree
                medias[ident]={"post":{},"meta":{},"media":{"path":m.chemin,"files":[m.chemin],"alt":m.texte_alternatif}}
            for cle in ("_thumbnail_id","_artwork_gallery","_product_image_gallery"):
                if cle in d["meta"]:
                    d["meta"][cle]=[",".join(i for i in str(v).split(",")if i in medias)for v in d["meta"][cle]]
            termes.update(d.get("termes",[]))
            objets.append({"type":"product","id":o.origine.ancien_id,"data":d})
        for ident,d in medias.items():objets.append({"type":"attachment","id":ident,"data":d})
        for t in EnregistrementSource.objects.filter(source=next(iter(sources)),type_objet="terme",ancien_id__in=[str(i)for i in termes]):
            if any(x["type"]=="terme"and x["id"]==t.ancien_id for x in objets):continue
            d={k:v for k,v in t.donnees.items()if k in ("name","slug","taxonomy","term_id","term_taxonomy_id","parent")}
            objets.append({"type":"terme","id":t.ancien_id,"data":d})
        page=PageImportee.objects.filter(statut="publish",chemin="/a-propos/").first()
        if page:
            texte=texte_brut(page.html_original).split("\n\n")
            paragraphes=[p for p in texte if any(m in p.lower()for m in ("profondément attaché","ses techniques","rencontre avec venise","chaque gouache","sensation pure"))]
            objets.append({"type":"page","id":page.origine.ancien_id,"data":{"post":{"post_title":"Le peintre","post_status":"publish","post_content":"".join("<p>"+html.escape(p)+"</p>"for p in paragraphes)},"meta":{},"langue":"fr","chemin":"/a-propos/"}})
        counts={}
        with (racine/"records.jsonl").open("w",encoding="utf-8")as f:
            for o in objets:
                f.write(json.dumps(o,ensure_ascii=False)+"\n");counts[o["type"]]=counts.get(o["type"],0)+1
        manifeste={"format":1,"usage":"apercu_public_local","source_uuid":str(uuid5(NAMESPACE_URL,"djilali-apercu-public-local")),"counts":counts,
            "records":{"path":"records.jsonl","sha256":hashlib.file_digest((racine/"records.jsonl").open("rb"),"sha256").hexdigest()},"files":list(fichiers.values())}
        (racine/"manifest.json").write_text(json.dumps(manifeste,ensure_ascii=False,indent=2),encoding="utf-8")
        (racine/"design.json").write_text(json.dumps(etat()["valeurs"],ensure_ascii=False),encoding="utf-8")
        self.stdout.write(json.dumps({"objets":counts,"fichiers":len(fichiers),"messages":0,"clients":0,"prix":0}))
