import type {Metadata} from "next";
import Link from "next/link";
import "./style.css";
export const metadata:Metadata={
  metadataBase:new URL("http://127.0.0.1:8797"),
  title:{default:"Galerie Djilali Kadid",template:"%s | Galerie Djilali Kadid"},
  description:"Œuvres originales de Djilali Kadid.",
  robots:{index:false,follow:false},
};
export default function MiseEnPage({children}:{children:React.ReactNode}) {
  return <html lang="fr"><body>
    <a className="evitement" href="#contenu">Aller au contenu</a>
    <header className="entete"><Link className="marque" href="/galerie/">Galerie Djilali Kadid</Link>
      <nav aria-label="Navigation principale"><Link className="lien-actif" href="/galerie/">Galerie</Link><a href="https://galerie-djilali-kadid.com/prestations/" target="_blank" rel="noreferrer">Prestations ↗</a><a href="https://galerie-djilali-kadid.com/a-propos/" target="_blank" rel="noreferrer">À propos ↗</a><a href="https://galerie-djilali-kadid.com/contact/" target="_blank" rel="noreferrer">Contact ↗</a></nav>
    </header>
    <main id="contenu">{children}</main>
    <footer className="pied"><p>© Galerie Djilali Kadid</p><p className="note-apercu">Aperçu privé · <a href="https://galerie-djilali-kadid.com/" target="_blank" rel="noreferrer">Voir le site actuel ↗</a></p></footer>
  </body></html>;
}
