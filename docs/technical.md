# Documentation technique — MMIDoliMods

> Version du module : 0.1.0 — compatibilité Dolibarr : >= 16.0, PHP >= 7.4.

## 1. Vue d'ensemble

Installer et mettre à jour des modules Dolibarr depuis des **dépôts** : dolimods.org, un dépôt perso, tout
serveur qui publie un index au format DoliMods (`docs/repository-format.md`). Le module repère les modules
installés hors du cœur, la façon dont ils sont installés (dépôt git, submodule, simples fichiers), les
rapproche des dépôts, dit ce qui peut être mis à jour et quels modules sont à réactiver après une mise à
jour. Aucune dépendance à d'autres modules MMI : c'est lui qui les installe.

État : lot 1 (lecture, réactivation). L'installation et la mise à jour (zip, git) viennent au lot 2.

## 2. Carte fonctionnalité → code

| ID | Fonctionnalité | Entrypoints | Données | Config | Tests |
|---|---|---|---|---|---|
| mmidolimods.repositories | Dépôts, index, cache | `admin/setup.php`, `DoliModsRepository` | `llx_mmidolimods_repository` | `MMIDOLIMODS_CACHE_HOURS`, `MMIDOLIMODS_ALLOW_LOCAL_URL` | `test/unit/logic_test.php` (lecture d'index) |
| mmidolimods.inventory | Inventaire, rapprochement | `modules.php`, `DoliModsInventory::installed()`, `DoliModsLogic::gitInfo()`, `::match()` | — | — | idem (git sur disque, rapprochement) |
| mmidolimods.updates | Version suivie et proposée | `modules.php`, `DoliModsInventory::overview()`, `DoliModsLogic::target()` | `llx_mmidolimods_tracking` | — | idem (choix de version, compatibilité) |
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

Aucun.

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
- Lot 2 : zip installé seulement avec une empreinte sha256 vérifiée, extraction sans chemin sortant,
  sauvegarde de la version remplacée.

## 8. Tests

```bash
php test/unit/logic_test.php
```
Index de test : `test/fixtures/index.json` (un dépôt local, avec `MMIDOLIMODS_ALLOW_LOCAL_URL=1`).
