# MMI DoliMods

Installer et mettre à jour les modules Dolibarr depuis des **dépôts de modules** : dolimods.org, un dépôt
perso, ou tout serveur qui publie un index au format DoliMods.

- **Dépôts** : une URL d'index (et une clé si le dépôt en demande une, gardée chiffrée). Un simple fichier
  JSON sur un serveur web suffit pour un dépôt perso : voir [le format](docs/repository-format.md).
- **Modules installés** : chaque module hors du cœur, sa version, s'il est un dépôt git, un submodule ou de
  simples fichiers, son dépôt, la version qu'il suit (stable, un canal comme « dev », une version fixe) et
  celle qui est disponible.
- **À réactiver** : Dolibarr note la version d'un module quand on l'active ; quand le code a changé de
  version depuis, le module est signalé et un bouton le réactive (tables, menus, droits) sans perdre sa
  configuration.
- **Faire son dépôt** : `scripts/build-index.php` produit l'index et les zips d'un dépôt à partir de dossiers
  de modules git (une version par étiquette, un canal « dev »), à publier sur n'importe quel serveur web.
- **url_last_version** : pour les modules qui ne sont dans aucun dépôt, la version annoncée par leur éditeur.

- **Rechercher et installer** (onglet « Rechercher un module ») : mots-clés, domaine, éditeur, dépôt,
  compatibilité ; un clic installe le module et, d'abord, les modules dont il dépend (plan montré avant),
  puis peut l'activer avec ses dépendances.
- **Installer, mettre à jour, revenir en arrière** : par archive zip (empreinte vérifiée, ancienne version
  mise de côté) ou par git quand le module est déjà un dépôt git ou que la version n'existe qu'en git ; un
  module modifié localement n'est jamais écrasé.

Compatibilité : Dolibarr 16 et suivants, PHP 7.4 et suivants. Licence GPL v3 ou ultérieure.
