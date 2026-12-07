"use client";
import {useState} from "react";
import type {ImageOeuvre} from "../lib/catalogue";
export default function ImagesOeuvre({images,titre}:{images:ImageOeuvre[];titre:string}){
  const [numero,selectionner]=useState(0);const [agrandie,agrandir]=useState(false);
  const image=images[numero];
  if(!image)return <div className="image-absente">Image indisponible</div>;
  return <section className="images-oeuvre" aria-label={"Photographies de "+titre}>
    <button className="photo-principale" aria-label="Agrandir l’œuvre" onClick={()=>agrandir(true)}><img src={image.url} alt={image.alt} width={image.largeur} height={image.hauteur}/></button>
    {images.length>1&&<div className="miniatures">{images.map((i,n)=><button key={i.id} aria-label={"Photographie "+(n+1)} aria-pressed={numero===n} onClick={()=>selectionner(n)}><img src={i.url} alt="" width={i.largeur} height={i.hauteur}/></button>)}</div>}
    {agrandie&&<dialog className="visionneuse" aria-label={titre} onClick={e=>{if(e.target===e.currentTarget)agrandir(false);}} onCancel={()=>agrandir(false)} ref={e=>{if(e&&!e.open)e.showModal();}}>
      <button className="fermer" onClick={()=>agrandir(false)} aria-label="Fermer l’image agrandie">Fermer ×</button>
      <img src={image.url} alt={image.alt} width={image.largeur} height={image.hauteur}/>
    </dialog>}
  </section>;
}
