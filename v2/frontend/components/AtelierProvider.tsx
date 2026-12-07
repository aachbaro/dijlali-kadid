"use client";
import {createContext,useContext,useState,type CSSProperties,type ReactNode} from "react";
import type {Design,EtatDesign,Oeuvre} from "../lib/catalogue";
type Contexte={valeurs:Design;brouillon:Design;publie:EtatDesign;editer:(cle:keyof Design,v:string|number)=>void;charger:(v:Design)=>void;comparer:()=>void;comparaison:boolean;annuler:()=>void;retablir:()=>void;peutAnnuler:boolean;peutRetablir:boolean;actualiser:(e:EtatDesign)=>void;oeuvres:Oeuvre[];studio:boolean};
const Atelier=createContext<Contexte|null>(null);
export function useAtelier(){const c=useContext(Atelier);if(!c)throw new Error("Atelier absent");return c;}
export default function AtelierProvider({initial,oeuvres,studio,children}:{initial:EtatDesign;oeuvres:Oeuvre[];studio:boolean;children:ReactNode}){
 const [publie,setPublie]=useState(initial);const [brouillon,setBrouillon]=useState(initial.valeurs);
 const [avant,setAvant]=useState<Design[]>([]);const [apres,setApres]=useState<Design[]>([]);const [comparaison,setComparaison]=useState(false);
 const valeurs=comparaison?publie.valeurs:brouillon;
 function charger(v:Design){setAvant(a=>[...a,brouillon].slice(-60));setApres([]);setBrouillon(v);setComparaison(false);}
 const contexte:Contexte={valeurs,brouillon,publie,studio,oeuvres,comparaison,charger,
  editer:(cle,v)=>charger({...brouillon,[cle]:v}),comparer:()=>setComparaison(v=>!v),
  annuler:()=>{const v=avant.at(-1);if(v){setApres(a=>[...a,brouillon]);setAvant(a=>a.slice(0,-1));setBrouillon(v);setComparaison(false);}},
  retablir:()=>{const v=apres.at(-1);if(v){setAvant(a=>[...a,brouillon]);setApres(a=>a.slice(0,-1));setBrouillon(v);setComparaison(false);}},
  peutAnnuler:!!avant.length,peutRetablir:!!apres.length,
  actualiser:(e)=>{setPublie(e);setBrouillon(e.valeurs);setComparaison(false);},
 };
 return <Atelier.Provider value={contexte}><div className="site" data-palette={valeurs.palette} data-mouvement={valeurs.mouvement} style={{"--espacement":valeurs.espacement+"px","--taille-titre":valeurs.taille_titre+"px"} as CSSProperties}>{children}</div></Atelier.Provider>;
}
