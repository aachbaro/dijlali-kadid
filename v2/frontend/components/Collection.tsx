"use client";
import {useMemo,useState,type CSSProperties}from"react";
import Link from"next/link";
import type{Oeuvre}from"../lib/catalogue";
import Mosaique from"./Mosaique";
import Revelation from"./Revelation";
export default function Collection({oeuvres,accueil=false}:{oeuvres:Oeuvre[];accueil?:boolean}){
 const [format,setFormat]=useState("tous");
 const selection=useMemo(()=>oeuvres.filter(o=>format==="tous"||(o.image&&(format==="verticaux"?o.image.hauteur>=o.image.largeur:o.image.largeur>o.image.hauteur))),[oeuvres,format]);
 const Titre=accueil?"h2":"h1";
 return <section className="collection" id="oeuvres"aria-labelledby="titre-collection">
  <Revelation classe="collection-entete"><div><p className="surtitre">La collection</p><Titre id="titre-collection">Des instants<em>sur la toile.</em></Titre></div><p className="collection-note">Une lumière, un lieu, une émotion.<br/>Chaque peinture ouvre un autre horizon.</p></Revelation>
  <div className="collection-outils"><div className="filtres"role="group"aria-label="Format des peintures">{[["tous","Toutes les œuvres"],["verticaux","Formats verticaux"],["horizontaux","Formats horizontaux"]].map(([v,t])=><button key={v}aria-pressed={format===v}onClick={()=>setFormat(v)}>{t}</button>)}</div><span className="compte-oeuvres"aria-live="polite">{String(selection.length).padStart(2,"0")} peintures</span></div>
  <div data-reglage="espacement"><Mosaique key={format}>{selection.map((o,i)=><li className="carte"key={o.id}style={{"--delai":Math.min(i,5)*90+"ms"}as CSSProperties}>
   <Revelation><Link href={o.chemin}className="carte-lien"aria-label={"Découvrir "+o.titre}>
    <div className="peinture">{o.image?<img src={o.image.url}alt={o.image.alt}width={o.image.largeur}height={o.image.hauteur}loading={i<3?"eager":"lazy"}/>:<div className="image-absente">Image indisponible</div>}<span className="voir-oeuvre"aria-hidden="true">↗</span></div>
    <div className="cartel"><span className="numero-oeuvre">{String(i+1).padStart(2,"0")}</span><h3>{o.titre}</h3><span aria-hidden="true">↗</span></div>
   </Link></Revelation>
  </li>)}</Mosaique></div>
  {!selection.length&&<p>Aucune peinture dans ce format pour le moment.</p>}
  {accueil&&<div className="fin-collection"><span className="ornement"aria-hidden="true">✳</span><p>Une peinture ne se raconte pas tout à fait.<br/><em>Elle se rencontre.</em></p></div>}
 </section>;
}
