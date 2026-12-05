/* ==========================================================================
   ISLEKTER — Site n°2 : scène 3D (three.js) pilotée par le défilement
   ========================================================================== */
import * as THREE from 'three';
import { RoomEnvironment } from './RoomEnvironment.js';

const $ = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => [...c.querySelectorAll(s)];
const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const lerp = (a, b, t) => a + (b - a) * t;
const ease = (t) => 1 - Math.pow(1 - clamp(t), 3);
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const root = document.documentElement;

/* Matières présentées (visuels d'inspiration tirés des photos ISLEKTER) */
const MATS = [
  { k: 'marbre-calacatta', nom: 'Marbre Calacatta', type: 'Grès cérame effet marbre', glow: '#8fa3c7', rough: .22 },
  { k: 'bois-caramel', nom: 'Bois caramel', type: 'Grès cérame effet parquet', glow: '#c27a35', rough: .5 },
  { k: 'ciment', nom: 'Carreau de ciment', type: 'Motifs traditionnels', glow: '#b8443d', rough: .45 },
  { k: 'marbre-noir-or', nom: 'Noir & or', type: 'Effet marbre veiné', glow: '#b38a2e', rough: .18 },
  { k: 'azulejos', nom: 'Azulejos', type: 'Faïence décorative', glow: '#2f58c4', rough: .2 },
  { k: 'onyx', nom: 'Onyx vert d’eau', type: 'Effet onyx', glow: '#23968a', rough: .2 },
  { k: 'ardoise', nom: 'Ardoise', type: 'Pierre naturelle', glow: '#55697d', rough: .75 },
  { k: 'mosaique', nom: 'Mosaïque lagon', type: 'Pâte de verre', glow: '#1d5be0', rough: .15 },
  { k: 'marbre-blanc-or', nom: 'Blanc & or', type: 'Effet marbre', glow: '#c9a65e', rough: .2 },
];
const STEP_MATS = ['marbre-calacatta', 'bois-caramel', 'onyx', 'ardoise'];
const STEP_GLOWS = ['#7f93bd', '#b8702f', '#23968a', '#4d6a8a'];

/* ---------------------------------------------------------------- DOM */
const loader = $('#loader');
const pct = $('#loader-pct');
const canvas = $('#scene');
const nameEl = $('#mat-name');
const typeEl = $('#mat-type');
const barEl = $('#mat-bar');
const progressEl = $('#progress');
const hero = $('#accueil'), story = $('#savoir-faire'), manifest = $('#manifeste'), collections = $('#collections');
const steps = $$('.step'), navBtns = $$('.story__nav button');
document.body.classList.add('is-loading');

let loaded = false;
const start = performance.now();
function finishLoading() {
  if (loaded) return; loaded = true;
  const wait = Math.max(0, 900 - (performance.now() - start));
  setTimeout(() => { loader.classList.add('is-done'); document.body.classList.remove('is-loading'); introT0 = performance.now(); }, wait);
}
function setPct(p) { const v = Math.round(p * 100); pct.textContent = String(v).padStart(3, '0') + '%'; loader.style.setProperty('--p', v + '%'); }
setTimeout(finishLoading, 7000); // sécurité

/* ---------------------------------------------------------------- Menu */
const menuBtn = $('#menu-btn');
const setMenu = (open) => { root.classList.toggle('menu-open', open); menuBtn.setAttribute('aria-expanded', open); $('#menu').setAttribute('aria-hidden', !open); };
menuBtn.addEventListener('click', () => setMenu(!root.classList.contains('menu-open')));
$$('#menu a').forEach((a) => a.addEventListener('click', () => setMenu(false)));
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setMenu(false); });

/* ---------------------------------------------------------------- Lueurs */
let glowA = '', glowB = '';
function setGlow(a, b) {
  if (a !== glowA) { root.style.setProperty('--glow-a', a); glowA = a; }
  if (b && b !== glowB) { root.style.setProperty('--glow-b', b); glowB = b; }
}

/* ---------------------------------------------------------------- 3D */
let renderer;
try {
  renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
} catch (e) { renderer = null; }

let cur = 0, curF = 0, lastUser = 0, introT0 = 0;
let mouseX = 0, mouseY = 0;

if (!renderer) {
  document.body.classList.add('no3d');
  const fb = $('.fallback');
  fb.innerHTML = MATS.slice(0, 5).map((m) => `<span style="background-image:url(assets/tex/${m.k}.webp)"></span>`).join('');
  setPct(1); finishLoading();
} else {
  init3D();
}

function init3D() {
  const isMobile = () => innerWidth < 860;
  renderer.setPixelRatio(Math.min(devicePixelRatio, isMobile() ? 1.5 : 1.75));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.05;

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(32, 1, .1, 100);
  const pmrem = new THREE.PMREMGenerator(renderer);
  scene.environment = pmrem.fromScene(new RoomEnvironment(), .04).texture;
  const key = new THREE.DirectionalLight(0xffffff, 1.6); key.position.set(2.5, 4, 3); scene.add(key);
  const rim = new THREE.DirectionalLight(0xffffff, 1.1); rim.position.set(-3, 1, -2); scene.add(rim);

  /* Chargement des textures avec progression */
  const manager = new THREE.LoadingManager();
  manager.onProgress = (_u, n, total) => setPct(n / total);
  manager.onLoad = () => { setPct(1); finishLoading(); };
  manager.onError = () => {};
  const tl = new THREE.TextureLoader(manager);
  const maxAniso = renderer.capabilities.getMaxAnisotropy();
  const H = 1.24, W = .62; // carreau grand format 60 × 120
  const tex = {};
  MATS.forEach((m) => {
    const t = tl.load(`assets/tex/${m.k}.webp`);
    t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = Math.min(8, maxAniso);
    t.wrapS = t.wrapT = THREE.RepeatWrapping; t.repeat.set(1 / H, 1 / H); t.offset.set(.5, .5);
    tex[m.k] = t;
  });

  /* Géométrie d'un carreau : rectangle arrondi + biseau, comme un vrai carreau émaillé */
  function tileGeometry() {
    const r = .025, x = -W / 2, y = -H / 2, s = new THREE.Shape();
    s.moveTo(x + r, y); s.lineTo(x + W - r, y); s.quadraticCurveTo(x + W, y, x + W, y + r);
    s.lineTo(x + W, y + H - r); s.quadraticCurveTo(x + W, y + H, x + W - r, y + H);
    s.lineTo(x + r, y + H); s.quadraticCurveTo(x, y + H, x, y + H - r);
    s.lineTo(x, y + r); s.quadraticCurveTo(x, y, x + r, y);
    const g = new THREE.ExtrudeGeometry(s, { depth: .055, bevelEnabled: true, bevelThickness: .012, bevelSize: .012, bevelSegments: 3, curveSegments: 6 });
    g.translate(0, 0, -.0275);
    return g;
  }
  const geo = tileGeometry();
  const sideMat = new THREE.MeshStandardMaterial({ color: 0xe6dfd3, roughness: .55, metalness: 0 });
  const faceMat = {};
  MATS.forEach((m) => {
    faceMat[m.k] = new THREE.MeshPhysicalMaterial({ map: tex[m.k], roughness: m.rough, clearcoat: m.rough < .5 ? 1 : .25, clearcoatRoughness: .07, envMapIntensity: .9 });
  });
  const makeTile = (k) => new THREE.Mesh(geo, [faceMat[k], sideMat]);

  /* 1. Carrousel du héros */
  const carousel = new THREE.Group(); scene.add(carousel);
  const tiles = MATS.map((m) => { const t = makeTile(m.k); carousel.add(t); return t; });
  const pedestal = new THREE.Group(); carousel.add(pedestal);
  const disc = new THREE.Mesh(new THREE.CylinderGeometry(.82, .86, .05, 64), new THREE.MeshPhysicalMaterial({ color: 0x0b0b0d, metalness: .85, roughness: .22, clearcoat: 1 }));
  pedestal.add(disc);
  const ringMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: .9 });
  const ring = new THREE.Mesh(new THREE.TorusGeometry(.84, .008, 12, 120), ringMat); ring.rotation.x = Math.PI / 2; ring.position.y = .03; pedestal.add(ring);
  const lamp = new THREE.Mesh(new THREE.TorusGeometry(.62, .014, 12, 120), new THREE.MeshBasicMaterial({ color: 0xffffff })); lamp.rotation.x = Math.PI / 2; carousel.add(lamp);
  const lampHalo = new THREE.Mesh(new THREE.CircleGeometry(.6, 64), new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: .07, side: THREE.DoubleSide })); lampHalo.rotation.x = Math.PI / 2; carousel.add(lampHalo);

  /* 2. Grand carreau du récit et du manifeste */
  const big = makeTile(STEP_MATS[0]); scene.add(big);

  /* 3. Arc de carreaux des collections */
  const arc = new THREE.Group(); scene.add(arc);
  const ARC_N = 18;
  const arcTiles = Array.from({ length: ARC_N }, (_, i) => { const t = makeTile(MATS[i % MATS.length].k); arc.add(t); return t; });

  /* Taille / caméra */
  function resize() {
    const w = innerWidth, h = innerHeight;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
  }
  addEventListener('resize', resize); resize();

  addEventListener('pointermove', (e) => { mouseX = e.clientX / innerWidth - .5; mouseY = e.clientY / innerHeight - .5; }, { passive: true });

  /* Navigation du carrousel */
  const N = MATS.length;
  function select(i, user) {
    cur = ((i % N) + N) % N;
    const m = MATS[cur];
    nameEl.textContent = m.nom; typeEl.textContent = m.type;
    nameEl.classList.remove('swap'); void nameEl.offsetWidth; nameEl.classList.add('swap');
    barEl.style.transform = `scaleX(${(cur + 1) / N})`;
    if (user) lastUser = performance.now();
  }
  $('#prev').addEventListener('click', () => select(cur - 1, true));
  $('#next').addEventListener('click', () => select(cur + 1, true));
  addEventListener('keydown', (e) => {
    if (hero.getBoundingClientRect().bottom < innerHeight * .5) return;
    if (e.key === 'ArrowRight') select(cur + 1, true);
    if (e.key === 'ArrowLeft') select(cur - 1, true);
  });
  let sx = null;
  hero.addEventListener('pointerdown', (e) => { if (!e.target.closest('button')) sx = e.clientX; });
  addEventListener('pointerup', (e) => { if (sx === null) return; const dx = e.clientX - sx; sx = null; if (Math.abs(dx) > 40) select(cur + (dx < 0 ? 1 : -1), true); });
  setInterval(() => { if (!reduce && loaded && performance.now() - lastUser > 9000 && hero.getBoundingClientRect().bottom > innerHeight * .6) select(cur + 1); }, 4500);
  select(0);

  /* Boutons d'étapes du récit */
  navBtns.forEach((b) => b.addEventListener('click', () => {
    const i = +b.dataset.go, r = story.getBoundingClientRect();
    const y = scrollY + r.top + (i + .5) / 4 * (r.height - innerHeight);
    scrollTo({ top: y, behavior: reduce ? 'auto' : 'smooth' });
  }));
  let stepNow = -1;
  function setStep(i) {
    if (i === stepNow) return; stepNow = i;
    steps.forEach((s, j) => s.classList.toggle('is-on', j === i));
    navBtns.forEach((b, j) => { b.classList.toggle('is-on', j === i); b.setAttribute('aria-selected', j === i); });
    big.material[0] = faceMat[STEP_MATS[i]];
    $$('.strike span').forEach((s) => (s.style.background = STEP_GLOWS[i]));
  }
  setStep(0);

  /* ------------------------------------------------------------ Boucle */
  const clock = new THREE.Clock();
  let visible = true;
  function frame() {
    requestAnimationFrame(frame);
    const t = clock.getElapsedTime();
    const vh = innerHeight, mob = isMobile();
    const R = (el) => el.getBoundingClientRect();
    const hr = R(hero), sr = R(story), mr = R(manifest), cr = R(collections);

    // progression générale
    const docH = document.documentElement.scrollHeight - vh;
    progressEl.style.transform = `scaleX(${docH > 0 ? scrollY / docH : 0})`;

    const heroOut = clamp(-hr.top / (hr.height * .85));
    const storyIn = clamp((vh - sr.top) / vh);
    const storyP = clamp(-sr.top / (sr.height - vh));
    const step = Math.min(3, Math.floor(storyP * 4));
    const manIn = clamp((vh - mr.top) / vh);
    const manOut = clamp(-mr.top / (mr.height - vh * .4));
    const colIn = clamp((vh - cr.top) / vh);
    const colP = clamp(-cr.top / (cr.height - vh));
    const fade = clamp((cr.bottom - vh * .15) / (vh * .55));

    // couleur d'ambiance
    if (colIn > .35) setGlow('#9a8f80', '#2a2622');
    else if (manIn > .45) setGlow('#d01c30', '#3a0b12');
    else if (storyIn > .5) { setGlow(STEP_GLOWS[step], '#1b1630'); }
    else setGlow(MATS[cur].glow, '#1c1730');
    if (storyIn > .5 && manIn < .45) setStep(step);

    // opacité globale (disparition après les collections)
    const wasVisible = visible; visible = fade > .001;
    canvas.style.opacity = fade.toFixed(3);
    if (!visible && !wasVisible) return;

    // caméra + léger parallaxe souris
    camera.position.set(mouseX * .25, .12 - mouseY * .15, mob ? 7.2 : 6.2);
    camera.lookAt(0, 0, 0);

    // intro : les carreaux montent
    const intro = loaded && introT0 ? ease((performance.now() - introT0) / 1600) : 0;

    // 1) carrousel
    let d0 = cur - curF; if (d0 > N / 2) d0 -= N; if (d0 < -N / 2) d0 += N; curF += d0 * .09;
    const spread = mob ? .62 : .44, Rr = mob ? 2.6 : 3.4;
    carousel.position.set(0, lerp(-.15, 3.6, ease(heroOut)) + (1 - intro) * -2.5, -ease(heroOut) * 1.2);
    carousel.visible = heroOut < .999;
    tiles.forEach((m, i) => {
      let d = i - curF; if (d > N / 2) d -= N; if (d < -N / 2) d += N;
      const th = d * spread;
      m.visible = Math.abs(th) < 1.9;
      const act = clamp(1 - Math.abs(d));
      m.position.set(Math.sin(th) * Rr, .05 + Math.sin(t * .9 + i) * .04 + act * .08, -Rr * (1 - Math.cos(th)) + act * .25);
      m.rotation.set(-.04 + Math.sin(t * .6 + i) * .03, -th * .9 + act * Math.sin(t * .5) * .45, (1 - act) * Math.sign(d) * -.12 + Math.sin(t * .7 + i * 2) * .03);
      const sc = lerp(.86, 1.12, act);
      m.scale.setScalar(sc);
    });
    pedestal.position.set(0, -.86, .25);
    ringMat.opacity = .55 + Math.sin(t * 2) * .2;
    lamp.position.set(0, 1.42, .25); lampHalo.position.set(0, 1.41, .25);
    lamp.visible = lampHalo.visible = !mob;

    // 2) grand carreau
    const bigOn = storyIn > 0 && colIn < 1;
    big.visible = bigOn;
    if (bigOn) {
      const enter = ease(storyIn);
      const m = ease(clamp(manIn * 1.4 - .2));
      const exit = ease(colIn);
      const bx = lerp(mob ? 0 : 1.25, 0, m);
      const by = lerp(-3.4, mob ? .62 : .05, enter) + exit * 4.2 + m * (mob ? -.1 : .22);
      big.position.set(bx, by, lerp(.5, .9, m));
      const spin = storyP * Math.PI * 2.5 + manOut * Math.PI * 1.2;
      big.rotation.set(-.28 + mouseY * .15 + m * .2, spin + mouseX * .4 + t * .05, lerp(.32, .12, m));
      big.scale.setScalar(lerp(mob ? 1.15 : 1.55, mob ? 1.2 : 1.45, m));
      if (m > .5) big.material[0] = faceMat['marbre-noir-or'];
      else if (stepNow >= 0) big.material[0] = faceMat[STEP_MATS[stepNow]];
    }

    // 3) arc des collections
    arc.visible = colIn > 0;
    if (arc.visible) {
      const span = mob ? 7 : 11;
      arcTiles.forEach((m, i) => {
        const u = ((i / ARC_N + colP * .55 + t * .006) % 1 + 1) % 1; // position le long de l'arc
        const a = (u - .5) * Math.PI * .95;
        m.position.set(Math.sin(a) * span * .5, lerp(-4.5, .6, ease(colIn)) + Math.cos(a) * 1.1 - .6 + (mob ? .9 : 0), -Math.cos(a) * 2.2 + .4);
        m.rotation.set(-.15, a * 1.1 + Math.sin(t + i) * .05, -a * .35);
        m.scale.setScalar(mob ? .78 : .9);
      });
    }

    renderer.render(scene, camera);
  }
  frame();
}

/* ---------------------------------------------------------------- Compteurs */
const io = new IntersectionObserver((es) => es.forEach((e) => {
  if (!e.isIntersecting) return; io.unobserve(e.target);
  const el = e.target, to = +el.dataset.count, t0 = performance.now();
  const tick = (n) => { const p = clamp((n - t0) / 1800); el.textContent = p >= 1 ? to : Math.round(to * (1 - Math.pow(1 - p, 4))); if (p < 1) requestAnimationFrame(tick); };
  requestAnimationFrame(tick);
}), { threshold: .4 });
$$('[data-count]').forEach((el) => io.observe(el));

/* ---------------------------------------------------------------- Bandeau photos glissable */
const strip = $('.strip');
if (strip) {
  let down = false, x0 = 0, s0 = 0, moved = false;
  strip.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse') return; down = true; moved = false; x0 = e.clientX; s0 = strip.scrollLeft; });
  addEventListener('pointermove', (e) => { if (!down) return; const dx = e.clientX - x0; if (Math.abs(dx) > 4) { moved = true; strip.classList.add('is-drag'); } strip.scrollLeft = s0 - dx; });
  addEventListener('pointerup', () => { down = false; strip.classList.remove('is-drag'); });
}

/* ---------------------------------------------------------------- Formulaire */
const form = $('#contact-form');
form.addEventListener('submit', async (e) => {
  e.preventDefault();
  const st = $('.form-status', form); st.className = 'form-status'; st.textContent = '';
  if (!form.checkValidity()) { form.reportValidity(); return; }
  const btn = $('button[type=submit]', form); btn.disabled = true;
  try {
    const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
    const d = await r.json().catch(() => ({}));
    if (!r.ok || d.ok === false) throw 0;
    st.textContent = 'Merci ! On vous rappelle très vite.'; st.classList.add('ok'); form.reset();
  } catch {
    st.textContent = 'L’envoi n’a pas fonctionné. Appelez-nous au 03 29 91 14 23.'; st.classList.add('err');
  } finally { btn.disabled = false; }
});

$$('[data-year]').forEach((el) => (el.textContent = new Date().getFullYear()));
