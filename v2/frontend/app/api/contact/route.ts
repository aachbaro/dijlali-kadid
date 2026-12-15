import {origineApi}from"../../../lib/catalogue";
export const runtime="nodejs";
function origine(r:Request){
 const host=r.headers.get("host")||"";
 const permis=["http://127.0.0.1:8798","http://localhost:8798","http://127.0.0.1:8797","http://localhost:8797",process.env.DJILALI_SITE_ORIGIN].filter(Boolean)as string[];
 return permis.find(o=>new URL(o).host===host);
}
async function transmettre(r:Request,post=false){
 const o=origine(r),provenance=r.headers.get("origin");
 if(!o||r.headers.get("sec-fetch-site")==="cross-site"||(post&&provenance!==o)||(provenance&&provenance!==o))return Response.json({detail:"Accès refusé."},{status:403});
 const cle=process.env.DJILALI_CONTACT_TOKEN;
 if(!cle)return Response.json({detail:"L’envoi est momentanément indisponible."},{status:503});
 let body:string|undefined;
 if(post){
  if(!r.headers.get("content-type")?.startsWith("application/json"))return new Response(null,{status:415});
  const lecteur=r.body?.getReader();if(!lecteur)return new Response(null,{status:400});
  let taille=0;const morceaux:Uint8Array[]=[];
  for(;;){const {done,value}=await lecteur.read();if(done)break;taille+=value.length;if(taille>16384){await lecteur.cancel();return new Response(null,{status:413});}morceaux.push(value);}
  const buffer=new Uint8Array(taille);let position=0;for(const m of morceaux){buffer.set(m,position);position+=m.length;}body=new TextDecoder().decode(buffer);
  try{
   const d=JSON.parse(body),cookie=r.headers.get("cookie")?.split(";").map(v=>v.trim()).find(v=>v.startsWith("djilali-contact="))?.slice(16);
   if(!cookie||decodeURIComponent(cookie)!==d.jeton)return Response.json({detail:"Rechargez le formulaire et réessayez."},{status:403});
  }catch{return new Response(null,{status:400});}
 }
 try{
  const x=await fetch(origineApi()+"/api/contact/",{method:post?"POST":"GET",headers:{"X-Contact-Key":cle,"Content-Type":"application/json"},body,cache:"no-store",signal:AbortSignal.timeout(20000)});
  const d=await x.json();const headers:Record<string,string>={"Cache-Control":"no-store"};
  if(!post&&x.ok)headers["Set-Cookie"]="djilali-contact="+encodeURIComponent(d.jeton)+"; HttpOnly; SameSite=Strict; Path=/api/contact/; Max-Age=3600"+(o.startsWith("https:")?"; Secure":"");
  return Response.json(d,{status:x.status,headers});
 }catch{return Response.json({detail:"L’envoi est momentanément indisponible. Réessayez plus tard."},{status:503});}
}
export const GET=(r:Request)=>transmettre(r);
export const POST=(r:Request)=>transmettre(r,true);
