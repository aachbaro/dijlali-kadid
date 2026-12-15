"use client";
import Link from"next/link";
import {useAtelier}from"./AtelierProvider";
import type{ImageOeuvre}from"../lib/catalogue";
export default function Hero({photo}:{photo?:ImageOeuvre|null}){
 const {valeurs,oeuvres}=useAtelier();
 const hero=oeuvres.find(o=>o.reference===valeurs.oeuvre_accueil)||oeuvres.find(o=>o.image&&o.image.largeur>o.image.hauteur)||oeuvres[0];
 const image=valeurs.oeuvre_accueil?hero?.image:photo||hero?.image;
 return <section className="hero-immersif" aria-labelledby="titre-accueil">
  <h1 id="titre-accueil"className="lecteur-seul">Djilali Kadid — Peintures</h1>
  {hero&&image&&<div className="hero-tableau">
   <Link href={photo&&!valeurs.oeuvre_accueil?"/galerie/":hero.chemin}className="hero-image" data-reglage="oeuvre_accueil" aria-label={photo&&!valeurs.oeuvre_accueil?"Les peintures":"Découvrir "+hero.titre}><img src={image.url}alt={image.alt}width={image.largeur}height={image.hauteur}fetchPriority="high"/><span className="cartel"><span>{photo&&!valeurs.oeuvre_accueil?"Les peintures":hero.titre}</span><span aria-hidden="true">↗</span></span></Link>
  </div>}
  <span className="hero-nom-superpose"aria-hidden="true">Djilali Kadid</span>
  <a className="defiler-peintures"href="#oeuvres"aria-label="Voir les peintures"><span aria-hidden="true">↓</span></a>
 </section>;
}
