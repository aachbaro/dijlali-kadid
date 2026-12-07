import type{Metadata}from"next";
import {collection}from"../../lib/catalogue";
export const metadata:Metadata={title:"Parlons d’une peinture"};
export default async function Contact({searchParams}:{searchParams:Promise<{oeuvre?:string}>}){
 const selection=(await searchParams).oeuvre?.slice(0,200)||"";
 const oeuvres=await collection();const o=oeuvres.find(o=>o.titre===selection)||oeuvres.find(o=>o.image);
 const sujet=selection?"À propos de la peinture « "+selection+" »":"Une rencontre avec une peinture";
 const corps=selection?"Bonjour Djilali,\n\nJe souhaite en savoir plus sur votre peinture « "+selection+" ».\n\n":"Bonjour Djilali,\n\n";
 const mail="mailto:djilali.kadid.galerie@gmail.com?subject="+encodeURIComponent(sujet)+"&body="+encodeURIComponent(corps);
 return <section className="contact-peinture">
  <div><p className="surtitre">Une œuvre, une conversation</p><h1>Parlons<br/><em>peinture.</em></h1>
   <p className="contact-intro">{selection?<>Vous souhaitez en savoir plus sur <strong>{selection}</strong> ?</>:<>Une peinture a retenu votre regard ?</>} Écrivez à Djilali pour échanger sur son univers, la disponibilité ou l’acquisition d’une œuvre.</p>
   <a className="lien-fleche"href={mail}>Écrire au peintre<span>↗</span></a><p className="adresse-contact"><a href={mail}>djilali.kadid.galerie@gmail.com</a></p>
  </div>
  {o?.image&&<figure className="contact-tableau"><img src={o.image.url}alt={o.image.alt}width={o.image.largeur}height={o.image.hauteur}/><figcaption>{o.titre}</figcaption></figure>}
 </section>;
}
