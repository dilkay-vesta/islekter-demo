#!/usr/bin/env python3
"""
Génère le site statique ISLEKTER dans le dossier public/.

Usage :  python3 build.py
Puis envoyez le CONTENU du dossier public/ chez votre hébergeur (FTP ou glisser-déposer).

Chaque page de src/pages/ commence par un bloc d'en-tête :
<!--
title: Titre de la page (onglet + Google)
description: Description pour Google
slug: showroom            (vide pour l'accueil)
nav: showroom             (élément de menu à mettre en surbrillance)
header: light             (light = en-tête blanc sur image, dark = en-tête foncé)
-->
Dans les pages et les partials on peut écrire :
  {{root}}           chemin vers la racine du site (ex. "../")
  {{icon:nom}}       une icône SVG
  {{> cta}}          insère src/partials/cta.html
"""
import json
import re
import shutil
from pathlib import Path

ROOT = Path(__file__).parent
SRC = ROOT / "src"
OUT = ROOT / "public"
SITE_URL = "https://www.islekter-carrelage.com"

ICONS = {
    "arrow": '<path d="M5 12h14M13 6l6 6-6 6"/>',
    "chevron": '<path d="m6 9 6 6 6-6"/>',
    "phone": '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
    "pin": '<path d="M20 10c0 7-8 12-8 12s-8-5-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
    "clock": '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    "mail": '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    "play": '<path d="M7 4v16l13-8z" fill="currentColor" stroke="none"/>',
    "close": '<path d="M18 6 6 18M6 6l12 12"/>',
    "zoom": '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3M11 8v6M8 11h6"/>',
    "check": '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
    "calendar": '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    "brush": '<path d="m14.6 4.6 4.8 4.8M3 21l3.4-.6a2 2 0 0 0 1-.6L20.1 7.1a2.1 2.1 0 0 0-3-3L4.3 16.6a2 2 0 0 0-.6 1z"/>',
    "chat": '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    "award": '<circle cx="12" cy="8" r="6"/><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"/>',
    "tile": '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/>',
    "sofa": '<path d="M20 9V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v3"/><path d="M2 16a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5a2 2 0 0 0-4 0v2H6v-2a2 2 0 0 0-4 0z"/><path d="M4 18v2M20 18v2"/>',
    "palette": '<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 2a10 10 0 0 0 0 20c1 0 1.7-.8 1.7-1.7 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1 0-.9.8-1.7 1.7-1.7h2A5.6 5.6 0 0 0 22 11c0-5-4.5-9-10-9z"/>',
    "drop": '<path d="M12 2.7 17.7 8.4a8 8 0 1 1-11.3 0z"/>',
    "shower": '<path d="M4 4h4a8 8 0 0 1 8 8M12 8h8"/><path d="M14 16v1M18 16v1M16 19v1M12 19v1M20 19v1"/>',
    "ruler": '<path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.4 2.4 0 0 1 0-3.4l2.6-2.6a2.4 2.4 0 0 1 3.4 0z"/><path d="m14.5 12.5 2-2M11.5 9.5l2-2M8.5 6.5l2-2M17.5 15.5l2-2"/>',
    "cube": '<path d="M21 16V8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4a2 2 0 0 0 1-1.7z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>',
    "home": '<path d="m3 10 9-7 9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
    "wall": '<rect x="3" y="3" width="18" height="18" rx="1"/><path d="M3 9h18M3 15h18M9 3v6M15 9v6M9 15v6"/>',
    "leaf": '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.5 19 2c1 2 2 4.2 2 8 0 5.5-4.8 10-10 10Z"/><path d="M2 21c0-3 1.9-5.4 5.2-6"/>',
    "users": '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
    "shield": '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
    "sparkles": '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/>',
    "facebook": '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z" fill="currentColor" stroke="none"/>',
    "instagram": '<rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/>',
    "linkedin": '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-4 0v7h-4v-7a6 6 0 0 1 6-6zM2 9h4v12H2z" fill="currentColor" stroke="none"/><circle cx="4" cy="4" r="2" fill="currentColor" stroke="none"/>',
}


def icon(name: str) -> str:
    return (
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
        f'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{ICONS[name]}</svg>'
    )


def parse_page(text: str):
    m = re.match(r"\s*<!--(.*?)-->\s*", text, re.S)
    meta = {}
    if m:
        for line in m.group(1).strip().splitlines():
            if ":" in line:
                k, v = line.split(":", 1)
                meta[k.strip()] = v.strip()
        text = text[m.end():]
    return meta, text


def render(text: str, ctx: dict) -> str:
    for _ in range(3):  # partials imbriqués
        text = re.sub(r"\{\{>\s*([\w-]+)\s*\}\}", lambda m: (SRC / "partials" / f"{m.group(1)}.html").read_text(encoding="utf-8"), text)
    text = re.sub(r"\{\{icon:([\w-]+)\}\}", lambda m: icon(m.group(1)), text)
    # données modifiables depuis l'admin -> code PHP
    text = re.sub(r"\{\{c:([\w.]+)\}\}", lambda m: f"<?= e(c('{m.group(1)}')) ?>", text)
    text = re.sub(r"\{\{j:([\w.]+)\}\}", lambda m: f"<?= j(c('{m.group(1)}')) ?>", text)
    text = re.sub(r"\{\{f:(\w+)\}\}", lambda m: f"<?= e({m.group(1)}()) ?>", text)
    text = re.sub(r"\{\{L:(\w+)\}\}", lambda m: f"<?= legal('{m.group(1)}') ?>", text)
    for k, v in ctx.items():
        text = text.replace("{{" + k + "}}", v)
    return text


# ---------------------------------------------------------------------------
# Optimisations faites une fois au build (au lieu de dans le navigateur)
# ---------------------------------------------------------------------------
IMG_DIR = ROOT / "assets" / "img"


def split_words(html_text: str) -> str:
    """Découpe les titres data-split en mots pour l'animation (évite ce travail au navigateur)."""
    def one(m):
        tag, attrs, inner = m.group(1), m.group(2), m.group(3)
        counter = [0]

        def words(txt):
            out = []
            for part in re.split(r"(\s+)", txt):
                if not part:
                    continue
                if part.isspace():
                    out.append(" ")
                else:
                    out.append(f'<span class="w"><span style="--i:{counter[0]}">{part}</span></span>')
                    counter[0] += 1
            return "".join(out)

        pieces = re.split(r"(<[^>]+>)", inner)
        inner2 = "".join(p if p.startswith("<") else words(p) for p in pieces)
        if 'class="' in attrs:
            attrs = attrs.replace('class="', 'class="split ', 1)
        else:
            attrs += ' class="split"'
        return f"<{tag}{attrs}>{inner2}</{tag}>"

    return re.sub(r"<(h1|h2)((?:(?!>).)*\bdata-split\b[^>]*)>(.*?)</\1>", one, html_text, flags=re.S)


def hero_tiles(html_text: str) -> str:
    """Génère les carreaux de la mosaïque d'accueil avec leurs délais (vague depuis le coin bas-droit)."""
    import math
    import random
    rnd = random.Random(7)

    def one(m):
        cols, rows = int(m.group(1)), int(m.group(2))
        spans = []
        for r in range(rows):
            for c in range(cols):
                d = 0.35 + math.hypot(c - (cols - 1), r - (rows - 1)) * 0.07 + rnd.random() * 0.08
                spans.append(f'<span style="--td:{d:.2f}s"></span>')
        return f'{m.group(0)[:-6]}{"".join(spans)}</div>'

    return re.sub(r'<div class="tiles" style="--cols:(\d+);--rows:(\d+)"[^>]*></div>', one, html_text)


SIZES = {
    "gallery": "(max-width: 860px) 50vw, 400px",
    "hscroll": "(max-width: 860px) 260px, 360px",
    "hero": "(max-width: 860px) 100vw, 600px",
    "page-hero": "100vw",
    "small": "(max-width: 860px) 50vw, 320px",
    "default": "(max-width: 860px) 100vw, 620px",
}


def responsive_images(html_text: str) -> str:
    """Ajoute srcset/sizes aux images qui ont des variantes -480w/-800w/-1200w."""
    def one(m):
        tag = m.group(0)
        if "srcset=" in tag:
            return tag
        src = re.search(r'src="([^"]*assets/img/([^"/]+)\.webp)"', tag)
        if not src:
            return tag
        base_url, name = src.group(1)[:-5], src.group(2)
        widths = [w for w in (480, 640, 800, 1200) if (IMG_DIR / f"{name}-{w}w.webp").exists()]
        if not widths:
            return tag
        from PIL import Image
        full_w = Image.open(IMG_DIR / f"{name}.webp").width
        srcset = ", ".join([f"{base_url}-{w}w.webp {w}w" for w in widths] + [f"{base_url}.webp {full_w}w"])
        return tag[:-1] + f' srcset="{srcset}" sizes="__SIZES__">'

    out = re.sub(r"<img\b[^>]*>", one, html_text)
    # choisir "sizes" selon le contexte de l'image
    parts = out.split("__SIZES__")
    res = parts[0]
    for nxt in parts[1:]:
        ctx = res[-700:]
        if "gallery__item" in ctx:
            k = "gallery"
        elif "hscroll__item" in ctx:
            k = "hscroll"
        elif "page-hero__bg" in ctx:
            k = "page-hero"
        elif "media--small" in ctx[-200:]:
            k = "small"
        elif "hero__img" in ctx:
            k = "hero"
        else:
            k = "default"
        res += SIZES[k] + nxt
    return res


def image_dims(html_text: str) -> str:
    """Ajoute width/height aux images qui n'en ont pas (évite les sauts de mise en page)."""
    from PIL import Image

    def one(m):
        tag = m.group(0)
        if " width=" in tag:
            return tag
        src = re.search(r'src="[^"]*assets/img/([^"/]+)"', tag)
        if not src or not (IMG_DIR / src.group(1)).exists():
            return tag
        w, h = Image.open(IMG_DIR / src.group(1)).size
        return tag[:-1] + f' width="{w}" height="{h}">'

    html_text = re.sub(r"<img\b[^>]*>", one, html_text)
    # les 3 premières photos de la galerie sont visibles tout de suite : pas de chargement différé
    for i in range(3):
        html_text = re.sub(r'(class="gallery__item"(?:(?!loading=).)*?)loading="lazy"', r'\1loading="eager"', html_text, count=1, flags=re.S) if i == 0 else re.sub(r'(class="gallery__item"(?:(?!loading=).)*?)loading="lazy"', r'\1loading="eager"', html_text, count=1, flags=re.S)
    return html_text


def inline_css(html_text: str, root: str) -> str:
    """Intègre la feuille de style dans la page : plus de fichier bloquant au chargement."""
    css = (ROOT / "assets" / "css" / "style.css").read_text(encoding="utf-8")
    css = css.replace('url("../fonts/', f'url("{root}assets/fonts/')
    css = re.sub(r"/\*.*?\*/", "", css, flags=re.S)
    css = re.sub(r"\s*\n\s*", "\n", css).strip()
    return re.sub(r'<link rel="stylesheet" href="[^"]*style\.css">', lambda _: f"<style>\n{css}\n</style>", html_text)


def main():
    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    shutil.copytree(ROOT / "assets", OUT / "assets")
    shutil.copytree(SRC / "app", OUT / "_app")
    shutil.copytree(SRC / "admin", OUT / "admin")
    (OUT / "assets" / "uploads").mkdir(exist_ok=True)
    for f in (ROOT / "static").glob("*") if (ROOT / "static").exists() else []:
        if f.is_file():
            shutil.copy(f, OUT / f.name)

    layout = (SRC / "partials" / "layout.html").read_text(encoding="utf-8")
    urls = []
    for page in sorted((SRC / "pages").glob("*.html")):
        meta, body = parse_page(page.read_text(encoding="utf-8"))
        slug = meta.get("slug", "")
        depth = len([p for p in slug.split("/") if p])
        root = "../" * depth
        nav = meta.get("nav", "")
        ctx = {
            "root": root,
            "title": meta.get("title", "ISLEKTER"),
            "description": meta.get("description", ""),
            "canonical": f"{SITE_URL}/{slug + '/' if slug else ''}",
            "header_mode": "header--light" if meta.get("header", "light") == "light" else "",
            "og_image": f"{SITE_URL}/assets/img/{meta.get('og', 'showroom-1.webp')}",
            "body": body,
            "body_class": meta.get("bodyclass", ""),
            "breadcrumb_ld": (",\n      " + json.dumps({"@type": "BreadcrumbList", "itemListElement": [
                {"@type": "ListItem", "position": 1, "name": "Accueil", "item": SITE_URL + "/"},
                {"@type": "ListItem", "position": 2, "name": meta.get("crumb") or meta.get("title", "").split(" | ")[0].split(" — ")[0].split(" : ")[0],
                 "item": f"{SITE_URL}/{slug}/"}]}, ensure_ascii=False)) if slug and slug != "404" else "",
        }
        # surbrillance du menu
        for key in ["accueil", "showroom", "projets", "pose", "sdb", "inspirations", "realisations", "collections", "produits", "qui", "contact"]:
            ctx[f"nav_{key}"] = ""
        if nav:
            for n in nav.split(","):
                ctx[f"nav_{n.strip()}"] = ' aria-current="page"' if n.strip() not in ("projets", "inspirations") else " is-active"
        html = render(layout, ctx)
        html = render(html, ctx)  # le corps peut contenir des balises
        html = re.sub(r'(<section class="page-hero.*?</section>)', lambda m: re.sub(r'\sdata-reveal(="[^"]*")?', '', m.group(1)), html, count=1, flags=re.S)
        html = split_words(html)
        html = hero_tiles(html)
        html = image_dims(html)
        html = responsive_images(html)
        html = inline_css(html, root)
        # réseau social vide dans l'admin -> lien masqué
        html = re.sub(r"<a href=\"<\?= e\(c\('(facebook|instagram|linkedin)'\)\) \?>\".*?</a>",
                      lambda m: f"<?php if (c('{m.group(1)}') !== ''): ?>{m.group(0)}<?php endif; ?>", html, flags=re.S)
        html = f"<?php require __DIR__ . '/{root}_app/site.php'; ?>" + html
        dest = OUT / slug / "index.php" if slug else OUT / "index.php"
        dest.parent.mkdir(parents=True, exist_ok=True)
        dest.write_text(html, encoding="utf-8")
        if meta.get("sitemap", "yes") != "no":
            urls.append(ctx["canonical"])
        print("✓", dest.relative_to(ROOT))

    import datetime
    today = datetime.date.today().isoformat()
    sitemap = '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
    sitemap += "".join(f"  <url><loc>{u}</loc><lastmod>{today}</lastmod></url>\n" for u in urls) + "</urlset>\n"
    (OUT / "sitemap.xml").write_text(sitemap, encoding="utf-8")
    # robots.txt : tout le site ouvert aux moteurs de recherche ET aux moteurs IA (GEO), sauf l'admin
    bots = ["*", "Googlebot", "Bingbot", "GPTBot", "OAI-SearchBot", "ChatGPT-User", "ClaudeBot", "Claude-SearchBot", "PerplexityBot", "Google-Extended", "Applebot-Extended"]
    robots = "".join(f"User-agent: {b}\nAllow: /\nDisallow: /admin/\nDisallow: /_app/\n\n" for b in bots)
    (OUT / "robots.txt").write_text(robots + f"Sitemap: {SITE_URL}/sitemap.xml\n", encoding="utf-8")
    print("\nSite généré dans", OUT)


if __name__ == "__main__":
    main()
