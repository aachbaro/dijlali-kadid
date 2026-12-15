import type{Metadata}from"next";
import Administration from"../../components/Administration";
export const metadata:Metadata={title:"Mon espace",robots:{index:false,follow:false}};
export default function PageAdministration(){return <Administration/>;}
