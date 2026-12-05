/* ==========================================================================
   ISLEKTER — Page « Nos carreaux en 3D »
   Chaque image envoyée dans l'admin devient automatiquement un carreau 3D :
   proportions selon le format (ex. 60 × 120), reflet selon la finition,
   couleur d'ambiance calculée à partir de l'image.
   ========================================================================== */
import * as THREE from 'three';
import { RoomEnvironment } from './three/RoomEnvironment.js';

const $ = (s) => document.querySelector(s);
const $$ = (s) => [...document.querySelectorAll(s)];
const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

const DATA = JSON.parse($('#produits-data').textContent || '{}');
const ALL = DATA.produits || [];
const viewer = $('#viewer');
const canvas = $('#p3d-canvas');
const stageEl = $('#p3d-stage');
const infoEl = $('.p3d__info');
const nameEl = $('#p-name'), metaEl = $('#p-meta'), descEl = $('#p-desc'), cta = $('#p-cta');
const ctaBase = cta.getAttribute('href');

let list = ALL.map((_, i) => i);   // indices des carreaux de la catégorie choisie
let pos = 0;                       // position dans « list »
const current = () => ALL[list[pos]];

/* ------------------------------------------------ Texte de la fiche */
function showInfo() {
  const p = current(); if (!p) return;
  const bits = [p.catNom, p.format, p.finitionNom].filter(Boolean);
  metaEl.textContent = bits.join(' · ');
  nameEl.textContent = p.nom;
  descEl.textContent = p.desc || '';
  [nameEl, descEl].forEach((el) => { el.classList.remove('swap'); void el.offsetWidth; el.classList.add('swap'); });
  cta.href = `${ctaBase}?produit=${encodeURIComponent(p.nom)}`;
  $$('.pcard').forEach((c) => c.classList.toggle('is-on', +c.dataset.i === list[pos]));
}

/* ------------------------------------------------ Format -> proportions */
function ratioOf(format) {
  const n = String(format || '').match(/\d+(?:[.,]\d+)?/g);
  if (!n || n.length < 2) return .5;                    // par défaut : grand format 60 × 120
  const [a, b] = n.slice(0, 2).map((x) => parseFloat(x.replace(',', '.')));
  return clamp(Math.min(a, b) / Math.max(a, b), .12, 1);
}

/* ------------------------------------------------ Navigation */
let onChange = () => {};
function go(i, user) { if (!list.length) return; pos = (i + list.length) % list.length; showInfo(); onChange(user); }
$('#p-prev').addEventListener('click', (e) => { e.stopPropagation(); go(pos - 1, true); });
$('#p-next').addEventListener('click', (e) => { e.stopPropagation(); go(pos + 1, true); });
addEventListener('keydown', (e) => {
  if (viewer.getBoundingClientRect().bottom < innerHeight * .4) return;
  if (e.key === 'ArrowRight') go(pos + 1, true);
  if (e.key === 'ArrowLeft') go(pos - 1, true);
});

$$('.ptab').forEach((b) => b.addEventListener('click', (e) => {
  e.stopPropagation();
  const cat = b.dataset.cat;
  $$('.ptab').forEach((x) => { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', x === b); });
  list = ALL.map((p, i) => (cat === '*' || p.cat === cat ? i : -1)).filter((i) => i >= 0);
  $$('.pcard').forEach((c) => c.classList.toggle('is-hidden', cat !== '*' && c.dataset.cat !== cat));
  pos = 0; showInfo(); onChange(true, true);
}));

$$('.pcard').forEach((c) => c.addEventListener('click', () => {
  const i = +c.dataset.i;
  if (!list.includes(i)) { $('.ptab[data-cat="*"]').click(); }
  pos = list.indexOf(i); showInfo(); onChange(true);
  viewer.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth' });
}));

/* ------------------------------------------------ Scène 3D */
let renderer = null;
try { renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true }); } catch (e) { renderer = null; }

if (!renderer || !ALL.length) {
  // Sans 3D : simple image du carreau
  const flat = $('#p3d-flat'); flat.hidden = false;
  onChange = () => { const p = current(); if (p) flat.src = p.img; };
  showInfo(); onChange();
} else {
  const mob = () => innerWidth < 860;
  renderer.setPixelRatio(Math.min(devicePixelRatio, mob() ? 1.5 : 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(30, 1, .1, 50);
  scene.environment = new THREE.PMREMGenerator(renderer).fromScene(new RoomEnvironment(), .04).texture;
  const key = new THREE.DirectionalLight(0xffffff, 1.5); key.position.set(2, 4, 3); scene.add(key);
  const rim = new THREE.DirectionalLight(0xffffff, 1); rim.position.set(-3, 1, -2); scene.add(rim);

  const H = 1.3;                                   // hauteur d'un carreau à l'écran
  const geos = {};
  function tileGeo(ratio) {                        // ratio = largeur / hauteur
    const key = ratio.toFixed(3);
    if (geos[key]) return geos[key];
    let w = H * ratio, h = H;
    if (ratio >= .99) { w = h = 1.05; }            // carreau carré : un peu plus petit
    const r = Math.min(w, h) * .03, x = -w / 2, y = -h / 2, s = new THREE.Shape();
    s.moveTo(x + r, y); s.lineTo(x + w - r, y); s.quadraticCurveTo(x + w, y, x + w, y + r);
    s.lineTo(x + w, y + h - r); s.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    s.lineTo(x + r, y + h); s.quadraticCurveTo(x, y + h, x, y + h - r);
    s.lineTo(x, y + r); s.quadraticCurveTo(x, y, x + r, y);
    const g = new THREE.ExtrudeGeometry(s, { depth: .05, bevelEnabled: true, bevelThickness: .012, bevelSize: .012, bevelSegments: 3, curveSegments: 6 });
    g.translate(0, 0, -.025);
    return (geos[key] = { g, w, h });
  }
  const FIN = { brillant: [.12, 1], satine: [.32, .5], mat: [.62, .08], structure: [.82, 0] };
  const sideMat = new THREE.MeshStandardMaterial({ color: 0xe6dfd3, roughness: .55 });
  const loaderT = new THREE.TextureLoader();
  const cache = {};

  /** Crée (une fois) le carreau 3D d'un produit à partir de son image. */
  function meshFor(i) {
    if (cache[i]) return cache[i];
    const p = ALL[i];
    const { g, w, h } = tileGeo(ratioOf(p.format));
    const [rough, coat] = FIN[p.finition] || FIN.brillant;
    const mat = new THREE.MeshPhysicalMaterial({ color: 0xffffff, roughness: rough, clearcoat: coat, clearcoatRoughness: .06, envMapIntensity: .9 });
    const m = new THREE.Mesh(g, [mat, sideMat]);
    m.userData.glow = '#8fa3c7';
    loaderT.load(p.img, (t) => {
      t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
      // l'image recouvre la face du carreau, centrée, sans déformation (comme « cover »)
      // (les coordonnées de la face vont de -w/2 à w/2 et de -h/2 à h/2)
      const ia = t.image.width / t.image.height, ta = w / h;
      const sx = ia > ta ? ta / ia : 1, sy = ia > ta ? 1 : ia / ta;
      t.repeat.set(sx / w, sy / h); t.offset.set(.5, .5);
      t.wrapS = t.wrapT = THREE.ClampToEdgeWrapping;
      mat.map = t; mat.needsUpdate = true;
      m.userData.glow = averageColor(t.image);
      if (cur && cur.mesh === m) setGlow(m.userData.glow);
    });
    return (cache[i] = m);
  }

  /** Couleur dominante (pour la lueur de fond). */
  function averageColor(img) {
    try {
      const c = document.createElement('canvas'); c.width = c.height = 16;
      const x = c.getContext('2d'); x.drawImage(img, 0, 0, 16, 16);
      const d = x.getImageData(0, 0, 16, 16).data; let r = 0, g = 0, b = 0;
      for (let k = 0; k < d.length; k += 4) { r += d[k]; g += d[k + 1]; b += d[k + 2]; }
      const n = d.length / 4; r /= n; g /= n; b /= n;
      const mx = Math.max(r, g, b), mn = Math.min(r, g, b);     // on renforce un peu la saturation
      const k2 = mx - mn < 30 ? 1 : 1.35, avg = (r + g + b) / 3;
      const f = (v) => Math.round(clamp(avg + (v - avg) * k2, 40, 220)).toString(16).padStart(2, '0');
      return `#${f(r)}${f(g)}${f(b)}`;
    } catch (e) { return '#8fa3c7'; }
  }
  const setGlow = (c) => viewer.style.setProperty('--glow', c);

  /* Socle lumineux + anneau au-dessus */
  const stage = new THREE.Group(); scene.add(stage);
  const disc = new THREE.Mesh(new THREE.CylinderGeometry(.8, .84, .05, 64), new THREE.MeshPhysicalMaterial({ color: 0x0b0b0d, metalness: .85, roughness: .22, clearcoat: 1 }));
  disc.position.y = -.95; stage.add(disc);
  const ringMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: .8 });
  const ring = new THREE.Mesh(new THREE.TorusGeometry(.82, .008, 12, 120), ringMat); ring.rotation.x = Math.PI / 2; ring.position.y = -.92; stage.add(ring);

  /* Carreau affiché : il arrive par le bas, repart par le haut */
  let cur = null, prev = null;
  const holder = new THREE.Group(); scene.add(holder);
  onChange = (user) => {
    const m = meshFor(list[pos]);
    if (cur && cur.mesh === m) return;
    if (prev && prev.mesh === m) { holder.remove(prev.mesh); prev = null; }
    if (prev) holder.remove(prev.mesh);
    if (cur) { prev = cur; prev.t0 = performance.now(); }
    cur = { mesh: m, t0: performance.now() };
    m.rotation.set(0, 0, 0);
    holder.add(m);
    setGlow(m.userData.glow);
    // pré-charge les voisins
    [pos + 1, pos - 1].forEach((k) => meshFor(list[(k + list.length) % list.length]));
  };

  /* Rotation à la souris / au doigt */
  let drag = false, lastX = 0, vel = 0, rotY = 0;
  const rotX = -.08;
  viewer.addEventListener('pointerdown', (e) => {
    if (e.target.closest('button, a')) return;
    drag = true; lastX = e.clientX; viewer.classList.add('is-drag');
  });
  addEventListener('pointermove', (e) => {
    if (!drag) return;
    const dx = e.clientX - lastX; lastX = e.clientX;
    vel = dx * .012; rotY += vel;
  });
  addEventListener('pointerup', () => { drag = false; viewer.classList.remove('is-drag'); });

  function resize() {
    const r = stageEl.getBoundingClientRect();
    renderer.setSize(r.width, r.height, false);
    camera.aspect = r.width / r.height; camera.updateProjectionMatrix();
  }
  addEventListener('resize', resize); resize();
  if ('ResizeObserver' in window) new ResizeObserver(resize).observe(stageEl);

  const clock = new THREE.Clock();
  (function frame() {
    requestAnimationFrame(frame);
    const r = viewer.getBoundingClientRect();
    if (r.bottom < 0) return;                       // hors écran : on ne calcule rien
    const t = clock.getElapsedTime(), now = performance.now();
    // Cadrage automatique : le carreau (et son socle) remplit l'espace libre
    // entre le haut de la scène et la fiche (nom, description, bouton) en bas.
    const sr = stageEl.getBoundingClientRect(), sh = sr.height, sw = sr.width;
    const ir = infoEl.getBoundingClientRect();
    const side = innerWidth > 860;                                               // fiche à gauche sur ordinateur
    const freeH = side ? sh - 40 : Math.max(160, sh - ir.height - 50);           // hauteur libre (px)
    const freeL = side ? ir.right - sr.left + 20 : 0;                            // bord gauche de l'espace libre
    const freeW = sw - freeL;
    const tan = Math.tan(THREE.MathUtils.degToRad(camera.fov / 2));
    const wantPx = Math.min(freeH * .8, freeW * (sw < 600 ? 1.1 : 1.2));         // hauteur visée carreau + socle
    const z = clamp(2.3 * sh / (wantPx * 2 * tan), 3.6, 12);                     // 2,3 = carreau + socle en unités 3D
    const unit = 2 * z * tan / sh;                                               // unités 3D par pixel
    const cx = (freeL + freeW / 2 - sw / 2) * unit;                              // centre de l'espace libre
    const cy = side ? 0 : (sh / 2 - (freeH / 2 + 8)) * unit;
    camera.position.set(0, 0, z); camera.lookAt(0, 0, 0);
    holder.position.set(cx, cy + .2, 0); stage.position.set(cx, cy + .05, 0);

    if (!drag) { vel *= .94; rotY += vel + (reduce ? 0 : .004); }
    if (cur) {
      const k = clamp((now - cur.t0) / 900), e = 1 - Math.pow(1 - k, 3);
      cur.mesh.position.set(0, (1 - e) * -2.6 + Math.sin(t * 1.1) * .03, 0);
      cur.mesh.rotation.set(rotX + Math.sin(t * .7) * .04, rotY + (1 - e) * -1.2, .04 + Math.sin(t * .5) * .02);
      cur.mesh.scale.setScalar(.85 + e * .15);
    }
    if (prev) {
      const k = clamp((now - prev.t0) / 700), e = k * k;
      prev.mesh.position.y = e * 3.2; prev.mesh.rotation.y += .05; prev.mesh.scale.setScalar(1 - e * .3);
      if (k >= 1) { holder.remove(prev.mesh); prev = null; }
    }
    ringMat.opacity = .5 + Math.sin(t * 2) * .2;
    renderer.render(scene, camera);
  })();

  showInfo(); onChange(false);
}

