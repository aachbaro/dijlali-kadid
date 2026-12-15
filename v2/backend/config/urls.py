from django.http import JsonResponse
from django.urls import path
from rest_framework.decorators import api_view, permission_classes
from rest_framework.permissions import IsAdminUser
from migration_wp.models import ObjetCatalogue, PageImportee, MediaImporte, MessageArchive
from migration_wp import catalogue, design
from migration_wp.contact import contact
from migration_wp.administration import administration

@api_view(["GET"])
@permission_classes([IsAdminUser])
def inventaire(request):
    return JsonResponse({
        "oeuvres": ObjetCatalogue.objects.filter(nature="oeuvre").count(),
        "prestations": ObjetCatalogue.objects.filter(nature="prestation").count(),
        "pages": PageImportee.objects.count(), "medias": MediaImporte.objects.count(),
        "messages_archives": MessageArchive.objects.count(),
        "messages_actifs": MessageArchive.objects.filter(actif=True).count(),
    })

urlpatterns = [
    path("api/admin/media/<int:ident>/",administration,{"action":"media"}),
    path("api/admin/<str:action>/",administration),
    path("api/catalogue/photos/",catalogue.photos),
    path("api/contact/", contact),
    path("api/prive/imports/inventaire/", inventaire),
    path("api/catalogue/oeuvres/", catalogue.liste),
    path("api/catalogue/oeuvres/<slug:slug>/", catalogue.detail),
    path("api/catalogue/medias/<int:ident>/", catalogue.image),
    path("api/catalogue/peintre/", catalogue.peintre),
    path("api/design/", design.public),
    path("api/prive/design/", design.atelier),
]
