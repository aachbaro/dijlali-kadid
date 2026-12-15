import ImagePeinture from"../../components/ImagePeinture";
import type{Metadata}from"next";
import Link from"next/link";
import {collection,peintre,presentation}from"../../lib/catalogue";
import Revelation from"../../components/Revelation";
export const metadata:Metadata={title:"Le peintre"};
export default async function Peintre(){
 const [oeuvres,bio,photos]=await Promise.all([collection(),peintre(),presentation()]);
 const image=photos.peintre||oeuvres.find(o=>o.image&&o.image.hauteur>o.image.largeur)?.image;
 return <article className="page-peintre">
  <h1 className="peintre-nom">Djilali<br/><em>Kadid</em></h1>
  <div className="peintre-composition">
   {image&&<div className="peintre-image"><ImagePeinture image={image}sizes="(max-width: 760px) 100vw, 50vw"prioritaire/></div>}
   <section className="peintre-biographie"aria-label="Biographie de Djilali Kadid">{bio.paragraphes.map((p,i)=><Revelation key={i}classe={i===0?"biographie-ouverture":"biographie-paragraphe"}>{p.includes('\n- ')?<><p>{p.split('\n')[0]}</p><ul>{p.slice(p.indexOf('\n')+1).split(/\s+- (?=")/).map((livre,j)=><li key={j}>{livre.replace(/^- /,"")}</li>)}</ul></>:<p>{p}</p>}</Revelation>)}<Link className="lien-fleche"href="/galerie/">Les peintures<span>↗</span></Link></section>
  </div>
 </article>;
}
