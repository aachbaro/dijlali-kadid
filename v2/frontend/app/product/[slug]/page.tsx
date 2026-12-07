import type {Metadata} from "next";
import Link from "next/link";
import {oeuvre,prix} from "../../../lib/catalogue";
import ImagesOeuvre from "../../../components/ImagesOeuvre";
type Props={params:Promise<{slug:string}>};
export const dynamic="force-dynamic";
export async function generateMetadata({params}:Props):Promise<Metadata>{
  const o=await oeuvre((await params).slug);
  return {title:o.titre,description:(o.extrait||o.description||o.titre).slice(0,170),alternates:{canonical:"https://galerie-djilali-kadid.com"+o.chemin},openGraph:{title:o.titre,images:o.image?[{url:o.image.url,alt:o.image.alt}]:[]}};
}
export default async function Fiche({params}:Props){
  const o=await oeuvre((await params).slug);
  return <article className="fiche">
    <div className="retour"><Link href="/galerie/">← Retour à la galerie</Link></div>
    <div className="fiche-grille"><ImagesOeuvre images={o.images} titre={o.titre}/>
      <div className="informations">
        {o.technique&&<p className="technique">{o.technique}</p>}
        <h1>{o.titre}</h1>
        {o.prix!==null&&<p className="prix">{prix(o)}</p>}
        <dl>{o.dimensions&&<><dt>Dimensions</dt><dd>{o.dimensions}</dd></>}{o.annee&&<><dt>Année</dt><dd>{o.annee}</dd></>}{o.certificat&&<><dt>Authenticité</dt><dd>Certificat d’authenticité</dd></>}</dl>
        {(o.extrait||o.description)&&<div className="description">{[o.extrait,o.description].filter(Boolean).join("\n\n").split("\n\n").map((p,i)=><p key={i}>{p}</p>)}</div>}
        <p className="statut">{o.statut==="vendue"?"Œuvre vendue":o.statut==="reservee"?"Œuvre réservée":o.statut==="exposition"?"Œuvre présentée en exposition":"Œuvre originale"}</p>
        <a className="bouton" href={"https://galerie-djilali-kadid.com/contact/?oeuvre="+encodeURIComponent(o.titre)} target="_blank" rel="noreferrer">Se renseigner sur cette œuvre ↗</a>
      </div>
    </div>
  </article>;
}
