import Link from "next/link";
export default function Introuvable(){return <section className="message"><h1>Cette œuvre n’est pas disponible</h1><p>Cette adresse ne correspond pas à une page de la galerie.</p><Link className="bouton" href="/galerie/">Revenir à la galerie</Link></section>;}
