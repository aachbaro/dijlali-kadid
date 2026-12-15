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
        self.assertNotIn("prix",r.json())
        self.assertEqual(str(ObjetCatalogue.objects.get().prix),"550.0000")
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
    def test_variantes_webp_redimensionnees_en_cache_sans_modifier_original(self):
        from PIL import Image
        from io import BytesIO
        from .models import MediaImporte
        original=self.racine/"files/image.jpg"
        Image.new("RGB",(2000,1000),(130,100,70)).save(original)
        avant=original.read_bytes();self.ecrire();importer(self.racine)
        ident=MediaImporte.objects.get().pk
        with self.settings(DJILALI_UPLOAD_ROOT=self.racine/'uploads'):
            url=f"/api/catalogue/medias/{ident}/?largeur=640"
            r=self.client.get(url);self.assertEqual(r.headers['Content-Type'],'image/webp')
            contenu=b''.join(r.streaming_content)
            with Image.open(BytesIO(contenu))as image:self.assertEqual(image.size,(640,320))
            self.assertLess(len(contenu),len(avant))
            copie=next((self.racine/'uploads/.variantes').glob('*.webp'));date=copie.stat().st_mtime_ns
            r=self.client.get(url,HTTP_IF_NONE_MATCH=r.headers['ETag'])
            self.assertEqual(r.status_code,304);self.assertEqual(copie.stat().st_mtime_ns,date)
            self.assertEqual(original.read_bytes(),avant)
            self.assertEqual(self.client.get(url.replace('640','99999')).status_code,400)
            ObjetCatalogue.objects.update(statut='draft')
            self.assertEqual(self.client.get(url).status_code,404)
    def test_copie_rendez_vous_exclut_donnees_privees_et_preserve_original(self):
        from django.core.management import call_command
        from io import StringIO
        self.objets[1]['data']['meta']['_artwork_note_privee']=['Ne pas copier']
        self.ecrire();importer(self.racine)
        destination=self.racine/'copie-rendez-vous'
        call_command('exporter_apercu_local',str(destination),stdout=StringIO())
        objets=[json.loads(l)for l in (destination/'records.jsonl').read_text(encoding='utf-8').splitlines()]
        self.assertEqual({o['type']for o in objets},{'product','attachment'})
        oeuvre=next(o for o in objets if o['type']=='product')
        self.assertIsNone(oeuvre['data']['catalogue']['prix'])
        self.assertNotIn('_price',oeuvre['data']['meta'])
        self.assertNotIn('_artwork_note_privee',oeuvre['data']['meta'])
        self.assertEqual(str(ObjetCatalogue.objects.get().prix),'550.0000')
        self.assertEqual(MessageArchive.objects.count(),1)
        manifeste=json.loads((destination/'manifest.json').read_text())
        self.assertEqual(manifeste['usage'],'apercu_public_local')
        self.assertEqual(len(manifeste['files']),1)
        self.assertNotIn('Message de test synthétique',(destination/'records.jsonl').read_text(encoding='utf-8'))

class AdministrationTests(TestCase):
    ecrire=ImportationTests.ecrire
    manifeste_ecrire=ImportationTests.manifeste_ecrire
    def setUp(self):
        CatalogueTests.setUp(self)
        self.admin_reglage=self.settings(ADMIN_RELAY_KEY='cle-admin-test',DJILALI_UPLOAD_ROOT=str(self.racine/'uploads'))
        self.admin_reglage.enable();self.addCleanup(self.admin_reglage.disable)
        self.auth={'HTTP_X_ADMIN_KEY':'cle-admin-test'}
        get_user_model().objects.create_user('artiste-test',password='mot-de-passe-synthetique',is_staff=True)
    def post(self,action,d):return self.client.post('/api/admin/'+action+'/',json.dumps(d),content_type='application/json',**self.auth)
    def connecter(self):
        r=self.post('connexion',{'identifiant':'artiste-test','mot_de_passe':'mot-de-passe-synthetique','code':''})
        self.assertEqual(r.status_code,200);self.auth['HTTP_X_ADMIN_SESSION']=r.json()['session']
    def test_acces_prive_et_role_obligatoire(self):
        self.assertEqual(self.client.get('/api/admin/session/').status_code,403)
        self.assertEqual(self.client.get('/api/admin/session/',**self.auth).status_code,401)
        get_user_model().objects.filter(username='artiste-test').update(is_staff=False)
        self.assertEqual(self.post('connexion',{'identifiant':'artiste-test','mot_de_passe':'mot-de-passe-synthetique'}).status_code,400)
    def test_session_deconnexion_et_changement_mot_de_passe(self):
        self.connecter()
        self.assertEqual(self.client.get('/api/admin/session/',**self.auth).status_code,200)
        self.assertEqual(self.post('deconnexion',{}).status_code,200)
        self.assertEqual(self.client.get('/api/admin/session/',**self.auth).status_code,401)
        self.connecter();u=get_user_model().objects.get(username='artiste-test');u.set_password('autre-mot-synthetique');u.save()
        self.assertEqual(self.client.get('/api/admin/session/',**self.auth).status_code,401)
    def test_migration_mot_de_passe_puis_independance_wordpress(self):
        from unittest.mock import patch
        compte={'autorise':True,'identifiant':'ancien-artiste','nom':'Artiste','email':'artiste@example.test','verification_supplementaire':False}
        with patch('migration_wp.administration.verifier_ancien_compte',return_value=compte)as pont:
            d={'identifiant':'ancien-artiste','mot_de_passe':'secret-synthetique-long','code':''}
            self.assertEqual(self.post('connexion',d).status_code,200)
            self.assertEqual(self.post('connexion',d).status_code,200)
            self.assertEqual(pont.call_count,1)
        u=get_user_model().objects.get(username='ancien-artiste');self.assertTrue(u.check_password(d['mot_de_passe']));self.assertNotEqual(u.password,d['mot_de_passe'])
    def test_verification_supplementaire_non_contournee(self):
        from unittest.mock import patch
        compte={'autorise':True,'identifiant':'ancien-2fa','nom':'Artiste','email':'artiste@example.test','verification_supplementaire':True}
        with patch('migration_wp.administration.verifier_ancien_compte',return_value=compte)as pont:
            d={'identifiant':'ancien-2fa','mot_de_passe':'secret-synthetique-long','code':'123456'}
            self.assertEqual(self.post('connexion',d).status_code,200)
            self.assertEqual(self.post('connexion',d).status_code,200)
            self.assertEqual(pont.call_count,2)
    def test_ajout_photo_publication_et_conflit_sans_touch_er_prix(self):
        from io import BytesIO
        from PIL import Image
        from django.core.files.uploadedfile import SimpleUploadedFile
        self.connecter();b=BytesIO();Image.new('RGB',(30,40)).save(b,format='PNG')
        r=self.client.post('/api/admin/upload/',{'photo':SimpleUploadedFile('photo.png',b.getvalue(),content_type='image/png')},**self.auth)
        self.assertEqual(r.status_code,201);photo=r.json()['id']
        self.assertEqual(self.client.get(f'/api/catalogue/medias/{photo}/').status_code,404)
        r=self.post('oeuvre',{'titre':'Peinture synthétique','statut':'publish','photo_id':photo})
        self.assertEqual(r.status_code,200);ident=r.json()['id']
        self.assertEqual(self.client.get('/api/catalogue/oeuvres/').json()['total'],2)
        r=self.client.get(f'/api/catalogue/medias/{photo}/');self.assertEqual(r.status_code,200);[fermer()for fermer in r._resource_closers]
        self.assertEqual(self.post('oeuvre',{'id':ident,'revision':0,'titre':'Peinture synthétique','statut':'draft'}).status_code,409)
        self.assertEqual(self.post('oeuvre',{'id':ident,'revision':1,'titre':'Peinture synthétique','statut':'draft'}).status_code,200)
        self.assertEqual(self.client.get(f'/api/catalogue/medias/{photo}/').status_code,404)
        self.assertEqual(str(ObjetCatalogue.objects.get(origine__ancien_id='20').prix),'550.0000')
    def test_photo_de_site_et_faux_fichier(self):
        from io import BytesIO
        from PIL import Image
        from django.core.files.uploadedfile import SimpleUploadedFile
        self.connecter()
        r=self.client.post('/api/admin/upload/',{'photo':SimpleUploadedFile('faux.jpg',b'pas-une-image')},**self.auth)
        self.assertEqual(r.status_code,400)
        b=BytesIO();Image.new('RGB',(20,25)).save(b,format='JPEG')
        r=self.client.post('/api/admin/upload/',{'photo':SimpleUploadedFile('photo.jpg',b.getvalue())},**self.auth);photo=r.json()['id']
        self.assertEqual(self.post('photos',{'accueil':photo,'peintre':None,'contact':None}).status_code,200)
        self.assertEqual(self.client.get('/api/catalogue/photos/').json()['accueil']['id'],photo)
        r=self.client.get(f'/api/catalogue/medias/{photo}/');self.assertEqual(r.status_code,200);[fermer()for fermer in r._resource_closers]

class ContactTests(TestCase):
    def setUp(self):
        self.reglage=self.settings(CONTACT_TEST=True,CONTACT_RELAY_KEY="cle-contact-synthetique",EMAIL_BACKEND="django.core.mail.backends.locmem.EmailBackend")
        self.reglage.enable();self.addCleanup(self.reglage.disable)
        self.auth={"HTTP_X_CONTACT_KEY":"cle-contact-synthetique"}
    def jeton(self):return self.client.get('/api/contact/',**self.auth).json()['jeton']
    def envoyer(self,**changements):
        d={"nom":"Visiteur de test","email":"visiteur@example.test","sujet":"Une peinture","message":"Question synthétique sur une peinture.","societe":"","accord":True,"jeton":self.jeton(),**changements}
        return self.client.post('/api/contact/',json.dumps(d),content_type='application/json',**self.auth)
    def test_envoi_et_reponse_sans_usurper_expediteur(self):
        from django.core import mail
        from .models import ContactRecu
        self.assertEqual(self.envoyer().status_code,200)
        self.assertEqual(len(mail.outbox),1)
        self.assertEqual(mail.outbox[0].to,['djilali.kadid.galerie@gmail.com'])
        self.assertEqual(mail.outbox[0].reply_to,['visiteur@example.test'])
        self.assertNotEqual(mail.outbox[0].from_email,'visiteur@example.test')
        self.assertEqual(ContactRecu.objects.get().statut,'envoye')
    def test_rejeu_ne_renvoie_pas_le_message(self):
        from django.core import mail
        j=self.jeton()
        self.assertEqual(self.envoyer(jeton=j).status_code,200)
        self.assertEqual(self.envoyer(jeton=j).status_code,200)
        self.assertEqual(len(mail.outbox),1)
    def test_champs_injectes_piege_et_absence_accord_refuses(self):
        from .models import ContactRecu
        for changement in [{'email':'invalide'},{'nom':'Test\r\nBcc: autre@example.test'},{'sujet':'Sujet\nInjecte'},{'message':'court'},{'societe':'robot'},{'accord':False},{'jeton':'invalide'}]:
            self.assertEqual(self.envoyer(**changement).status_code,400)
        self.assertEqual(ContactRecu.objects.count(),0)
    def test_acces_direct_sans_relais_refuse(self):
        self.assertEqual(self.client.get('/api/contact/').status_code,403)
    def test_quota_email_persistant(self):
        for _ in range(3):self.assertEqual(self.envoyer().status_code,200)
        self.assertEqual(self.envoyer().status_code,429)
    def test_echec_smtp_ne_confirme_pas_envoi_et_ne_divulgue_rien(self):
        from unittest.mock import patch
        from .models import ContactRecu
        with patch('migration_wp.contact.EmailMessage.send',side_effect=RuntimeError('detail-secret-smtp')):
            r=self.envoyer()
        self.assertEqual(r.status_code,503)
        self.assertNotContains(r,'detail-secret-smtp',status_code=503)
        self.assertEqual(ContactRecu.objects.get().statut,'echec')
    def test_mode_local_sans_transport_ne_simule_pas_un_envoi(self):
        from .models import ContactRecu
        with self.settings(CONTACT_TEST=False):self.assertEqual(self.envoyer().status_code,503)
        self.assertEqual(ContactRecu.objects.count(),0)

class DesignTests(TestCase):
    def setUp(self):
        from .design import DEFAUT
        self.valeurs=dict(DEFAUT)
        self.reglage=self.settings(STUDIO_LOCAL=True,STUDIO_KEY="cle-synthetique-de-test")
        self.reglage.enable();self.addCleanup(self.reglage.disable)
        self.auth={"HTTP_AUTHORIZATION":"Bearer cle-synthetique-de-test"}
    def envoyer(self,data):
        return self.client.post("/api/prive/design/",json.dumps(data),content_type="application/json",**self.auth)
    def test_atelier_ferme_sans_cle_et_desactive_par_defaut(self):
        self.assertEqual(self.client.get("/api/prive/design/").status_code,403)
        with self.settings(STUDIO_LOCAL=False):
            self.assertEqual(self.client.get("/api/prive/design/",**self.auth).status_code,404)
    def test_variante_reste_brouillon_avant_application_et_persiste(self):
        self.valeurs["palette"]="nuit"
        r=self.envoyer({"action":"enregistrer","nom":"Essai nuit","valeurs":self.valeurs})
        self.assertEqual(r.status_code,201)
        self.assertEqual(self.client.get("/api/design/").json()["valeurs"]["palette"],"papier")
        applique=self.envoyer({"action":"appliquer","id":r.json()["id"],"version_attendue":0})
        self.assertEqual(applique.status_code,200)
        self.assertEqual(self.client.get("/api/design/").json()["valeurs"]["palette"],"nuit")
        self.assertEqual(self.client.get("/api/prive/design/",**self.auth).json()["variantes"][0]["nom"],"Essai nuit")
    def test_modification_concurrente_refusee(self):
        r=self.envoyer({"action":"enregistrer","nom":"Essai","valeurs":self.valeurs}).json()
        self.assertEqual(self.envoyer({"action":"appliquer","id":r["id"],"version_attendue":0}).status_code,200)
        self.assertEqual(self.envoyer({"action":"appliquer","id":r["id"],"version_attendue":0}).status_code,409)
    def test_reglages_injectes_ou_hors_limites_refuses(self):
        for cle,valeur in [("palette","url(https://invalide.example)"),("titre_ligne1","<script>"),("espacement",-1),("espacement",True),("taille_titre",9999),("oeuvre_accueil",9999)]:
            with self.subTest(cle=cle,valeur=valeur):
                self.assertEqual(self.envoyer({"action":"enregistrer","nom":"Essai","valeurs":{**self.valeurs,cle:valeur}}).status_code,400)
        self.assertEqual(self.envoyer({"action":"enregistrer","nom":"Essai","valeurs":{**self.valeurs,"prix":0}}).status_code,400)
    def test_api_publique_ne_divulgue_pas_variantes_ou_secret(self):
        self.envoyer({"action":"enregistrer","nom":"Brouillon privé","valeurs":self.valeurs})
        r=self.client.get("/api/design/")
        self.assertNotContains(r,"Brouillon privé")
        self.assertNotContains(r,"cle-synthetique-de-test")
        self.assertNotIn("variantes",r.json())

