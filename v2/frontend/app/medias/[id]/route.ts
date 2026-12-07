import {origineApi} from "../../../lib/catalogue";
export const dynamic="force-dynamic";
export async function GET(_requete:Request,{params}:{params:Promise<{id:string}>}){
  const {id}=await params;
  if(!/^[1-9][0-9]*$/.test(id))return new Response(null,{status:404});
  try {
    const reponse=await fetch(origineApi()+"/api/catalogue/medias/"+id+"/",{cache:"no-store",signal:AbortSignal.timeout(15000)});
    if(!reponse.ok)return new Response(null,{status:reponse.status===404?404:503});
    const type=reponse.headers.get("content-type")||"";
    if(!/^image\/(jpeg|png|webp|gif|avif)$/.test(type))return new Response(null,{status:404});
    return new Response(reponse.body,{headers:{"Content-Type":type,"X-Content-Type-Options":"nosniff","Cache-Control":"private, max-age=3600","X-Robots-Tag":"noindex"}});
  }catch{return new Response(null,{status:503});}
}
