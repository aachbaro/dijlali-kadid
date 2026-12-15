import type{Metadata}from"next";
import {collection}from"../../lib/catalogue";
import FormulaireContact from"../../components/FormulaireContact";
export const metadata:Metadata={title:"Contact"};
export default async function Contact({searchParams}:{searchParams:Promise<{oeuvre?:string}>}){
 const selection=(await searchParams).oeuvre?.slice(0,200)||"";
 const oeuvres=await collection();const o=oeuvres.find(o=>o.titre===selection)||oeuvres.find(o=>o.image);
 const sujet=selection?"À propos de la peinture « "+selection+" »":"Contact";
 const mail="mailto:djilali.kadid.galerie@gmail.com?subject="+encodeURIComponent(sujet);
 return <section className="contact-peinture">
  <div><h1>Contact</h1>
   {selection&&<p className="contact-intro">{selection}</p>}
   <FormulaireContact sujet={selection?"À propos de « "+selection+" »":""}/><p className="adresse-contact"><a href={mail}>djilali.kadid.galerie@gmail.com</a></p>
  </div>
  {o?.image&&<figure className="contact-tableau"><img src={o.image.url}alt={o.image.alt}width={o.image.largeur}height={o.image.hauteur}/><figcaption>{o.titre}</figcaption></figure>}
 </section>;
}
