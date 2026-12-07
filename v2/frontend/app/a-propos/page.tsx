import type{Metadata}from"next";
import Link from"next/link";
import {collection,peintre}from"../../lib/catalogue";
import Revelation from"../../components/Revelation";
export const metadata:Metadata={title:"Le peintre"};
export default async function Peintre(){
 const [oeuvres,bio]=await Promise.all([collection(),peintre()]);
 const image=oeuvres.find(o=>o.image&&o.image.largeur>o.image.hauteur)?.image;
 return <article className="page-peintre">
  <div className="peintre-entete"><h1>Djilali Kadid</h1></div>
  {image&&<Revelation classe="peintre-panorama"><img src={image.url}alt={image.alt}width={image.largeur}height={image.hauteur}/></Revelation>}
  <section className="peintre-texte"><div><h2>Le peintre</h2></div><div>{bio.paragraphes.map((p,i)=><Revelation key={i}><p>{p}</p></Revelation>)}<Link className="lien-fleche"href="/galerie/">Les peintures<span>↗</span></Link></div></section>
 </article>;
}
