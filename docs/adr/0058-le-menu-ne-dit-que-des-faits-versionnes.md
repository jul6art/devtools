# ADR-0058 — Le sommaire ne dit que des faits versionnés

- **Statut** : Accepted — 2026-11-30 (décidé par jul6art : « Retirer la ligne », une fois sa question « est-ce
  que ta recommandation tient + compte de la situation de ces deux repos ou de ce qui serait le mieux pour un
  devtools solide? » répondue : ce qui est le mieux pour un DevTools solide) · Livré le 2026-11-30 (v3.12.0)
- **Décideurs** : jul6art
- **Specs** : § 4.7 (menu)
- **Remplace** : le § « Menu » de l'ADR-0011 (« À vérifier » liste les workflows avec un brief en attente),
  et la ligne `$pending` du tableau de l'ADR-0049 § 2 ; le reste des deux ADR tient
- **Dépend de** : ADR-0011 (rédaction par Claude), ADR-0043 (rendu du menu), ADR-0049 (sommaire après apply)

## Contexte

`workflows.md` est versionné. Sa section « To check » liste, entre autres, les workflows « waiting for
Claude » : ceux dont un brief de page attend dans `.devtools/pending/`, un dossier **ignoré** par git
(ADR-0004). Le fichier commité dépend donc de la machine et de l'option qui l'ont écrit :

- `workflows:inspect --no-ai` n'écrit aucun brief et rend un sommaire **sans** ces lignes. Le hook
  `post-checkout` (ADR-0017) lance justement `--no-ai` à chaque changement de branche : il réécrit le
  sommaire, et la copie de travail devient sale sans que personne n'ait rien changé.
- Un clone neuf n'a pas de `pending/` : le sommaire commité ne correspond pas à son état.
- Le 2026-11-29, le worktree temporaire d'un script de publication s'est arrêté sur un conflit né de cette
  réécriture.

Mesure du 2026-11-30 sur les onze consommateurs : un sommaire commité porte 291 lignes « waiting for
Claude » pour un projet où aucune page n'est rédigée par Claude. Les autres n'en portent aucune, parce que
leur dernière écriture est venue d'un `--no-ai`.

Alternative écartée : *déduire l'attente de l'index versionné* (une page encore `no-ai`, dans un projet
où Claude rédige déjà). Il faudrait deviner si un projet fait rédiger ses pages, et la devinette se trompe
sur un projet mixte : un consommateur fait rédiger les 30 pages d'une pile et garde les 195 autres
factuelles. La règle les aurait toutes listées.

L'ADR-0049 avait écarté de retirer « À vérifier » du sommaire, parce que c'est le garde-fou qui rend
visible ce qui manque. Cette ADR ne le retire pas : elle n'en ôte que la ligne qui ne vient pas d'un fait
versionné, et montre la file des rédactions là où elle vit.

## Décision

### 1. « To check » ne liste que des faits versionnés

Restent : `stale` et `orphaned` (index), les appels orphelins (`links.xml`, ADR-0038), les scénarios à
revoir (index des scénarios, ADR-0020). La raison « waiting for Claude » disparaît. `MenuRenderer::render`
perd son argument `$pendingRedaction`, et `MenuRefresher` ne lit plus `pending/`.

Le sommaire écrit par `workflows:inspect`, par `--no-ai`, par `workflows:apply` ou sur un clone neuf est
le même octet pour octet, à état versionné égal.

### 2. La file des rédactions se montre là où elle vit

- `workflows:inspect` dit déjà combien de briefs il écrit pour Claude (ADR-0042).
- `workflows:apply` ajoute à sa ligne de bilan le nombre de briefs qui attendent encore.
- Le hook `SessionStart` (ADR-0019) ajoute une ligne quand `pending/` en porte, par sorte (pages,
  découvertes, connaissances…) : Claude sait en ouvrant la session ce qui l'attend.

## Budget d'exécution

Un `glob` de `pending/*.brief.xml` dans `apply` et dans le hook `SessionStart` ; un de moins dans le rendu
du sommaire. Aucune analyse, aucun processus.

## Hors périmètre

- Le contenu des pages : une page factuelle le dit elle-même.
- Le serveur MCP : `list_workflows` lit l'index, qui ne change pas.

## Critères d'acceptation

- [x] Le sommaire d'un projet avec des briefs en attente ne porte aucune ligne « waiting for Claude » ;
      `stale`, `orphaned`, les appels orphelins et les scénarios restent
      (`testWhatNeedsAttentionAndWhatIsUncoveredAreListedInOrder`, `testGroupedRoutesAreListedAsControllers`,
      `testAnInspectionWritesAValidBriefPerPageToWrite`).
- [x] `workflows:inspect` puis `workflows:inspect --no-ai` sur le même état : sommaire identique à l'octet
      (`testTheMenuNeverListsWhatWaitsForClaudeAndEveryRunWritesTheSameOne`).
- [x] `workflows:apply` qui accepte un brouillon : bilan avec le nombre de briefs qui restent
      (`testApplySaysHowManyBriefsStillWait`, `testTheSummaryOfAnApplySaysHowManyBriefsStillWait`).
- [x] `SessionStart` avec des briefs en attente : une ligne qui les compte par sorte ; sans brief, aucune
      (`testTheStartOfASessionCountsTheBriefsWaitingForClaudeByKind`).
- [x] README à jour (sommaire, `apply`, hooks).
- [x] `composer qa` vert (1 239 tests, 2 sautés faute de Box) ; jeu `lowest` exercé sur un clone, avec
      l'ADR-0057 (1 240 tests, 3 sautés).

## Conséquences

- Un consommateur dont le sommaire commité porte des lignes « waiting for Claude » les perd à sa prochaine
  inspection : un diff une fois, puis plus jamais de diff venu de la machine.
- L'ADR-0049 garde sa raison d'être : `apply` réécrit le sommaire, qui dit la date et le statut de chaque
  page.
