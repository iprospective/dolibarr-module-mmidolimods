# Format d'un dépôt de modules (index DoliMods, version 1)

Un **dépôt** est une URL HTTPS qui renvoie un **index JSON**. L'index liste des modules
Dolibarr, avec leurs métadonnées et leurs **sources** : des archives zip versionnées et/ou
un dépôt git. Un dépôt peut être :

- un simple fichier statique (`index.json` posé sur un serveur web, une page GitLab, un
  dépôt git servi en HTTPS) — c'est le cas d'un dépôt perso ;
- une URL générée par un service (dolimods.org), qui peut exiger une clé.

## Construire un dépôt perso

`scripts/build-index.php` fabrique un dépôt à partir de dossiers de modules suivis en git : une version
par étiquette (`v1.2.0`, `1.2`…, les N plus récentes), un canal `dev` sur la branche courante, un zip par
version (`git archive`, sous un dossier au nom du module) avec son empreinte. Le dossier produit se publie
tel quel sur un serveur web ; son `index.json` est l'URL du dépôt.

```bash
php scripts/build-index.php --out=/var/www/repo --base-url=https://repo.example.org --name="Mes modules" \
    [--tags=5] [--git-url] ~/modules/monmodule1 ~/modules/monmodule2
```

- `--git-remote=github` décrit ce remote tel qu'il est (récupéré d'abord) : son URL https (une URL
  `git@hôte:chemin` est convertie), sa branche par défaut comme canal `dev`, ses étiquettes comme
  versions. C'est ce que trouvera une instance qui s'y servira — pour des dépôts publics.
- `--git-url` ajoute l'URL `https` du remote `origin` ; une URL ssh n'est pas publiée.
- `--git-local` publie le dossier du module, pour des instances de la même machine.
- `--alias=gitlab-mmi=https://gitlab.example.org/` traduit un remote écrit avec un alias ssh.

Un module sans étiquette n'est proposé que sur son canal `dev`.

## Accès

- `GET <url de l'index>` ; réponse `application/json`, encodage UTF-8.
- Si le dépôt est configuré avec une clé : en-tête `Authorization: Bearer <clé>`. La même
  clé est envoyée pour télécharger les archives **du même hôte** que l'index, jamais à un
  autre hôte.
- Le module garde l'index en cache (par défaut 6 h) et ne le relit que sur demande ou à
  expiration.

## Structure

```json
{
  "dolimods": 1,
  "name": "dolimods.org",
  "url": "https://dolimods.org",
  "generated_at": "2026-12-19T10:00:00+00:00",
  "modules": [
    {
      "name": "mytickets",
      "class": "modMyTickets",
      "numero": 437820,
      "label": "My Tickets",
      "description": "Synchronise les tickets Redmine et Dolibarr.",
      "editor": {"name": "iProspective", "url": "https://iprospective.fr"},
      "license": "GPL-3.0-or-later",
      "homepage": "https://dolimods.org/modules/mytickets",
      "features": [{"ref": "g.redmine_sync", "fr": "Synchronisation des tickets Redmine", "en": "Redmine tickets sync"}],
      "dolibarr": {"min": "19.0", "max": "24.99"},
      "php": {"min": "7.4"},
      "git": {"url": "https://github.com/editor/dolibarr-module-mytickets.git"},
      "releases": [
        {
          "version": "1.2.0",
          "date": "2026-12-01",
          "ref": "v1.2.0",
          "zip": {"url": "https://dolimods.org/repo/mytickets/1.2.0.zip", "sha256": "…", "size": 123456},
          "dolibarr": {"min": "19.0", "max": "24.99"},
          "notes": "Corrections…"
        }
      ],
      "channels": {
        "dev": {"ref": "main", "commit": "3f2c1a…", "version": "1.3.0-dev", "zip": {"url": "…", "sha256": "…"}}
      },
      "default_channel": "stable"
    }
  ]
}
```

### Champs d'un module

| Champ | Obligatoire | Sens |
|---|---|---|
| `name` | oui | Nom du module = son dossier dans `custom/` (minuscules), et `MAIN_MODULE_<NAME>`. |
| `class` | non | Classe du descripteur (`modXxx`) ; sert au rapprochement. |
| `numero` | conseillé | Numéro du module ; rapprochement le plus sûr. |
| `label`, `description`, `editor`, `license`, `homepage` | non | Métadonnées affichées (la description en texte simple). |
| `features` | non | Ce que fait le module : une liste de chaînes, ou d'objets `{"ref": "…", "fr": "…", "en": "…"}`. Affichées et cherchées par la recherche par mots-clés. |
| `dolibarr.min` / `dolibarr.max`, `php.min` | non | Compatibilité du module (une version peut la préciser). |
| `git.url` | non | Dépôt git du module (installation et mise à jour par git). |
| `depends`, `conflicts` | non | Modules dont il dépend, avec lesquels il est en conflit : noms, ou `{"name": "…", "core": true}` pour un module du cœur. Une dépendance hors du cœur est cherchée dans les dépôts et installée avant le module. |
| `domains`, `category` | non | Domaines (`{"code": "ventes", "label": "Ventes"}`, le principal d'abord) et catégorie : critères de la recherche. |
| `releases[]` | non | Versions stables, de la plus récente à la plus ancienne ou non triées. |
| `channels` | non | Autres canaux, nommés (`dev`, `beta`…) : une ref git suivie, sa version et son commit. |
| `default_channel` | non | `stable` (défaut) ou le nom d'un canal. |

### Une version (`releases[]` ou un canal)

| Champ | Sens |
|---|---|
| `version` | Version déclarée par le descripteur à cette ref (`$this->version`). |
| `ref` | Étiquette ou branche git (installation par git). |
| `commit` | Commit exact (canal) : sert à savoir si l'installation est à jour. |
| `zip.url`, `zip.sha256`, `zip.size` | Archive : un seul dossier racine `<name>/` ou le contenu du module directement. L'empreinte est **obligatoire** pour installer par zip. |
| `dolibarr`, `php` | Compatibilité propre à cette version. |
| `date`, `notes` | Affichage. |

Un module sans `releases` ni `channels` mais avec `git.url` s'installe par git, sur sa
branche par défaut.

## Côté instance

- **Version suivie par module** : `stable` (la plus haute version compatible de
  `releases`), un canal (`dev`…), ou une ref fixe (étiquette, branche, commit) choisie par
  l'administrateur.
- **Méthode** : zip, ou git si la source suivie est git ou si le module installé est déjà un
  dépôt git ou un submodule (on ne l'écrase pas : fetch + checkout de la ref). La source du fetch est
  `git.url` de l'index quand il y en a une, sinon le remote `origin` du module — souvent inutilisable
  par l'utilisateur du serveur web (alias ssh, clé personnelle).
- **Rapprochement** d'un module installé avec un index : numéro, puis URL git, puis nom.
- **Réactivation** : Dolibarr (≥ 15) note la version de la dernière activation
  (`lastactivationversion` dans la note de `MAIN_MODULE_<NAME>`) ; un module dont la
  version installée en diffère est « à réactiver ».

## Compatibilité de ce format

Le champ `dolimods` donne la version du format. Un champ inconnu est ignoré ; un index d'une
version supérieure à celle que le module comprend est refusé avec un message.

### Popularité et qualité (facultatif)

```json
"popularity": {"stars": 71, "forks": 12, "rating": {"average": 4.3, "count": 5}},
"quality": {"score": 94, "url": "https://dolimods.org/qualite"}
```

`stars` et `forks` : ceux du dépôt d'origine ; `rating` : note moyenne (sur 5) et nombre d'avis ; `quality.score` : note de qualité sur 100. Le module s'en sert pour l'affichage, le tri et le filtre de la recherche.
