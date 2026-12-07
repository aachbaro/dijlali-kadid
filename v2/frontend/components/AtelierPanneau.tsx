"use client";
import {useEffect,useState}from"react";
import {usePathname}from"next/navigation";
import {useAtelier}from"./AtelierProvider";
import type{Design}from"../lib/catalogue";
type Variante={id:number;nom:string;valeurs:Design};
export default function AtelierPanneau(){
 const chemin=usePathname();
 const a=useAtelier();const[ouvert,setOuvert]=useState(false);const[nom,setNom]=useState("");const[variantes,setVariantes]=useState<Variante[]>([]);
 const[message,setMessage]=useState("");const[occupe,setOccupe]=useState(false);const[viser,setViser]=useState(false);
 useEffect(()=>{
  if(!a.studio)return;
  if(chemin.startsWith("/atelier"))setOuvert(true);
 },[a.studio,chemin]);
 useEffect(()=>{
  if(!a.studio||!ouvert)return;
  fetch("/api/atelier/",{cache:"no-store"}).then(async r=>{if(!r.ok)throw new Error;return r.json();}).then(d=>setVariantes(d.variantes)).catch(()=>setMessage("Connexion à l’atelier impossible."));
 },[ouvert,a.studio]);
 useEffect(()=>{
  if(!viser)return;
  document.documentElement.classList.add("selection-atelier");
  const selection=(e:MouseEvent)=>{
   const cible=(e.target as Element).closest<HTMLElement>("[data-reglage]");if(!cible)return;
   e.preventDefault();e.stopPropagation();setViser(false);setOuvert(true);
   requestAnimationFrame(()=>document.getElementById("reglage-"+cible.dataset.reglage)?.focus());
  };
  document.addEventListener("click",selection,true);
  return()=>{document.documentElement.classList.remove("selection-atelier");document.removeEventListener("click",selection,true);};
 },[viser]);
 if(!a.studio)return null;
 async function enregistrer(appliquer=false){
  setOccupe(true);setMessage("");
  try{
   const r=await fetch("/api/atelier/",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({action:"enregistrer",nom:nom.trim()||"Variante du "+new Date().toLocaleString("fr-FR"),valeurs:a.brouillon})});
   const d=await r.json();if(!r.ok)throw new Error(d.detail);
   setVariantes(v=>[{id:d.id,nom:d.nom,valeurs:{...a.brouillon}},...v]);
   if(appliquer){
    const p=await fetch("/api/atelier/",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({action:"appliquer",id:d.id,version_attendue:a.publie.revision})});
    const etat=await p.json();if(!p.ok)throw new Error(etat.detail);a.actualiser(etat);
   }
   setMessage(appliquer?"Cette version est appliquée à l’aperçu privé. WordPress est inchangé.":"Variante enregistrée dans l’atelier.");
  }catch(e){setMessage(e instanceof Error?e.message:"Enregistrement impossible.");}finally{setOccupe(false);}
 }
 function exporter(){
  const url=URL.createObjectURL(new Blob([JSON.stringify(a.brouillon,null,2)],{type:"application/json"}));
  const lien=document.createElement("a");lien.href=url;lien.download="djilali-ambiance.json";lien.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
 }
 return <>
  <button className="ouvrir-atelier"onClick={()=>setOuvert(v=>!v)}aria-expanded={ouvert}>{ouvert?"Mode présentation ↗":"✳ Atelier de présentation"}</button>
  {ouvert&&<aside className="atelier-panneau"aria-label="Atelier de présentation">
   <div className="atelier-titre"><div><p className="surtitre">Votre rendez-vous</p><h2>L’atelier visuel</h2></div><button onClick={()=>setOuvert(false)}aria-label="Fermer les réglages">×</button></div>
   <p className="atelier-aide">Essayez une ambiance, comparez, revenez en arrière. Seul cet aperçu privé est modifié.</p>
   <div className="atelier-actions"><button onClick={()=>a.annuler()}disabled={!a.peutAnnuler}>↶ Annuler</button><button onClick={()=>a.retablir()}disabled={!a.peutRetablir}>↷ Rétablir</button><button onClick={a.comparer}aria-pressed={a.comparaison}>{a.comparaison?"Revenir à l’essai":"Comparer"}</button></div>
   <button className="atelier-selection"onClick={()=>setViser(v=>!v)}aria-pressed={viser}>{viser?"Cliquez sur le titre, le tableau ou la collection…":"⌖ Choisir un élément dans la page"}</button>
   <fieldset><legend>L’ambiance</legend>
    <div className="nuanciers">{[["papier","Papier"],["sable","Sable"],["nuit","Nuit"]].map(([v,t])=><button key={v}onClick={()=>a.editer("palette",v)}aria-pressed={a.brouillon.palette===v}><span data-couleur={v}/>{t}</button>)}</div>
    <label htmlFor="reglage-espacement">Respiration des peintures · {a.brouillon.espacement}px</label><input id="reglage-espacement"type="range"min="20"max="90"value={a.brouillon.espacement}onChange={e=>a.editer("espacement",Number(e.target.value))}/>
    <label htmlFor="reglage-taille_titre">Échelle du titre · {a.brouillon.taille_titre}px</label><input id="reglage-taille_titre"type="range"min="82"max="180"value={a.brouillon.taille_titre}onChange={e=>a.editer("taille_titre",Number(e.target.value))}/>
    <label htmlFor="reglage-mouvement">Mouvement</label><select id="reglage-mouvement"value={a.brouillon.mouvement}onChange={e=>a.editer("mouvement",e.target.value)}><option value="doux">Doux et vivant</option><option value="immobile">Sans animation</option></select>
   </fieldset>
   <fieldset><legend>L’accueil</legend>
    <label htmlFor="reglage-titre_ligne1">Première ligne</label><input id="reglage-titre_ligne1"maxLength={50}value={a.brouillon.titre_ligne1}onChange={e=>a.editer("titre_ligne1",e.target.value)}/>
    <label htmlFor="reglage-titre_ligne2">Seconde ligne</label><input id="reglage-titre_ligne2"maxLength={60}value={a.brouillon.titre_ligne2}onChange={e=>a.editer("titre_ligne2",e.target.value)}/>
    <label htmlFor="reglage-introduction">Introduction</label><textarea id="reglage-introduction"maxLength={260}rows={3}value={a.brouillon.introduction}onChange={e=>a.editer("introduction",e.target.value)}/>
    <label htmlFor="reglage-oeuvre_accueil">Peinture mise en avant</label><select id="reglage-oeuvre_accueil"value={a.brouillon.oeuvre_accueil}onChange={e=>a.editer("oeuvre_accueil",Number(e.target.value))}><option value={0}>Sélection de la galerie</option>{a.oeuvres.map(o=><option key={o.id}value={o.reference}>{o.titre}</option>)}</select>
   </fieldset>
   <fieldset><legend>Garder une proposition</legend><label htmlFor="nom-variante">Nom de la variante</label><input id="nom-variante"value={nom}maxLength={80}placeholder="Ex. La lumière de Venise"onChange={e=>setNom(e.target.value)}/>
    <div className="atelier-actions"><button disabled={occupe}onClick={()=>enregistrer(false)}>Enregistrer</button><button disabled={occupe}className="atelier-appliquer"onClick={()=>enregistrer(true)}>Appliquer à l’aperçu</button></div>
    {!!variantes.length&&<><label htmlFor="charger-variante">Retrouver une variante</label><select id="charger-variante"defaultValue=""onChange={e=>{const v=variantes.find(v=>v.id===Number(e.target.value));if(v)a.charger(v.valeurs);}}><option value=""disabled>Choisir une proposition</option>{variantes.map(v=><option key={v.id}value={v.id}>{v.nom}</option>)}</select></>}
    <button className="atelier-export"onClick={exporter}>Exporter les réglages ↗</button>
   </fieldset><p className="atelier-message"role="status">{message}</p>
  </aside>}
 </>;
}
