<?php
/**
 * ISLEKTER — Espace d'administration
 * Modifier les coordonnées, les photos de réalisations, les avis, l'accueil et les mentions légales.
 * Aucune base de données : tout est enregistré dans _app/data/site.json
 */
declare(strict_types=1);
require dirname(__DIR__) . '/_app/site.php';

const AUTH_FILE  = APP_DIR . '/data/admin.json';
const LOGIN_FILE = APP_DIR . '/data/login-attempts.json';
const MAX_UPLOAD = 20 * 1024 * 1024; // 20 Mo par photo

@ini_set('memory_limit', '512M');
@set_time_limit(120);

/* ---------------------------------------------------------------- Session */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('isk_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];

function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'][] = [$type, $msg]; }
function go(string $page): never { header('Location: ?p=' . rawurlencode($page)); exit; }
function auth(): ?array { $r = @file_get_contents(AUTH_FILE); return $r ? json_decode($r, true) : null; }
function post(string $k, int $max = 2000): string { return trim(mb_substr((string)($_POST[$k] ?? ''), 0, $max)); }
function ip(): string { return hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''); }

function attempts(): array { $r = @file_get_contents(LOGIN_FILE); return $r ? (json_decode($r, true) ?: []) : []; }
function locked(): int {
    $a = attempts()[ip()] ?? null;
    if (!$a || $a['n'] < 5) return 0;
    $left = $a['t'] + 900 - time();
    return max(0, $left);
}
function note_attempt(bool $ok): void {
    $all = attempts();
    foreach ($all as $k => $v) { if ($v['t'] < time() - 3600) unset($all[$k]); }
    if ($ok) unset($all[ip()]); else $all[ip()] = ['n' => ($all[ip()]['n'] ?? 0) + 1, 't' => time()];
    file_put_contents(LOGIN_FILE, json_encode($all), LOCK_EX);
}

$auth = auth();
$logged = !empty($_SESSION['admin']) && ($_SESSION['last'] ?? 0) > time() - 7200;
if ($logged) $_SESSION['last'] = time();

/* ------------------------------------------------- Actions (formulaires) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { flash('La session a expiré, merci de recommencer.', 'err'); go($_GET['p'] ?? ''); }
    $action = $_POST['action'] ?? '';

    // Première connexion : création du mot de passe
    if ($action === 'setup' && !$auth) {
        $p1 = (string)($_POST['pass'] ?? ''); $p2 = (string)($_POST['pass2'] ?? '');
        if (mb_strlen($p1) < 10) { flash('Le mot de passe doit faire au moins 10 caractères.', 'err'); go(''); }
        if ($p1 !== $p2) { flash('Les deux mots de passe ne correspondent pas.', 'err'); go(''); }
        file_put_contents(AUTH_FILE, json_encode(['hash' => password_hash($p1, PASSWORD_DEFAULT)]), LOCK_EX);
        session_regenerate_id(true);
        $_SESSION['admin'] = true; $_SESSION['last'] = time();
        flash('Mot de passe créé. Bienvenue dans votre espace admin !');
        go('coord');
    }

    if ($action === 'login' && $auth) {
        if (locked()) { flash('Trop d’essais. Réessayez dans quelques minutes.', 'err'); go(''); }
        usleep(400000);
        if (password_verify((string)($_POST['pass'] ?? ''), $auth['hash'])) {
            note_attempt(true);
            session_regenerate_id(true);
            $_SESSION['admin'] = true; $_SESSION['last'] = time();
            go('coord');
        }
        note_attempt(false);
        flash('Mot de passe incorrect.', 'err'); go('');
    }

    if (!$logged) go('');
    $site = load_site();

    switch ($action) {
        case 'logout':
            $_SESSION = []; session_destroy(); header('Location: ./'); exit;

        case 'coord':
            foreach (['entreprise', 'tel', 'email', 'adresse', 'cp_ville', 'jours', 'heures', 'facebook', 'instagram', 'linkedin'] as $k) $site[$k] = post($k, 300);
            if (!filter_var($site['email'], FILTER_VALIDATE_EMAIL)) { flash('L’adresse e-mail n’est pas valide.', 'err'); go('coord'); }
            foreach (['facebook', 'instagram', 'linkedin'] as $k) {
                if ($site[$k] !== '' && !preg_match('~^https://~i', $site[$k])) { flash("Le lien $k doit commencer par https://", 'err'); go('coord'); }
            }
            save_site($site) ? flash('Coordonnées enregistrées.') : flash('Enregistrement impossible (droits du dossier _app/data).', 'err');
            go('coord');

        case 'accueil':
            $site['accueil_intro'] = post('accueil_intro', 600);
            $ch = [];
            for ($i = 0; $i < 4; $i++) {
                $ch[] = ['valeur' => (int)($_POST['valeur'][$i] ?? 0), 'suffixe' => trim(mb_substr((string)($_POST['suffixe'][$i] ?? ''), 0, 6)), 'texte' => trim(mb_substr((string)($_POST['texte'][$i] ?? ''), 0, 80))];
            }
            $site['chiffres'] = $ch;
            save_site($site) ? flash('Page d’accueil enregistrée.') : flash('Enregistrement impossible.', 'err');
            go('accueil');

        case 'avis':
            $avis = [];
            foreach ((array)($_POST['nom'] ?? []) as $i => $nom) {
                $nom = trim(mb_substr((string)$nom, 0, 80)); $txt = trim(mb_substr((string)($_POST['texte'][$i] ?? ''), 0, 800));
                if ($nom === '' || $txt === '' || !empty($_POST['suppr'][$i])) continue;
                $avis[] = ['nom' => $nom, 'texte' => $txt, 'note' => max(1, min(5, (int)($_POST['note'][$i] ?? 5)))];
            }
            $site['avis'] = $avis;
            save_site($site) ? flash(count($avis) . ' avis enregistrés.') : flash('Enregistrement impossible.', 'err');
            go('avis');

        case 'legal':
            foreach (['forme', 'siret', 'rcs', 'tva', 'directeur', 'hebergeur'] as $k) $site['legal'][$k] = post($k, 600);
            save_site($site) ? flash('Mentions légales enregistrées.') : flash('Enregistrement impossible.', 'err');
            go('legal');

        case 'photos':
            $list = $site['realisations'] ?? [];
            $new = []; $removed = 0;
            foreach ($list as $i => $r) {
                if (!empty($_POST['suppr'][$i])) { delete_upload($r['img']); $removed++; continue; }
                $cat = (string)($_POST['cat'][$i] ?? $r['cat']);
                $r['cat'] = isset(CATEGORIES[$cat]) ? $cat : 'sdb';
                $r['alt'] = trim(mb_substr((string)($_POST['alt'][$i] ?? $r['alt']), 0, 160));
                $r['_o'] = (float)($_POST['ordre'][$i] ?? $i + 1) + $i / 1000;
                $new[] = $r;
            }
            usort($new, fn($a, $b) => $a['_o'] <=> $b['_o']);
            foreach ($new as &$r) unset($r['_o']); unset($r);
            $site['realisations'] = $new;
            save_site($site) ? flash('Photos enregistrées' . ($removed ? " ($removed supprimée" . ($removed > 1 ? 's' : '') . ')' : '') . '.') : flash('Enregistrement impossible.', 'err');
            go('photos');

        case 'upload':
            $files = $_FILES['photos'] ?? null;
            $cat = isset(CATEGORIES[$_POST['cat'] ?? '']) ? $_POST['cat'] : 'sdb';
            $alt = post('alt', 160);
            $added = []; $errors = [];
            if ($files && is_array($files['name'])) {
                foreach ($files['name'] as $i => $name) {
                    if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                    try { $added[] = ['img' => process_upload($files['tmp_name'][$i], (int)$files['size'][$i], (int)$files['error'][$i]), 'cat' => $cat, 'alt' => $alt]; }
                    catch (RuntimeException $ex) { $errors[] = e($name) . ' : ' . $ex->getMessage(); }
                }
            }
            if ($added) {
                $site['realisations'] = ($_POST['position'] ?? 'debut') === 'fin' ? array_merge($site['realisations'] ?? [], $added) : array_merge($added, $site['realisations'] ?? []);
                save_site($site) ? flash(count($added) . ' photo' . (count($added) > 1 ? 's ajoutées' : ' ajoutée') . '.') : flash('Enregistrement impossible.', 'err');
            }
            foreach ($errors as $er) flash($er, 'err');
            if (!$added && !$errors) flash('Aucune photo sélectionnée.', 'err');
            go('photos');

        case 'password':
            if (!password_verify((string)($_POST['old'] ?? ''), $auth['hash'])) { flash('Mot de passe actuel incorrect.', 'err'); go('compte'); }
            $p1 = (string)($_POST['pass'] ?? '');
            if (mb_strlen($p1) < 10 || $p1 !== (string)($_POST['pass2'] ?? '')) { flash('Nouveau mot de passe trop court (10 caractères min.) ou différent de la confirmation.', 'err'); go('compte'); }
            file_put_contents(AUTH_FILE, json_encode(['hash' => password_hash($p1, PASSWORD_DEFAULT)]), LOCK_EX);
            flash('Mot de passe modifié.'); go('compte');
    }
    go('');
}

/* ----------------------------------------------------- Photos envoyées */
function process_upload(string $tmp, int $size, int $err): string {
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || $size > MAX_UPLOAD) throw new RuntimeException('fichier trop lourd (20 Mo maximum).');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) throw new RuntimeException('envoi interrompu, réessayez.');
    if (!function_exists('imagecreatetruecolor')) throw new RuntimeException('l’extension GD de PHP n’est pas activée chez l’hébergeur.');
    $info = @getimagesize($tmp);
    $type = $info[2] ?? 0;
    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        default => false,
    };
    if (!$src) throw new RuntimeException('format non reconnu. Envoyez une photo JPG, PNG ou WebP (sur iPhone : Réglages › Appareil photo › Formats › « Le plus compatible »).');

    // rotation selon l'orientation de l'appareil photo
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($tmp)['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
    }

    $dir = SITE_DIR . '/' . UPLOAD_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('dossier assets/uploads impossible à créer.');
    $webp = function_exists('imagewebp');
    $ext = $webp ? 'webp' : 'jpg';
    $id = date('Ymd') . '-' . bin2hex(random_bytes(5));
    $save = function ($im, string $path) use ($webp) { return $webp ? imagewebp($im, $path, 78) : imagejpeg($im, $path, 82); };

    $w = imagesx($src); $h = imagesy($src);
    $main = resize($src, $w, $h, 1600);
    if (!$save($main, "$dir/$id.$ext")) throw new RuntimeException('écriture impossible dans assets/uploads.');
    $mw = imagesx($main);
    if ($webp) {
        foreach (VARIANTS as $vw) {
            if ($mw > $vw * 1.15) { $v = resize($main, $mw, imagesy($main), $vw); $save($v, "$dir/$id-{$vw}w.webp"); imagedestroy($v); }
        }
    }
    if ($main !== $src) imagedestroy($main);
    imagedestroy($src);
    return UPLOAD_DIR . "/$id.$ext";
}

function resize($src, int $w, int $h, int $max) {
    if ($w <= $max && $h <= $max) return $src;
    $r = $w >= $h ? $max / $w : $max / $h;
    $nw = (int)round($w * $r); $nh = (int)round($h * $r);
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $dst;
}

function delete_upload(string $img): void {
    if (!preg_match('~^assets/uploads/([\w-]+)\.(webp|jpg)$~', $img, $m)) return; // les photos d'origine ne sont pas effacées du disque
    @unlink(SITE_DIR . '/' . $img);
    foreach (VARIANTS as $w) @unlink(SITE_DIR . "/assets/uploads/{$m[1]}-{$w}w.webp");
}

/* ------------------------------------------------------------- Affichage */
$page = $_GET['p'] ?? 'coord';
$site = load_site();
$flashes = $_SESSION['flash'] ?? []; unset($_SESSION['flash']);
$nav = ['coord' => 'Coordonnées & horaires', 'photos' => 'Photos de réalisations', 'avis' => 'Avis clients', 'accueil' => 'Page d’accueil', 'legal' => 'Mentions légales', 'compte' => 'Mot de passe'];
if (!isset($nav[$page])) $page = 'coord';
$writable = is_writable(APP_DIR . '/data') && is_writable(DATA_FILE);
$f = fn(string $k) => e(c($k));
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admin — <?= e(c('entreprise') ?: 'ISLEKTER') ?></title>
<link rel="icon" href="../assets/img/favicon.png">
<style>
:root{--red:#bf1422;--ink:#15181c;--muted:#646a72;--bg:#f4f1ec;--card:#fff;--line:#e3ddd3;--ok:#17663a;--okbg:#e7f6ec;--errbg:#fde8ea}
*{box-sizing:border-box}
body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--ink)}
a{color:inherit}
.top{background:var(--ink);color:#fff;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px max(4vw,16px)}
.top img{height:30px;display:block}
.top nav{display:flex;gap:10px;align-items:center}
.top a,.top button{color:#fff;background:rgba(255,255,255,.1);border:0;border-radius:999px;padding:9px 16px;font:inherit;font-size:.92rem;text-decoration:none;cursor:pointer}
.top a:hover,.top button:hover{background:var(--red)}
.wrap{display:grid;grid-template-columns:250px minmax(0,1fr);gap:28px;max-width:1240px;margin:0 auto;padding:28px max(4vw,16px) 80px}
.side{display:flex;flex-direction:column;gap:4px;position:sticky;top:20px;align-self:start}
.side a{padding:12px 16px;border-radius:12px;text-decoration:none;font-weight:500}
.side a:hover{background:#fff}
.side a.on{background:var(--ink);color:#fff}
h1{font-size:1.8rem;margin:0 0 6px;letter-spacing:-.01em}
.sub{color:var(--muted);margin:0 0 24px}
.card{background:var(--card);border-radius:18px;padding:clamp(18px,3vw,32px);margin-bottom:20px;box-shadow:0 1px 0 var(--line)}
.card h2{font-size:1.15rem;margin:0 0 16px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
label{display:block;font-weight:600;font-size:.9rem;margin-bottom:6px}
.hint{font-weight:400;color:var(--muted);font-size:.85rem}
input[type=text],input[type=email],input[type=password],input[type=number],input[type=url],textarea,select{width:100%;font:inherit;padding:11px 13px;border:1.5px solid var(--line);border-radius:10px;background:#fcfbf9;color:var(--ink)}
input:focus,textarea:focus,select:focus{outline:none;border-color:var(--red);background:#fff;box-shadow:0 0 0 3px rgba(191,20,34,.12)}
textarea{min-height:110px;resize:vertical}
.field{margin-bottom:16px}
.btn{display:inline-flex;align-items:center;gap:8px;background:var(--red);color:#fff;border:0;border-radius:999px;padding:13px 26px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
.btn:hover{background:#8f0f1a}
.btn.ghost{background:transparent;color:var(--ink);box-shadow:inset 0 0 0 1.5px var(--line)}
.bar{position:sticky;bottom:0;background:linear-gradient(transparent,var(--bg) 30%);padding:20px 0 6px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.msg{padding:13px 16px;border-radius:12px;margin-bottom:16px;background:var(--okbg);color:var(--ok);font-weight:500}
.msg.err{background:var(--errbg);color:#8f0f1a}
.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.ph{background:#fff;border-radius:14px;overflow:hidden;border:1.5px solid var(--line);display:flex;flex-direction:column}
.ph img{width:100%;aspect-ratio:4/3;object-fit:cover;display:block;background:#eee}
.ph .b{padding:10px;display:grid;gap:8px}
.ph .row{display:flex;gap:8px;align-items:center}
.ph .row input{width:70px}
.ph.del{opacity:.45;border-color:var(--red)}
.del-l{display:flex;gap:6px;align-items:center;font-size:.85rem;color:#8f0f1a;font-weight:600;margin:0}
.drop{border:2px dashed var(--line);border-radius:14px;padding:26px;text-align:center;background:#fcfbf9;cursor:pointer}
.drop:hover,.drop.over{border-color:var(--red);background:#fff}
.drop input{display:none}
.preview{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;justify-content:center}
.preview img{width:84px;height:84px;object-fit:cover;border-radius:8px}
.avis{border-bottom:1px solid var(--line);padding-bottom:16px;margin-bottom:16px}
.login{max-width:420px;margin:10vh auto;padding:0 16px}
.login .logo{display:block;height:42px;margin:0 auto 26px}
.warn{background:#fff3cd;color:#664d03;padding:13px 16px;border-radius:12px;margin-bottom:16px}
@media(max-width:820px){.wrap{grid-template-columns:1fr}.side{position:static;flex-direction:row;overflow-x:auto;gap:6px}.side a{white-space:nowrap;background:#fff}.grid2{grid-template-columns:1fr}.top .hide-m{display:none}}
</style>
</head>
<body>
<?php if (!$logged): ?>
  <div class="login">
    <img class="logo" src="../assets/img/logo.png" alt="ISLEKTER">
    <div class="card">
      <?php foreach ($flashes as [$t, $m]): ?><div class="msg <?= $t === 'err' ? 'err' : '' ?>"><?= $m ?></div><?php endforeach; ?>
      <?php if (!$auth): ?>
        <h1>Bienvenue</h1>
        <p class="sub">Première connexion : choisissez le mot de passe de l’espace admin (10 caractères minimum). Notez-le précieusement.</p>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="setup">
          <div class="field"><label for="p1">Mot de passe</label><input id="p1" type="password" name="pass" minlength="10" required autocomplete="new-password"></div>
          <div class="field"><label for="p2">Confirmez le mot de passe</label><input id="p2" type="password" name="pass2" minlength="10" required autocomplete="new-password"></div>
          <button class="btn" type="submit">Créer mon accès</button>
        </form>
      <?php else: ?>
        <h1>Espace admin</h1>
        <p class="sub">Connectez-vous pour modifier le site.</p>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="login">
          <div class="field"><label for="pw">Mot de passe</label><input id="pw" type="password" name="pass" required autofocus autocomplete="current-password"></div>
          <button class="btn" type="submit">Se connecter</button>
        </form>
      <?php endif; ?>
    </div>
    <p style="text-align:center"><a href="../">← Retour au site</a></p>
  </div>
<?php else: ?>
  <header class="top">
    <img src="../assets/img/logo-blanc.png" alt="ISLEKTER — admin">
    <nav>
      <a href="../" target="_blank" rel="noopener">Voir le site ↗</a>
      <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="logout"><button type="submit">Déconnexion</button></form>
    </nav>
  </header>
  <div class="wrap">
    <nav class="side" aria-label="Sections">
      <?php foreach ($nav as $k => $label): ?><a href="?p=<?= $k ?>" class="<?= $k === $page ? 'on' : '' ?>"><?= $label ?></a><?php endforeach; ?>
    </nav>
    <main>
      <?php if (!$writable): ?><div class="warn">⚠️ Le dossier <code>_app/data</code> n’est pas modifiable sur le serveur : les changements ne pourront pas être enregistrés. Donnez-lui les droits d’écriture (755) chez votre hébergeur.</div><?php endif; ?>
      <?php foreach ($flashes as [$t, $m]): ?><div class="msg <?= $t === 'err' ? 'err' : '' ?>"><?= $m ?></div><?php endforeach; ?>

<?php if ($page === 'coord'): ?>
      <h1>Coordonnées &amp; horaires</h1>
      <p class="sub">Ces informations s’affichent partout sur le site : en-tête, pied de page, page contact, données Google.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="coord">
        <div class="card">
          <h2>Contact</h2>
          <div class="grid2">
            <div class="field"><label for="tel">Téléphone</label><input id="tel" type="text" name="tel" value="<?= $f('tel') ?>" required></div>
            <div class="field"><label for="email">E-mail <span class="hint">(reçoit aussi les messages du formulaire)</span></label><input id="email" type="email" name="email" value="<?= $f('email') ?>" required></div>
            <div class="field"><label for="adresse">Adresse</label><input id="adresse" type="text" name="adresse" value="<?= $f('adresse') ?>" required></div>
            <div class="field"><label for="cp">Code postal et ville</label><input id="cp" type="text" name="cp_ville" value="<?= $f('cp_ville') ?>" required></div>
          </div>
          <div class="field"><label for="ent">Nom de l’entreprise</label><input id="ent" type="text" name="entreprise" value="<?= $f('entreprise') ?>"></div>
        </div>
        <div class="card">
          <h2>Horaires du showroom</h2>
          <div class="grid2">
            <div class="field"><label for="jours">Jours</label><input id="jours" type="text" name="jours" value="<?= $f('jours') ?>" placeholder="Du mardi au samedi"></div>
            <div class="field"><label for="heures">Heures</label><input id="heures" type="text" name="heures" value="<?= $f('heures') ?>" placeholder="9 h – 12 h et 14 h – 19 h"></div>
          </div>
        </div>
        <div class="card">
          <h2>Réseaux sociaux <span class="hint">(laisser vide pour masquer)</span></h2>
          <div class="field"><label for="fb">Facebook</label><input id="fb" type="url" name="facebook" value="<?= $f('facebook') ?>" placeholder="https://"></div>
          <div class="field"><label for="ig">Instagram</label><input id="ig" type="url" name="instagram" value="<?= $f('instagram') ?>" placeholder="https://"></div>
          <div class="field"><label for="li">LinkedIn</label><input id="li" type="url" name="linkedin" value="<?= $f('linkedin') ?>" placeholder="https://"></div>
        </div>
        <div class="bar"><button class="btn" type="submit">Enregistrer</button></div>
      </form>

<?php elseif ($page === 'photos'): $list = $site['realisations'] ?? []; ?>
      <h1>Photos de réalisations</h1>
      <p class="sub">Les photos apparaissent sur la page Réalisations. Les 8 premières défilent aussi sur l’accueil et les pages de services.</p>
      <form method="post" enctype="multipart/form-data" class="card" id="up">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="upload">
        <h2>Ajouter des photos</h2>
        <label class="drop" id="drop">
          <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple id="file">
          <strong>Cliquez ou glissez vos photos ici</strong><br><span class="hint">JPG, PNG ou WebP · 20 Mo max par photo · plusieurs à la fois possible. Elles sont redimensionnées automatiquement.</span>
          <div class="preview" id="prev"></div>
        </label>
        <div class="grid2" style="margin-top:16px">
          <div class="field"><label for="ucat">Catégorie</label><select id="ucat" name="cat"><?php foreach (CATEGORIES as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="upos">Position</label><select id="upos" name="position"><option value="debut">En premier (les plus récentes d’abord)</option><option value="fin">À la fin</option></select></div>
        </div>
        <div class="field"><label for="ualt">Description <span class="hint">(utile pour Google, ex. « Douche à l’italienne en mosaïque à Toul »)</span></label><input id="ualt" type="text" name="alt" maxlength="160"></div>
        <button class="btn" type="submit" id="upbtn">Envoyer les photos</button>
      </form>

      <form method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="photos">
        <div class="card">
          <h2><?= count($list) ?> photos en ligne <span class="hint">· changez le numéro d’ordre pour les réorganiser</span></h2>
          <div class="photos">
          <?php foreach ($list as $i => $r): ?>
            <div class="ph">
              <img src="../<?= e(is_file(SITE_DIR . '/' . preg_replace('/\.webp$/', '-480w.webp', $r['img'])) ? preg_replace('/\.webp$/', '-480w.webp', $r['img']) : $r['img']) ?>" alt="" loading="lazy">
              <div class="b">
                <input type="text" name="alt[<?= $i ?>]" value="<?= e($r['alt'] ?? '') ?>" placeholder="Description" aria-label="Description">
                <select name="cat[<?= $i ?>]" aria-label="Catégorie"><?php foreach (CATEGORIES as $k => $l): ?><option value="<?= $k ?>" <?= ($r['cat'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
                <div class="row"><label style="margin:0" for="o<?= $i ?>">Ordre</label><input id="o<?= $i ?>" type="number" name="ordre[<?= $i ?>]" value="<?= $i + 1 ?>" min="1">
                <label class="del-l"><input type="checkbox" name="suppr[<?= $i ?>]" value="1" onchange="this.closest('.ph').classList.toggle('del',this.checked)"> Supprimer</label></div>
              </div>
            </div>
          <?php endforeach; ?>
          </div>
        </div>
        <div class="bar"><button class="btn" type="submit">Enregistrer les modifications</button></div>
      </form>
      <script>
      (function(){var f=document.getElementById('file'),p=document.getElementById('prev'),d=document.getElementById('drop');
      function show(){p.innerHTML='';[].slice.call(f.files,0,30).forEach(function(x){var i=document.createElement('img');i.src=URL.createObjectURL(x);p.appendChild(i)});}
      f.addEventListener('change',show);
      ['dragover','dragenter'].forEach(function(t){d.addEventListener(t,function(e){e.preventDefault();d.classList.add('over')})});
      ['dragleave','drop'].forEach(function(t){d.addEventListener(t,function(e){e.preventDefault();d.classList.remove('over')})});
      d.addEventListener('drop',function(e){f.files=e.dataTransfer.files;show()});
      document.getElementById('up').addEventListener('submit',function(){var b=document.getElementById('upbtn');b.textContent='Envoi en cours…';b.disabled=true});})();
      </script>

<?php elseif ($page === 'avis'): $avis = $site['avis'] ?? []; $avis[] = ['nom' => '', 'texte' => '', 'note' => 5]; ?>
      <h1>Avis clients</h1>
      <p class="sub">Ils défilent sur la page d’accueil. Ne publiez que de vrais avis, avec l’accord des clients.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="avis">
        <div class="card">
        <?php foreach ($avis as $i => $a): $last = $i === count($avis) - 1; ?>
          <div class="avis">
            <?php if ($last): ?><h2>➕ Ajouter un avis</h2><?php endif; ?>
            <div class="grid2">
              <div class="field"><label for="n<?= $i ?>">Nom du client</label><input id="n<?= $i ?>" type="text" name="nom[<?= $i ?>]" value="<?= e($a['nom']) ?>"></div>
              <div class="field"><label for="s<?= $i ?>">Note</label><select id="s<?= $i ?>" name="note[<?= $i ?>]"><?php for ($n = 5; $n >= 1; $n--): ?><option value="<?= $n ?>" <?= (int)$a['note'] === $n ? 'selected' : '' ?>><?= str_repeat('★', $n) ?></option><?php endfor; ?></select></div>
            </div>
            <div class="field"><label for="t<?= $i ?>">Avis</label><textarea id="t<?= $i ?>" name="texte[<?= $i ?>]"><?= e($a['texte']) ?></textarea></div>
            <?php if (!$last): ?><label class="del-l"><input type="checkbox" name="suppr[<?= $i ?>]" value="1"> Supprimer cet avis</label><?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
        <div class="bar"><button class="btn" type="submit">Enregistrer</button></div>
      </form>

<?php elseif ($page === 'accueil'): $ch = array_pad($site['chiffres'] ?? [], 4, ['valeur' => 0, 'suffixe' => '', 'texte' => '']); ?>
      <h1>Page d’accueil</h1>
      <p class="sub">Le texte de présentation sous le grand titre, et les 4 chiffres clés.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="accueil">
        <div class="card">
          <h2>Texte de présentation</h2>
          <textarea name="accueil_intro" maxlength="600" aria-label="Texte de présentation"><?= $f('accueil_intro') ?></textarea>
        </div>
        <div class="card">
          <h2>Chiffres clés</h2>
          <?php foreach ($ch as $i => $s): ?>
          <div class="grid2" style="grid-template-columns:110px 90px minmax(0,1fr)">
            <div class="field"><label for="v<?= $i ?>">Nombre</label><input id="v<?= $i ?>" type="number" name="valeur[<?= $i ?>]" value="<?= (int)$s['valeur'] ?>"></div>
            <div class="field"><label for="x<?= $i ?>">Après</label><input id="x<?= $i ?>" type="text" name="suffixe[<?= $i ?>]" value="<?= e($s['suffixe']) ?>" maxlength="6" placeholder="+, m², €"></div>
            <div class="field"><label for="l<?= $i ?>">Texte</label><input id="l<?= $i ?>" type="text" name="texte[<?= $i ?>]" value="<?= e($s['texte']) ?>" maxlength="80"></div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="bar"><button class="btn" type="submit">Enregistrer</button></div>
      </form>

<?php elseif ($page === 'legal'): ?>
      <h1>Mentions légales</h1>
      <p class="sub">Informations obligatoires affichées sur la page « Mentions légales ». Vous les trouverez sur votre extrait Kbis.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="legal">
        <div class="card">
          <div class="grid2">
            <div class="field"><label for="fo">Forme juridique et capital</label><input id="fo" type="text" name="forme" value="<?= $f('legal.forme') ?>" placeholder="SARL au capital de 10 000 €"></div>
            <div class="field"><label for="di">Directeur de la publication</label><input id="di" type="text" name="directeur" value="<?= $f('legal.directeur') ?>" placeholder="Nom du gérant"></div>
            <div class="field"><label for="si">SIRET</label><input id="si" type="text" name="siret" value="<?= $f('legal.siret') ?>"></div>
            <div class="field"><label for="rc">RCS</label><input id="rc" type="text" name="rcs" value="<?= $f('legal.rcs') ?>" placeholder="RCS Bar-le-Duc 123 456 789"></div>
            <div class="field"><label for="tv">N° de TVA intracommunautaire</label><input id="tv" type="text" name="tva" value="<?= $f('legal.tva') ?>"></div>
          </div>
          <div class="field"><label for="he">Hébergeur <span class="hint">(nom, adresse, téléphone)</span></label><textarea id="he" name="hebergeur"><?= $f('legal.hebergeur') ?></textarea></div>
        </div>
        <div class="bar"><button class="btn" type="submit">Enregistrer</button></div>
      </form>

<?php elseif ($page === 'compte'): ?>
      <h1>Mot de passe</h1>
      <p class="sub">Changez le mot de passe de l’espace admin.</p>
      <form method="post" class="card" style="max-width:520px">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="password">
        <div class="field"><label for="op">Mot de passe actuel</label><input id="op" type="password" name="old" required autocomplete="current-password"></div>
        <div class="field"><label for="np">Nouveau mot de passe <span class="hint">(10 caractères min.)</span></label><input id="np" type="password" name="pass" minlength="10" required autocomplete="new-password"></div>
        <div class="field"><label for="np2">Confirmation</label><input id="np2" type="password" name="pass2" minlength="10" required autocomplete="new-password"></div>
        <button class="btn" type="submit">Changer le mot de passe</button>
      </form>
<?php endif; ?>
    </main>
  </div>
<?php endif; ?>
</body>
</html>
