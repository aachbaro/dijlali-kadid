from django.db import models

class LotImport(models.Model):
    identifiant = models.UUIDField(unique=True)
    source = models.UUIDField()
    empreinte_manifeste = models.CharField(max_length=64)
    termine_le = models.DateTimeField(auto_now_add=True)
    rapport = models.JSONField(default=dict)

class EnregistrementSource(models.Model):
    source = models.UUIDField()
    type_objet = models.CharField(max_length=100)
    ancien_id = models.CharField(max_length=100)
    empreinte = models.CharField(max_length=64)
    donnees = models.JSONField()
    projection = models.CharField(max_length=64, blank=True)
    lot = models.ForeignKey(LotImport, on_delete=models.PROTECT)

    class Meta:
        constraints = [models.UniqueConstraint(fields=["source", "type_objet", "ancien_id"], name="source_type_ancien_id_unique")]

class ObjetCatalogue(models.Model):
    photo_v2 = models.ForeignKey('MediaImporte',null=True,blank=True,on_delete=models.PROTECT,related_name='oeuvres_v2')
    revision = models.PositiveIntegerField(default=0)
    origine = models.OneToOneField(EnregistrementSource, on_delete=models.PROTECT)
    nature = models.CharField(max_length=20, choices=[("oeuvre","Œuvre"),("prestation","Prestation")])
    titre = models.TextField()
    description = models.TextField(blank=True)
    extrait = models.TextField(blank=True)
    statut = models.CharField(max_length=30)
    langue = models.CharField(max_length=15, blank=True)
    chemin = models.TextField(blank=True)
    prix = models.DecimalField(max_digits=16, decimal_places=4, null=True)
    devise = models.CharField(max_length=8)
    stock_gere = models.BooleanField(default=False)
    quantite = models.DecimalField(max_digits=16, decimal_places=4, null=True)
    etat_stock = models.CharField(max_length=30)
    etat_oeuvre = models.CharField(max_length=30)
    exposition_seule = models.BooleanField(default=False)
    proprietes = models.JSONField(default=dict)

class PageImportee(models.Model):
    origine = models.OneToOneField(EnregistrementSource, on_delete=models.PROTECT)
    titre = models.TextField()
    html_original = models.TextField(blank=True)
    statut = models.CharField(max_length=30)
    langue = models.CharField(max_length=15, blank=True)
    chemin = models.TextField(blank=True)

class MediaImporte(models.Model):
    origine = models.OneToOneField(EnregistrementSource, on_delete=models.PROTECT)
    chemin = models.TextField(blank=True)
    texte_alternatif = models.TextField(blank=True)
    fichiers = models.JSONField(default=list)
    public = models.BooleanField(default=False)

class MessageArchive(models.Model):
    origine = models.OneToOneField(EnregistrementSource, on_delete=models.PROTECT)
    titre = models.TextField()
    corps = models.TextField()
    qualification = models.CharField(max_length=20, default="a_trier")
    actif = models.BooleanField(default=False)

class RevisionVisuelle(models.Model):
    nom = models.CharField(max_length=80)
    valeurs = models.JSONField()
    creee_le = models.DateTimeField(auto_now_add=True)

class EtatVisuel(models.Model):
    revision = models.ForeignKey(RevisionVisuelle, null=True, on_delete=models.PROTECT)

class ContactRecu(models.Model):
    identifiant = models.UUIDField(unique=True)
    nom = models.CharField(max_length=100)
    email = models.EmailField(max_length=254)
    sujet = models.CharField(max_length=200)
    message = models.TextField()
    cree_le = models.DateTimeField(auto_now_add=True)
    statut = models.CharField(max_length=20, default="en_cours")

class QuotaContact(models.Model):
    cle = models.CharField(max_length=100, unique=True)
    compte = models.PositiveIntegerField(default=0)

class PhotosSite(models.Model):
    accueil = models.ForeignKey(MediaImporte,null=True,blank=True,on_delete=models.PROTECT,related_name='+')
    peintre = models.ForeignKey(MediaImporte,null=True,blank=True,on_delete=models.PROTECT,related_name='+')
    contact = models.ForeignKey(MediaImporte,null=True,blank=True,on_delete=models.PROTECT,related_name='+')

class ProfilAdministrateur(models.Model):
    utilisateur = models.OneToOneField('auth.User',on_delete=models.CASCADE)
    verification_wordpress = models.BooleanField(default=False)
