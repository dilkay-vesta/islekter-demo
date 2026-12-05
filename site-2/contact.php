<?php
/** Formulaire « Être rappelé » du site ISLEKTER (site n°2). Nécessite un hébergement avec PHP. */
$DESTINATAIRE = 'contact@islekter-carrelage.com';
$EXPEDITEUR   = 'site@islekter-carrelage.com';
header('Content-Type: application/json; charset=utf-8');
function out($ok, $m = '') { if (!$ok) http_response_code(400); echo json_encode(['ok' => $ok, 'error' => $m]); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 'Méthode non autorisée');
if (!empty($_POST['site_web'])) out(true);
$f = fn($k, $n = 200) => trim(mb_substr(str_replace(["\r", "\n"], ' ', (string)($_POST[$k] ?? '')), 0, $n));
$nom = $f('nom'); $contact = $f('contact'); $msg = trim(mb_substr((string)($_POST['message'] ?? ''), 0, 4000));
if ($nom === '' || $contact === '' || ($_POST['rgpd'] ?? '') !== 'oui') out(false, 'Champs manquants');
$lock = sys_get_temp_dir() . '/isk2_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
if (file_exists($lock) && time() - filemtime($lock) < 60) out(false, 'Patientez une minute');
@touch($lock);
$reply = filter_var($contact, FILTER_VALIDATE_EMAIL) ? "Reply-To: $contact\r\n" : '';
$corps = "Demande de rappel depuis le site\n\nNom : $nom\nTéléphone / e-mail : $contact\n\nProjet :\n$msg\n";
$ok = @mail($DESTINATAIRE, '=?UTF-8?B?' . base64_encode("Demande de rappel : $nom") . '?=', $corps, "From: ISLEKTER site <$EXPEDITEUR>\r\n{$reply}Content-Type: text/plain; charset=UTF-8\r\n");
out($ok, 'Envoi impossible');
