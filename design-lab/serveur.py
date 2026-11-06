"""Capture publique et serveur local du Design Lab. Python 3, sans dependance."""
import argparse
import concurrent.futures
import hashlib
import html
from html.parser import HTMLParser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import mimetypes
from pathlib import Path
import re
import threading
import webbrowser
from datetime import date
from urllib.parse import urljoin, urlsplit
from urllib.request import Request, urlopen

ICI = Path(__file__).resolve().parent
DEPOT = ICI.parent
CACHE = ICI / ".cache"
SITE = "https://galerie-djilali-kadid.com"
PAGES = {
    "/": ("accueil", "Accueil"),
    "/galerie/": ("galerie", "Galerie"),
    "/product/murano-la-sieste/": ("oeuvre", "Une œuvre"),
    "/a-propos/": ("a-propos", "À propos"),
    "/prestations/": ("prestations", "Prestations"),
    "/contact/": ("contact", "Contact"),
}
THEME = "setup/kadence-child/"
SOURCES = [THEME + f for f in ("style.css", "functions.php", "woocommerce/single-product.php", "assets/galerie-mosaique.js")]
SOURCES += ["docker/plugins/djilali-stripe-checkout/" + f for f in (
    "inc/formulaire-contact.php", "inc/formulaire-prestation.php", "assets/formulaire-prestation.css")]
ASSETS = re.compile(r"""url\(\s*(?:'([^']*)'|"([^"]*)"|([^\s)]+))\s*\)""", re.I)
IMPORTS = re.compile(r"""(@import\s+)(['"])([^'"]+)\2""", re.I)
EXT = {".css", ".jpg", ".jpeg", ".png", ".gif", ".webp", ".avif", ".svg", ".ico", ".woff", ".woff2", ".ttf", ".otf"}
HOTE = urlsplit(SITE).hostname

def lire(url, limite):
    with urlopen(Request(url, headers={"User-Agent": "DesignLab/1.0"}), timeout=14) as rep:
        if urlsplit(rep.geturl()).hostname != HOTE:
            raise ValueError("Redirection hors du site")
        data = rep.read(limite + 1)
        if len(data) > limite:
            raise ValueError("Fichier trop volumineux")
        return data

class Capture:
    def __init__(self):
        self.assets = {}
        self.echecs = []
        self.verrou = threading.Lock()

    def asset(self, cible, base):
        if not cible or cible.startswith(("data:", "#")):
            return cible
        u = urlsplit(urljoin(base, cible))
        ext = Path(u.path).suffix.lower()
        if u.hostname != HOTE or u.scheme != "https" or ext not in EXT:
            return ""
        theme = "/wp-content/themes/kadence-child/"
        if u.path.startswith(theme):
            fichier = u.path[len(theme):]
            if fichier == "style.css" or (fichier.startswith("assets/fonts/") and re.fullmatch(r"assets/fonts/[\w.-]+", fichier)):
                if (DEPOT / THEME / fichier).is_file():
                    return "/theme/" + fichier
        url = u._replace(fragment="").geturl()
        nom = hashlib.sha256(url.encode()).hexdigest()[:24] + ext
        with self.verrou:
            self.assets[nom] = url
        return "/media/" + nom

    def css(self, chaine, base):
        def repl(m):
            return 'url("' + self.asset(next(x for x in m.groups() if x is not None), base).replace('"', '%22') + '")'
        return IMPORTS.sub(lambda m: m[1] + '"' + self.asset(m[3], base) + '"', ASSETS.sub(repl, chaine))

    def telecharger(self, item):
        nom, url = item
        try:
            data = lire(url, 14_000_000)
            if nom.endswith(".css"):
                data = self.css(data.decode("utf-8-sig", errors="replace"), url).encode()
            (CACHE / "media" / nom).write_bytes(data)
        except Exception as err:
            return (nom, str(err))
        return None

    def page(self, chemin):
        ident, _ = PAGES[chemin]
        url = SITE + chemin
        raw = lire(url, 5_000_000).decode("utf-8-sig", errors="replace")
        filtre = Page(self, url)
        filtre.feed(raw)
        filtre.close()
        return ident, "".join(filtre.sortie)

    def lancer(self):
        (CACHE / "media").mkdir(parents=True, exist_ok=True)
        with concurrent.futures.ThreadPoolExecutor(max_workers=12) as pool:
            pages = {}
            for chemin, resultat in zip(PAGES, pool.map(self.page, PAGES)):
                pages[resultat[0]] = resultat[1]
                print("Page prête :", PAGES[chemin][1], flush=True)
            traites = set()
            while restants := {k: v for k, v in self.assets.items() if k not in traites}:
                traites.update(restants)
                erreurs = [r for r in pool.map(self.telecharger, restants.items()) if r]
                self.echecs.extend(erreurs)
                print(f"Ressources traitées : {len(traites)} ({len(self.echecs)} indisponibles)", flush=True)
        for ident, texte in pages.items():
            (CACHE / (ident + ".html")).write_text(texte, encoding="utf-8")
        (CACHE / "capture.json").write_text(json.dumps({"pages": len(PAGES), "ressources": len(traites), "indisponibles": len(self.echecs), "origine": "site public", "date": date.today().isoformat()}), encoding="utf-8")

class Page(HTMLParser):
    def __init__(self, capture, url):
        super().__init__(convert_charrefs=False)
        self.capture, self.url = capture, url
        self.liens = {chemin: p[0] for chemin, p in PAGES.items()} | getattr(capture, "liens", {})
        self.sortie = []
        self.ignore = None
        self.style = False

    def handle_decl(self, decl):
        self.sortie.append("<!" + decl + ">")

    def handle_starttag(self, tag, attrs):
        self.balise(tag, attrs, ">")

    def handle_startendtag(self, tag, attrs):
        self.balise(tag, attrs, "/>")

    def balise(self, tag, attrs, fin):
        if self.ignore:
            return
        if tag in ("script", "iframe", "object", "noscript", "video", "audio"):
            if fin == ">":
                self.ignore = tag
            return
        d = dict(attrs)
        if tag == "meta" and d.get("http-equiv"):
            return
        if tag in ("base", "embed"):
            return
        if tag == "link" and "stylesheet" not in (d.get("rel") or "").lower().split():
            return
        if tag == "style":
            self.style = True
        propre = []
        for k, v in attrs:
            if k.startswith("on") or k in ("integrity", "crossorigin", "ping", "srcdoc", "action", "formaction", "target", "download"):
                continue
            if k == "style" and v:
                v = self.capture.css(v, self.url)
            if k in ("src", "poster") or (k == "href" and tag == "link"):
                v = self.capture.asset(v, self.url)
                if not v:
                    continue
            if k == "srcset":
                if not v:
                    continue
                # Les images du site utilisent des URLs ordinaires avec des descripteurs w/x.
                variantes = []
                for candidat in v.split(","):
                    morceaux = candidat.strip().split()
                    if morceaux and (f := self.capture.asset(morceaux[0], self.url)):
                        variantes.append(" ".join([f] + morceaux[1:]))
                if not variantes:
                    continue
                v = ", ".join(variantes)
            if k == "href" and tag == "a" and v and not v.startswith("#"):
                u = urlsplit(urljoin(self.url, v))
                page = self.liens.get(u.path.rstrip("/") + "/") if u.hostname == HOTE else None
                v = "/apercu/" + page + ".html" if page else "#"
            propre.append(" " + k + (('="' + html.escape(v, quote=True) + '"') if v is not None else ""))
        self.sortie.append("<" + tag + "".join(propre) + fin)

    def handle_endtag(self, tag):
        if self.ignore:
            if tag == self.ignore:
                self.ignore = None
            return
        if tag in ("base", "embed"):
            return
        if tag == "style":
            self.style = False
        if tag == "body":
            self.sortie.append('<script src="/theme/assets/galerie-mosaique.js"></script>')
        self.sortie.append("</" + tag + ">")

    def handle_data(self, data):
        if not self.ignore:
            self.sortie.append(self.capture.css(data, self.url) if self.style else data)

    def handle_entityref(self, name):
        self.handle_data("&" + name + ";")

    def handle_charref(self, name):
        self.handle_data("&#" + name + ";")

class Serveur(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_GET(self):
        if self.headers.get("Host") != f"127.0.0.1:{self.server.server_port}":
            self.send_error(403)
            return
        chemin = urlsplit(self.path).path
        noms = {ident for ident, _ in PAGES.values()}
        fichier = None
        data = None
        typ = None
        if chemin == "/sources.json":
            data = json.dumps({"racine": DEPOT.as_posix(), "fichiers": {
                f: (DEPOT / f).read_text(encoding="utf-8-sig").splitlines() for f in SOURCES
            }}, ensure_ascii=False).encode()
            typ = "application/json"
        elif chemin == "/":
            fichier = ICI / "index.html"
        elif chemin == "/capture.json":
            fichier = CACHE / "capture.json"
        elif chemin in ("/atelier.js", "/atelier.css", "/guide.js"):
            fichier = ICI / chemin[1:]
        elif re.fullmatch(r"/apercu/[a-z0-9-]+\.html", chemin) and (Path(chemin).stem in noms or Path(chemin).stem.startswith("oeuvre-")):
            fichier = CACHE / Path(chemin).name
        elif re.fullmatch(r"/media/[a-f0-9]{24}\.[a-z0-9]+", chemin):
            fichier = CACHE / "media" / Path(chemin).name
        elif chemin in ("/theme/style.css", "/theme/assets/galerie-mosaique.js") or re.fullmatch(r"/theme/assets/fonts/[\w.-]+\.(css|woff2?|ttf|otf)", chemin):
            fichier = DEPOT / THEME / chemin[len("/theme/"):]
        if fichier and fichier.is_file():
            data = fichier.read_bytes()
            typ = mimetypes.guess_type(fichier)[0] or "application/octet-stream"
        if data is None:
            self.send_error(404, "Ressource locale indisponible")
            return
        self.send_response(200)
        self.send_header("Content-Type", typ + ("; charset=utf-8" if typ.startswith("text/") or typ in ("application/javascript", "application/json") else ""))
        self.send_header("Content-Length", len(data))
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.send_header("X-Design-Lab", "1")
        script = "script-src http://127.0.0.1:" + str(self.server.server_port) + "/theme/assets/galerie-mosaique.js" if chemin.startswith("/apercu/") else "script-src 'self'"
        self.send_header("Content-Security-Policy", f"default-src 'self'; {script}; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; object-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'")
        self.end_headers()
        self.wfile.write(data)

def main():
    parseur = argparse.ArgumentParser()
    parseur.add_argument("--actualiser", action="store_true", help="recopier les pages publiques")
    parseur.add_argument("--sauvegarde", action="store_true", help="reconstituer depuis la dernière sauvegarde privée sur ce PC")
    parseur.add_argument("--capture-seule", action="store_true")
    parseur.add_argument("--ouvrir", action="store_true", help="ouvrir l’atelier dans le navigateur")
    parseur.add_argument("--port", type=int, default=8767)
    args = parseur.parse_args()
    if args.sauvegarde:
        from sauvegarde import construire
        construire()
    elif args.actualiser or not (CACHE / "capture.json").is_file():
        try:
            Capture().lancer()
        except (OSError, ValueError) as erreur:
            if args.actualiser:
                raise SystemExit(f"Actualisation impossible : {erreur}. Relance sans --actualiser pour utiliser l’aperçu local.") from None
            print(f"Site indisponible ({erreur}) ; utilisation de la sauvegarde locale.", flush=True)
            from sauvegarde import construire
            construire()
    if not args.capture_seule:
        url = f"http://127.0.0.1:{args.port}/"
        try:
            serveur = ThreadingHTTPServer(("127.0.0.1", args.port), Serveur)
        except OSError:
            try:
                with urlopen(url, timeout=2) as existant:
                    if existant.headers.get("X-Design-Lab") != "1":
                        raise ValueError("Autre serveur")
            except (OSError, ValueError):
                raise SystemExit(f"Le port {args.port} est utilisé par un autre programme.") from None
            if args.ouvrir:
                webbrowser.open(url)
            print("L’atelier est déjà ouvert :", url)
            return
        print("Design Lab :", url, "· Ctrl+C pour arrêter", flush=True)
        with serveur:
            if args.ouvrir:
                threading.Thread(target=webbrowser.open, args=(url,), daemon=True).start()
            try:
                serveur.serve_forever()
            except KeyboardInterrupt:
                pass

if __name__ == "__main__":
    main()
