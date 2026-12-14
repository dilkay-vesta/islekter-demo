<?php
/* /llms.txt — résumé du site pour les moteurs de réponse IA (ChatGPT, Perplexity, Claude, Google…). Généré à partir des données de l'admin. */
require __DIR__ . '/_app/site.php';
header('Content-Type: text/plain; charset=utf-8');
$u = 'https://www.islekter-carrelage.com';
$cats = implode(', ', array_column(product_categories(), 'nom'));
echo "# ISLEKTER Carrelage\n\n";
echo "> Entreprise familiale de carrelage et de salle de bain à " . ville() . " (Meuse, Grand Est), depuis plus de 40 ans. Showroom de 300 m², pose de carrelage intérieur et extérieur, création et rénovation de salles de bain en Meuse et en Meurthe-et-Moselle. Devis gratuit.\n\n";
echo "- Adresse : " . c('adresse') . ', ' . c('cp_ville') . "\n";
echo "- Téléphone : " . c('tel') . "\n";
echo "- E-mail : " . c('email') . "\n";
echo "- Horaires du showroom : " . horaires() . "\n";
echo "- Zone d'intervention : Meuse (Commercy, Saint-Mihiel, Vaucouleurs, Ligny-en-Barrois, Bar-le-Duc, Verdun) et Meurthe-et-Moselle (Toul, Nancy, Pont-à-Mousson)\n";
echo "- Fabricants : Panaria, CRZ64, Mariner (Italie) ; Revigres, Dominó (Portugal) ; sanitaires fabriqués en France\n";
if ($cats) echo "- Gammes de carreaux présentées : $cats\n";
echo "\n## Pages principales\n\n";
foreach ([
  ['', 'Accueil', 'présentation, chiffres clés, avis clients'],
  ['pose-de-carrelage/', 'Pose de carrelage', 'sols, murs, crédences, douches à l’italienne, terrasses, piscines'],
  ['creation-de-salle-de-bain/', 'Création de salle de bain', 'conception 3D, sur-mesure, PMR, neuf et rénovation'],
  ['showroom/', 'Showroom de Commercy', '300 m² de carrelages, faïences et sanitaires'],
  ['produits/', 'Nos carreaux en 3D', 'effet marbre, pierre, bois, ciment, mosaïques'],
  ['collections/', 'Collections', 'fabricants italiens et portugais'],
  ['realisations/', 'Réalisations', 'photos de chantiers'],
  ['carrelage-meuse/', 'Carrelage en Meuse', 'zone d’intervention et FAQ'],
  ['carrelage-nancy/', 'Carrelage à Nancy et Toul', 'Meurthe-et-Moselle'],
  ['qui-sommes-nous/', 'Qui sommes-nous', 'histoire, engagements, ISLEKTER en bref'],
  ['contact/', 'Contact et devis gratuit', ''],
] as [$p, $t, $d]) echo "- [$t]($u/$p)" . ($d ? " : $d" : '') . "\n";
