import {collection}from"../lib/catalogue";
import {originePublique,apercuLocal}from"../lib/contexte";
export const dynamic="force-dynamic";
export default async function Sitemap(){if(await apercuLocal())return [];return ["/","/galerie/","/a-propos/","/contact/",...(await collection()).map(o=>o.chemin)].map(p=>({url:originePublique()+p}));}
