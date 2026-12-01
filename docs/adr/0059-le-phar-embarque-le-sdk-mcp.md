# ADR-0059 — Le phar embarque le SDK MCP, et chaque release s'inscrit au registre officiel

- **Statut** : Accepted — 2026-12-01 (décidé par jul6art : « Le phar embarque le SDK », parmi trois choix — le phar
  et l'image, l'image seule, ou renoncer au registre) · Livré le 2026-12-01 (v3.13.0)
- **Décideurs** : jul6art
- **Specs** : § 3 (serveur MCP), § 12 question 5 (distribution)
- **Remplace** : dans l'ADR-0034 § « Phar », la ligne « Commandes qui exigent un paquet optionnel (MCP, Panther) :
  absentes du phar », **pour MCP seulement** ; Panther reste absent du phar. Le reste des ADR-0018 et 0034 tient : une
  installation par Composer garde le SDK en `suggest`.
- **Dépend de** : ADR-0018 (serveur MCP), ADR-0034 (phar et image)

## Contexte

Le registre officiel du Model Context Protocol (`registry.modelcontextprotocol.io`) est la source que reprennent les
annuaires (PulseMCP n'accepte plus de proposition directe : il lit le registre). Il n'accepte que des paquets npm, PyPI,
NuGet, Cargo, MCPB ou des images OCI, chacun avec une preuve de propriété. Pour un serveur PHP, seule l'image convient :
`ghcr.io/jul6art/devtools`, que l'image prouve sienne par l'étiquette `io.modelcontextprotocol.server.name`.

Or l'image exécute le phar de la release (ADR-0034), et le phar n'emporte pas `mcp/sdk`. Inscrite telle quelle, la
fiche annoncerait un serveur que l'image ne sait pas lancer : `mcp:serve` y répond par la ligne `composer require`.

Le même trou existe sans le registre : qui installe DevTools par le phar ou l'image, précisément pour éviter Composer, ne
peut pas servir sa documentation à Claude Code.

Alternatives écartées :
- *L'image seule embarque le SDK* — l'image cesserait d'exécuter exactement le phar de la release : une construction de
  plus à maintenir, et le phar garderait son trou.
- *`mcp/sdk` en `require`* — le motif de l'ADR-0018 tient toujours pour Composer : un projet n'a pas à tirer une
  quinzaine de dépendances pour un serveur qu'il n'utilise peut-être pas.
- *Renoncer au registre* — DevTools resterait absent de la source que lisent les annuaires.

## Décision

### 1. Le phar embarque le SDK MCP

La construction du phar déplace `mcp/sdk` de `require-dev` à `require`, à la même contrainte, avant `composer install
--no-dev`. `composer.json` reste la seule source de la contrainte (`^0.9`) ; le dépôt, lui, ne change pas : une
installation par Composer ne voit le SDK qu'en `suggest`.

Le phar charge ses classes par son propre autoloader et ne lit jamais le `vendor/` du projet qu'il analyse : aucun
conflit possible avec la version du SDK qu'un projet installe de son côté.

`mcp:serve` existe donc dans le phar et dans l'image ; `scenarios:run` en reste absent.

### 2. L'image déclare son nom au registre

`LABEL io.modelcontextprotocol.server.name="io.github.jul6art/devtools"` dans le `Dockerfile`. Lancée avec le projet
monté, l'image sert le projet sur stdio : `docker run -i --rm -v "$PWD:/project" ghcr.io/jul6art/devtools:3 mcp:serve`
(le répertoire de travail de l'image est `/project`).

### 3. Chaque release publie sa fiche

`server.json` à la racine du dépôt décrit le serveur : nom `io.github.jul6art/devtools`, paquet `oci`
`ghcr.io/jul6art/devtools:<version>`, le projet monté en argument d'exécution, `mcp:serve` en argument du paquet.

Le workflow de release, après l'image, publie cette fiche avec `mcp-publisher`, authentifié par l'OIDC de GitHub Actions
(aucun secret ni code à saisir). L'outil est épinglé à une version et sa signature Sigstore vérifiée avant usage. Le job
refuse un `server.json` dont la version ou l'image ne sont pas celles du tag : comme le badge du README, `server.json`
change dans le commit de release.

## Budget d'exécution

Le phar grossit du SDK et de ses dépendances (`opis/json-schema`, `phpdocumentor/reflection-docblock`, PSR…) : il reste
sous les 20 Mo et l'image sous les 250 Mo de l'ADR-0034. Aucune commande autre que `mcp:serve` ne charge une classe du SDK.

## Hors périmètre

- Panther dans le phar : il exige Chrome et ChromeDriver, que ni le phar ni l'image ne fournissent.
- Un serveur distant (transport HTTP) : le serveur reste local et en lecture seule (ADR-0018).
- `claude:install --mcp` pour l'image : il écrit toujours l'entrée Composer ou globale ; l'entrée Docker est donnée par
  le README.

## Critères d'acceptation

- [x] Le phar construit depuis le dépôt liste `mcp:serve` et répond à `initialize` sur stdio (`testThePharServesMcp`) ;
      il inspecte toujours un projet comme Composer et reste sous les 20 Mo.
- [x] L'image porte l'étiquette `io.modelcontextprotocol.server.name` et répond à `initialize`
      (`testTheImageServesMcpUnderItsNameInTheRegistry`) ; 230 Mo mesurés le 2026-12-01, sous les 250 Mo.
- [x] Le dépôt ne change pas pour Composer : `mcp/sdk` reste en `require-dev` et `suggest`.
- [x] `server.json` est valide pour le schéma du registre (vérifié le 2026-12-01 contre
      `schemas/2025-12-11/server.schema.json`, puis accepté par le registre) ; le job `registry` compare sa version et son
      image au tag avant de publier (garde jouée sur la v3.13.0).
- [x] README à jour : phar, image, serveur MCP.
- [x] La v3.13.0 est construite par le workflow de release (run 46707874769 : phar de 3,3 Mo, image, fiche) et
      publiée sur `registry.modelcontextprotocol.io` : `io.github.jul6art/devtools` 3.13.0, `active`, la plus récente.
- [x] `composer qa` vert, Box compris (1 244 tests, aucun sauté).
