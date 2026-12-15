import Hero from"../components/Hero";
import Collection from"../components/Collection";
import {collection,presentation}from"../lib/catalogue";
export default async function Accueil(){
 const [oeuvres,photos]=await Promise.all([collection(),presentation()]);
 return <><Hero photo={photos.accueil}/><Collection oeuvres={oeuvres}accueil/></>;
}
