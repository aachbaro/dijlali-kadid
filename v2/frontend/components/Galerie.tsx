import Collection from"./Collection";
import {galerie}from"../lib/catalogue";
export default async function Galerie({numero}:{numero:number}){
 const donnees=await galerie(numero);
 return <Collection oeuvres={donnees.resultats}/>;
}
