import ImagePeinture from"../../components/ImagePeinture";
import type{Metadata}from"next";
import {collection,presentation}from"../../lib/catalogue";
import FormulaireContact from"../../components/FormulaireContact";
export const metadata:Metadata={title:"Contact"};
export default async function Contact({searchParams}:{searchParams:Promise<{oeuvre?:string}>}){
 const selection=(await searchParams).oeuvre?.slice(0,200)||"";
 const [oeuvres,photos]=await Promise.all([collection(),presentation()]);const o=oeuvres.find(o=>o.titre===selection)||oeuvres.find(o=>o.image);
 const image=!selection&&photos.contact?photos.contact:o?.image;
 const sujet=selection?"À propos de la peinture « "+selection+" »":"Contact";
 const mail="mailto:djilali.kadid.galerie@gmail.com?subject="+encodeURIComponent(sujet);
 return <section className="contact-peinture">
  <div><h1>Contact</h1>
   {selection&&<p className="contact-intro">{selection}</p>}
   <FormulaireContact sujet={selection?"À propos de « "+selection+" »":""}/><p className="adresse-contact"><a href={mail}>djilali.kadid.galerie@gmail.com</a></p>
  </div>
  {image&&<figure className="contact-tableau"><ImagePeinture image={image}sizes="(max-width: 760px) 100vw, 50vw"prioritaire/><figcaption>{!selection&&photos.contact?image.alt:o?.titre}</figcaption></figure>}
 </section>;
}
