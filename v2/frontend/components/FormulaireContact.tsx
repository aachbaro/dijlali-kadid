"use client";
import {useEffect,useRef,useState,type FormEvent}from"react";
export default function FormulaireContact({sujet=""}:{sujet?:string}){
 const [jeton,setJeton]=useState("");const [etat,setEtat]=useState<"pret"|"envoi"|"envoye">("pret");const [erreur,setErreur]=useState("");const formulaire=useRef<HTMLFormElement>(null);
 async function preparer(){
  const r=await fetch("/api/contact/",{cache:"no-store"});const d=await r.json();if(!r.ok)throw new Error(d.detail);setJeton(d.jeton);return d.jeton as string;
 }
 useEffect(()=>{preparer().catch(()=>setErreur("Le formulaire est momentanément indisponible. Vous pouvez écrire à l’adresse ci-dessous."));},[]);
 async function envoyer(e:FormEvent<HTMLFormElement>){
  e.preventDefault();if(etat==="envoi")return;setEtat("envoi");setErreur("");
  try{
   const f=new FormData(e.currentTarget);const ticket=jeton||await preparer();
   const r=await fetch("/api/contact/",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({nom:f.get("nom"),email:f.get("email"),sujet:f.get("sujet"),message:f.get("message"),societe:f.get("societe"),accord:f.get("accord")==="on",jeton:ticket})});
   const d=await r.json();if(!r.ok||!d.envoye)throw new Error(d.detail||"L’envoi n’a pas abouti.");
   setEtat("envoye");formulaire.current?.reset();
  }catch(e){setEtat("pret");setErreur(e instanceof Error?e.message:"L’envoi n’a pas abouti.");setJeton("");}
 }
 if(etat==="envoye")return <div className="contact-confirmation"role="status"><p>Votre message a bien été envoyé à Djilali.</p><button type="button"onClick={()=>{setEtat("pret");setJeton("");preparer().catch(()=>{});}}>Écrire un autre message</button></div>;
 return <form ref={formulaire}className="formulaire-contact"onSubmit={envoyer}aria-label="Écrire à Djilali">
  <div className="contact-champs"><label>Votre nom <span aria-hidden="true">*</span><input name="nom"autoComplete="name"required maxLength={100}/></label><label>Votre adresse email <span aria-hidden="true">*</span><input name="email"type="email"autoComplete="email"required maxLength={254}/></label></div>
  <label>Sujet<input name="sujet"defaultValue={sujet}maxLength={200}/></label>
  <label>Votre message <span aria-hidden="true">*</span><textarea name="message"required minLength={10}maxLength={6000}rows={7}/></label>
  <div className="contact-piege"aria-hidden="true"><label>Société<input name="societe"tabIndex={-1}autoComplete="off"/></label></div>
  <label className="contact-accord"><input name="accord"type="checkbox"required/><span>J’accepte que mes coordonnées soient utilisées pour répondre à mon message.</span></label>
  {erreur&&<p className="contact-erreur"role="alert">{erreur}</p>}
  <button className="contact-envoyer"type="submit"disabled={etat==="envoi"}>{etat==="envoi"?"Envoi en cours…":"Envoyer le message"}<span aria-hidden="true">↗</span></button>
 </form>;
}
