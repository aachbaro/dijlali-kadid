import {origineApi} from "../../../lib/catalogue";
export const dynamic="force-dynamic";
export async function GET(requete:Request,{params}:{params:Promise<{id:string}>}){
  const {id}=await params;
  if(!/^[1-9][0-9]*$/.test(id))return new Response(null,{status:404});
  const largeur=new URL(requete.url).searchParams.get('largeur');
  if(largeur!==null&&!['320','640','960','1440','1920','2560'].includes(largeur))return new Response(null,{status:400});
  try {
    const reponse=await fetch(origineApi()+"/api/catalogue/medias/"+id+"/"+(largeur?'?largeur='+largeur:''),{cache:"no-store",headers:requete.headers.get('if-none-match')?{'If-None-Match':requete.headers.get('if-none-match')!}:{},signal:AbortSignal.timeout(15000)});
    const headers:Record<string,string>={"X-Content-Type-Options":"nosniff","Cache-Control":"private, max-age=3600","X-Robots-Tag":"noindex"};
    const etag=reponse.headers.get('etag');if(etag)headers.ETag=etag;
    if(reponse.status===304)return new Response(null,{status:304,headers});
    if(!reponse.ok)return new Response(null,{status:reponse.status===404?404:503});
    const type=reponse.headers.get("content-type")||"";
    if(!/^image\/(jpeg|png|webp|gif|avif)$/.test(type))return new Response(null,{status:404});
    headers['Content-Type']=type;
    const taille=reponse.headers.get('content-length');if(taille)headers['Content-Length']=taille;
    return new Response(reponse.body,{headers});
  }catch{return new Response(null,{status:503});}
}
