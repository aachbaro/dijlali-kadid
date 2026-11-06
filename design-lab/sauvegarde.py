"""Reconstitue un aperçu depuis les seules pages et oeuvres publiques de la sauvegarde."""
from datetime import datetime
import hashlib
from html import escape
from io import BytesIO
import json
import os
from pathlib import Path
import re
import tarfile
from urllib.parse import unquote, urljoin, urlsplit

JETON = re.compile(rb"'(?:\\[\s\S]|[^'\\])*'|0x[\da-fA-F]+|NULL|-?\d+(?:\.\d+)?")
ECHAPPES = {b"0": b"\0", b"n": b"\n", b"r": b"\r", b"t": b"\t", b"Z": b"\x1a", b"b": b"\b"}
META = {"_thumbnail_id", "_wp_attached_file", "_price", "_artwork_technique", "_artwork_dimensions", "_service_type"}

def valeur(raw):
    if raw.startswith(b"'"):
        raw = re.sub(rb"\\(.)", lambda m: ECHAPPES.get(m[1], m[1]), raw[1:-1])
    elif raw.startswith(b"0x"):
        raw = bytes.fromhex(raw[2:].decode("ascii"))
    return raw.decode("utf-8", errors="replace")

def lignes(sql, table, champs):
    prefix = ("INSERT INTO `wp_" + table + "` VALUES ").encode()
    for ligne in sql.split(b"\n"):
        if not ligne.startswith(prefix):
            continue
        paquet = JETON.finditer(ligne, len(prefix))
        while premier := next(paquet, None):
            reste = [next(paquet, None) for _ in range(champs - 1)]
            if None in reste:
                raise ValueError("Format SQL inattendu")
            yield [valeur(x[0]) for x in (premier, *reste)]

def archive_locale():
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    dossier = Path(os.environ["LOCALAPPDATA"]) / "DjilaliBackups"
    noms = sorted(p for p in dossier.glob("site-*.aesgcm") if re.fullmatch(r"site-\d{8}T\d{6}Z\.aesgcm", p.name))
    if not noms:
        raise FileNotFoundError("Aucune sauvegarde chiffrée sur ce PC.")
    fichier = noms[-1]
    data = fichier.read_bytes()
    magic = b"DJILALI-BACKUP-1\n"
    if not data.startswith(magic):
        raise ValueError("Format de sauvegarde inconnu")
    i = len(magic)
    flux = AESGCM((dossier / "key.bin").read_bytes()).decrypt(data[i:i + 12], memoryview(data)[i + 12:], None)
    date = datetime.strptime(fichier.name[5:21], "%Y%m%dT%H%M%SZ").date().isoformat()
    return tarfile.open(fileobj=BytesIO(flux), mode="r:gz"), date

class Copie:
    def __init__(self, capture, archive):
        self.capture = capture
        self.archive = archive
        self.assets = {}
        self.media = {m.name.removeprefix("./"): m for m in archive.getmembers() if m.isfile() and m.size <= 14_000_000}
        self.css = capture.css.__func__.__get__(self)

    def asset(self, cible, base):
        if not cible or cible.startswith(("data:", "#")):
            return cible
        u = urlsplit(urljoin(base, cible))
        ext = Path(u.path).suffix.lower()
        from serveur import EXT, HOTE, DEPOT, THEME
        if ext not in EXT or u.hostname != HOTE:
            return ""
        chemin = unquote(u.path).lstrip("/")
        if chemin.startswith("wp-content/themes/kadence-child/"):
            f = chemin.split("kadence-child/", 1)[1]
            if f == "style.css" or (re.fullmatch(r"assets/fonts/[\w.-]+", f) and (DEPOT / THEME / f).is_file()):
                return "/theme/" + f
        if chemin not in self.media:
            return ""
        nom = hashlib.sha256(chemin.encode()).hexdigest()[:24] + ext
        self.assets[nom] = chemin
        return "/media/" + nom

    def copie_assets(self, dossier):
        traites = set()
        while restants := {k: v for k, v in self.assets.items() if k not in traites}:
            traites.update(restants)
            for nom, chemin in sorted(restants.items(), key=lambda item: self.media[item[1]].offset_data):
                with self.archive.extractfile(self.media[chemin]) as src:
                    data = src.read()
                if nom.endswith(".css"):
                    from serveur import SITE
                    data = self.css(data.decode("utf-8-sig", errors="replace"), SITE + "/" + chemin).encode()
                (dossier / nom).write_bytes(data)
        return len(traites)

def construire():
    from serveur import CACHE, PAGES, SITE, Capture, Page
    archive, date = archive_locale()
    with archive:
        with archive.extractfile("./database.sql") as fichier:
            sql = fichier.read()
        contenus = {}
        for p in lignes(sql, "posts", 23):
            if p[7] in ("publish", "inherit") and p[10] == "" and p[20] in ("page", "product", "attachment"):
                contenus[p[0]] = p
        meta = {}
        for _, ident, cle, v in lignes(sql, "postmeta", 4):
            if ident in contenus and cle in META:
                meta.setdefault(ident, {})[cle] = v
        del sql
        ids_publics = {ident for ident, p in contenus.items() if p[7] == "publish" and p[20] == "page"}
        pages = {contenus[i][11]: contenus[i] for i in ids_publics}
        oeuvres = sorted((p for p in contenus.values() if p[7] == "publish" and p[20] == "product"
                          and meta.get(p[0], {}).get("_service_type") != "cultural_service"), key=lambda p:p[2], reverse=True)
        services = [p for p in contenus.values() if p[7] == "publish" and p[20] == "product" and meta.get(p[0], {}).get("_service_type") == "cultural_service"]
        if len(oeuvres) < 3 or not all(k in pages for k in ("accueil", "a-propos", "prestations", "contact")):
            raise ValueError("Les pages publiques attendues sont absentes de la sauvegarde.")
        (CACHE / "media").mkdir(parents=True, exist_ok=True)
        copie = Copie(Capture(), archive)
        exemple = next((p for p in oeuvres if p[11] == "murano-la-sieste"), oeuvres[0])
        publiees = [p for p in oeuvres if re.fullmatch(r"[a-z0-9-]+", p[11])]
        copie.liens = {"/product/" + p[11] + "/": "oeuvre" if p is exemple else "oeuvre-" + p[11] for p in publiees}

        def photo(p, classe=""):
            ident = meta.get(p[0], {}).get("_thumbnail_id")
            chemin = meta.get(ident, {}).get("_wp_attached_file")
            if not chemin:
                return ""
            return f'<img class="{classe}" src="{escape(SITE + "/wp-content/uploads/" + chemin, quote=True)}" alt="{escape(p[5], quote=True)}">'

        def cartes(produits, est_service=False):
            classes = "" if est_service else " galerie-oeuvres"
            cartes_html = []
            for p in produits:
                prix = meta.get(p[0], {}).get("_price", "")
                cat = "" if est_service else " product_cat-oeuvres-originales"
                lien = "/product/" + p[11] + "/" if p in publiees else "#"
                tarif = f'<span class="price">{escape(prix)} €</span>' if prix else ''
                cartes_html.append(f'<li class="product{cat}"><a href="{lien}" class="woocommerce-loop-product__link" aria-label="{escape(p[5], quote=True)}">{photo(p)}</a><div class="product-details content-bg"><h2 class="woocommerce-loop-product__title">{escape(p[5])}</h2>{tarif}</div></li>')
            return f'<div class="woocommerce columns-3{classes}"><ul class="products columns-3">{"".join(cartes_html)}</ul></div>'

        def contenu(p):
            s = re.sub(r"\[products\b([^\]]*)\]", lambda m: cartes(services[:3], True) if "prestation" in m[1] else cartes(oeuvres[:6]), p[4])
            s = s.replace("[djilali_formulaire_contact]", '<form id="djilali-contact-form" class="djilali-formulaire"><label>Votre nom<input></label><label>Email<input type="email"></label><label>Message<textarea></textarea></label><button>Envoyer le message</button></form>')
            s = s.replace("[djilali_formulaire_prestation]", '<form id="djilali-prestation-form" class="djilali-formulaire"><fieldset><legend>Prestation souhaitée</legend><label><input type="radio" name="prestation">Poésie sonore</label><label><input type="radio" name="prestation">Autre projet</label></fieldset><label>Votre nom<input></label><label>Email<input type="email"></label><label>Description<textarea></textarea></label><button>Envoyer ma demande</button></form>')
            return re.sub(r"\[galerie_[\w-]+[^\]]*\]", "", s)

        urls = {ident: chemin for chemin, (ident, _) in PAGES.items()}
        navigation = "".join(f'<li><a href="{urls[n]}">{escape(t)}</a></li>' for n,t in (("galerie","Galerie"),("prestations","Prestations"),("a-propos","À propos"),("contact","Contact")))
        styles = ["/wp-content/themes/kadence/style.css", "/wp-content/themes/kadence/assets/css/global.min.css",
                  "/wp-content/plugins/woocommerce/assets/css/woocommerce.css", "/wp-content/themes/kadence-child/assets/fonts/fonts.css",
                  "/wp-content/themes/kadence-child/style.css", "/wp-content/plugins/djilali-stripe-checkout/assets/formulaire-prestation.css"]
        styles_html = "".join(f'<link rel="stylesheet" href="{x}">' for x in styles)
        fiches = {"oeuvre": exemple} | {copie.liens["/product/" + p[11] + "/"]: p for p in publiees}
        navigation_pages = PAGES | {"/product/" + p[11] + "/": (ident, p[5]) for ident, p in fiches.items() if ident != "oeuvre"}
        for chemin, (ident, titre) in navigation_pages.items():
            classes = "page page-slug-" + ident
            if ident == "accueil":
                classes += " home"
            if ident == "galerie":
                classes += " woocommerce woocommerce-shop post-type-archive-product"
                principal = cartes(oeuvres)
            elif ident in fiches:
                p = fiches[ident]
                classes += " single-product woocommerce"
                principal = f'<div class="artwork-single"><div class="artwork-single__gallery"><div class="artwork-single__main-image">{photo(p)}</div></div><div class="artwork-single__info"><h1 class="artwork-single__title">{escape(p[5])}</h1><p class="artwork-single__price">{escape(meta.get(p[0], {}).get("_price", ""))} €</p><div class="artwork-single__description">{p[4] or p[6]}</div></div></div>'
            else:
                principal = contenu(pages[ident])
            src = f'''<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{escape(titre)} · Galerie Djilali Kadid</title>{styles_html}
<style>.atelier-entete{{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1.5rem clamp(1rem,4vw,4rem);background:#fff}} .atelier-entete ul{{display:flex;flex-wrap:wrap;gap:.5rem 1.3rem;list-style:none;padding:0;margin:0}} .atelier-entete a{{color:inherit;text-decoration:none}} .atelier-pied{{text-align:center;padding:3rem 1rem}} .artwork-single{{display:grid;grid-template-columns:1fr 1fr;gap:clamp(1rem,4vw,4rem);max-width:1300px;margin:4rem auto;padding:0 1.5rem}} @media(max-width:700px){{.artwork-single{{grid-template-columns:1fr}}.atelier-entete{{align-items:flex-start;flex-direction:column}}}} .djilali-formulaire label{{display:block}} .djilali-formulaire textarea{{display:block;width:100%}}</style></head>
<body class="{classes}"><header class="site-header atelier-entete"><a class="site-title" href="/">Galerie Djilali Kadid</a><nav aria-label="Navigation principale"><ul>{navigation}</ul></nav></header>
<main id="main" class="site-main"><article class="entry-content-wrap"><div class="entry-content">{principal}</div></article></main><footer class="site-footer atelier-pied">© Galerie Djilali Kadid</footer></body></html>'''
            filtre = Page(copie, SITE + chemin)
            filtre.feed(src)
            filtre.close()
            (CACHE / (ident + ".html")).write_text("".join(filtre.sortie), encoding="utf-8")
            if ident in urls:
                print("Page prête :", titre, flush=True)
        n = copie.copie_assets(CACHE / "media")
        (CACHE / "capture.json").write_text(json.dumps({"pages": len(navigation_pages), "ressources": n, "origine": "sauvegarde", "date": date}), encoding="utf-8")
        print(f"Aperçu reconstruit depuis la sauvegarde du {date} : {len(oeuvres)} œuvres, {n} ressources.", flush=True)
