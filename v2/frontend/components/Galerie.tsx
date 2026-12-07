import Link from "next/link";
import type {CSSProperties} from "react";
import {galerie,prix} from "../lib/catalogue";
import Mosaique from "./Mosaique";
export default async function Galerie({numero}:{numero:number}){
  const donnees=await galerie(numero);
  return <section className="catalogue" aria-label="Galerie d’œuvres originales">
    <h1 className="lecteur-seul">Galerie d’œuvres originales de Djilali Kadid</h1>
    <Mosaique>{donnees.resultats.map((o,i)=><li className="carte" key={o.id} style={{"--delai":i*150+"ms"} as CSSProperties}>
      <Link href={o.chemin} className="carte-lien" aria-label={o.titre+(o.prix?", "+prix(o):"")}>
        {o.image?<img src={o.image.url} alt={o.image.alt} width={o.image.largeur} height={o.image.hauteur} loading={i<3?"eager":"lazy"}/>:<div className="image-absente">Image indisponible</div>}
        <div className="cartel"><h2>{o.titre}</h2><p>{prix(o)}</p></div>
      </Link>
    </li>)}</Mosaique>
    <nav className="pagination" aria-label="Pagination des œuvres">{Array.from({length:donnees.pages},(_,i)=><Link key={i} href={i===0?"/galerie/":"/galerie/page/"+(i+1)+"/"} aria-current={donnees.page===i+1?"page":undefined} aria-label={"Page "+(i+1)}>{i+1}</Link>)}</nav>
  </section>;
}
