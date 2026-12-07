import Link from"next/link";
import Hero from"../components/Hero";
import Collection from"../components/Collection";
import Revelation from"../components/Revelation";
import {collection}from"../lib/catalogue";
export default async function Accueil(){
 const oeuvres=await collection();
 return <><Hero/><Collection oeuvres={oeuvres}accueil/>
  <Revelation classe="regard-accueil"><p className="surtitre">Le regard de Djilali Kadid</p><h2>Un paysage devient<br/><em>un monde intérieur.</em></h2><p>La couleur, la lumière et le souvenir d’un lieu.<br/>La peinture comme une invitation à regarder autrement.</p><Link className="lien-fleche"href="/a-propos/">Rencontrer le peintre<span>↗</span></Link></Revelation>
  <Revelation classe="invitation-contact"><span className="surtitre">Une rencontre avec une peinture</span><h2>Une œuvre<br/><em>vous touche ?</em></h2><Link className="lien-fleche"href="/contact/">Échangeons autour d’elle<span>↗</span></Link></Revelation>
 </>;
}
