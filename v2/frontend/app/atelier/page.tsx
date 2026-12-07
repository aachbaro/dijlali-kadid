import {notFound}from"next/navigation";
import Accueil from"../page";
export default function Atelier(){if(process.env.DJILALI_STUDIO_LOCAL!=="1")notFound();return <Accueil/>;}
