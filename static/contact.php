<?php
/**
 * Envoi du formulaire de contact ISLEKTER par e-mail.
 * Fonctionne sur tout hébergement mutualisé avec PHP (o2switch, OVH, Hostinger, IONOS…).
 * Modifiez seulement les deux lignes ci-dessous si besoin.
 */
require __DIR__ . '/_app/site.php';
$DESTINATAIRE = c('email') ?: 'contact@islekter-carrelage.com';   // modifiable dans l'espace admin
$EXPEDITEUR   = 'site@islekter-carrelage.com'; // adresse du domaine, pour ne pas finir en spam

header('Content-Type: application/json; charset=utf-8');

function reponse($ok, $msg = '') { if (!$ok) http_response_code(400); echo json_encode(['ok' => $ok, 'error' => $msg]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reponse(false, 'Méthode non autorisée');
if (!empty($_POST['site_web'])) reponse(true); // piège à robots : on fait semblant que tout va bien

$champ = function ($k, $max = 200) { return trim(mb_substr(str_replace(["\r", "\n"], ' ', (string)($_POST[$k] ?? '')), 0, $max)); };
$nom = $champ('nom'); $prenom = $champ('prenom'); $email = $champ('email');
$tel = $champ('telephone', 40); $projet = $champ('projet'); $ville = $champ('ville');
$message = trim(mb_substr((string)($_POST['message'] ?? ''), 0, 5000));

if ($nom === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) reponse(false, 'Champs obligatoires manquants');
if (($_POST['rgpd'] ?? '') !== 'oui') reponse(false, 'Consentement requis');

// Limite simple : 1 envoi par minute et par adresse IP
$verrou = sys_get_temp_dir() . '/islekter_' . md5($_SERVER['REMOTE_ADDR'] ?? '') ;
if (file_exists($verrou) && time() - filemtime($verrou) < 60) reponse(false, 'Merci de patienter une minute');
@touch($verrou);

$sujet = '=?UTF-8?B?' . base64_encode("Nouvelle demande du site : $projet") . '?=';
$corps = "Nouvelle demande depuis le site islekter-carrelage.com\n\n"
       . "Nom : $nom $prenom\nE-mail : $email\nTéléphone : $tel\nProjet : $projet\nVille du chantier : $ville\n\n"
       . "Message :\n$message\n";
$entetes = "From: ISLEKTER site <$EXPEDITEUR>\r\nReply-To: $email\r\nContent-Type: text/plain; charset=UTF-8\r\n";

reponse(@mail($DESTINATAIRE, $sujet, $corps, $entetes), 'Envoi impossible');
