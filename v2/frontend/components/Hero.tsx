"use client";
import Link from"next/link";
import {useAtelier}from"./AtelierProvider";
export default function Hero(){
 const {valeurs,oeuvres,studio}=useAtelier();
 const hero=oeuvres.find(o=>o.reference===valeurs.oeuvre_accueil)||oeuvres.find(o=>o.image&&o.image.hauteur>o.image.largeur)||oeuvres[0];
 return <section className="hero" aria-labelledby="titre-accueil">
  <div className="hero-mots"><p className="surtitre"><span className="point-vivant"/>L’univers d’un peintre</p>
   <h1 id="titre-accueil" data-reglage="titre_ligne1">{valeurs.titre_ligne1}<br/><em>{valeurs.titre_ligne2}</em></h1>
   <p className="hero-introduction" data-reglage="introduction">{valeurs.introduction}</p>
   <div className="hero-actions"><a className="lien-fleche"href="#oeuvres">Découvrir les peintures<span aria-hidden="true">↗</span></a><Link className="lien-discret"href="/a-propos/">Le regard du peintre</Link></div>
   <div className="hero-signature"><span className="trait-signature"/><span>Djilali Kadid<small>Peintures originales</small></span></div>
  </div>
  {hero?.image&&<div className="hero-oeuvre">
   <div className="hero-cercle"aria-hidden="true"/><span className="repere-haut">Une œuvre · Un regard</span>
   <Link href={hero.chemin}className="hero-cadre" data-reglage="oeuvre_accueil" aria-label={"Découvrir "+hero.titre}><img src={hero.image.url}alt={hero.image.alt}width={hero.image.largeur}height={hero.image.hauteur}fetchPriority="high"/></Link>
   <div className="hero-legende"><span>{hero.titre}</span><Link href={hero.chemin}aria-label={"Voir "+hero.titre}>↗</Link></div>
  </div>}
  <a className="invitation-defiler"href="#oeuvres"><span aria-hidden="true">↓</span>Prendre le temps de regarder</a>
 </section>;
}
