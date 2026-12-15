import type{Metadata}from"next";
import Link from"next/link";
import {collection,design}from"../lib/catalogue";
import AtelierProvider from"../components/AtelierProvider";
import AtelierPanneau from"../components/AtelierPanneau";
import "./style.css";
import {apercuLocal,atelierActif,originePublique}from"../lib/contexte";
export const dynamic="force-dynamic";
export async function generateMetadata():Promise<Metadata>{const prive=await apercuLocal();return {metadataBase:new URL(originePublique()),title:{default:"Djilali Kadid — Galerie L'Ecrin",template:"%s | Djilali Kadid"},description:"Les peintures de Djilali Kadid.",robots:{index:!prive,follow:!prive}};}
export default async function MiseEnPage({children}:{children:React.ReactNode}){
 const [etat,oeuvres,studio,prive]=await Promise.all([design(),collection(),atelierActif(),apercuLocal()]);
 return <html lang="fr"><body><noscript><style>{'img.image-peinture{opacity:1!important}'}</style></noscript><AtelierProvider initial={etat}oeuvres={oeuvres}studio={studio}>
  <a className="evitement"href="#contenu">Aller au contenu</a>
  <header className="entete"><Link className="marque"href="/"aria-label="Djilali Kadid, accueil"><span>Djilali Kadid</span><small>Galerie L'Ecrin</small></Link>
   <nav aria-label="Navigation principale"><Link href="/galerie/">Les peintures</Link><Link href="/a-propos/">Le peintre</Link><Link className="nav-contact"href="/contact/">Contact <span aria-hidden="true">↗</span></Link></nav>
  </header>
  <main id="contenu">{children}</main>
  <footer className="pied"><div className="pied-signature">Djilali Kadid</div><div><Link href="/galerie/">Les peintures</Link><Link href="/a-propos/">Le peintre</Link><Link href="/contact/">Contact</Link></div><p>© {new Date().getFullYear()} Djilali Kadid<span>{prive?<>Aperçu privé{studio&&<> · <Link href="/atelier/">Ouvrir l’atelier</Link></>}</>:<><a href="/mentions-legales/">Mentions légales</a> · <a href="/politique-confidentialite/">Confidentialité</a></>}</span></p></footer>
  <AtelierPanneau/>
 </AtelierProvider></body></html>;
}
