import hashlib
import json
from pathlib import Path
from tempfile import TemporaryDirectory
from uuid import uuid4
from django.contrib.auth import get_user_model
from django.test import TestCase
from .importation import importer, ErreurImport
from .models import EnregistrementSource, LotImport, ObjetCatalogue, MessageArchive

class ImportationTests(TestCase):
    def setUp(self):
        self.temp=TemporaryDirectory();self.addCleanup(self.temp.cleanup)
        self.racine=Path(self.temp.name);(self.racine/"files").mkdir()
        (self.racine/"files/image.jpg").write_bytes(b"fixture-image-synthetique")
        self.source=str(uuid4())
        self.objets=[
            {"type":"attachment","id":"10","data":{"post":{},"meta":{},"media":{"path":"files/image.jpg","files":["files/image.jpg"],"alt":"Image synthétique"}}},
            {"type":"product","id":"20","data":{"post":{"post_title":"Œuvre de test","post_content":"Texte exact","post_excerpt":"","post_status":"publish"},
              "meta":{"_thumbnail_id":["10"]},"langue":"fr","chemin":"/product/oeuvre-de-test/","catalogue":{"nature":"oeuvre","prix":"550.00","devise":"EUR","stock_gere":True,"quantite":1,"etat_stock":"instock","etat_oeuvre":"available","exposition_seule":False}}},
            {"type":"djs_message","id":"30","data":{"post":{"post_title":"Fixture","post_content":"Message de test synthétique"}}},
        ]
        self.ecrire()
    def ecrire(self):
        donnees=b"".join((json.dumps(x,ensure_ascii=False)+"\n").encode() for x in self.objets)
        (self.racine/"records.jsonl").write_bytes(donnees)
        counts={}
        for x in self.objets:counts[x["type"]]=counts.get(x["type"],0)+1
        self.manifeste={"format":1,"source_uuid":self.source,"counts":counts,
            "records":{"path":"records.jsonl","sha256":hashlib.sha256(donnees).hexdigest()},
            "files":[{"path":"files/image.jpg","size":len((self.racine/"files/image.jpg").read_bytes()),
                      "sha256":hashlib.sha256((self.racine/"files/image.jpg").read_bytes()).hexdigest()}]}
        self.manifeste_ecrire()
    def manifeste_ecrire(self):
        (self.racine/"manifest.json").write_text(json.dumps(self.manifeste),encoding="utf-8")
    def test_simulation_sans_ecriture(self):
        self.assertEqual(importer(self.racine,True)["crees"],3)
        self.assertEqual(LotImport.objects.count(),0)
        self.assertEqual(EnregistrementSource.objects.count(),0)
    def test_reimport_identique_et_messages_inactifs(self):
        importer(self.racine)
        r=importer(self.racine)
        self.assertEqual((r["crees"],r["modifies"],r["inchanges"]),(0,0,3))
        self.assertEqual(ObjetCatalogue.objects.count(),1)
        self.assertFalse(MessageArchive.objects.get().actif)
        self.assertEqual(LotImport.objects.count(),1)
    def test_source_modifiee_met_a_jour_sans_doublon(self):
        importer(self.racine)
        self.objets[1]["data"]["post"]["post_title"]="Titre changé à la source";self.ecrire()
        self.assertEqual(importer(self.racine)["modifies"],1)
        self.assertEqual(ObjetCatalogue.objects.get().titre,"Titre changé à la source")
    def test_modification_v2_protegee_meme_si_source_inchangee(self):
        importer(self.racine)
        ObjetCatalogue.objects.update(titre="Edition locale à conserver")
        with self.assertRaises(ErreurImport):importer(self.racine)
        self.assertEqual(ObjetCatalogue.objects.get().titre,"Edition locale à conserver")
    def test_fichier_corrompu_refuse_avant_ecriture(self):
        (self.racine/"files/image.jpg").write_bytes(b"corrompu")
        with self.assertRaises(ErreurImport):importer(self.racine)
        self.assertEqual(EnregistrementSource.objects.count(),0)
    def test_media_remplace_meme_chemin_detecte(self):
        importer(self.racine)
        (self.racine/"files/image.jpg").write_bytes(b"nouvelle-image-valide")
        self.ecrire()
        self.assertEqual(importer(self.racine)["modifies"],1)
        self.assertEqual(importer(self.racine)["modifies"],0)
    def test_traversee_repertoires_refusee(self):
        self.manifeste["files"][0]["path"]="files/../../autre.jpg";self.manifeste_ecrire()
        with self.assertRaises(ErreurImport):importer(self.racine)
    def test_doublon_source_refuse(self):
        self.objets.append(self.objets[1]);self.ecrire()
        with self.assertRaises(ErreurImport):importer(self.racine)
    def test_relation_manquante_refusee(self):
        self.objets[1]["data"]["meta"]["_thumbnail_id"]=["999"];self.ecrire()
        with self.assertRaises(ErreurImport):importer(self.racine)
    def test_absence_dans_lot_suivant_ne_supprime_pas(self):
        importer(self.racine)
        self.objets=self.objets[:-1];self.ecrire();importer(self.racine)
        self.assertEqual(MessageArchive.objects.count(),1)
    def test_deux_sources_restent_distinctes(self):
        importer(self.racine);self.source=str(uuid4());self.ecrire();importer(self.racine)
        self.assertEqual(ObjetCatalogue.objects.count(),2)
    def test_api_privee_et_aucun_contenu_de_message(self):
        importer(self.racine)
        url="/api/prive/imports/inventaire/"
        self.assertEqual(self.client.get(url).status_code,403)
        u=get_user_model().objects.create_user("test-artiste",is_staff=False)
        self.client.force_login(u);self.assertEqual(self.client.get(url).status_code,403)
        u.is_staff=True;u.save();self.client.force_login(u)
        r=self.client.get(url)
        self.assertEqual(r.status_code,200)
        self.assertEqual(r.json()["messages_actifs"],0)
        self.assertNotContains(r,"Message de test synthétique")

class CatalogueTests(TestCase):
    ecrire=ImportationTests.ecrire
    manifeste_ecrire=ImportationTests.manifeste_ecrire
    def setUp(self):
        ImportationTests.setUp(self)
        from PIL import Image
        Image.new("RGB",(20,30),(140,110,80)).save(self.racine/"files/image.jpg")
        self.ecrire();importer(self.racine)
        self.reglage=self.settings(DJILALI_EXPORT_ROOT=self.racine)
        self.reglage.enable();self.addCleanup(self.reglage.disable)
    def test_catalogue_limite_aux_champs_publics_et_images_verifiees(self):
        r=self.client.get("/api/catalogue/oeuvres/")
        self.assertEqual(r.status_code,200)
        oeuvre=r.json()["resultats"][0]
        self.assertEqual(oeuvre["titre"],"Œuvre de test")
        self.assertEqual(oeuvre["image"]["largeur"],20)
        self.assertNotIn("meta",oeuvre)
        self.assertNotContains(r,"Message de test synthétique")
        self.assertIn("noindex",r.headers["X-Robots-Tag"])
    def test_detail_prix_et_texte_preserves_sans_script(self):
        ObjetCatalogue.objects.update(description="<p>Texte exact</p><script>NE_PAS_AFFICHER()</script>")
        r=self.client.get("/api/catalogue/oeuvres/oeuvre-de-test/")
        self.assertEqual(r.status_code,200)
        self.assertEqual(r.json()["description"],"Texte exact")
        self.assertEqual(r.json()["prix"],"550.0000")
    def test_brouillon_et_ses_images_inaccessibles(self):
        from .models import MediaImporte
        media=MediaImporte.objects.get()
        ObjetCatalogue.objects.update(statut="draft")
        self.assertEqual(self.client.get("/api/catalogue/oeuvres/").json()["total"],0)
        self.assertEqual(self.client.get("/api/catalogue/oeuvres/oeuvre-de-test/").status_code,404)
        self.assertEqual(self.client.get(f"/api/catalogue/medias/{media.pk}/").status_code,404)
    def test_fichier_servi_sans_ouvrir_un_chemin_arbitraire(self):
        r=self.client.get("/api/catalogue/oeuvres/").json()
        ident=r["resultats"][0]["image"]["id"]
        image=self.client.get(f"/api/catalogue/medias/{ident}/")
        self.assertEqual(image.status_code,200)
        self.assertEqual(image.headers["Content-Type"],"image/jpeg")
        self.assertTrue(b"".join(image.streaming_content))
        self.assertEqual(self.client.get("/api/catalogue/medias/9999/").status_code,404)
    def test_apport_prive_non_expose_meme_reference_par_une_oeuvre(self):
        self.objets.append({"type":"djs_apport","id":"40","data":{"meta":{"_apport_fichiers":["10"]}}})
        self.ecrire();importer(self.racine)
        self.assertIsNone(self.client.get("/api/catalogue/oeuvres/").json()["resultats"][0]["image"])
    def test_media_corrompu_apres_import_non_servi(self):
        from .models import MediaImporte
        media=MediaImporte.objects.get()
        (self.racine/"files/image.jpg").write_bytes(b"donnees non verifiees")
        self.assertEqual(self.client.get(f"/api/catalogue/medias/{media.pk}/").status_code,404)
    def test_jpeg_multivue_mpo_utilise_par_une_oeuvre(self):
        from PIL import Image
        from .models import MediaImporte
        Image.new("RGB",(20,30)).save(self.racine/"files/image.jpg",format="MPO",save_all=True,append_images=[Image.new("RGB",(20,30))])
        self.ecrire();importer(self.racine)
        media=MediaImporte.objects.get()
        r=self.client.get(f"/api/catalogue/medias/{media.pk}/")
        self.assertEqual(r.status_code,200)
        self.assertEqual(r.headers["Content-Type"],"image/jpeg")
        self.assertTrue(b"".join(r.streaming_content))
    def test_routes_inconnues_pagination_et_lecture_seule(self):
        self.assertEqual(self.client.get("/api/catalogue/oeuvres/inconnue/").status_code,404)
        self.assertEqual(self.client.get("/api/catalogue/oeuvres/?page=0").status_code,400)
        self.assertEqual(self.client.get("/api/catalogue/oeuvres/?page=2").status_code,404)
        self.assertEqual(self.client.post("/api/catalogue/oeuvres/",{}).status_code,405)
