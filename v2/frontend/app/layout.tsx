import type{Metadata}from"next";
import Link from"next/link";
import {collection,design}from"../lib/catalogue";
import AtelierProvider from"../components/AtelierProvider";
import AtelierPanneau from"../components/AtelierPanneau";
import "./style.css";
export const dynamic="force-dynamic";
export const metadata:Metadata={metadataBase:new URL("http://127.0.0.1:8797"),title:{default:"Djilali Kadid — Peintures",template:"%s | Djilali Kadid"},description:"Les peintures de Djilali Kadid. Lumières, paysages et instants suspendus.",robots:{index:false,follow:false}};
export default async function MiseEnPage({children}:{children:React.ReactNode}){
 const [etat,oeuvres]=await Promise.all([design(),collection()]);const studio=process.env.DJILALI_STUDIO_LOCAL==="1";
 return <html lang="fr"><body><AtelierProvider initial={etat}oeuvres={oeuvres}studio={studio}>
  <a className="evitement"href="#contenu">Aller au contenu</a>
  <header className="entete"><Link className="marque"href="/"aria-label="Djilali Kadid, accueil"><span>Djilali Kadid</span><small>Peintures originales</small></Link>
   <nav aria-label="Navigation principale"><Link href="/galerie/">Les peintures</Link><Link href="/a-propos/">Le peintre</Link><Link className="nav-contact"href="/contact/">Parlons d’une œuvre <span aria-hidden="true">↗</span></Link></nav>
  </header>
  <main id="contenu">{children}</main>
  <footer className="pied"><div className="pied-signature">Djilali Kadid<small>La peinture, tout simplement.</small></div><div><Link href="/galerie/">Les peintures</Link><Link href="/a-propos/">Le peintre</Link><Link href="/contact/">Contact</Link></div><p>© {new Date().getFullYear()} Djilali Kadid<span>Aperçu privé{studio&&<> · <Link href="/atelier/">Ouvrir l’atelier</Link></>}</span></p></footer>
  <AtelierPanneau/>
 </AtelierProvider></body></html>;
}
