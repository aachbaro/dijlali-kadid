import type {Metadata} from "next";
import Galerie from "../../components/Galerie";
export const metadata:Metadata={title:"Galerie d’œuvres originales"};
export const dynamic="force-dynamic";
export default function Page(){return <Galerie numero={1}/>;}
