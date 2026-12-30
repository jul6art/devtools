## II. PROJECT-SPECIFIC CONTEXT (DO NOT GENERALIZE)

> Ce fichier contient les règles et contraintes qui s'appliquent **EXCLUSIVEMENT** à **ce dépôt**.
> Elles ne doivent **JAMAIS** être généralisées à d'autres projets.

---

## Identité du projet

### Nom
**DevTools** — sans suffixe « bundle », même si la distribution Symfony en est techniquement un.
Paquet `jul6art/devtools`, namespace `Jul6Art\DevTools`, dépôt <https://github.com/jul6art/devtools>.

### Ce que c'est
Un outil qui donne à un projet un dossier **`.devtools/`** versionné, analogue à `.git`, dans lequel
Claude Code maintient une **cartographie exacte des workflows** du projet — puis, dans les phases
suivantes, la mémoire structurée des retours humains, promus en règles et en assertions mécaniques
qu'une gate fait respecter.

### Ce que porte CE dépôt
- un **cœur PHP autonome** (`bin/devtools`, Symfony Console), qui analyse un projet **dans n'importe
  quel langage** ;
- un **bundle wrapper** (`src/Bridge/Symfony/DevToolsBundle`), installé en `require-dev` dans un
  projet Symfony, qui enregistre les mêmes commandes dans `bin/console` sous le préfixe `devtools:`.

### Type technique
PHP 8.5, Symfony Console `^7.4 || ^8.0`, PHPUnit 13, PHPStan niveau max sans baseline, Rector,
PHP-CS-Fixer. Licence **MIT**. Aucun Docker, aucune base de données, aucun front.

### D'où vient le squelette
⚠️ **`symfony-bundle-generator`** (`../../symfony-bundle-generator`), brique `console` :

```shell
./bin/new-bundle devtools --with=console --namespace='Jul6Art\DevTools' --dir=…
```

⚠️ **Cinq écarts au gabarit, voulus, à ne jamais « corriger » vers le gabarit** :
**(1)** layout **`src/` + `tests/` + `bin/`** et non plat à la racine — imposé par
`docs/specs.md` §6 : le cœur est un outil autonome, le bundle n'en est qu'un sous-dossier ;
**(2)** le bundle vit dans **`src/Bridge/Symfony/`** et `symfony/http-kernel`, `config`,
`dependency-injection`, `yaml` sont en **`require-dev` + `suggest`**, jamais en `require` — un
projet Node qui installe DevTools ne doit pas tirer le kernel Symfony ;
**(3)** **pas de `symfony/flex`**, ni dans `require-dev` ni dans la CI (donc pas de
`SYMFONY_REQUIRE`) : ses recipes écrivent `src/Kernel.php` dans le namespace du cœur ;
**(4)** l'alias de configuration est **`devtools`**, pas `dev_tools` que Symfony déduirait de
`DevToolsBundle` : `getContainerExtension()` et `getAlias()` sont surchargés, et `ContainerTest` est
le test qui passe au rouge si on les retire (vérifié par mutation le 2026-09-16) ;
**(5)** pas de brique `symfony/lock` que la brique `console` ajoute : aucune commande planifiée.

⚠️ **Un défaut du générateur découvert ici se reporte dans le générateur**, pas seulement ici.

### Documents de référence — à relire à CHAQUE prompt
- `docs/specs.md` — ce que l'outil est, module par module, et la feuille de route (**français**,
  version brouillon 0.2 « à valider »). Il nomme le paquet `jul6art/devtools` et le générateur
  `jul6art/symfony-skeleton-generator`, comme le dépôt. ⚠️ Si les specs et le dépôt divergent un jour
  sur un nom, le dépôt fait foi : ne rien renommer d'après les specs sans décision explicite.
- `docs/adr/` — les décisions et les lots du MVP ; **un lot ne démarre pas sans son ADR `Accepted`**
  (ADR-0000). `docs/adr/README.md` donne l'ordre, le graphe de dépendances et les écarts assumés
  avec les specs. ⚠️ Quand une ADR acceptée contredit `docs/specs.md`, **l'ADR fait foi**.
- `README.md` — ce qu'un utilisateur fait de l'outil (anglais)
- `.github/CONTRIBUTING.md` — les règles maison qu'une pull request se voit refuser (anglais)

### Langues du code et de la documentation — règle absolue
- **Code, identifiants, commentaires, docblocs : ANGLAIS**, de bout en bout. DevTools est un paquet
  **publié**, comme les bundles `jul6art/*` : ce que d'autres dépôts installent ne se commente pas
  dans la langue de celui qui l'a écrit.
- **README, fichiers `.github/`, messages de commit : ANGLAIS.**
- **`docs/specs.md`, ce fichier, `claude_learning.md`, les futurs ADR : FRANÇAIS.**
- ⚠️ **Exception héritée** : quelques commentaires de configuration repris tels quels du générateur
  sont en français (`phpstan.dist.neon`). Ils restent ; ce qu'on écrit **maintenant** est en anglais.
- ⚠️ Les **pages générées dans `.devtools/`** d'un projet analysé suivent la langue configurée pour ce
  projet — c'est une donnée produite, pas du code de ce dépôt.

---

## Ce qui s'applique de `claude_core.md`, et ce qui ne s'applique pas

`claude_core.md` décrit des **applications** Symfony. DevTools n'en est pas une.

| § core | Ici |
|---|---|
| 1 — alignement sur l'existant | **s'applique**, et l'existant inclut les bundles `jul6art/*` et le générateur |
| 2 — code en anglais | **s'applique** (voir « Langues ») |
| 3, 4 — traductions | **ne s'applique pas** : sortie console et fichiers générés, aucune chaîne traduite |
| 5 — contrôleurs fins | **transposé** : les **commandes** sont fines, la logique vit dans `Stack/`, `Inspection/`, `Rendering/`, `Tracking/` |
| 6 — règles PHPStan | **niveau max sans baseline** ; les règles Doctrine/contrôleurs n'ont pas d'objet |
| 7 — PHP idiomatique | **s'applique** |
| 8 — entités | **ne s'applique pas** : aucune base de données |
| 9 — wrappers internes | **s'applique** |
| 10 — paramètres | **transposé** : la configuration de l'outil vit dans `.devtools/config.xml`, lue par les deux modes |
| 11 — Docker | **ne s'applique pas** : tout tourne sur l'hôte (`composer`, `bin/devtools`) |
| 12, 13 — sécurité HTTP, surfaces publiques | **ne s'applique pas** tel quel ; la surface réelle est dans `.github/SECURITY.md` |
| 14 — performance N+1 | **transposé** : une commande `git` pour tous les workflows, jamais une par workflow (specs §4.6.2) |
| 15, 16, 17 | **s'appliquent** |

---

## ⚠️ TOP LINE N°1 — LE CŒUR NE DÉPEND PAS DE SYMFONY HTTP-KERNEL

Toute la logique vit dans le cœur, testable sans Symfony. **Rien hors de `src/Bridge/Symfony/` ne
référence `Symfony\Component\HttpKernel`, `DependencyInjection` ou `Config`.** Le bridge enregistre
les commandes du cœur — rien d'autre. L'adaptateur Symfony interroge la **console du projet analysé**
dans les deux modes (ADR-0007, écart avec le § 3.2 des specs).

⚠️ **Le piège** : une commande écrite d'abord comme service du bundle marche dans `bin/console` et
**n'existe pas** dans `bin/devtools`, sans erreur. Toute commande s'enregistre d'abord dans
`src/Console/Application.php`.

⚠️ Dépendances du `require` limitées à ce que liste `docs/specs.md` §6 : `symfony/console`,
`symfony/filesystem`, `symfony/process`, `nikic/php-parser`, `ext-dom`/`ext-libxml`. **Chacune
n'entre qu'avec le module qui s'en sert**, pas par anticipation.

---

## ⚠️ TOP LINE N°2 — INDÉPENDANCE DU LANGAGE ET FAITS NON INVENTÉS

- Tout ce qui suppose que le projet analysé est en PHP vit dans un **adaptateur de stack**, jamais
  dans le pipeline.
- Adaptateur natif et voie pilotée par Claude produisent **le même modèle intermédiaire**, validé par
  schéma.
- **Aucun chemin de fichier, route ou méthode inventé** : toute donnée factuelle d'une page ou d'un
  XML vient du modèle. Claude apporte descriptions, schémas Mermaid et points d'attention.
- **Tout XML écrit est validé par son XSD**, à l'écriture et à la lecture.
- **Identifiants de workflow stables et lisibles** (`route.order.create`), jamais séquentiels. Changer
  leur dérivation est un **changement cassant** même avec une suite verte.

---

## ⚠️ TOP LINE N°3 — IDEMPOTENCE ET FRAÎCHEUR

Deux exécutions consécutives sans changement ⇒ **zéro fichier modifié** hors `.devtools/reports/`.
**Le hash tranche, git accélère** (ADR-0010) : git désigne les candidats, le `sha256` décide, et
aucune décision « inchangé » ne se prend sur la foi de git seul. Un faux « inchangé » est plus grave
qu'une réécriture inutile : la gate de la phase 1 se construit dessus.

Cible de couverture : > 90 % sur le cœur, **100 % sur `Freshness/` et `Tracking/`**, mutation
(Infection) sur ces deux dossiers.

---

## ⚠️ TOP LINE N°4 — LES DEUX JEUX DE DÉPENDANCES

La CI teste `highest` (Symfony 8.x) **et** `lowest` (Symfony 7.4.0). Un test vert localement ne dit
rien du jeu `lowest`. Avant de se déclarer prêt sur un changement qui touche une API Symfony :

```shell
# dans une copie hors du dépôt
composer update --prefer-lowest --prefer-stable && vendor/bin/phpunit
```

Cela a payé dès le premier commit (voir `claude_learning.md`, 2026-09-16).

---

## ⚠️ TOP LINE N°5 — TOUTE PASSE FINIT PAR LA SITUATION EXACTE

Le dernier paragraphe de toute réponse qui a produit du travail répond, séparément :

1. **Dans quelle ADR sommes-nous ?** Son numéro et son titre.
2. **Est-elle terminée ?** Oui ou non — jamais « presque » ; ses critères d'acceptation cochés un à un.
3. **Sinon, que reste-t-il ?** La liste des critères non cochés, pas un résumé.
4. **`composer qa` est-il vert, et le jeu `lowest` a-t-il été exercé ?**

---

## Structure

```
bin/devtools                    entrée standalone ; autoload du dépôt ou du projet hôte
src/
├── Console/Application.php     toutes les commandes s'y enregistrent
└── Bridge/Symfony/             DevToolsBundle, extension, configuration, services.yaml
tests/
├── Console/                    application + binaire en processus séparé
├── Bridge/Symfony/             arbre de configuration, boot du conteneur
└── Fixtures/TestKernel.php     kernel réel pour le bridge
docs/specs.md · docs/claude/
```

Les dossiers `Stack/`, `Inspection/{Model,Adapter,Graph,Freshness}/`, `Rendering/`, `Tracking/`,
`Ai/`, `Mcp/` et `resources/{knowledge,prompts,schemas,templates}/` (specs §6) **se créent avec le
module qui les remplit** — pas de dossier vide ni de `.gitkeep`.

Paquets seulement suggérés, et où ils ont le droit d'être nommés (tests d'architecture) : le SDK MCP dans
`src/Mcp/` (ADR-0018) ; Panther et php-webdriver dans `src/Scenario/{Action,Runner}/`, la commande
`scenarios:run` et `src/Bridge/Symfony/Test/` (ADR-0021). Leur disponibilité se lit sans charger leurs
classes (`InstalledVersions`) : charger le client de Panther tire BrowserKit à chaque commande.

⚠️ Les futurs **projets-fixtures** (`tests/Fixtures/projects/`) sont de vrais mini-projets dans leur
propre langage : exclus de PHP-CS-Fixer (déjà fait), à exclure de PHPStan et Rector dès le premier.

⚠️ Un répertoire ajouté à la racine s'ajoute dans **`.php-cs-fixer.dist.php`, `phpstan.dist.neon`
et `rector.php`**, qui listent leurs chemins explicitement.

---

## Commandes

```shell
composer install
composer qa                 # cs-check + rector-check + phpstan + phpunit — la gate
composer cs && composer rector
bin/devtools list
```

Tout tourne sur l'hôte. `composer.lock` n'est pas commité : la CI résout toujours la dernière version
des outils de qualité, et une dérive Rector/PHP-CS-Fixer peut casser la CI sans commit (c'est arrivé
sur `admin-bundle` et `core-bundle` le 2026-09-14).

⚠️ **`composer cs`, jamais `php-cs-fixer fix <chemin>`** : un chemin passé en argument remplace le
périmètre de `.php-cs-fixer.dist.php`, exclusions comprises — `fix tests` a réécrit des fixtures le
2026-10-20.

### Tests navigateur (groupe `browser`, ADR-0021 à 0023)

- **ChromeDriver** de la version majeure de Chrome, dans `drivers/` (ignoré par git) : Chrome for Testing,
  ou `vendor/bin/bdi detect drivers`. En CI, celui du runner (`CHROMEWEBDRIVER`). Sans lui, ces tests sont
  ignorés en le disant (`tests/Support/Browser.php`).
- **Site de fixture** `tests/Fixtures/browser/` servi par `php -S` avec son `router.php` : une page par
  besoin d'action ; jQuery 3.7.1 et Select2 4.0.13 y sont embarqués (`vendor/`, sous licence MIT).
- **symfony-minimal servi** : son `vendor/` n'est installé qu'en local (`composer install` dans la
  fixture) ; les tests qui le servent posent sur une **copie** les deux fichiers de
  `tests/Fixtures/runtime/symfony-minimal/` (préfixe des composants live, hacheur et hiérarchie de rôles).
  La fixture d'analyse ne se modifie pas pour cela : ses fichiers sont hachés dans tous les instantanés.
- ⚠️ Un test ne supprime **que ce qu'il a créé, par son chemin exact** — jamais `dirname()` d'un chemin
  calculé : un test l'a fait le 2026-10-20 et a tenté de vider le répertoire temporaire du système.
- **La page de revue** (ADR-0028) se teste trois fois : `ReviewAppTest` en processus (jeton, fichiers servis,
  écritures limitées, arborescence comparée), `ReviewServerTest` sur le vrai `php -S` et son routeur,
  `ReviewBrowserTest` dans Chrome (page capturée jamais exécutée, sélecteurs, du clic à la règle proposée).
  Ce dernier n'a besoin que de ChromeDriver : il ne sert pas symfony-minimal, il sert une exécution
  enregistrée (`RecordsARun`).

---

## Conventions

- `declare(strict_types=1);` partout ; classes `final` par défaut ; injection par constructeur.
- **Exceptions à `final`** : les classes du bridge héritées du générateur (`DevToolsBundle`,
  `DevToolsExtension`, `Configuration`), et toute **couture** qu'un consommateur doit doubler
  (client Claude, fournisseur git) — la raison s'écrit dans le docbloc.
- Tests : `#[CoversClass]` ou `#[CoversNothing]` explicite ; assertions `self::`.
- Un test qui touche git **crée son propre dépôt temporaire** — jamais ce dépôt.
- Un test de non-régression est **vérifié par mutation** : correctif retiré → rouge, remis → vert.
- Ordre d'écriture : **le test**, puis **le code**, puis **la section du README** qui dit comment
  s'en servir — pas qu'elle existe.
- Commits en anglais, Conventional Commits. **Claude ne commite pas** sans demande explicite.
- ⚠️ **Aucune connexion depuis `src/`, même vers `127.0.0.1`** (ADR-0002, gardé par
  `ClaudeInstallTest::testNoClassOfTheCoreOpensANetworkConnection`) : un serveur que DevTools lance se
  juge prêt à sa propre annonce — la ligne « Development Server … started » de `php -S` —, jamais en
  sondant son port. Un test, lui, peut sonder.
- **Ce que la phase 2 écrit dans `.devtools/`** : `feedback/`, `rules/`, `assertions/` et `journal/` sont
  versionnés (des données du projet) ; `stats/` ne l'est pas (un compteur qui bouge à chaque édition) et
  rejoint `IGNORED`. La gate ne juge jamais `gate/`, `runs/`, `pending/`, `reports/`, `stats/` ni
  `journal/` — le journal, écrit par le hook `Stop`, ouvrirait sinon la tâche suivante.

- **Phases 3 et 4 (ADR-0030 à 0040)** : paquets `Inspection/Adapter/{Laravel,Angular,Express,JavaScript}/`,
  `Inspection/Node/` (le pont Node : un processus, le TypeScript du projet), `Rendering/Site/`, `Release/`,
  `Ai/Api/`, `Tracking/Rename/`, `Glossary/`, `Link/`, `Ask/`. Les classes qui ouvrent une connexion sont
  **nommées par décision** et seules autorisées : `Ai/Api/AnthropicClient.php` (ADR-0035) et
  `Release/GitHubReleases.php` (ADR-0034) — la liste `CONNECTING` du test d'ADR-0002.
- ⚠️ **L'API Claude est coupée par défaut** (`<ai enabled="true"/>` absent : `ai:run` et `ask` refusent),
  à la demande expresse de l'utilisateur (« peur des tokens »). La clé ne se lit que dans
  `ANTHROPIC_API_KEY`. **Aucun test, aucune vérification ne lance une vraie session** : fausse API servie
  (`tests/Fixtures/anthropic/router.php`) ou client doublé (`tests/Ask/AnsweringClient.php`).
- **Fixtures JavaScript** (`angular-minimal`, `ionic-tabs`, `express-api`, `express-api-ts`,
  `monorepo-link/mobile`) : seuls `package.json` et `package-lock.json` sont versionnés ; `node_modules/` est
  installé au premier test par `tests/Support/NodeDependencies.php` (`npm ci`, réseau une fois) et ignoré
  (`/tests/Fixtures/projects/*/node_modules/` et `*/*/node_modules/`).
- **Ce que les phases 3 et 4 écrivent dans `.devtools/`** : `glossary.xml` et `graph/links.xml` sont
  versionnés ; `search.idx` ne l'est pas (un cache, reconstruit par toute question) : il rejoint
  `IGNORED_FILES`, la gate ne le juge pas, et toute comparaison d'arborescence l'écarte.
- `tests/EndToEnd/DistributionTest` (phar, image Docker) ne tourne que si `DEVTOOLS_BOX` désigne un
  `box.phar` : sinon ignoré, en le disant.
- **v3.4.0 publiée le 2026-10-21** (Packagist, release GitHub avec phar et attestation, image ghcr.io, site
  sur GitHub Pages). Le générateur de squelettes (ADR-0040) exige `^3.4` : une fonction dont il dépend se
  publie ici **avant** d'être exigée là-bas.
- **v3.5.0 étiquetée le 2026-11-09** (ADR-0051, pour la migration pilote de devinthecode) : Packagist la voit dès
  la poussée de l'étiquette ; sa release GitHub (phar, attestation, image) se construit au prochain passage mensuel,
  les Actions étant coupées.
- **v3.11.0 étiquetée le 2026-11-29** (ADR-0056 : une application Swift est une stack, chaque langage écarte ce qu'il
  construit, les fiches Rust, Python et Swift ; l'index lu avec les types du projet ; Swift compté comme du code), pour
  la passe DevTools d'un monorepo Rust, Python et Swift. Sa release GitHub (phar, attestation, image) se construit au
  prochain passage mensuel.
- **v3.11.1 étiquetée le 2026-11-29** : les hooks git retombent sur `devtools` du `PATH` sans `vendor/`, et le terme
  d'un écran du glossaire est son composant, pas une phrase.
- **v3.11.2 étiquetée le 2026-11-29** : `post-checkout` ne suit qu'une branche qui bouge (rien sur un clone ou un
  worktree neuf, qui salissait le worktree temporaire du script de publication, ni sur un fichier extrait), et le nom
  qu'un dossier a donné au projet reste celui du fichier de pile dans un autre dossier.
- **v3.11.3 étiquetée le 2026-11-29** : un bloc de hook réinstallé garde ses `$1`, `$2`, `$3` (le `preg_replace` de la
  3.11.2 les vidait : un `post-checkout` réinstallé ne tournait plus). ⚠️ Un texte inséré par une expression régulière
  passe par un callback, jamais par une chaîne de remplacement.
- **v3.12.0 étiquetée le 2026-11-30** (ADR-0057 : un fichier de points d'entrée qui change est redemandé à Claude, ses
  empreintes dans `discovery/<stack>.seen.xml` ; ADR-0058 : le sommaire ne dit que des faits versionnés, la file des
  briefs comptée par `apply` et au début d'une session), après une passe DevTools sur un monorepo de la voie Claude.
- **v3.13.0 étiquetée le 2026-12-01** (ADR-0059 : le phar, et donc l'image, embarquent le SDK MCP ; l'image porte son nom
  au registre officiel MCP, `io.github.jul6art/devtools`, où chaque release publie `server.json`). Non portée aux
  consommateurs, sur décision de jul6art : elle ne change rien à une installation par Composer.
- **v3.13.1 étiquetée le 2026-12-04** : `workflows:check` ne compte plus une version de paquet qu'à la règle de la
  fraîcheur, sa majeure (amendement de l'ADR-0046) — une version mineure laissait la gate rouge jusqu'à un `--force`.
  Portée à chaque consommateur.
- **v3.13.2 étiquetée le 2026-12-05** : les huit champs décidés d'un workflow sont les plus riches de TOUS les fichiers qu'il
  lit — la lecture ne s'arrête plus à cinquante points avant le classement (une ligne ajoutée à une entité de cegeta
  retirait des décisions d'une autre entité). Portée à chaque consommateur ; release GitHub construite le jour même.
- **v3.13.3 étiquetée le 2026-12-17** : un verdict dont une remarque tient sur plusieurs lignes, ou rendu dans un bloc de
  code Markdown, se lit (deux verdicts « approved » de devinthedocs avaient été lus « inconclusive ») ; la raison d'un
  refus s'écrit sur une ligne, que `outcome.xml` relise. Portée à chaque consommateur.
- **v3.13.4 étiquetée le 2026-12-17**, sans changement de code : l'historique a été réécrit le même jour (identités de
  commit, textes des specs), et Packagist ne déplace jamais un tag déjà publié — les versions jusqu'à 3.13.3 y gardent
  leurs anciens hash. Un tag neuf sur le nouvel historique ramène les consommateurs dessus.
- **v3.13.5 étiquetée le 2026-12-19** : ce qu'un pas clique est amené au milieu de la fenêtre (une barre fixée en bas
  prenait le clic), et une attente relit ce que la page a reconstruit, connexion comprise (`Elements::again()`,
  `Elements::left()`) — les 148 scénarios de devinthedocs (ADR-0037 de ce projet) en dépendaient. Portée à chaque
  consommateur.
- **v3.14.0 étiquetée le 2026-12-22** : les cinq outils du serveur MCP offerts à Symfony AI Mate (ADR-0060), et DevTools
  s'installe de nouveau dans un projet du squelette Symfony courant (il refusait ceux qui remplacent `polyfill-php83`).
- **v3.15.0 étiquetée le 2026-12-30** : `mcp/sdk` ^0.10 (ADR-0018, précision) — `mcp:serve` avait disparu des projets
  qui tenaient déjà la 0.10 par doctrine-mcp.
- ⚠️ **Une release change `server.json` avec le badge du README**, dans le même commit : sa `version` et l'étiquette de
  l'image de `packages[0].identifier` sont celles du tag. Le job `registry` du workflow de release refuse sinon, après
  avoir poussé l'image.
- ⚠️ **`TODO.md` est indexé vide en permanence** : jamais de `git commit` sans avoir vérifié
  `git diff --cached --name-only` — il embarquerait ce fichier (arrivé deux fois le 2026-10-21, dont une
  poussée, réparée par `cc410df`). Le retirer le temps du commit : `git rm --cached -f TODO.md`, puis
  `git update-index --add --cacheinfo 100644,e69de29bb2d1d6434b8b29ae775ad8c2e48c5391,TODO.md`.

---

## Definition of done

`composer qa` vert · jeu `lowest` exercé quand une API Symfony est touchée · aucune dépendance au
kernel hors `src/Bridge/Symfony/` · idempotence testée pour toute commande qui écrit · XSD à jour
pour tout XML modifié · README mis à jour pour toute commande, option ou format généré ·
`claude_learning.md` complété si une erreur a été corrigée.

---

### Management Rules for This Section

- Add a rule here only when it is:
    - specific to this codebase
    - tied to an architectural or historical decision
    - an intentional and accepted exception
- If a rule later becomes stable and sufficiently generic → **propose** promoting it to
  `claude_core.md`

## ⚠️ CI GitHub — COUPÉE, jouée UNE FOIS PAR MOIS

Les GitHub Actions de ce dépôt sont **coupées** en dehors d'un passage mensuel (règle commune aux
seize dépôts qui ont une CI, décidée par jul6art le 2026-10-01). Dépôt **public** : ses minutes ne
sont pas décomptées du quota — la coupure suit la règle commune, pas une contrainte de facturation.

- ⚠️ **Une poussée ne déclenche RIEN.** Entre deux passages, le badge et le dernier « ✓ » de GitHub
  datent du dernier passage, pas du code poussé : la porte locale reste la seule.
- **Le passage**, dans cet ordre :
  1. `gh api -X PUT repos/jul6art/devtools/actions/permissions -F enabled=true`
  2. `gh workflow run ci.yml -R jul6art/devtools`, puis `gh run watch -R jul6art/devtools`
  3. rouge → corriger et pousser (la poussée relance d'elle-même tant que les Actions sont
     actives), jusqu'au vert
  4. `gh api -X PUT repos/jul6art/devtools/actions/permissions -F enabled=false` — **toujours**, même
     sur un rouge qu'on n'a pas su réparer : on le signale, on ne laisse pas tourner.
- La date du dernier passage vit dans `~/.claude/CLAUDE.md`, registre unique des seize dépôts qui
  ont une CI. Passé un mois, le rappeler à l'utilisateur.

---

## Sous-agents

⚠️ **Ne jamais lancer de sous-agent ; tout faire dans la session principale.**
