(() => {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const cadre = $('site');
  const infos = {
    'font-size':'Taille du texte', 'line-height':'Hauteur des lignes', 'letter-spacing':'Espacement des lettres', 'font-weight':'Graisse du texte',
    color:'Couleur du texte', 'background-color':'Couleur de fond', 'text-align':'Alignement du texte',
    'margin-block':'Marge verticale', 'margin-inline':'Marge horizontale', 'padding-block':'Espace intérieur vertical',
    'padding-inline':'Espace intérieur horizontal', gap:'Écart de la grille / du flex', 'column-gap':'Écart horizontal',
    '--espace-oeuvre':'Écart vertical des œuvres', width:'Largeur', 'max-width':'Largeur maximale',
    height:'Hauteur', 'min-height':'Hauteur minimale', 'border-radius':'Coins arrondis', border:'Bordure',
    opacity:'Opacité', 'object-fit':'Ajustement d’image', 'grid-template-columns':'Colonnes de grille',
    display:'Disposition', 'justify-content':'Répartition horizontale', 'align-items':'Alignement dans le conteneur'
  };
  const raccourcis = {'text-align':['left','center','right'],'object-fit':['contain','cover'],'font-weight':['400','500','700'],
    display:['block','flex','grid'], 'align-items':['start','center','stretch'], 'justify-content':['start','center','space-between']};
  const cle = 'djilali-design-lab-v1';
  let persistance = true;
  function lire() { try { return JSON.parse(localStorage.getItem(cle) || '{}') || {}; } catch { return {}; } }
  const memoire = lire();
  let regles = validerListe(memoire.regles);
  let variantes = (Array.isArray(memoire.variantes) ? memoire.variantes : []).filter(v => v && typeof v.nom === 'string').map(v => ({nom:v.nom, regles:validerListe(v.regles)}));
  let exercices = new Set(Array.isArray(memoire.exercices) ? memoire.exercices : []);
  let avant = [], apres = [], original = false, visée = false, element, survol, contour, styleApercu, source;
  let brouillon = null;

  function valide(r) {
    if (!r || typeof r.s !== 'string' || !Object.hasOwn(infos, r.p) || typeof r.v !== 'string') return false;
    if (!r.s.trim() || r.s.length > 320 || !r.v.trim() || r.v.length > 180 || /[{};<>]/.test(r.s+r.v) || /\/\*|\*\/|url\s*\(|!important/i.test(r.s+r.v)) return false;
    try { document.createDocumentFragment().querySelector(r.s); } catch { return false; }
    return CSS.supports(r.p, r.v);
  }
  function validerListe(liste) { return Array.isArray(liste) ? liste.filter(valide).slice(0, 250) : []; }
  function sauver() {
    try { localStorage.setItem(cle, JSON.stringify({regles, variantes, exercices:[...exercices]})); }
    catch { persistance = false; message('Le navigateur ne permet pas de garder les variantes. Télécharge le CSS avant de fermer.'); }
  }
  function message(t) { $('message').textContent = t; }
  function el(balise, texte, classe) {
    const n = document.createElement(balise);
    if (texte !== undefined) n.textContent = texte;
    if (classe) n.className = classe;
    return n;
  }
  function bouton(t, fn) { const b = el('button', t); b.type='button'; b.onclick=fn; return b; }
  function ouvreOnglet(id) {
    document.querySelectorAll('[data-panneau]').forEach(b => {
      const ouvert = b.dataset.panneau === id;
      b.setAttribute('aria-pressed', String(ouvert));
      $(b.dataset.panneau).hidden = !ouvert;
    });
  }
  function css(liste) {
    return liste.map(r => {
      const ligne = r.p + ': ' + r.v + (r.i ? ' !important' : '') + ';';
      return r.m ? '@media (max-width: 767px) {\n  ' + r.s + ' {\n    ' + ligne + '\n  }\n}' : r.s + ' {\n  ' + ligne + '\n}';
    }).join('\n\n');
  }
  function dessiner() {
    if (styleApercu) styleApercu.textContent = original ? '' : css(brouillon ? [...regles,brouillon] : regles);
    if (element && !visée) tracer(element);
  }
  function changer(liste) {
    avant.push(regles);
    if (avant.length > 80) avant.shift();
    apres = [];
    regles = liste;
    sauver();
    afficherVariantes();
    dessiner();
  }
  function nettoyerBrouillon() {
    brouillon = null;
    $('valeur').value = '';
    $('brouillon').textContent = '';
    dessiner();
  }
  function afficherVariantes() {
    $('annuler').disabled = !avant.length;
    $('refaire').disabled = !apres.length;
    $('vider').disabled = !regles.length;
    $('copier').disabled = $('telecharger').disabled = !regles.length;
    $('enregistrer').querySelector('button').disabled = !regles.length;
    $('export').value = css(regles);
    $('regles-essai').replaceChildren(...regles.map((r, i) => {
      const ligne = el('div', undefined, 'regle');
      ligne.append(el('code', r.s+' · '+r.p+': '+r.v+(r.m?' (mobile)':'')), bouton('Retirer', () => changer(regles.filter((_, j) => i !== j))));
      return ligne;
    }));
    if (!regles.length) $('regles-essai').append(el('p','Aucune règle dans l’essai.','aide'));
    $('liste-variantes').replaceChildren(...variantes.map((v, i) => {
      const bloc = el('div',undefined,'variante');
      bloc.append(el('p',v.nom+' · '+v.regles.length+' règle(s)'), bouton('Charger',() => {
        nettoyerBrouillon(); changer(v.regles); basculerOriginal(false); message('Variante chargée : '+v.nom);
      }), document.createTextNode(' '), bouton('Supprimer',() => {
        variantes = variantes.filter((_, j) => i !== j); sauver(); afficherVariantes();
      }));
      return bloc;
    }));
  }
  function basculerOriginal(etat) {
    original = etat;
    $('comparer').setAttribute('aria-pressed',String(etat));
    $('comparer').textContent = etat ? 'Revenir à l’essai' : 'Voir l’original';
    dessiner();
  }
  function va(ident) { cadre.src = '/apercu/' + ident + '.html'; }
  function tracer(cible) {
    if (!contour) return;
    if (!cible || !cible.isConnected) { contour.hidden = true; return; }
    const b = cible.getBoundingClientRect();
    if (!b.width || !b.height) { contour.hidden = true; return; }
    contour.hidden = false;
    Object.assign(contour.style,{top:b.top+'px',left:b.left+'px',width:b.width+'px',height:b.height+'px'});
  }
  function viser(etat) {
    visée = etat; survol = null;
    $('viser').setAttribute('aria-pressed',String(etat));
    $('viser').textContent = etat ? 'Cliquer dans l’aperçu · Échap' : 'Sélectionner un élément';
    if (etat) { presentation(false); ouvreOnglet('inspecteur'); message('Clique sur un élément de l’aperçu. Échap pour quitter.'); }
    else { if (contour) tracer(element); message(''); }
  }
  function etiquette(n) {
    return n.tagName.toLowerCase()+(n.id?'#'+n.id:'')+[...n.classList].slice(0,3).map(c=>'.'+c).join('');
  }
  function selecteur(n) {
    const tag = n.tagName.toLowerCase(), classes = [...n.classList];
    const classe = classes.find(c => /^(mvp-|artwork-|woocommerce-loop-|djilali-|site-title|atelier-entete)/.test(c))
      || classes.find(c => /^(products|product|price|entry-content)$/.test(c));
    if (tag === 'body') return 'body';
    if (n.matches('.mvp-hero h1')) return '.mvp-hero h1';
    if (n.matches('ul.products')) return 'ul.products';
    if (n.matches('li.product')) return 'ul.products li.product';
    if (classe) return '.'+CSS.escape(classe);
    if (n.id && !/^(post-|block-|attachment_)/.test(n.id)) return '#'+CSS.escape(n.id);
    const parent = n.parentElement?.closest('[class*="mvp-"], [class*="artwork-"], .products, .entry-content, .site-header');
    if (parent && parent !== n && parent !== n.ownerDocument.body) return selecteur(parent)+' '+tag;
    return tag;
  }
  function choix(n) {
    element = n;
    nettoyerBrouillon();
    viser(false);
    ouvreOnglet('inspecteur');
    $('element').hidden = $('edition').hidden = false;
    $('selection').textContent = etiquette(n);
    $('selecteur').value = selecteur(n);
    $('parent').disabled = n === n.ownerDocument.body;
    $('portee').value = 'site';
    $('media').value = 'tous';
    $('priorite').checked = false;
    const titre = /^H[1-6]$/.test(n.tagName);
    $('propriete').value = titre ? 'font-size' : n.matches('ul.products') ? 'column-gap' : n.matches('li.product') ? '--espace-oeuvre' : n.matches('img') ? 'max-width' : 'color';
    afficherMesures();
    afficherSources();
    propriete();
  }
  function afficherMesures() {
    const b = element.getBoundingClientRect();
    const cs = cadre.contentWindow.getComputedStyle(element);
    const valeurs = {'Dimensions':Math.round(b.width)+' × '+Math.round(b.height)+' px','Couleur':cs.color,
      'Fond':cs.backgroundColor,'Police':cs.fontFamily,'Taille':cs.fontSize,'Marges':cs.margin,'Espace intérieur':cs.padding,'Disposition':cs.display};
    $('mesures').replaceChildren(...Object.entries(valeurs).flatMap(([k,v])=>[el('dt',k),el('dd',v)]));
  }
  function reglesChargees() {
    const trouvees=[];
    function parcourir(liste, fichier, contexte='') {
      for(const r of liste) {
        if (r.selectorText) {
          try { if (element.matches(r.selectorText)) trouvees.push({s:r.selectorText, texte:r.style.cssText, fichier, contexte}); } catch {}
        } else if (r.styleSheet) {
          try { parcourir(r.styleSheet.cssRules, r.styleSheet.href || fichier, contexte); } catch {}
        } else if (r.cssRules && (!r.media || cadre.contentWindow.matchMedia(r.conditionText).matches)) {
          parcourir(r.cssRules,fichier,r.conditionText || contexte);
        }
      }
    }
    for(const feuille of element.ownerDocument.styleSheets) {
      if (feuille.ownerNode === styleApercu) continue;
      try { parcourir(feuille.cssRules,feuille.href || 'Style intégré à la page'); } catch {}
    }
    return trouvees.reverse();
  }
  function afficherSources() {
    if (!element) return;
    const lues = reglesChargees();
    const classes = [...element.classList];
    const indice = element.closest('.artwork-single') ? 'Fiche WooCommerce : gabarit PHP pour la disposition ; titre, image et prix dans la fiche produit.'
      : element.closest('.djilali-formulaire') ? 'Formulaire : les champs viennent du shortcode de l’extension ; la page WordPress choisit son emplacement.'
      : element.closest('ul.products') ? 'Catalogue WooCommerce : cartes générées à partir des produits. La mosaïque combine CSS et JavaScript.'
      : element.closest('.site-header, .site-footer') ? 'En-tête / pied : WordPress et Kadence. Dans la reconstruction hors ligne, cette zone est simplifiée.'
      : 'Le contenu de cette zone vient généralement de la page WordPress. Les règles CSS changent son apparence.';
    $('origine-element').textContent = indice;
    const boite = $('regles-lues');
    boite.replaceChildren();
    if (element.getAttribute('style')) boite.append(el('pre','style de l’élément : '+element.getAttribute('style')));
    for (const r of lues.slice(0,22)) {
      const d=el('details');
      const nom=r.fichier.startsWith('http') ? new URL(r.fichier).pathname : r.fichier;
      d.append(el('summary',r.s),el('p',(r.contexte ? r.contexte+' · ' : '')+nom,'aide'),el('pre',r.texte));
      boite.append(d);
    }
    if (!boite.children.length) boite.append(el('p','Pas de règle directe trouvée. Certaines valeurs sont héritées.','aide'));
    const resultats = $('sources');
    resultats.replaceChildren();
    if (!source) { resultats.textContent = 'Chargement des sources locales…'; return; }
    const theme = 'setup/kadence-child/style.css';
    const candidats = [];
    const utiles = classes.filter(c => !/^(page|home|is-|product$|woocommerce$)/.test(c));
    const net = (s) => s.replace(/\s+/g,' ').trim();
    for (const [fichier,lignes] of Object.entries(source.fichiers)) {
      lignes.forEach((ligne,i) => {
        const s = net(ligne);
        if (!s || s.startsWith('/*')) return;
        const exacte = fichier === theme && s.endsWith('{') && lues.some(r => r.fichier.includes('/theme/style.css') && net(r.s) === s.slice(0,-1).trim());
        const classe = utiles.some(c => new RegExp('(?:[.#"\\s]|^)'+c.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'(?![\\w-])').test(s));
        const correspond = fichier === theme ? exacte || (classe && s.includes('{')) : classe;
        if (correspond) candidats.push({fichier,i,s,score:exacte ? 5 : fichier.endsWith('.php') ? 4 : 2,exacte});
      });
    }
    if (element.closest('ul.products') && !candidats.some(x=>x.fichier.endsWith('galerie-mosaique.js'))) {
      const fichier='setup/kadence-child/assets/galerie-mosaique.js';
      const i=source.fichiers[fichier]?.findIndex(l=>l.includes('function disposer'));
      if (i>=0) candidats.push({fichier,i,s:'Recalcul des hauteurs de la mosaïque',score:3});
    }
    candidats.sort((a,b) => b.score-a.score);
    const selectionnes = [...new Set(candidats.map(x=>x.fichier))].flatMap(f => candidats.filter(c=>c.fichier===f).slice(0,3)).slice(0,10);
    for(const {fichier,i,s,exacte} of selectionnes) {
      const chemin = (source.racine+'/'+fichier).split('/').map((p,j)=>j===0&&/^[A-Z]:$/i.test(p)?p:encodeURIComponent(p)).join('/');
      const lien=el('a',fichier.split('/').slice(-2).join('/')+':'+(i+1));
      lien.href='vscode://file/'+chemin+':'+(i+1);
      lien.title='Ouvrir dans VS Code · '+s;
      const ligne=el('div',undefined,'source');
      ligne.append(lien,document.createTextNode(exacte?' · règle chargée':' · piste dans le dépôt'));
      resultats.append(ligne);
    }
    if (!resultats.children.length) resultats.append(el('p','Pas de ligne identifiée dans les fichiers locaux. Regarde les règles chargées et l’origine ci-dessus.','aide'));
  }
  function portee() {
    if ($('portee').value !== 'page') return '';
    const b=element.ownerDocument.body;
    if (b.classList.contains('home')) return 'body.home';
    if (b.classList.contains('single-product')) return 'body.single-product';
    if (b.classList.contains('woocommerce-shop')) return 'body.woocommerce-shop';
    const c=[...b.classList].find(x=>x.startsWith('page-slug-'));
    return c ? 'body.'+CSS.escape(c) : '';
  }
  function preparer() {
    if (!element) return;
    let s=$('selecteur').value.trim(), zone=portee();
    if (zone && s.includes(',')) {
      brouillon=null; $('brouillon').textContent='Pour limiter à cette page, utilise un seul sélecteur à la fois.'; dessiner(); return;
    }
    if (zone && s) s = s === 'body' ? zone : zone+' '+s;
    const r={s,p:$('propriete').value,v:$('valeur').value.trim(),i:$('priorite').checked,m:$('media').value==='mobile'};
    brouillon = null;
    dessiner();
    const style = cadre.contentWindow.getComputedStyle(element);
    const base = style.getPropertyValue(r.p).trim();
    brouillon = valide(r) ? r : null;
    const nombre = brouillon ? element.ownerDocument.querySelectorAll(r.s).length : 0;
    dessiner();
    const resultat = style.getPropertyValue(r.p).trim();
    const ecranActif = !r.m || cadre.contentWindow.matchMedia('(max-width: 767px)').matches;
    const inchange = brouillon && !original && ecranActif && element.matches(r.s) && base === resultat;
    $('brouillon').textContent = !r.v ? '' : !brouillon ? 'Vérifie la valeur et le sélecteur CSS.' : original ? 'Comparaison active : l’original est affiché.'
      : nombre ? nombre+' élément(s) ciblé(s). '+(!ecranActif?'Passe en écran mobile pour voir l’effet.':inchange?'Valeur calculée inchangée : elle est identique ou une règle l’emporte. Essaie un sélecteur plus précis.':'Aperçu temporaire.') : 'Ce sélecteur ne cible aucun élément sur cette page.';
  }
  function propriete() {
    if (!element) return;
    const p=$('propriete').value, actuelle=cadre.contentWindow.getComputedStyle(element).getPropertyValue(p).trim();
    $('reference-valeur').textContent='Valeur calculée : '+(actuelle || 'non définie');
    $('couleur').hidden=!['color','background-color'].includes(p);
    $('raccourcis').replaceChildren(...(raccourcis[p] || []).map(v=>bouton(v,()=>{$('valeur').value=v;preparer();})));
  }
  function connecter() {
    const doc=cadre.contentDocument;
    if (!doc?.body) return;
    nettoyerBrouillon(); element=null; survol=null;
    $('element').hidden=$('edition').hidden=true;
    $('selection').textContent='Clique sur « Sélectionner un élément », puis sur un titre, une image ou un bloc.';
    const ident = doc.location.pathname.split('/').pop().replace('.html','');
    if ([...$('page').options].some(o=>o.value===ident)) $('page').value=ident;
    else if(ident.startsWith('oeuvre-')) $('page').value='oeuvre';
    styleApercu=doc.createElement('style');
    doc.head.append(styleApercu);
    contour=doc.createElement('div');
    contour.setAttribute('aria-hidden','true');
    Object.assign(contour.style,{position:'fixed',pointerEvents:'none',outline:'2px solid #bd542b',zIndex:'2147483647',boxSizing:'border-box'});
    doc.body.append(contour);
    viser(visée); dessiner();
    doc.addEventListener('pointermove',e=>{ if(visée && e.target.nodeType===1) { survol=e.target; tracer(survol); } },true);
    doc.addEventListener('pointerleave',()=>{if(visée)tracer(null);});
    doc.addEventListener('click',e=>{
      if(visée && e.target.nodeType===1) { e.preventDefault(); e.stopImmediatePropagation(); choix(e.target); return; }
      if (e.target.closest?.('a[href="#"]')) e.preventDefault();
    },true);
    doc.addEventListener('submit',e=>{e.preventDefault();message('Les formulaires sont désactivés dans cet aperçu.');},true);
    const echap=e=>{if(e.key==='Escape' && visée){viser(false); $('viser').focus();}};
    doc.addEventListener('keydown',echap);
    cadre.contentWindow.addEventListener('scroll',()=>tracer(visée?survol:element),{passive:true});
    cadre.contentWindow.addEventListener('resize',()=>{tracer(element); if(element) afficherMesures();});
  }
  function normaliser(s){return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');}
  function fiches(){
    const mots=normaliser($('recherche').value).split(/\W+/).filter(x=>x.length>2 && !['les','des','une','pour','comment'].includes(x));
    const res=GUIDE_ATELIER.fiches.map(f=>[f,mots.filter(m=>normaliser(f.join(' ')).includes(m)).length]).filter(([,n])=>!mots.length||n).sort((a,b)=>b[1]-a[1]);
    $('fiches').replaceChildren(...res.map(([f])=>{
      const d=el('article',undefined,'fiche');
      d.append(el('h3',f[0]),el('p',f[2]),el('pre',f[3]));
      return d;
    }));
    if(!res.length)$('fiches').append(el('p','Aucun résultat. Essaie « marge », « titre », « galerie » ou « mobile ».','aide'));
  }
  function programme(){
    const blocs=GUIDE_ATELIER.seances.map(([titre,liste],i)=>{
      const section=el('section',undefined,'fiche');section.append(el('h3',titre));
      liste.forEach(([page,t,h],j)=>{
        const id=i+'-'+j, d=el('div',undefined,'fiche'), label=el('label',undefined,'case'), c=el('input');
        c.type='checkbox'; c.checked=exercices.has(id);
        c.onchange=()=>{if(c.checked)exercices.add(id);else exercices.delete(id);sauver();progression();};
        label.append(c,document.createTextNode(t));
        const indice=el('details');indice.append(el('summary','Voir un indice'),el('p',h));
        d.append(label,bouton('Ouvrir l’aperçu',()=>va(page)),indice);section.append(d);
      });
      return section;
    });
    $('programme').replaceChildren(...blocs); progression();
  }
  function progression(){const total=GUIDE_ATELIER.seances.reduce((n,[,l])=>n+l.length,0);$('avancement').textContent=exercices.size+' / '+total+' exercices terminés';}
  function adapterCadre(){
    const largeur = Number($('largeur').value) || $('support').clientWidth;
    if (!largeur) return;
    const echelle = Math.min(1, $('support').clientWidth / largeur);
    if (!echelle) return;
    $('fenetre').style.width = Math.round(largeur * echelle)+'px';
    cadre.style.width = largeur+'px';
    cadre.style.height = Math.ceil($('support').clientHeight/echelle)+'px';
    cadre.style.transform = 'scale('+echelle+')';
  }
  function presentation(etat){
    document.querySelector('.bureau').classList.toggle('presentation',etat);
    $('presentation').setAttribute('aria-pressed',String(etat));
    $('presentation').textContent = etat ? 'Afficher les outils' : 'Mode présentation';
  }
  for(const [id,label] of Object.entries(infos)){const o=el('option',label+' · '+id);o.value=id;$('propriete').append(o);}
  document.querySelectorAll('[data-panneau]').forEach(b=>b.onclick=()=>ouvreOnglet(b.dataset.panneau));
  $('page').onchange=()=>va($('page').value);
  $('largeur').onchange=()=>{adapterCadre(); preparer();};
  new ResizeObserver(adapterCadre).observe($('support'));
  $('presentation').onclick=()=>{if(visée)viser(false); presentation(!document.querySelector('.bureau').classList.contains('presentation'));};
  $('viser').onclick=()=>viser(!visée); $('reviser').onclick=()=>viser(true); $('parent').onclick=()=>{if(element?.parentElement)choix(element.parentElement);};
  $('comparer').onclick=()=>{basculerOriginal(!original); preparer();};
  $('propriete').onchange=()=>{nettoyerBrouillon();propriete();};
  for(const id of ['selecteur','portee','media','valeur','priorite']) $(id).addEventListener('input',preparer);
  $('couleur').oninput=()=>{$('valeur').value=$('couleur').value;preparer();};
  $('effacer-brouillon').onclick=nettoyerBrouillon;
  $('edition').onsubmit=(e)=>{
    e.preventDefault(); preparer();
    if(!brouillon || !element.ownerDocument.querySelector(brouillon.s))return;
    const r=brouillon; nettoyerBrouillon(); changer([...regles.filter(x=>!(x.s===r.s&&x.p===r.p&&x.m===r.m)),r]);
    basculerOriginal(false); afficherMesures(); message('Règle ajoutée à l’essai. Retrouve-la dans Variantes.');
  };
  $('annuler').onclick=()=>{if(avant.length){apres.push(regles);regles=avant.pop();nettoyerBrouillon();sauver();afficherVariantes();}};
  $('refaire').onclick=()=>{if(apres.length){avant.push(regles);regles=apres.pop();nettoyerBrouillon();sauver();afficherVariantes();}};
  $('vider').onclick=()=>{nettoyerBrouillon();changer([]);};
  $('enregistrer').onsubmit=(e)=>{
    e.preventDefault();const nom=$('nom').value.trim();if(!nom||!regles.length)return;
    variantes=[...variantes,{nom,regles}];sauver();afficherVariantes();$('nom').value='';
    if(persistance)message('Variante enregistrée dans ce navigateur.');
  };
  $('copier').onclick=async()=>{
    try {await navigator.clipboard.writeText($('export').value);message('CSS copié.');}
    catch {$('export').focus();$('export').select();message('Utilise Ctrl+C pour copier le CSS sélectionné.');}
  };
  $('telecharger').onclick=()=>{
    const url=URL.createObjectURL(new Blob([$('export').value+'\n'],{type:'text/css'}));
    const lien=el('a');lien.href=url;lien.download='djilali-variante.css';lien.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  };
  $('recherche').oninput=fiches;
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&visée)viser(false);});
  cadre.addEventListener('load',connecter);
  if(cadre.contentDocument?.readyState==='complete' && cadre.contentDocument.location.pathname.startsWith('/apercu/')) connecter();
  fetch('/sources.json').then(r=>r.json()).then(data=>{source=data;if(element)afficherSources();}).catch(()=>message('Sources locales indisponibles.'));
  fetch('/capture.json').then(r=>r.json()).then(data=>{
    const jour=new Intl.DateTimeFormat('fr-FR').format(new Date(data.date+'T12:00:00'));
    $('capture').textContent=(data.origine==='sauvegarde'?'Reconstruction depuis la sauvegarde du ':'Capture du site public · ')+jour;
  }).catch(()=>{});
  afficherVariantes();fiches();programme();
})();
