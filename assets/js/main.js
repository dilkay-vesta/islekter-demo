/* ==========================================================================
   ISLEKTER — animations & interactions (JavaScript natif, sans dépendance)
   ========================================================================== */
(() => {
  const doc = document.documentElement;
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const finePointer = window.matchMedia('(pointer: fine)').matches;
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => [...c.querySelectorAll(s)];

  doc.classList.add('js');

  /* ---------- Chargement + transition de page ---------- */
  const onLoaded = () => requestAnimationFrame(() => doc.classList.add('is-loaded'));
  if (document.readyState === 'complete') onLoaded();
  else window.addEventListener('load', onLoaded);
  setTimeout(onLoaded, 2500); // sécurité si une image tarde

  window.addEventListener('pageshow', (e) => { if (e.persisted) { doc.classList.remove('is-leaving', 'is-fading'); doc.classList.add('no-tiles'); doc.classList.add('is-loaded'); } });

  document.addEventListener('click', (e) => {
    const a = e.target.closest('a');
    if (!a || reduce) return;
    const url = new URL(a.href, location.href);
    if (a.target === '_blank' || e.metaKey || e.ctrlKey || e.shiftKey || a.hasAttribute('download')) return;
    if (url.origin !== location.origin || url.protocol.indexOf('http') !== 0) return;
    if (url.pathname === location.pathname && url.hash) return;
    if (a.closest('.gallery')) return;
    e.preventDefault();
    // window.name garde la mémoire d'un onglet d'une page à l'autre (sans cookie ni stockage)
    const seen = (window.name || '').indexOf('isk-seen') > -1;
    if (!seen) {
      window.name = (window.name || '') + ' isk-seen isk-next';
      doc.classList.remove('no-tiles');
      doc.classList.add('is-leaving');
      setTimeout(() => { location.href = a.href; }, 1000);
    } else {
      doc.classList.add('is-fading');
      setTimeout(() => { location.href = a.href; }, 260);
    }
  });

  /* ---------- En-tête : état au scroll + masquage en descendant ---------- */
  const header = $('.header');
  const toTop = $('.to-top');
  let lastY = window.scrollY;
  const onScroll = () => {
    const y = window.scrollY;
    doc.classList.toggle('is-scrolled', y > 30);
    if (header && !doc.classList.contains('menu-open')) header.classList.toggle('is-hidden', y > lastY && y > 400);
    lastY = y;
    if (toTop) {
      toTop.classList.toggle('is-visible', y > 700);
      const c = $('circle', toTop);
      if (c) {
        const max = document.body.scrollHeight - innerHeight;
        const len = 2 * Math.PI * 24;
        c.style.strokeDasharray = len;
        c.style.strokeDashoffset = len * (1 - Math.min(1, y / max));
      }
    }
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
  toTop && toTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' }));

  /* ---------- Menu mobile ---------- */
  const burger = $('.burger');
  const menu = $('.mobile-menu');
  if (burger && menu) {
    const setOpen = (open) => {
      doc.classList.toggle('menu-open', open);
      burger.setAttribute('aria-expanded', open);
      menu.setAttribute('aria-hidden', !open);
      document.body.style.overflow = open ? 'hidden' : '';
      $$('a', menu).forEach((a, i) => { a.style.transitionDelay = open ? `${0.25 + i * 0.04}s` : '0s'; a.tabIndex = open ? 0 : -1; });
    };
    setOpen(false);
    burger.addEventListener('click', () => setOpen(!doc.classList.contains('menu-open')));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setOpen(false); });
  }

  /* ---------- Apparition au scroll ---------- */
  const revealEls = $$('[data-reveal], [data-reveal-img], [data-split], [data-count], .tiles');
  if ('IntersectionObserver' in window && !reduce) {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => {
        if (!en.isIntersecting) return;
        const el = en.target;
        if (el.classList.contains('tiles')) el.classList.add('is-out');
        else el.classList.add('is-in');
        if (el.dataset.count !== undefined) countUp(el);
        io.unobserve(el);
      });
    }, { threshold: 0.15, rootMargin: '0px 0px -6% 0px' });
    revealEls.forEach((el) => io.observe(el));
  } else {
    revealEls.forEach((el) => { el.classList.add('is-in', 'is-out'); if (el.dataset.count !== undefined) el.textContent = el.dataset.count; });
  }

  /* Délais en cascade : data-stagger sur un parent */
  $$('[data-stagger]').forEach((p) => {
    const step = parseFloat(p.dataset.stagger) || 0.1;
    $$(':scope > [data-reveal], :scope > [data-reveal-img]', p).forEach((c, i) => c.style.setProperty('--d', `${i * step}s`));
  });

  /* ---------- Compteurs ---------- */
  function countUp(el) {
    const target = parseFloat(el.dataset.count);
    const dur = 2000; const start = performance.now();
    const tick = (now) => {
      const p = Math.min(1, (now - start) / dur);
      const eased = 1 - Math.pow(1 - p, 4);
      el.textContent = Math.round(target * eased).toLocaleString('fr-FR');
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  }

  /* ---------- Parallaxe légère ---------- */
  const parallax = $$('[data-parallax]');
  if (parallax.length && !reduce) {
    let ticking = false;
    const update = () => {
      parallax.forEach((el) => {
        const r = el.parentElement.getBoundingClientRect();
        if (r.bottom < -100 || r.top > innerHeight + 100) return;
        const speed = parseFloat(el.dataset.parallax) || 0.1;
        const center = r.top + r.height / 2 - innerHeight / 2;
        el.style.transform = `translate3d(0, ${(-center * speed).toFixed(1)}px, 0)`;
      });
      ticking = false;
    };
    window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
    window.addEventListener('load', () => requestAnimationFrame(update));
  }

  /* ---------- Boutons « magnétiques » ---------- */
  if (finePointer && !reduce) {
    $$('[data-magnetic]').forEach((el) => {
      el.addEventListener('pointermove', (e) => {
        const r = el.getBoundingClientRect();
        const x = (e.clientX - r.left - r.width / 2) * 0.25;
        const y = (e.clientY - r.top - r.height / 2) * 0.35;
        el.style.transform = `translate(${x}px, ${y}px)`;
      });
      el.addEventListener('pointerleave', () => { el.style.transform = ''; });
    });

    /* Inclinaison 3D des cartes */
    $$('[data-tilt]').forEach((el) => {
      el.addEventListener('pointermove', (e) => {
        const r = el.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - 0.5;
        const y = (e.clientY - r.top) / r.height - 0.5;
        el.style.transform = `perspective(1000px) rotateY(${x * 6}deg) rotateX(${-y * 6}deg)`;
      });
      el.addEventListener('pointerleave', () => { el.style.transform = ''; });
      el.style.transition = 'transform .6s cubic-bezier(.22,1,.36,1)';
    });
  }

  /* ---------- Défilement horizontal à la souris (glisser) ---------- */
  $$('.hscroll').forEach((sc) => {
    const bar = sc.parentElement.querySelector('.progress span');
    const upd = () => { if (bar) { const max = sc.scrollWidth - sc.clientWidth; const p = max > 0 ? sc.scrollLeft / max : 1; bar.style.transform = `scaleX(${0.1 + p * 0.9})`; } };
    sc.addEventListener('scroll', upd, { passive: true }); upd();
    let down = false, sx = 0, sl = 0, moved = false;
    sc.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse') return; down = true; moved = false; sx = e.clientX; sl = sc.scrollLeft; });
    window.addEventListener('pointermove', (e) => { if (!down) return; const dx = e.clientX - sx; if (Math.abs(dx) > 5) { moved = true; sc.classList.add('is-dragging'); } sc.scrollLeft = sl - dx; });
    window.addEventListener('pointerup', () => { down = false; setTimeout(() => sc.classList.remove('is-dragging'), 0); });
    sc.addEventListener('click', (e) => { if (moved) { e.preventDefault(); e.stopPropagation(); } }, true);
  });

  /* ---------- Témoignages ---------- */
  $$('[data-slider]').forEach((root) => {
    const slides = $$('.testi', root);
    const dotsWrap = $('.dots', root);
    let idx = 0, timer;
    const dots = slides.map((_, i) => {
      const b = document.createElement('button');
      b.setAttribute('aria-label', `Avis ${i + 1}`);
      b.addEventListener('click', () => go(i, true));
      dotsWrap && dotsWrap.appendChild(b);
      return b;
    });
    const go = (i, user) => {
      idx = (i + slides.length) % slides.length;
      slides.forEach((s, j) => s.classList.toggle('is-active', j === idx));
      dots.forEach((d, j) => d.classList.toggle('is-active', j === idx));
      if (user) restart();
    };
    const restart = () => { clearInterval(timer); if (!reduce) timer = setInterval(() => go(idx + 1), 6500); };
    $('[data-prev]', root)?.addEventListener('click', () => go(idx - 1, true));
    $('[data-next]', root)?.addEventListener('click', () => go(idx + 1, true));
    go(0); restart();
  });

  /* ---------- Vidéo (chargée seulement au clic) ---------- */
  $$('.video').forEach((v) => {
    const start = () => {
      if (v.classList.contains('is-playing')) return;
      const video = document.createElement('video');
      video.src = v.dataset.src; video.controls = true; video.playsInline = true; video.autoplay = true;
      v.appendChild(video); v.classList.add('is-playing');
      video.play().catch(() => {});
    };
    v.addEventListener('click', start);
    v.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); start(); } });
  });

  /* ---------- Carte Google (chargée au clic, aucun cookie avant) ---------- */
  $$('[data-map]').forEach((m) => {
    $('button', m)?.addEventListener('click', () => {
      const f = document.createElement('iframe');
      f.src = m.dataset.map; f.loading = 'lazy'; f.title = 'Plan d’accès au showroom ISLEKTER à Commercy';
      f.referrerPolicy = 'no-referrer-when-downgrade';
      m.innerHTML = ''; m.appendChild(f);
    });
  });

  /* ---------- Galerie : filtres + visionneuse ---------- */
  const gallery = $('.gallery');
  if (gallery) {
    const items = $$('.gallery__item', gallery);
    $$('.filter').forEach((btn) => {
      const f = btn.dataset.filter;
      const n = f === '*' ? items.length : items.filter((it) => it.dataset.cat === f).length;
      btn.insertAdjacentHTML('beforeend', `<sup>${n}</sup>`);
      btn.addEventListener('click', () => {
        $$('.filter').forEach((b) => { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-pressed', b === btn); });
        items.forEach((it) => {
          const show = f === '*' || it.dataset.cat === f;
          it.classList.toggle('is-hidden', !show);
          if (show) { it.classList.add('is-entering'); }
        });
        requestAnimationFrame(() => requestAnimationFrame(() => {
          items.filter((it) => !it.classList.contains('is-hidden')).forEach((it, i) => {
            it.style.transitionDelay = `${Math.min(i, 12) * 40}ms`;
            it.classList.remove('is-entering');
          });
        }));
      });
    });

    const lb = $('.lightbox');
    const img = $('img', lb);
    const count = $('.lightbox__count', lb);
    let list = [], cur = 0, lastFocus;
    const show = (i) => {
      cur = (i + list.length) % list.length;
      img.classList.add('is-switching');
      const src = list[cur].getAttribute('href');
      const pre = new Image(); pre.src = src;
      pre.onload = pre.onerror = () => { img.src = src; img.alt = $('img', list[cur]).alt; img.classList.remove('is-switching'); };
      count.textContent = `${cur + 1} / ${list.length}`;
    };
    const open = (i) => { lastFocus = document.activeElement; lb.classList.add('is-open'); lb.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden'; show(i); $('.lightbox__close', lb).focus(); };
    const close = () => { lb.classList.remove('is-open'); lb.setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; lastFocus && lastFocus.focus(); };
    items.forEach((it) => it.addEventListener('click', (e) => {
      e.preventDefault();
      list = items.filter((x) => !x.classList.contains('is-hidden'));
      open(list.indexOf(it));
    }));
    $('.lightbox__close', lb).addEventListener('click', close);
    $('.lightbox__prev', lb).addEventListener('click', () => show(cur - 1));
    $('.lightbox__next', lb).addEventListener('click', () => show(cur + 1));
    lb.addEventListener('click', (e) => { if (e.target === lb) close(); });
    document.addEventListener('keydown', (e) => {
      if (!lb.classList.contains('is-open')) return;
      if (e.key === 'Escape') close();
      if (e.key === 'ArrowLeft') show(cur - 1);
      if (e.key === 'ArrowRight') show(cur + 1);
    });
    let tx = 0;
    lb.addEventListener('touchstart', (e) => { tx = e.touches[0].clientX; }, { passive: true });
    lb.addEventListener('touchend', (e) => { const dx = e.changedTouches[0].clientX - tx; if (Math.abs(dx) > 50) show(cur + (dx < 0 ? 1 : -1)); });
  }

  /* ---------- Formulaire de contact ---------- */
  const form = $('#contact-form');
  if (form) {
    const status = $('.form__status', form);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      status.className = 'form__status';
      if (!form.checkValidity()) { form.reportValidity(); return; }
      const btn = $('button[type="submit"]', form);
      btn.disabled = true;
      try {
        const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.ok === false) throw new Error(data.error || 'Erreur');
        status.textContent = 'Merci ! Votre message a bien été envoyé. Nous vous répondons rapidement.';
        status.classList.add('is-ok');
        form.reset();
      } catch (err) {
        const d = form.dataset;
        status.textContent = `Oups, l’envoi a échoué. Appelez-nous au ${d.tel} ou écrivez à ${d.email}.`;
        status.classList.add('is-err');
      } finally { btn.disabled = false; }
    });
  }

  /* Contact : message pré-rempli quand on vient d'un carreau (?produit=…) */
  const prod = new URLSearchParams(location.search).get('produit');
  const msg = $('#f-msg');
  if (prod && msg && !msg.value) {
    msg.value = `Bonjour, je suis intéressé(e) par le carreau « ${prod.slice(0, 80)} ». `;
    const sel = $('#f-projet'); if (sel) sel.value = 'Achat de carrelage / faïence';
  }

  /* Année du pied de page */
  $$('[data-year]').forEach((el) => { el.textContent = new Date().getFullYear(); });
})();
