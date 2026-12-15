"use client";
import {useMemo,useState,type CSSProperties}from"react";
import Link from"next/link";
import type{Oeuvre}from"../lib/catalogue";
import ImagePeinture from"./ImagePeinture";
import Mosaique from"./Mosaique";
import Revelation from"./Revelation";
export default function Collection({oeuvres,accueil=false}:{oeuvres:Oeuvre[];accueil?:boolean}){
 const [format,setFormat]=useState("tous");
 const selection=useMemo(()=>oeuvres.filter(o=>format==="tous"||(o.image&&(format==="verticaux"?o.image.hauteur>=o.image.largeur:o.image.largeur>o.image.hauteur))),[oeuvres,format]);
 const Titre=accueil?"h2":"h1";
 return <section className="collection" id="oeuvres"aria-labelledby="titre-collection">
  <div className={accueil?"lecteur-seul":"collection-entete"}><Titre id="titre-collection">Les peintures</Titre></div>
  <div className="collection-outils"><div className="filtres"role="group"aria-label="Format des peintures">{[["tous","Toutes les œuvres"],["verticaux","Formats verticaux"],["horizontaux","Formats horizontaux"]].map(([v,t])=><button key={v}aria-pressed={format===v}onClick={()=>setFormat(v)}>{t}</button>)}</div><span className="compte-oeuvres"aria-live="polite">{String(selection.length).padStart(2,"0")} peintures</span></div>
  <div data-reglage="espacement"><Mosaique key={format}>{selection.map((o,i)=><li className="carte"key={o.id}style={{"--delai":Math.min(i,5)*90+"ms"}as CSSProperties}>
   <Revelation><Link href={o.chemin}className="carte-lien"aria-label={"Découvrir "+o.titre}>
    <div className="peinture">{o.image?<ImagePeinture image={o.image}sizes="(max-width: 760px) 100vw, 50vw"prioritaire={!accueil&&i<2}/>:<div className="image-absente">Image indisponible</div>}</div>
    <div className="cartel"><h3>{o.titre}</h3><span aria-hidden="true">↗</span></div>
   </Link></Revelation>
  </li>)}</Mosaique></div>
  {!selection.length&&<p>Aucune peinture dans ce format pour le moment.</p>}
 </section>;
}
