"use client";
import Link from"next/link";
import {useAtelier}from"./AtelierProvider";
export default function Hero(){
 const {valeurs,oeuvres}=useAtelier();
 const hero=oeuvres.find(o=>o.reference===valeurs.oeuvre_accueil)||oeuvres.find(o=>o.image&&o.image.largeur>o.image.hauteur)||oeuvres[0];
 return <section className="hero-immersif" aria-labelledby="titre-accueil">
  <h1 id="titre-accueil"className="lecteur-seul">Djilali Kadid — Peintures</h1>
  {hero?.image&&<div className="hero-tableau">
   <Link href={hero.chemin}className="hero-image" data-reglage="oeuvre_accueil" aria-label={"Découvrir "+hero.titre}><img src={hero.image.url}alt={hero.image.alt}width={hero.image.largeur}height={hero.image.hauteur}fetchPriority="high"/><span className="cartel"><span>{hero.titre}</span><span aria-hidden="true">↗</span></span></Link>
  </div>}
  <span className="hero-nom-superpose"aria-hidden="true">Djilali Kadid</span>
  <a className="defiler-peintures"href="#oeuvres"aria-label="Voir les peintures"><span aria-hidden="true">↓</span></a>
 </section>;
}
