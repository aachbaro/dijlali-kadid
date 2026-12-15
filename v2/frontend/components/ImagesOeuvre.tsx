"use client";
import ImagePeinture from"./ImagePeinture";
import {useState} from "react";
import type {ImageOeuvre} from "../lib/catalogue";
export default function ImagesOeuvre({images,titre}:{images:ImageOeuvre[];titre:string}){
  const [numero,selectionner]=useState(0);const [agrandie,agrandir]=useState(false);
  const image=images[numero];
  if(!image)return <div className="image-absente">Image indisponible</div>;
  return <section className="images-oeuvre" aria-label={"Photographies de "+titre}>
    <button className="photo-principale" aria-label="Agrandir l’œuvre" onClick={()=>agrandir(true)}><ImagePeinture key={image.id}image={image}sizes="(max-width: 760px) 100vw, 65vw"prioritaire/></button>
    {images.length>1&&<div className="miniatures">{images.map((i,n)=><button key={i.id} aria-label={"Photographie "+(n+1)} aria-pressed={numero===n} onClick={()=>selectionner(n)}><ImagePeinture image={i}alt=""sizes="100px"miniature/></button>)}</div>}
    {agrandie&&<dialog className="visionneuse" aria-label={titre} onClick={e=>{if(e.target===e.currentTarget)agrandir(false);}} onCancel={()=>agrandir(false)} ref={e=>{if(e&&!e.open)e.showModal();}}>
      <button className="fermer" onClick={()=>agrandir(false)} aria-label="Fermer l’image agrandie">Fermer ×</button>
      <ImagePeinture key={image.id}image={image}sizes="100vw"prioritaire/>
    </dialog>}
  </section>;
}
