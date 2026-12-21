# Documentation technique — MMIDoliMods

> Version du module : 0.1.0 — compatibilité Dolibarr : >= 16.0, PHP >= 7.4.

## 1. Vue d'ensemble

Installer et mettre à jour des modules Dolibarr depuis des **dépôts** : dolimods.org, un dépôt perso, tout
serveur qui publie un index au format DoliMods (`docs/repository-format.md`). Le module repère les modules
installés hors du cœur, la façon dont ils sont installés (dépôt git, submodule, simples fichiers), les
rapproche des dépôts, dit ce qui peut être mis à jour et quels modules sont à réactiver après une mise à
jour. Aucune dépendance à d'autres modules MMI : c'est lui qui les installe.

État : lots 1 et 2 (lecture, réactivation, installation et mise à jour par zip ou git, retour arrière). Reste le lot 3, côté dolimods.org (clés, index généré).

## 2. Carte fonctionnalité → code

| ID | Fonctionnalité | Entrypoints | Données | Config | Tests |
|---|---|---|---|---|---|
| mmidolimods.repositories | Dépôts, index, cache | `admin/setup.php`, `DoliModsRepository` | `llx_mmidolimods_repository` | `MMIDOLIMODS_CACHE_HOURS`, `MMIDOLIMODS_ALLOW_LOCAL_URL` | `test/unit/logic_test.php` (lecture d'index) |
| mmidolimods.inventory | Inventaire, rapprochement | `modules.php`, `DoliModsInventory::installed()`, `DoliModsLogic::gitInfo()`, `::match()` | — | — | idem (git sur disque, rapprochement) |
| mmidolimods.updates | Version suivie et proposée | `modules.php`, `DoliModsInventory::overview()`, `DoliModsLogic::target()` | `llx_mmidolimods_tracking` | — | idem (choix de version, compatibilité) |
| mmidolimods.install | Installer, mettre à jour, revenir en arrière | `modules.php`, `DoliModsInstaller` | `llx_mmidolimods_tracking` (version installée), `<documents>/mmidolimods/backup/` | — | `test/unit/installer_test.php` |
| mmidolimods.reactivation | À réactiver, réactiver | `modules.php`, `DoliModsInventory::reactivate()` | note de `MAIN_MODULE_<NAME>` (cœur) | — | idem (lecture de la note) |

`class/dolimodslogic.class.php` ne dépend pas de Dolibarr : c'est ce que testent les tests unitaires.

## 3. Modèle de données

- `llx_mmidolimods_repository` : libellé, URL de l'index, clé (chiffrée par `dolEncrypt`), actif, position,
  dernière lecture (date, statut, erreur, nombre de modules).
- `llx_mmidolimods_tracking` : par module, le dépôt suivi, la version suivie (`stable`, `channel:<nom>`,
  `ref:<ref>`), la méthode (`auto`, `zip`, `git`) et, au lot 2, ce qui a été installé.
- Cache des index : `<documents>/mmidolimods/cache/repository-<id>.json`.
- Aucune table du cœur modifiée. La version de la dernière activation est celle que Dolibarr (>= 15)
  écrit lui-même dans la note de la constante `MAIN_MODULE_<NAME>` (`lastactivationversion`).

## 4. Hooks et triggers

Aucun. L'onglet de la page des modules du cœur (`admin/modules.php`), que le cœur ne laisse pas compléter (`modules_prepare_head()` n'appelle pas `complete_head_from_modules()`), est ajouté par `js/admintab.js.php` (déclaré dans `module_parts['js']`) : il copie un onglet existant, pour les seuls administrateurs.

## 5. Configuration

| Constante | Type | Défaut | Rôle |
|---|---|---|---|
| `MMIDOLIMODS_CACHE_HOURS` | entier | 6 | Durée de conservation d'un index lu. |
| `MMIDOLIMODS_ALLOW_LOCAL_URL` | 0/1 | 0 | Autorise un dépôt sur le réseau local (tests) ; sinon seules les adresses publiques sont lues. |

## 6. Permissions et menus

Administrateurs seulement. Menu : Accueil › Configuration › « Modules : dépôts et mises à jour »
(`/mmidolimods/modules.php`), onglets « Modules installés » et « Dépôts ».

## 7. Sécurité

- La clé d'un dépôt n'est envoyée qu'à l'hôte de son index ; avec une clé, les redirections ne sont pas
  suivies (elles emporteraient la clé ailleurs).
- `url_last_version` n'est interrogée que sur demande (« Interroger les URL de version ») : une requête
  vers le site de chaque éditeur.
- Les descripteurs des modules sont lus comme le fait la page des modules du cœur (inclusion de la
  classe) ; aucun autre code de module n'est exécuté.
- Zip installé seulement avec une empreinte sha256 vérifiée ; extraction entrée par entrée, refusant les
  chemins absolus ou sortants (« .. ») et les liens symboliques ; le descripteur doit être celui du module
  attendu (classe, numéro) ; 100 Mo au plus.
- Version remplacée déplacée dans `<documents>/mmidolimods/backup/`, remise en place si l'installation
  échoue ; un bouton y revient plus tard.
- Git lancé sans shell (`proc_open` avec tableau d'arguments), `GIT_TERMINAL_PROMPT=0` ; `git status`
  doit être propre avant toute mise à jour ; `safe.directory` limité au dossier du module, pour la
  commande seulement ; la clé du dépôt passe en `http.extraHeader` uniquement vers l'hôte de l'index.
- Un submodule mis à jour déplace le pointeur du dépôt parent : à committer côté parent.

## 8. Tests

```bash
php test/unit/logic_test.php                       # sans Dolibarr
php test/unit/installer_test.php /chemin/htdocs     # extraction et contrôles des archives
```
Index de test : `test/fixtures/index.json` (un dépôt local, avec `MMIDOLIMODS_ALLOW_LOCAL_URL=1`).
