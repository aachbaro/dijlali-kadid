import {origineApi}from"../../../lib/catalogue";
function autoriser(r:Request,post=false){
 const h=r.headers.get("host")||"";const origin=r.headers.get("origin");
 return process.env.DJILALI_STUDIO_LOCAL==="1"&&!!process.env.DJILALI_STUDIO_TOKEN&&/^(127\.0\.0\.1|localhost):(8797|8798)$/.test(h)&&r.headers.get("sec-fetch-site")!=="cross-site"&&(!origin||origin==="http://"+h)&&(!post||origin==="http://"+h);
}
async function transmettre(r:Request,post=false){
 if(!autoriser(r,post))return Response.json({detail:"Atelier indisponible."},{status:403});
 let body:string|undefined;
 if(post){body=await r.text();if(body.length>16384)return new Response(null,{status:413});}
 try{
 const x=await fetch(origineApi()+"/api/prive/design/",{method:post?"POST":"GET",headers:{"Authorization":"Bearer "+process.env.DJILALI_STUDIO_TOKEN,"Content-Type":"application/json"},body,cache:"no-store",signal:AbortSignal.timeout(10000)});
 return new Response(await x.text(),{status:x.status,headers:{"Content-Type":"application/json","Cache-Control":"no-store"}});
 }catch{return Response.json({detail:"Connexion à l’atelier impossible."},{status:503});}
}
export const GET=(r:Request)=>transmettre(r);
export const POST=(r:Request)=>transmettre(r,true);
