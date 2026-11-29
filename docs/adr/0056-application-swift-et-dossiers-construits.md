# ADR-0056 — Une application Swift est une stack, et chaque langage écarte ce qu'il construit

- **Statut** : Accepted — 2026-11-29 (décidé par jul6art, pendant la passe DevTools sur une application de l'écosystème : « il est
  important que cette passe devtools bénéficie aussi à devtools ») · Livré le 2026-11-29
- **Décideurs** : jul6art
- **Specs** : § 4.3 (détection de stack), § 7.1 (monorepo)
- **Dépend de** : ADR-0005 (détection de stack), ADR-0013 (voie Claude pour les stacks sans adaptateur),
  ADR-0041 (bibliothèque de connaissances)

## Contexte

Le 2026-11-29, le porteur demande qu'une application de l'écosystème soit documentée par DevTools, et que
cette passe enrichisse DevTools (« connaissances, etc. »). C'est un monorepo sans manifeste à la racine : un
moteur en Rust (`engine/`, un espace de travail Cargo), un laboratoire en Python (`lab/`, uv) et une
application macOS en Swift (`app/`, compilée par un script `swiftc`, sans Xcode ni SwiftPM). Sur un clone,
le 2026-11-29 :

```
 Root     Language   Framework   Adapter   Knowledge   Sources
 engine   rust       —           claude    rust        .
 lab      python     —           claude    python      .
```

Deux manques :

- **`app/` n'apparaît pas.** Aucun détecteur ne connaît Swift : ni `Package.swift`, ni un projet Xcode, ni
  une application assemblée par un script. Ses écrans ne seraient jamais documentés.
- **Les dossiers que le langage construit ne sont pas écartés.** Les exclusions par défaut sont celles de
  PHP et de Node (`build`, `dist`, `node_modules`, `var`, `vendor`). Une stack Rust garde `target/` (des Go
  de compilation dans cette application), une stack Python `.venv/`, `__pycache__/` et les caches de ses outils, une
  stack Swift `.build/` et `DerivedData/`. La voie Claude (ADR-0013) les lirait, ou un humain devrait les
  ajouter à `<paths>` dans chaque projet.

Alternatives écartées :

- *Épingler `app/` dans `stack.xml`* : `locked` corrige un élément d'une stack détectée, il n'en crée pas
  (ADR-0050).
- *Écarter `target`, `.venv`… pour toutes les stacks, dans `Config::DEFAULT_EXCLUDES`* : un dossier
  `target/` d'une application PHP peut être du code. L'exclusion appartient au langage qui produit le
  dossier.

## Décision

### 1. Une application Swift est une stack

Un `SwiftDetector` reconnaît, dans cet ordre, sans lister d'autre dossier que celui qu'il examine :

- **`Package.swift`** : langage `swift`, gestionnaire `swiftpm`, nom du paquet lu dans `name: "…"` ;
- **un projet Xcode** (`*.xcodeproj` ou `*.xcworkspace`) : langage `swift`, gestionnaire `xcode` ;
- **une application assemblée par un script** : un `Info.plist` et un dossier `Sources/`, sans les
  précédents — langage `swift`, gestionnaire `none`.

Sa version vient de `// swift-tools-version:` de `Package.swift` (majeure), sinon reste vide (voir l'écart
signalé aux critères). Son framework reste vide, son adaptateur `claude` (ADR-0013), sa clé de connaissance `swift`. Ses sources sont `Sources/`
quand il existe, `.` sinon ; ses tests `Tests/` quand il existe.

### 2. Chaque langage écarte ce qu'il construit

Les exclusions d'une stack ajoutent à celles du projet les dossiers que son langage produit :

| Langage | Ajouté |
|---|---|
| rust | `target` |
| python | `.venv`, `__pycache__`, `.pytest_cache`, `.mypy_cache`, `.ruff_cache` |
| swift | `.build`, `DerivedData` |

Le reste ne change pas : `Config::DEFAULT_EXCLUDES` et `<paths>` s'appliquent à toutes les stacks, et un
élément épinglé l'emporte.

### 3. Rust, Python et Swift ont leur fiche

Les fiches `rust`, `python` et `swift` naissent de cette passe par la voie de l'ADR-0041 : brief de
connaissance, recherche dans la documentation officielle, brouillon validé par `workflows:apply`, déposé
dans `resources/knowledge/`. Elles décrivent le langage sans framework (binaires et sous-commandes, paquets
et scripts, applications et écrans) ; un framework (Axum, Django, SwiftUI seul…) aura la sienne.

## Hors périmètre

- Un adaptateur natif Rust, Python ou Swift : la voie Claude documente ces stacks.
- La détection au-delà des sous-dossiers immédiats (règle d'ADR-0005 inchangée).

## Critères d'acceptation

- [x] Une fixture `swift-script-app` (`Info.plist`, `Sources/`, `Tests/`, un script de build) détecte une
      stack `swift`, gestionnaire `none`, sources `Sources`, tests `Tests`, adaptateur `claude`, clé `swift`.
- [x] `Package.swift` donne `swiftpm` et son nom ; un `*.xcodeproj` donne `xcode` (tests). ⚠️ Écart avec le
      § 1, signalé au décideur le 2026-11-29 : la version d'outils n'est pas gardée. Le modèle n'accepte une
      version que pour un framework (`StackProfile` : « A version is the version of a framework »), et Swift
      n'en a pas ici ; l'intention — reconnaître le paquet — est tenue.
- [x] Un dossier qui n'a qu'un `Info.plist`, ou qu'un `Sources/`, n'est pas une stack (tests).
- [x] Une stack Rust écarte `target`, une stack Python ses dossiers du § 2, une stack Swift les siens ; une
      stack PHP ou Node ne change pas (tests, et les `stack.xml` attendus des fixtures existantes inchangés).
- [x] Sur un clone de cette application : `app` apparaît (`swift`, `none`), `engine` écarte `target`, `lab` écarte
      `.venv` et `__pycache__`.
- [x] Les fiches `rust`, `python` et `swift` sont dans `resources/knowledge/`, validées par
      `workflows:apply` sur le clone de cette application (3 brouillons appliqués, aucun refusé), chacune avec ses
      sources ; `KnowledgeTest` les compte parmi les fiches livrées.
- [x] README à jour (manifestes lus, exclusions par langage, fiches livrées).
- [x] `composer qa` vert (1 220 tests) ; jeu `lowest` exercé dans une copie (1 218 tests).

## Conséquences

- Une application macOS ou iOS rangée à côté d'un moteur ou d'une API est documentée comme eux, par la voie
  Claude.
- Un projet Rust, Python ou Swift déjà inspecté voit ses exclusions grandir à sa prochaine détection : ses
  workflows ne changent pas, à moins que la voie Claude ait lu un dossier construit.
