import type{Metadata}from"next";
import Link from"next/link";
import {oeuvre}from"../../../lib/catalogue";
import ImagesOeuvre from"../../../components/ImagesOeuvre";
import Revelation from"../../../components/Revelation";
type Props={params:Promise<{slug:string}>};
export const dynamic="force-dynamic";
export async function generateMetadata({params}:Props):Promise<Metadata>{
 const o=await oeuvre((await params).slug);
 return {title:o.titre,description:(o.extrait||o.description||o.titre).slice(0,170),alternates:{canonical:"https://galerie-djilali-kadid.com"+o.chemin},openGraph:{title:o.titre,images:o.image?[{url:o.image.url,alt:o.image.alt}]:[]}};
}
export default async function Fiche({params}:Props){
 const o=await oeuvre((await params).slug);
 return <article className="fiche">
  <div className="retour"><Link href="/galerie/">← Les peintures</Link><span>Une œuvre de Djilali Kadid</span></div>
  <div className="fiche-grille"><ImagesOeuvre images={o.images}titre={o.titre}/>
   <div className="informations"><p className="surtitre">{o.technique||"Peinture originale"}</p><h1>{o.titre}</h1>
    {(o.extrait||o.description)&&<div className="description">{[o.extrait,o.description].filter(Boolean).join("\n\n").split("\n\n").map((p,i)=><p key={i}>{p}</p>)}</div>}
    <dl>{o.dimensions&&<><dt>Dimensions</dt><dd>{o.dimensions}</dd></>}{o.annee&&<><dt>Année</dt><dd>{o.annee}</dd></>}{o.certificat&&<><dt>Authenticité</dt><dd>Certificat d’authenticité</dd></>}</dl>
    {o.statut!=="disponible"&&<p className="statut">{o.statut==="vendue"?"Œuvre vendue":o.statut==="reservee"?"Œuvre réservée":"Œuvre présentée en exposition"}</p>}
    <p className="invitation-fiche">Cette peinture trouve un écho en vous ?<br/>Échangeons sur elle, simplement.</p>
    <Link className="lien-fleche"href={"/contact/?oeuvre="+encodeURIComponent(o.titre)}>Se renseigner sur cette peinture<span>↗</span></Link>
   </div>
  </div>
  <Revelation classe="suite-fiche"><span>Il reste d’autres horizons à découvrir.</span><Link className="lien-fleche"href="/galerie/">Revenir aux peintures<span>↗</span></Link></Revelation>
 </article>;
}
