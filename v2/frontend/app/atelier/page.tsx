import {notFound}from"next/navigation";
import Accueil from"../page";
import {atelierActif}from"../../lib/contexte";
export default async function Atelier(){if(!await atelierActif())notFound();return <Accueil/>;}
