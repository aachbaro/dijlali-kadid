import {cache} from "react";
import {notFound} from "next/navigation";

export type ImageOeuvre={id:number;url:string;alt:string;largeur:number;hauteur:number};
export type Presentation={accueil:ImageOeuvre|null;peintre:ImageOeuvre|null;contact:ImageOeuvre|null};
export type Oeuvre={id:number;reference:number;titre:string;chemin:string;image:ImageOeuvre|null};
export type FicheOeuvre=Oeuvre&{description:string;extrait:string;images:ImageOeuvre[];technique:string;dimensions:string;annee:string;certificat:boolean;statut:string};
export type PageGalerie={total:number;page:number;pages:number;resultats:Oeuvre[]};
export type Design={titre_ligne1:string;titre_ligne2:string;introduction:string;palette:"papier"|"sable"|"nuit";mouvement:"doux"|"immobile";espacement:number;taille_titre:number;oeuvre_accueil:number};
export type EtatDesign={revision:number;valeurs:Design};
export const defaut:Design={titre_ligne1:"Djilali Kadid",titre_ligne2:"",introduction:"",palette:"papier",mouvement:"doux",espacement:16,taille_titre:142,oeuvre_accueil:0};
export const origineApi=()=>process.env.DJILALI_API_URL||"http://127.0.0.1:8007";
async function obtenir<T>(chemin:string):Promise<T>{
 const r=await fetch(origineApi()+chemin,{cache:"no-store",signal:AbortSignal.timeout(15000)});
 if(r.status===404)notFound();if(!r.ok)throw new Error("La galerie est momentanément indisponible.");
 return r.json() as Promise<T>;
}
export const galerie=cache((numero:number)=>obtenir<PageGalerie>("/api/catalogue/oeuvres/?page="+numero));
export const collection=cache(async()=>{
 const premiere=await galerie(1);
 const suivantes=await Promise.all(Array.from({length:premiere.pages-1},(_,i)=>galerie(i+2)));
 return [...premiere.resultats,...suivantes.flatMap(p=>p.resultats)];
});
export const oeuvre=cache((slug:string)=>{
 if(!/^[a-z0-9-]+$/.test(slug))notFound();
 return obtenir<FicheOeuvre>("/api/catalogue/oeuvres/"+encodeURIComponent(slug)+"/");
});
export const design=cache(async():Promise<EtatDesign>=>{
 try{return await obtenir<EtatDesign>("/api/design/");}catch{return {revision:0,valeurs:defaut};}
});
export const peintre=cache(()=>obtenir<{paragraphes:string[]}>("/api/catalogue/peintre/"));
export const presentation=cache(async():Promise<Presentation>=>{
 const r=await fetch(origineApi()+"/api/catalogue/photos/",{cache:"no-store",signal:AbortSignal.timeout(10000)});
 if(!r.ok)throw new Error("Les photos sont momentanément indisponibles.");return r.json();
});
