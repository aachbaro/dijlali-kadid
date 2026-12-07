import type{Metadata}from"next";
import Link from"next/link";
import {collection,peintre}from"../../lib/catalogue";
import Revelation from"../../components/Revelation";
export const metadata:Metadata={title:"Le peintre"};
export default async function Peintre(){
 const [oeuvres,bio]=await Promise.all([collection(),peintre()]);
 const image=oeuvres.find(o=>o.image&&o.image.largeur>o.image.hauteur)?.image;
 return <article className="page-peintre">
  <div className="peintre-entete"><p className="surtitre">Djilali Kadid · Peintre</p><h1>Un regard,<br/><em>des horizons.</em></h1><p>La peinture comme un dialogue<br/>entre le monde et l’intime.</p></div>
  {image&&<Revelation classe="peintre-panorama"><img src={image.url}alt={image.alt}width={image.largeur}height={image.hauteur}/></Revelation>}
  <section className="peintre-texte"><div><p className="surtitre">L’univers pictural</p><h2>La lumière<br/><em>en mémoire.</em></h2></div><div>{bio.paragraphes.map((p,i)=><Revelation key={i}><p>{p}</p></Revelation>)}<Link className="lien-fleche"href="/galerie/">Explorer les peintures<span>↗</span></Link></div></section>
 </article>;
}
