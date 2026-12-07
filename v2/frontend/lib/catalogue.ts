import {cache} from "react";
import {notFound} from "next/navigation";

export type ImageOeuvre = {id:number;url:string;alt:string;largeur:number;hauteur:number};
export type Oeuvre = {id:number;titre:string;chemin:string;prix:string|null;devise:string;image:ImageOeuvre|null};
export type FicheOeuvre = Oeuvre & {description:string;extrait:string;images:ImageOeuvre[];technique:string;dimensions:string;annee:string;certificat:boolean;statut:string};
export type PageGalerie = {total:number;page:number;pages:number;resultats:Oeuvre[]};
export const origineApi = () => process.env.DJILALI_API_URL || "http://127.0.0.1:8007";

async function obtenir<T>(chemin:string):Promise<T> {
  const reponse=await fetch(origineApi()+chemin,{cache:"no-store",signal:AbortSignal.timeout(15000)});
  if(reponse.status===404)notFound();
  if(!reponse.ok)throw new Error("Le catalogue est momentanément indisponible.");
  return reponse.json() as Promise<T>;
}
export const galerie=cache((numero:number)=>obtenir<PageGalerie>("/api/catalogue/oeuvres/?page="+numero));
export const oeuvre=cache((slug:string)=>{
  if(!/^[a-z0-9-]+$/.test(slug))notFound();
  return obtenir<FicheOeuvre>("/api/catalogue/oeuvres/"+encodeURIComponent(slug)+"/");
});
export function prix(oeuvre:Oeuvre) {
  return oeuvre.prix===null?"":new Intl.NumberFormat("fr-FR",{style:"currency",currency:oeuvre.devise}).format(Number(oeuvre.prix));
}
