"use client";
import {useLayoutEffect,useRef} from "react";
export default function Mosaique({children}:{children:React.ReactNode}){
  const ref=useRef<HTMLUListElement>(null);
  useLayoutEffect(()=>{
    const grille=ref.current;if(!grille)return;
    const cartes=Array.from(grille.children) as HTMLElement[];
    let attente=0;let largeur=0;
    const disposer=()=>{
      cancelAnimationFrame(attente);
      attente=requestAnimationFrame(()=>{
        grille.dataset.amelioree="oui";
        cartes.forEach(c=>c.style.gridRowEnd="auto");
        const hauteurs=cartes.map(c=>c.getBoundingClientRect().height);
        cartes.forEach((c,i)=>c.style.gridRowEnd="span "+Math.max(1,Math.ceil(hauteurs[i]/8)));
      });
    };
    const obs=new ResizeObserver(entrees=>{
      if(entrees.some(e=>e.target!==grille||e.contentRect.width!==largeur)){
        largeur=grille.getBoundingClientRect().width;disposer();
      }
    });
    obs.observe(grille);
    const images=Array.from(grille.querySelectorAll("img"));
    images.forEach(i=>{obs.observe(i);i.addEventListener("load",disposer);});
    document.fonts?.ready.then(disposer);disposer();
    return ()=>{obs.disconnect();cancelAnimationFrame(attente);images.forEach(i=>i.removeEventListener("load",disposer));};
  },[]);
  return <ul className="mosaique" ref={ref}>{children}</ul>;
}
