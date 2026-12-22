# ADR-0060 — Les outils du serveur MCP, offerts aussi à Symfony AI Mate

- **Statut** : Accepted — 2026-12-22 (décidé par jul6art : « ajoute les ponts Mate de DevTools et de crud-bundle ») ·
  Livré le 2026-12-22 (v3.14.0)
- **Décideurs** : jul6art
- **Dépend de** : ADR-0018 (serveur MCP)

## Contexte

`symfony/ai-mate` est l'assistant officiel de Symfony : un agent, quel qu'il soit, lance `vendor/bin/mate`. Il trouve seul
les outils des paquets installés, par la clé `extra.ai-mate` de leur `composer.json`. DevTools répond déjà à ces questions,
mais seulement à Claude Code, et seulement si `mcp/sdk` est installé.

## Décision

- `src/Bridge/Mate/WorkflowTools` expose les cinq outils du serveur MCP, en lecture seule, par la même classe
  `ProjectQueries` : mêmes réponses, mêmes refus. Noms préfixés `devtools-`, en `kebab-case`, la convention de Mate.
- `symfony/ai-mate` reste en `suggest`. Rien d'autre dans DevTools ne nomme cette classe : sans Mate, elle n'est jamais
  chargée. Le phar l'exclut déjà, comme tout `src/Bridge/`.
- Pas de `mcp/sdk` requis sur cette voie.

## Critères d'acceptation

- [x] Mate, le vrai, découvre les cinq outils et en appelle un dans un projet inspecté
- [x] Un test compare les réponses de Mate à celles de `ProjectQueries`
- [x] Un projet jamais inspecté reçoit la commande à lancer
