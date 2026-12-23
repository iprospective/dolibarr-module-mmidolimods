# Changelog

## [Non publié]

### Modifié
- La page des modules installés ne liste plus les modules proposés par les dépôts : un lien mène à l'onglet « Rechercher un module ».

### Ajouté
- Recherche : licence de chaque module (« licence inconnue » sinon) et filtre « licence libre » / « licence inconnue ».
- Modules activés sans code (dossier vide : submodule non récupéré ; dossier absent : module retiré sans être désactivé), dont les menus mènent à des pages inexistantes : listés sous les modules installés, avec « Installer » quand un dépôt le propose, et « Désactiver » (constantes, menus, widgets et droits retirés comme par le cœur ; données gardées).
- Recherche : popularité (étoiles et forks du dépôt d'origine, avis des membres) et note de qualité du catalogue (sur 100, lien vers la fiche) ; tri « les plus populaires » et « les mieux notés », filtre de qualité minimale ; la pertinence départage par la qualité puis les étoiles.
- À l'activation, le dépôt dolimods.org (https://dolimods.org/repo/index.json) est déclaré quand aucun dépôt ne l'est encore.
- Onglet « DoliMods » sur la page des modules de Dolibarr (admin/modules.php), pour les administrateurs, vers la recherche de modules : le cœur n'offrant pas de hook pour ces onglets, un petit script le copie d'un onglet existant (chargé seulement quand le module est activé). Version 0.2.0 : à réactiver pour qu'il apparaisse.
- Recherche : nombre de modules par page (10 à 200), gardé dans la configuration du module ; éditeur choisi dans une liste (ceux des dépôts) ; colonnes Éditeur et Domaines, chacun un lien qui filtre ; bouton « Relire les dépôts ».
- Lien vers la page de configuration de chaque module activé (construit comme sur la page des modules de Dolibarr), dans la liste des modules installés et dans la recherche.
- Versions de Dolibarr compatibles affichées (« Dolibarr 16 – 24 », celles de la version proposée, sinon du module ; celles que déclare le module installé) ; une version incompatible n'est jamais installée : ni bouton, ni plan possible si une dépendance l'est, et l'installateur la refuse.
- Onglet « Rechercher un module » : recherche multicritère (mots-clés, domaine, éditeur, dépôt, compatibilité avec ce Dolibarr, versions stables seulement ; tri par pertinence, nom ou éditeur) et installation facilitée en cascade — le plan (dépendances à installer d'abord, modules du cœur requis, introuvables, conflits) est montré avant toute action ; la case « Activer ensuite » active le module avec ses dépendances.
- Format d'index : champs `depends` et `conflicts` (noms, ou `{name, core}`), `domains`, `category`.
- Recherche par mots-clés parmi les modules proposés par les dépôts (nom, libellé, description, éditeur, fonctionnalités ; tous les mots, sans accents ni casse) et pagination par 50 ; chaque module montre ses premières fonctionnalités et un lien vers sa fiche.
- Format d'index : champ `features` (ce que fait le module).
- Une mise à jour disponible montre la version visée (« 1.0 → 1.2.0 », ou « 1.0 → 1.0 (5dadcf4) » quand un canal avance sans changer de numéro), et le bouton la nomme (« Mettre à jour vers … »).
- Mise à jour forcée d'un module suivi en git malgré des modifications locales : case « Forcer » de la confirmation ; les modifications sont mises de côté dans un `git stash` nommé et daté, jamais perdues.
- `build-index.php --alias=ALIAS=URL` traduit les remotes écrits avec un alias ssh (`gitlab-mmi:chemin`) en URL https.
- `build-index.php --git-remote=NOM` : un dépôt décrit d'après un remote public (GitHub…) tel qu'il est — URL https, branche par défaut en canal « dev », étiquettes en versions.
- Outil de construction d'un dépôt perso (`scripts/build-index.php`) : index et zips depuis des dossiers de modules git, une version par étiquette et un canal « dev ».
- Dépôts de modules : URL d'un index au format DoliMods, clé chiffrée envoyée au seul hôte de l'index, lecture et cache.
- Inventaire des modules installés hors du cœur : version, git (dépôt, submodule, worktree : branche, étiquette, remote) ou simples fichiers, rapprochement avec les dépôts par numéro, dépôt git ou nom.
- Version suivie par module (stable, canal, version fixe) et version compatible disponible ; version annoncée par url_last_version sur demande.
- Modules à réactiver (version activée différente de la version installée) et réactivation comme le rechargement du cœur.
- Installation et mise à jour par archive zip : empreinte sha256 obligatoire, extraction refusant tout chemin sortant et tout lien symbolique, contrôle du descripteur (classe, numéro), version remplacée mise de côté et retour arrière possible.
- Installation et mise à jour par git : un module déjà suivi en git l'est toujours (fetch, checkout de l'étiquette ou avance rapide de la branche), jamais par-dessus des modifications locales ; clé du dépôt transmise à git pour son seul hôte ; dossier d'un autre propriétaire accepté pour cette seule commande.

### Corrigé
- Exemples de la documentation et des tests rendus neutres (modules fictifs).
- Recherche : plus aucun résultat dès qu'un mot était saisi — le choix vide des listes (domaine, dépôt) valait « -1 » et filtrait tout.
- Un module installé par archive sur un canal voit les nouvelles versions de ce canal : le commit installé est retenu et comparé à celui du canal.
- Un module s'installe dans un dossier vide déjà présent (submodule non initialisé, par exemple), par archive comme par git.
- Un module qui suit « stable » alors que son dépôt ne publie qu'un canal l'indique (« suivre le canal dev ») au lieu de « aucune version compatible ».
- Mise à jour par git d'un module dont le remote « origin » n'est utilisable que par son développeur (alias ssh, clé personnelle) : la source est l'URL git que donne le dépôt de modules ; un remote injoignable par le serveur web est expliqué. `build-index.php --git-local` publie le dossier du module pour les instances de la même machine.
- Un submodule qui garde son propre dossier `.git` (non absorbé) est reconnu comme submodule : le dépôt parent le déclare dans son `.gitmodules`.
- Un module installé suit le dépôt d'où il vient et sa ligne de versions par défaut (le canal « dev » quand le dépôt n'a pas de version stable), au lieu de « stable ».
- Après un retour arrière, la version notée est celle remise en place.
