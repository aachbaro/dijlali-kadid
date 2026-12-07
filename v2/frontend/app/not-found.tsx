import Link from"next/link";
export default function Introuvable(){return <section className="message"><p className="surtitre">Un autre chemin</p><h1>Cette peinture<br/><em>reste à découvrir.</em></h1><p>Cette adresse ne correspond pas à une page de la galerie.</p><Link className="lien-fleche"href="/galerie/">Retrouver les peintures<span>↗</span></Link></section>;}
