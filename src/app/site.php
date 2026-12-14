<?php
/**
 * ISLEKTER — bibliothèque commune aux pages du site et à l'espace admin.
 * Les informations modifiables sont dans data/site.json (modifié par /admin/).
 */
declare(strict_types=1);

const APP_DIR  = __DIR__;
const DATA_FILE = __DIR__ . '/data/site.json';
define('SITE_DIR', dirname(__DIR__));          // racine publique du site
const UPLOAD_DIR = 'assets/uploads';           // relatif à SITE_DIR
const CATEGORIES = ['sdb' => 'Salles de bain & WC', 'interieur' => 'Carrelage intérieur', 'exterieur' => 'Carrelage extérieur'];
const VARIANTS = [480, 640, 800, 1200];

function load_site(): array {
    static $cache = null;
    if ($cache === null) {
        $raw = @file_get_contents(DATA_FILE);
        $cache = $raw ? (json_decode($raw, true) ?: []) : [];
    }
    return $cache;
}

function save_site(array $data): bool {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = DATA_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    @copy(DATA_FILE, DATA_FILE . '.bak');       // sauvegarde de la version précédente
    return rename($tmp, DATA_FILE);
}

/** Échappe pour le HTML. */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Valeur du fichier de données (avec clé pointée : "legal.siret"). */
function c(string $key): string {
    $v = load_site();
    foreach (explode('.', $key) as $k) { $v = is_array($v) && array_key_exists($k, $v) ? $v[$k] : ''; }
    return is_scalar($v) ? (string)$v : '';
}

function tel_link(): string { return '+33' . substr(preg_replace('/\D/', '', c('tel')), 1); }
function maps_link(): string { return 'https://maps.google.com/?q=' . rawurlencode(c('adresse') . ' ' . c('cp_ville')); }
function horaires(): string { return c('jours') . ' · ' . c('heures'); }
/** Pour l'intérieur d'une chaîne JSON (données structurées). */
function j(string $s): string { return substr(json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1); }

/** Balise <img> avec variantes responsives si elles existent sur le disque. */
function img_tag(string $src, string $root, string $alt, string $sizes, string $extra = ''): string {
    $file = SITE_DIR . '/' . $src;
    $attrs = '';
    $info = @getimagesize($file);
    if ($info) $attrs .= ' width="' . $info[0] . '" height="' . $info[1] . '"';
    $base = preg_replace('/\.webp$/', '', $src);
    $set = [];
    if ($base !== $src) {
        foreach (VARIANTS as $w) {
            if (is_file(SITE_DIR . "/$base-{$w}w.webp")) $set[] = e($root . "$base-{$w}w.webp") . " {$w}w";
        }
        if ($set && $info) { $set[] = e($root . $src) . ' ' . $info[0] . 'w'; }
    }
    if ($set) $attrs .= ' srcset="' . implode(', ', $set) . '" sizes="' . e($sizes) . '"';
    return '<img src="' . e($root . $src) . '" alt="' . e($alt) . '"' . $attrs . ' ' . $extra . '>';
}

/* ---------------------------------------------------------------------------
   Blocs dynamiques utilisés dans les pages
   --------------------------------------------------------------------------- */

function render_gallery(string $root, string $zoomIcon): void {
    foreach (load_site()['realisations'] ?? [] as $i => $r) {
        $cat = isset(CATEGORIES[$r['cat'] ?? '']) ? $r['cat'] : 'sdb';
        $loading = $i < 3 ? 'loading="eager"' : 'loading="lazy"';
        printf('<a class="gallery__item" href="%s" data-cat="%s" data-reveal style="--d:%.2fs">%s<span class="gallery__zoom">%s</span></a>' . "\n",
            e($root . $r['img']), e($cat), ($i % 3) * 0.08,
            img_tag($r['img'], $root, $r['alt'] ?? '', '(max-width: 860px) 50vw, 400px', $loading), $zoomIcon);
    }
}

function render_latest(string $root): void {
    $labels = ['sdb' => 'Salle de bain', 'interieur' => 'Intérieur', 'exterieur' => 'Extérieur'];
    foreach (array_slice(load_site()['realisations'] ?? [], 0, 8) as $r) {
        printf('<a class="hscroll__item" href="%srealisations/">%s<span>%s</span></a>' . "\n",
            e($root), img_tag($r['img'], $root, $r['alt'] ?? '', '(max-width: 860px) 260px, 360px', 'loading="lazy"'),
            e($labels[$r['cat'] ?? ''] ?? 'Réalisation'));
    }
}

function render_reviews(): void {
    foreach (load_site()['avis'] ?? [] as $a) {
        $nom = trim($a['nom'] ?? '');
        $ini = '';
        foreach (preg_split('/\s+/', $nom) as $p) { if ($p !== '') $ini .= mb_strtoupper(mb_substr($p, 0, 1)); }
        $n = max(1, min(5, (int)($a['note'] ?? 5)));
        printf('<figure class="testi"><blockquote>%s</blockquote><figcaption><span class="avatar">%s</span><span><strong>%s</strong><span class="stars" aria-label="%d étoiles">%s</span></span></figcaption></figure>' . "\n",
            e($a['texte'] ?? ''), e(mb_substr($ini, 0, 2)), e($nom), $n, str_repeat('★', $n) . str_repeat('☆', 5 - $n));
    }
}

function render_stats(): void {
    foreach (load_site()['chiffres'] ?? [] as $s) {
        $v = (int)($s['valeur'] ?? 0);
        printf('<div class="stat" data-reveal><div class="stat__num"><span data-count="%d">%d</span>%s</div><p>%s</p></div>' . "\n",
            $v, $v, ($s['suffixe'] ?? '') !== '' ? '<small>' . e($s['suffixe']) . '</small>' : '', e($s['texte'] ?? ''));
    }
}

/** Champ des mentions légales, ou rappel visible s'il n'est pas rempli. */
function legal(string $k): string {
    $v = trim(c("legal.$k"));
    return $v !== '' ? nl2br(e($v)) : '<span class="todo">[à compléter dans l’espace admin]</span>';
}

/* ---------------------------------------------------------------------------
   Carreaux (produits) présentés en 3D — gérés dans l'admin, section « Carreaux »
   --------------------------------------------------------------------------- */
const FINITIONS = ['brillant' => 'Brillant', 'satine' => 'Satiné', 'mat' => 'Mat', 'structure' => 'Structuré'];

function product_categories(): array { return load_site()['categories_produits'] ?? []; }
function products(): array { return load_site()['produits'] ?? []; }
function category_name(string $id): string {
    foreach (product_categories() as $c) { if ($c['id'] === $id) return $c['nom']; }
    return '';
}
function thumb_of(string $img): string {
    $t = preg_replace('/\.webp$/', '-240w.webp', $img);
    return is_file(SITE_DIR . '/' . $t) ? $t : $img;
}

/** Données des carreaux pour la scène 3D (JSON sûr à placer dans une balise script). */
function products_json(string $root): string {
    $out = [];
    foreach (products() as $p) {
        $out[] = ['id' => $p['id'], 'nom' => $p['nom'], 'cat' => $p['cat'], 'catNom' => category_name($p['cat']),
            'format' => $p['format'] ?? '', 'finition' => $p['finition'] ?? 'brillant',
            'finitionNom' => FINITIONS[$p['finition'] ?? ''] ?? '', 'desc' => $p['desc'] ?? '', 'img' => $root . $p['img']];
    }
    return json_encode(['produits' => $out, 'categories' => product_categories()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

/** Onglets de catégories (avec compteur). */
function render_product_tabs(): void {
    $counts = [];
    foreach (products() as $p) $counts[$p['cat']] = ($counts[$p['cat']] ?? 0) + 1;
    printf('<button class="ptab is-on" data-cat="*" aria-pressed="true">Tous <sup>%d</sup></button>', count(products()));
    foreach (product_categories() as $c) {
        if (empty($counts[$c['id']])) continue;
        printf('<button class="ptab" data-cat="%s" aria-pressed="false">%s <sup>%d</sup></button>', e($c['id']), e($c['nom']), $counts[$c['id']]);
    }
}

/** Grille de tous les carreaux (aussi lisible par Google). */
function render_products_grid(string $root): void {
    foreach (products() as $i => $p) {
        printf('<button class="pcard" data-i="%d" data-cat="%s"><span class="pcard__img"><img src="%s" alt="Carreau %s" loading="lazy" width="240" height="240"></span><span class="pcard__name">%s</span><span class="pcard__cat">%s%s</span></button>' . "\n",
            $i, e($p['cat']), e($root . thumb_of($p['img'])), e($p['nom']), e($p['nom']), e(category_name($p['cat'])),
            ($p['format'] ?? '') !== '' ? ' · ' . e($p['format']) : '');
    }
}

/** Quelques carreaux en vitrine sur l'accueil. */
function render_products_teaser(string $root): void {
    foreach (array_slice(products(), 0, 5) as $i => $p) {
        printf('<span class="tease__tile" style="--i:%d"><img src="%s" alt="%s" loading="lazy" width="240" height="240"></span>', $i, e($root . thumb_of($p['img'])), e($p['nom']));
    }
}

/** Code postal et ville séparés (pour les données structurées). */
function cp(): string { return preg_match('/\b(\d{5})\b/', c('cp_ville'), $m) ? $m[1] : ''; }
function ville(): string { return trim(preg_replace('/\b\d{5}\b/', '', c('cp_ville'))); }
