"use client";
export default function Erreur({reset}:{reset:()=>void}){return <section className="message"><h1>La galerie est momentanément indisponible</h1><p>Merci de réessayer dans un instant.</p><button className="bouton" onClick={reset}>Réessayer</button></section>;}
