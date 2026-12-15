import {apercuLocal,originePublique}from"../lib/contexte";
export const dynamic="force-dynamic";
export default async function Robots(){return {rules:await apercuLocal()?{userAgent:"*",disallow:"/"}:{userAgent:"*",allow:"/",disallow:["/api/","/atelier/","/admin/","/wp-admin/","/panier/","/commander/","/mon-compte/"]},sitemap:originePublique()+"/sitemap.xml"};}
