import json
from django.core.management.base import BaseCommand, CommandError
from migration_wp.importation import importer, ErreurImport

class Command(BaseCommand):
    help="Importer un export prive WordPress avec verification et protection des modifications V2."
    def add_arguments(self, parser):
        parser.add_argument("dossier")
        parser.add_argument("--dry-run",action="store_true")
    def handle(self,*args,**options):
        try:rapport=importer(options["dossier"],simulation=options["dry_run"])
        except Exception as e:
            # Aucun contenu prive ou valeur de fichier ne doit etre affiche dans une erreur.
            raise CommandError("Import refuse : "+(str(e) if isinstance(e,ErreurImport) else type(e).__name__)) from None
        self.stdout.write(json.dumps(rapport,ensure_ascii=False))
