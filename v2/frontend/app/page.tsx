import Hero from"../components/Hero";
import Collection from"../components/Collection";
import {collection}from"../lib/catalogue";
export default async function Accueil(){
 const oeuvres=await collection();
 return <><Hero/><Collection oeuvres={oeuvres}accueil/></>;
}
