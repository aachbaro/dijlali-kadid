import {origineApi}from"../../../../lib/catalogue";
import {originePublique}from"../../../../lib/contexte";
export const runtime="nodejs";
async function relais(r:Request,{params}:{params:Promise<{chemin:string[]}>}){
 const chemin=(await params).chemin.join('/');
 if(!/^(session|connexion|deconnexion|oeuvre|photos|upload|media\/[1-9][0-9]*)$/.test(chemin))return new Response(null,{status:404});
 const host=r.headers.get('host')||'';
 const origine=[originePublique(),'http://127.0.0.1:8798','http://localhost:8798','http://127.0.0.1:8797','http://localhost:8797'].find(o=>new URL(o).host===host);
 const post=r.method==='POST';
 if(!origine||r.headers.get('sec-fetch-site')==='cross-site'||(post&&r.headers.get('origin')!==origine))return Response.json({detail:'Accès refusé.'},{status:403});
 if(!process.env.DJILALI_ADMIN_TOKEN)return Response.json({detail:'La connexion doit être préparée par Adam.'},{status:503});
 let session='';try{session=decodeURIComponent(r.headers.get('cookie')?.split(';').map(x=>x.trim()).find(x=>x.startsWith('djilali-admin='))?.slice(14)||'');}catch{return new Response(null,{status:400});}
 let body:ArrayBuffer|undefined;
 if(post){
  const lecteur=r.body?.getReader();let taille=0;const liste:Uint8Array[]=[];
  if(lecteur)for(;;){const {done,value}=await lecteur.read();if(done)break;taille+=value.length;if(taille>(chemin==='upload'?13000000:32768)){await lecteur.cancel();return Response.json({detail:'Le fichier est trop volumineux.'},{status:413});}liste.push(value);}
  const b=new Uint8Array(taille);let p=0;for(const m of liste){b.set(m,p);p+=m.length;}body=b.buffer;
  if(chemin!=='upload'&&!r.headers.get('content-type')?.startsWith('application/json'))return new Response(null,{status:415});
 }
 try{
  const x=await fetch(origineApi()+'/api/admin/'+chemin+'/',{method:post?'POST':'GET',headers:{'X-Admin-Key':process.env.DJILALI_ADMIN_TOKEN,'X-Admin-Session':session,'Content-Type':r.headers.get('content-type')||'application/json'},body,cache:'no-store',signal:AbortSignal.timeout(45000)});
  const headers:Record<string,string>={'Cache-Control':'private, no-store','X-Robots-Tag':'noindex'};
  if(chemin.startsWith('media/')&&x.ok){headers['Content-Type']=x.headers.get('content-type')||'image/jpeg';return new Response(x.body,{headers});}
  const d=await x.json();
  if(chemin==='connexion'&&x.ok){headers['Set-Cookie']='djilali-admin='+encodeURIComponent(d.session)+'; Path=/api/admin/; HttpOnly; SameSite=Strict; Max-Age=14400'+(origine.startsWith('https:')?'; Secure':'');delete d.session;}
  if(chemin==='deconnexion')headers['Set-Cookie']='djilali-admin=; Path=/api/admin/; HttpOnly; SameSite=Strict; Max-Age=0'+(origine.startsWith('https:')?'; Secure':'');
  return Response.json(d,{status:x.status,headers});
 }catch{return Response.json({detail:'La connexion est momentanément indisponible. Réessayez.'},{status:503});}
}
export const GET=relais;
export const POST=relais;
