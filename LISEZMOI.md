# Site ISLEKTER — nouvelle version

Site léger (HTML/CSS/JS + un peu de PHP) sans WordPress, sans base de données et sans abonnement, avec un espace admin.

## Espace admin (modifier le site sans toucher au code)

Adresse : **https://www.islekter-carrelage.com/admin/**

À la **toute première visite**, l'admin demande de créer le mot de passe (10 caractères minimum). Faites-le **juste après la mise en ligne**.

Ce qu'on peut modifier :

| Section | Contenu |
|---|---|
| Coordonnées & horaires | téléphone, e-mail (qui reçoit aussi le formulaire), adresse, horaires, réseaux sociaux |
| Carreaux (3D) | ajouter un carreau en envoyant son image (PNG/JPG) : il apparaît automatiquement **en 3D** sur la page « Nos carreaux » ; nom, catégorie (effet marbre, pierre, bois…), format (donne la forme du carreau 3D : 60 × 120, 60 × 60…), finition (brillant, satiné, mat, structuré = reflet), description, ordre, suppression, gestion des catégories |
| Photos de réalisations | ajouter des photos (redimensionnées automatiquement), catégorie, description, ordre, suppression |
| Avis clients | ajouter, modifier, supprimer |
| Page d'accueil | texte de présentation, 4 chiffres clés |
| Mentions légales | forme juridique, SIRET, RCS, TVA, directeur de publication, hébergeur |
| Mot de passe | changer le mot de passe |

Les modifications sont visibles immédiatement sur le site. Tout est enregistré dans `_app/data/site.json` (une copie de la version précédente est gardée dans `site.json.bak`).

Mot de passe oublié : supprimez le fichier `_app/data/admin.json` via le gestionnaire de fichiers de l'hébergeur, puis retournez sur `/admin/` pour en créer un nouveau.

## Mise en ligne (hébergement mutualisé avec PHP 8 : o2switch, OVH, Hostinger, IONOS…)

1. Souscrire un hébergement mutualisé **avec PHP 8.1 ou plus** (c'est le cas de tous les hébergeurs cités).
2. Envoyer **le contenu** du zip dans le dossier `public_html` / `www` de l'hébergement (gestionnaire de fichiers ou FTP avec FileZilla). Pensez aux fichiers cachés `.htaccess`.
3. Vérifier que les dossiers `_app/data` et `assets/uploads` sont modifiables (droits 755, c'est le cas par défaut presque partout).
4. Aller sur `/admin/` et créer le mot de passe, puis remplir les **Mentions légales**.
5. Créer l'adresse e-mail `site@islekter-carrelage.com` (ou modifier `$EXPEDITEUR` dans `contact.php`) pour que les messages du formulaire ne partent pas en spam.
6. Activer le certificat SSL gratuit (Let's Encrypt) dans le panneau de l'hébergeur.
7. Faire pointer le nom de domaine vers le nouvel hébergement. **Ne résiliez l'ancien hébergement qu'après cette étape.**

Conseil pour les images de carreaux : une photo **de face**, bien cadrée **sans les bords ni le décor**, d'au moins 800 px de côté.

⚠️ **Lors d'une future mise à jour du site**, ne renvoyez **pas** le dossier `_app/data` ni `assets/uploads` : ils contiennent vos modifications faites dans l'admin et vos photos.

## Pour un développeur : structure du code

| Dossier / fichier | Rôle |
|---|---|
| `public/` | Le site généré, prêt à mettre en ligne. |
| `src/pages/`, `src/partials/` | Les gabarits des pages. `{{c:tel}}` etc. deviennent des valeurs lues dans `site.json`. |
| `src/app/` | `site.php` (fonctions communes) et `data/site.json` (contenu par défaut). |
| `src/admin/` | L'espace admin. |
| `assets/` | Images, vidéo, polices, CSS (intégré dans chaque page au build), JS. |
| `static/` | `contact.php` et `.htaccess`. |
| `build.py` | Régénère `public/` : `python3 build.py` |

## Cookies / RGPD

Le site public ne dépose **aucun cookie** (seul l'espace admin utilise un cookie de session, strictement nécessaire) : polices hébergées localement, pas de statistiques Google, vidéo hébergée sur le site, plan Google Maps chargé seulement au clic. Pas besoin de bandeau cookies.

## Référencement local (SEO) et IA (GEO) : à faire en dehors du site

Le site est optimisé (titres, pages Meuse et Nancy, données structurées, FAQ, `llms.txt`, robots IA autorisés). Pour apparaître sur « carrelage Meuse », il faut aussi :

1. **Mettre le nouveau site en ligne** sur islekter-carrelage.com (les adresses des pages sont conservées).
2. **Google Search Console** (search.google.com/search-console) : valider le domaine, envoyer `https://www.islekter-carrelage.com/sitemap.xml`, demander l'indexation de l'accueil et de `/carrelage-meuse/`.
3. **Fiche Google Business Profile** (business.google.com) — le plus important pour la recherche locale :
   - revendiquer / vérifier la fiche, nom **ISLEKTER Carrelage** ;
   - catégorie principale « Magasin de carrelage », secondaires « Carreleur », « Magasin de salles de bain » ;
   - adresse, téléphone et horaires **identiques au site** ;
   - zone desservie : Meuse, Meurthe-et-Moselle ;
   - lien vers le site, 20 à 30 photos (showroom, chantiers), une publication par mois ;
   - **demander un avis Google à chaque client satisfait** et répondre à tous les avis.
4. **Mêmes nom, adresse, téléphone partout** : Pages Jaunes, Bing Places, Apple Business Connect, Facebook, Houzz, annuaires d'artisans (Obat, Habitatpresto…).
5. **Situation administrative** : la fiche INSEE (SIRET 494 856 107 00029) indique « fermé depuis le 30/04/2024 ». Si l'entreprise a changé de structure, mettre à jour le SIRET partout (mentions légales via l'admin, Google, annuaires) pour que Google ne la considère pas comme fermée.
6. **Liens locaux** : partenaires (fabricants, architectes, agences immobilières), presse locale (L'Est Républicain), associations, mairie.
