"use client";
import {useEffect,useRef,useState}from"react";
import type{ImageOeuvre}from"../lib/catalogue";
export default function ImagePeinture({image,sizes="100vw",prioritaire=false,miniature=false,alt}:{image:ImageOeuvre;sizes?:string;prioritaire?:boolean;miniature?:boolean;alt?:string}){
 const ref=useRef<HTMLImageElement>(null);const [prete,setPrete]=useState(false);
 const src=image.url+'?largeur='+(miniature?'320':'1440');
 async function reveler(img:HTMLImageElement){
  try{await img.decode();}catch{if(!img.naturalWidth)return;}
  if(ref.current===img&&img.currentSrc)setPrete(true);
 }
 useEffect(()=>{setPrete(false);const img=ref.current;if(img?.complete&&img.naturalWidth)void reveler(img);},[src]);
 return <img ref={ref}src={src}srcSet={(miniature?[320,640]:[320,640,960,1440,1920,2560]).map(w=>image.url+'?largeur='+w+' '+w+'w').join(',')}sizes={sizes}alt={alt??image.alt}width={image.largeur}height={image.hauteur}loading={prioritaire?'eager':'lazy'}fetchPriority={prioritaire?'high':undefined}decoding="async"className={'image-peinture '+(prete?'image-prete':'')}onLoad={e=>void reveler(e.currentTarget)}/>;
}
