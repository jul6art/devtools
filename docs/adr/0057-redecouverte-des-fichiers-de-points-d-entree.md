# ADR-0057 — Un fichier de points d'entrée qui change est redemandé à Claude

- **Statut** : Accepted — 2026-11-30 (décidé par jul6art, à la question « on ne peut les corriger ? » sur les
  limites de DevTools relevées pendant une passe sur une application de l'écosystème : « Les deux ») · Livré le
  2026-11-30 (v3.12.0)
- **Décideurs** : jul6art
- **Specs** : § 4.6.2 étape 4 (découverte limitée)
- **Remplace** : le § « Scans suivants — découverte limitée » de l'ADR-0013 et son critère « modification
  d'un fichier déjà couvert → aucun brief `discovery` », pour les seuls fichiers qui déclarent un point
  d'entrée ; le reste de l'ADR-0013 tient
- **Dépend de** : ADR-0013 (voie Claude), ADR-0010 (fraîcheur : le hash tranche)

## Contexte

Sur la voie Claude (ADR-0013), DevTools ne redemande une découverte que pour un fichier **nouveau**. Un
point d'entrée ajouté dans un fichier déjà connu reste invisible : aucun workflow ne naît, aucune page.

Mesure, le 2026-11-29, sur une application de l'écosystème (un moteur Rust, 45 workflows découverts) : un
lot ajoute une méthode au répartiteur de son service, un fichier qui déclare déjà les autres méthodes. L'inspection réécrit les pages des workflows qui passent par ce fichier et ne demande aucune
découverte. La nouvelle méthode n'a eu de description que dans la page d'une méthode voisine, écrite à la
main dans le brouillon de cette page.

Alternatives écartées :

- *Une option `--rediscover` à la main* : la limite tient à ce que personne ne sait qu'il faut la lancer.
  L'outil sait qu'un fichier a bougé ; c'est à lui de le dire.
- *Redemander tout fichier connu qui change* : les services, les vues et les tests changent à chaque lot ;
  une découverte par lot sur des dizaines de fichiers coûterait plus que les pages elles-mêmes, pour des
  fichiers qui ne déclarent rien.
- *Garder les empreintes dans `discovery/<stack>.xml`* : ce fichier est le modèle intermédiaire
  (`inspection-model.xsd`), partagé avec les adaptateurs natifs et les briefs de page. Une empreinte n'y a
  pas sa place.

## Décision

### 1. Ce que Claude a vu est versionné

`.devtools/discovery/<stack>.seen.xml` (versionné, à côté de la découverte, schéma
`discovery-seen.xsd`) garde le `sha256` de chaque **fichier qui déclare un point d'entrée** de la
découverte (`main` ou satellite), tel que Claude l'a lu au dernier brouillon appliqué qui le regardait :

```xml
<discovery-seen xmlns="https://github.com/jul6art/devtools/schema/discovery-seen/1" schema-version="1" stack="engine">
  <file path="engine/src/service.rs" sha256="…"/>
</discovery-seen>
```

`workflows:apply` l'écrit à chaque découverte acceptée :

- une découverte **complète** : chaque fichier de points d'entrée du résultat ;
- une découverte **limitée** : les empreintes déjà notées, plus les fichiers du brief qui déclarent un
  point d'entrée, hachés au moment de l'application.

Un fichier qui ne déclare plus de point d'entrée en sort.

### 2. Un fichier de points d'entrée qui bouge rejoint la découverte limitée

`ClaudeDrivenAdapter` hache les fichiers de points d'entrée de la découverte. Un fichier dont l'empreinte
diffère de celle notée, ou qui n'en a pas, rejoint la découverte limitée, à côté des fichiers nouveaux. Le
brief le marque d'un `<changed>` (élément facultatif de `discovery-brief.xsd`, schéma inchangé en version 1).

La demande **tient tant qu'un brouillon ne l'a pas traitée** : elle se recalcule à chaque inspection,
d'après le disque et les empreintes versionnées, comme un brief de page tient tant que sa page reste celle
de DevTools.

### 3. Le prompt `discovery/2`

Il remplace `discovery/1`, et ajoute une seule consigne. Un fichier `changed` déclare déjà des points
d'entrée que la découverte connaît (`.devtools/discovery/<stack>.xml`). Claude ajoute ceux qu'elle ne
connaît pas, et peut écrire un brouillon sans workflow (`<workflows/>`) quand rien n'est nouveau. Le
brouillon garde ses règles : il ajoute des workflows ou rattache des fichiers, il n'en retire aucun.

### 4. Le rattrapage

Une découverte écrite avant cette version n'a pas d'empreintes. À la première inspection, tous ses fichiers
de points d'entrée sont donc redemandés, une fois, dans une seule découverte limitée par stack. C'est le
rattrapage de ce qui a pu passer inaperçu.

### 5. Le changement d'adaptateur

`--switch-adapter` (ADR-0013) retire `<stack>.seen.xml` avec la découverte qu'il remplace.

## Budget d'exécution

- Un `sha256` par fichier de points d'entrée et par inspection, sur la seule voie Claude : 21 fichiers
  pour les trois stacks de l'application mesurée.
- **Zéro** brief quand aucun fichier de points d'entrée n'a bougé, **un** brief limité par stack sinon, quel
  que soit le nombre de fichiers.
- Aucun parsing d'un langage non PHP : le hash dit qu'un fichier a bougé, Claude dit ce qu'il déclare.

## Hors périmètre

- Un point d'entrée **retiré** d'un fichier qui existe encore : son workflow reste. Le brouillon d'une
  découverte limitée n'en retire aucun (ADR-0013).
- Un fichier rattaché à un workflow sans déclarer de point d'entrée (un service, une vue) : il n'est pas
  surveillé. Un point d'entrée qui y naîtrait attend la découverte d'un fichier qui en déclare.
- Les adaptateurs natifs : ils relisent le code à chaque inspection.

## Critères d'acceptation

- [x] Après une découverte appliquée, `<stack>.seen.xml` note chaque fichier de points d'entrée et son
      `sha256` ; un autre fichier rattaché n'y est pas
      (`testAnAppliedDiscoveryKeepsTheFingerprintOfEachFileThatDeclaresAnEntryPoint`).
- [x] Un fichier de points d'entrée modifié → brief limité à ce fichier, marqué `changed` ; un service
      modifié → aucun brief, le critère de l'ADR-0013 tient pour lui
      (`testAChangedEntryPointFileIsAskedAboutAgainUntilADraftAnswers`,
      `testANewFileAsksForALimitedDiscoveryAndAChangedCoveredFileDoesNot`).
- [x] Le brief tient d'une inspection à l'autre tant qu'aucun brouillon n'est appliqué ; un brouillon vide
      (`<workflows/>`) l'éteint, et la découverte ne perd aucun workflow (même test).
- [x] Un brouillon qui ajoute le point d'entrée nouveau donne son workflow et sa page (même test).
- [x] Une découverte sans `<stack>.seen.xml` → un brief limité à tous ses fichiers de points d'entrée,
      marqués `changed` (`testADiscoveryWithoutFingerprintsAsksOnceAboutEveryEntryPointFile`).
- [x] `--switch-adapter` retire `<stack>.seen.xml` (`testTheSwitchIsListedThenMadeOnlyWhenAsked`).
- [x] Le prompt `discovery/2` est livré, `discovery/1` retiré ; README à jour (section « Projects without a
      native adapter », arborescence de `.devtools/`).
- [x] `composer qa` vert (1 242 tests, 2 sautés faute de Box) ; jeu `lowest` exercé sur un clone, le diff
      appliqué (1 240 tests, 3 sautés).
- [x] Sur l'application qui a montré la limite, dans un clone : le rattrapage pose trois briefs limités
      (21 fichiers de points d'entrée), les commandes du laboratoire et les écrans de l'application sont
      complets (deux brouillons vides), le répartiteur du moteur porte une méthode que la découverte ne
      connaissait pas. Son brouillon appliqué, l'inspection suivante crée son workflow et sa page (78 workflows
      au lieu de 77), et plus aucun brief de découverte n'attend.

## Conséquences

- Un lot qui touche un fichier de points d'entrée d'une stack de la voie Claude demande une découverte
  limitée en plus de ses pages. C'est le prix d'une carte qui ne rate plus un point d'entrée.
- Les projets de la voie Claude reçoivent, à la première inspection de cette version, le rattrapage du § 4.
- `.devtools/discovery/` porte un fichier de plus par stack, versionné.
