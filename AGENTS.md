# AGENTS.md — MMIDoliMods

> Point d'entrée pour les agents. La documentation détaillée est dans
> `docs/features.yml` et `docs/technical.md`.

## But

Installer et mettre à jour des modules Dolibarr depuis des dépôts (dolimods.org, dépôts perso) au format
d'index DoliMods (`docs/repository-format.md`) : inventaire des modules installés (git, submodule,
fichiers), rapprochement avec les dépôts, mises à jour, réactivation après mise à jour. Ne dépend
d'aucun autre module MMI (c'est lui qui les installe).

## Commandes

```bash
# lint
for f in $(find . -name '*.php'); do php -l $f; done
# tests (sans Dolibarr)
php test/unit/logic_test.php
```

## Carte du code

- `core/modules/modMMIDoliMods.class.php` — descripteur (version, dépendances,
  droits, menus, hooks, triggers, SQL).
- `class/` — classes métier, actions et hooks.
- `admin/` — pages de configuration.
- `test/` — suites et fixtures.
- `docs/features.yml` — source de vérité des fonctionnalités.
- `docs/technical.md` — doc technique.

## Versions supportées

- Cœur Dolibarr : `>= 16.0` (note `lastactivationversion` du cœur depuis la 15) ; PHP >= 7.4 : pas de syntaxe PHP 8.
- Branche de release : à compléter.
- `dev` : version en cours + compatibilité `develop`.

## Guardrails

- Jamais de test ni d'écriture sur une base de production.
- Mails, synchro PrestaShop, PSP et cron désactivés par défaut en test.
- Aucun secret dans le dépôt ; les constantes sensibles sont chiffrées (`dolcrypt:`).
- Ne pas modifier un module tiers sans accord.

## Où changer quoi

| Besoin | Fichier / zone |
|---|---|
| Ajouter une fonctionnalité | descripteur + classe + `docs/features.yml` + test |
| Changer la configuration | `admin/setup.php` + `features.yml` (`config`) |
| Ajouter un hook | descripteur + classe d'actions + test |
| Ajouter une table/colonne | `sql/` + migration + `features.yml` (`data`) |
| Documenter | `features.yml`, puis régénérer avec MMI DevTools |
