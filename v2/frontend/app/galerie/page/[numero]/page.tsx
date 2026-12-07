import {notFound,redirect} from "next/navigation";
import Galerie from "../../../../components/Galerie";
export const dynamic="force-dynamic";
export default async function Page({params}:{params:Promise<{numero:string}>}){
  const {numero}=await params;
  if(!/^[1-9][0-9]*$/.test(numero)||numero.length>5)notFound();
  if(numero==="1")redirect("/galerie/");
  return <Galerie numero={Number(numero)}/>;
}
