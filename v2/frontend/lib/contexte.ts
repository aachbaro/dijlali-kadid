import {headers}from"next/headers";
export const originePublique=()=>process.env.DJILALI_SITE_ORIGIN||"https://galerie-djilali-kadid.com";
export async function apercuLocal(){return /^(127\.0\.0\.1|localhost):(8797|8798)$/.test((await headers()).get("host")||"");}
export async function atelierActif(){return process.env.DJILALI_STUDIO_LOCAL==="1"&&await apercuLocal();}
