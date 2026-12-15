"""Verification HTTP du catalogue et des images, sans ecriture ni achat."""
import json
import argparse
import re
from html.parser import HTMLParser
from urllib.error import HTTPError
from urllib.request import urlopen

BASE = "http://127.0.0.1:8797"

class Page(HTMLParser):
    def __init__(self):
        super().__init__();self.liens=set();self.images=set();self.cartes=0
    def handle_starttag(self,balise,attributs):
        a=dict(attributs)
        if balise=="li" and "carte" in a.get("class","").split():self.cartes+=1
        if balise=="a" and re.fullmatch(r"/product/[a-z0-9-]+/",a.get("href","")):self.liens.add(a["href"])
        if balise=="img" and re.fullmatch(r"/medias/[0-9]+/",a.get("src","")):self.images.add(a["src"])

def lire(chemin):
    with urlopen(BASE+chemin,timeout=30)as r:
        donnees=r.read()
        if "text/html"in r.headers.get("Content-Type",""):
            assert re.search(rb'<meta name="robots" content="[^"]*noindex',donnees)
        else:assert "noindex" in r.headers.get("X-Robots-Tag","")
        return donnees

def main():
    global BASE
    options=argparse.ArgumentParser()
    options.add_argument('--base',default=BASE)
    BASE=options.parse_args().base.rstrip('/')
    liens=set();images=set();comptages=[]
    for chemin,nombre in [("/",25),("/galerie/",25),("/galerie/page/2/",12),("/galerie/page/3/",1)]:
        texte=lire(chemin).decode()
        assert not any(c in texte for c in ('\u00c3','\u00c2','\ufffd','\u00e2\u20ac')), 'Encodage invalide : '+chemin
        assert 'numero-oeuvre' not in texte
        assert 'Un paysage devient' not in texte and 'Des reflets de Venise' not in texte
        p=Page();p.feed(texte);assert p.cartes==nombre,(chemin,p.cartes)
        assert '€' not in texte and '/prestations/' not in texte
        liens.update(p.liens);images.update(p.images);comptages.append(p.cartes)
    assert len(liens)==25
    for chemin in sorted(liens):
        texte=lire(chemin).decode()
        assert '€' not in texte and '/prestations/' not in texte
        p=Page();p.feed(texte);assert p.images, "Image absente : "+chemin
        images.update(p.images)
    for chemin in ['/a-propos/','/contact/','/atelier/']:assert lire(chemin)
    for chemin in sorted(images):assert lire(chemin)
    for chemin in ["/product/inexistante/","/galerie/page/4/","/medias/999999/"]:
        try:lire(chemin)
        except HTTPError as e:assert e.code==404
        else:raise AssertionError("Une route inconnue doit repondre 404")
    print(json.dumps({"pages":comptages,"fiches":len(liens),"images":len(images),"routes_inconnues":404}))

if __name__=="__main__":main()
