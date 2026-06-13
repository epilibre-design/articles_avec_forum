# Spec — Plugin SPIP `articles_avec_forum`

**Date :** 2026-06-13
**Cible :** SPIP 4.4.x (testé sur 4.4.15) · PHP ^8.2
**Préfixe plugin :** `articles_avec_forum`
**Dépôt :** https://github.com/epilibre-design/articles_avec_forum.git

## 1. Objectif

Mettre en évidence, dans l'espace privé de SPIP, les **articles dont le forum
est ouvert**, quel que soit le moyen de modération (a priori, a posteriori,
sur abonnement). Le plugin est **purement additif** : il n'altère aucune
fonctionnalité existante et ne surcharge aucun squelette du core.

Deux apports visibles :

1. Un **onglet « Articles avec forum ouvert »** sur la page `?exec=articles`
   (à côté de « Tous » / « Mes articles »), menant à une page dédiée listant
   uniquement ces articles.
2. Un **marqueur visuel** (icône bulle + infobulle indiquant le mode de
   modération) à côté du titre des articles à forum ouvert, dans **toutes** les
   listes d'articles de l'espace privé (accueil, rubriques, articles, recherche,
   page d'un mot-clé, d'un auteur, etc.).

## 2. Décisions de cadrage (validées)

| Sujet | Décision |
|---|---|
| Définition « forum ouvert » | Valeur **effective ≠ `non`**. Effectif = champ `spip_articles.accepter_forum` s'il est non vide, sinon `meta['forums_publics']`. Mêmes 4 valeurs sur 3 car. : `non`/`pos`/`pri`/`abo` (+ `''`). |
| Périmètre objets | **Articles uniquement** (v1). |
| Intégration | **Sans surcharge** des squelettes core. Page exec dédiée + pipeline `recuperer_fond`. |
| Visibilité | Tout utilisateur autorisé à voir les articles (`#AUTORISER{voir,_articles}`). |
| Marqueur | Icône bulle + **infobulle** = mode de modération. |
| Portée des marqueurs | **Partout** où le fond `prive/objets/liste/articles` est rendu. |

### Sémantique précise de l'ouverture

- `accepter_forum` de l'article non vide → c'est lui qui décide (ouvert si ≠ `non`).
- `accepter_forum` vide → hérite de `meta['forums_publics']` (ouvert si ≠ `non`).
- Ouvert ⟺ valeur effective ∉ {`''`, `non`}.

Sans le plugin `forum` actif, `meta['forums_publics']` est absent et les champs
`accepter_forum` restent vides → rien n'est considéré comme ouvert (dégradation
propre). Le plugin **dépend** donc de `forum` (`<necessite id="forum">`).

## 3. Architecture

Approche **A** : page exec dédiée (squelette seul, exec générique) pour la liste
filtrée + deux interceptions du pipeline `recuperer_fond` (onglet + marqueurs),
toute la sémantique étant concentrée dans des fonctions PHP pures.

```
articles_avec_forum/
├── paquet.xml                         # déclaration, <necessite forum>, pipelines
├── composer.json                      # phpunit ^11, spip/spip-cli, vendor/spip/spip
├── README.md
├── .gitignore
├── articles_avec_forum_pipelines.php  # recuperer_fond (onglet + marqueurs) + header_prive (css)
├── articles_avec_forum_fonctions.php  # filtres squelette (wrappers fins)
├── inc/
│   └── articles_avec_forum.php        # ★ LOGIQUE MÉTIER PURE (testable sans SPIP)
├── prive/
│   ├── squelettes/contenu/
│   │   └── articles_avec_forum.html   # page ?exec=articles_avec_forum
│   └── themes/spip/
│       ├── images/forum-ouvert.svg
│       └── css/articles_avec_forum.css
├── lang/
│   ├── articles_avec_forum_fr.php
│   └── paquet-articles_avec_forum_fr.php
└── tests/
    ├── bootstrap.php
    ├── bootstrap_integration.php
    ├── unit/
    └── integration/
```

### Responsabilités

| Composant | Rôle unique | Dépend de |
|---|---|---|
| `inc/articles_avec_forum.php` | Calcul « ouvert ? », fragment SQL `WHERE`, libellé de modération, injecteurs HTML purs (onglet + marqueurs) | rien (PHP pur ; lit `$GLOBALS['meta']` via paramètre par défaut) |
| `articles_avec_forum_fonctions.php` | Exposer le `WHERE` et le libellé comme filtres squelette | inc/ |
| `articles_avec_forum_pipelines.php` | Brancher l'injection onglet/marqueurs ; charger le CSS | inc/, API SQL SPIP |
| `prive/squelettes/contenu/articles_avec_forum.html` | Page dédiée : autorisation + liste filtrée + onglets | filtre `WHERE`, `INCLURE liste/articles` |

### API de `inc/articles_avec_forum.php`

- `articles_avec_forum_accepter_effectif(?string $champ_article, ?string $config_globale = null): string`
  — valeur effective sur 3 car. (champ si non vide, sinon config globale ; défaut `$GLOBALS['meta']['forums_publics']`).
- `articles_avec_forum_est_ouvert(?string $champ_article, ?string $config_globale = null): bool`
  — `true` ⟺ effectif ∉ {`''`, `non`}.
- `articles_avec_forum_condition_sql(?string $config_globale = null): string`
  — fragment `WHERE` pour la boucle `ARTICLES` :
  - config globale **ouverte** → `accepter_forum != 'non'` (le vide hérite, donc inclus) ;
  - config globale **fermée/absente** → `accepter_forum NOT IN ('', 'non')` (explicites seuls).
- `articles_avec_forum_libelle_moderation(string $effectif): string`
  — clé de langue : `pos`→a posteriori, `pri`→a priori, `abo`→abonnés, `non`→fermé.
- `articles_avec_forum_injecter_onglet(string $html, string $url, string $label): string`
  — ajoute un `<li>` dans le `<ul>` de `onglets_simple` ; idempotent ; no-op si motif absent.
- `articles_avec_forum_injecter_marqueurs(string $html, array $ouverts): string`
  — `$ouverts = [id_article => libellé_modération]` ; insère le marqueur dans la
  cellule titre des seules lignes concernées ; idempotent ; no-op si vide.

## 4. Flux de données

### Flux 1 — Page dédiée `?exec=articles_avec_forum`

`exec/fond.php` (dispatcher générique) rend
`prive/squelettes/contenu/articles_avec_forum.html` :

1. `[(#AUTORISER{voir,_articles}|sinon_interdire_acces)]` — garde d'accès.
2. Barre d'onglets (Tous / Mes articles / **Forum ouvert** exposé).
3. `#SET{where, #VAL|articles_avec_forum_condition_sql}` puis
   `<INCLURE{fond=prive/objets/liste/articles, where=#GET{where}, par=date,
   nb=30, env, ajax}>`.

La liste core fournit pagination, tri, recherche, AJAX. Le `WHERE` est la seule
source de vérité du filtrage.

### Flux 2 — Injection de l'onglet (`recuperer_fond`)

Sur le fond `prive/squelettes/contenu/articles` :
`test_espace_prive()` → vérif `args['fond']` → `articles_avec_forum_injecter_onglet()`
avec `generer_url_ecrire('articles_avec_forum')` et le label traduit. Aucune
requête SQL. Gère `data` string ou `data['texte']`.

### Flux 3 — Injection des marqueurs (`recuperer_fond`)

Sur le fond `prive/objets/liste/articles` :

1. Extraire les `id_article` du HTML rendu (regex sur les lignes).
2. Aucun id → retour inchangé (pas de requête).
3. **Une** requête : `sql_allfetsel('id_article, accepter_forum', 'spip_articles', sql_in('id_article', $ids))`.
4. Calculer `articles_avec_forum_est_ouvert($champ)` → `$ouverts = [id => libellé]`.
5. `articles_avec_forum_injecter_marqueurs($html, $ouverts)`.

Une seule requête par rendu (pas de N+1), `id` `intval`-és via `sql_in`.
Fonctionne aussi sur les rechargements AJAX (pipeline ré-exécuté serveur).

### Découplage clé

La définition « forum ouvert » vit **uniquement** dans `inc/` : Flux 1 l'utilise
comme `WHERE` SQL, Flux 3 comme prédicat PHP. Deux chemins, une seule règle.

### CSS / icône

Pipeline `header_prive` → `<link>` vers `prive/themes/spip/css/articles_avec_forum.css`
(style du `<span class="marqueur-forum-ouvert">`). Icône bulle (SVG), infobulle
via attribut `title` = libellé du mode de modération.

## 5. Gestion d'erreurs & cas limites

Le plugin est additif et non bloquant : en cas d'anomalie il s'efface au lieu
de casser la page.

| Cas | Comportement |
|---|---|
| Plugin `forum` désactivé | Branche « config fermée » → liste vide, aucun marqueur, pas d'erreur. |
| `$flux['data']` string vs `['texte']` | Détection de forme, modif de la bonne cible, sinon inchangé. |
| Fond non concerné | `return $flux` immédiat (test `args['fond']` + `test_espace_prive()`). |
| Liste vide / aucun id | `injecter_marqueurs` no-op, pas de requête SQL. |
| Balisage core modifié (regex KO) | Injecteurs renvoient le HTML inchangé (dégradation silencieuse). |
| Double passage | Injecteurs idempotents (détection de leur propre marqueur / `<li>`). |
| Valeurs `accepter_forum` inattendues | `substr(...,0,3)` + ensemble fermé `{non,pos,pri,abo,''}`. |
| Injection SQL | `id` via `sql_in`+`intval` ; `condition_sql` = chaînes constantes. |
| Rechargement AJAX | Pipeline ré-exécuté serveur, marqueurs reconstruits. |
| Autorisation | Page gardée par `#AUTORISER{voir,_articles}` ; listes interceptées déjà soumises aux droits de l'utilisateur. |
| Perf | +1 requête SQL par rendu de liste (bornée aux id de la page). |

## 6. Stratégie de tests

Calquée sur le plugin `backup_img` : `composer.json` (phpunit ^11, spip/spip-cli,
dépôt `get.spip.net/composer`), testsuites `unit` / `integration`, SPIP installé
dans `vendor/spip/spip` via `install-spip-test`.

### Tests unitaires (`tests/unit/`, sans base, mocks légers)

1. **AccepterEffectifTest** — champ prime sur global ; vide → global ; troncature 3 car. ; nulls.
2. **EstOuvertTest** — matrice article × global → booléen attendu (dont vide+global, `non` explicite).
3. **ConditionSqlTest** — global ouvert → `accepter_forum != 'non'` ; global fermé/absent → `accepter_forum NOT IN ('', 'non')`.
4. **LibelleModerationTest** — chaque code → bonne clé ; code inconnu → fallback.
5. **InjecterOngletTest** — `<li>` ajouté dans le bon `<ul>` (fixture `articles.html` 4.4.x) ; URL/label ; idempotence ; no-op si absent.
6. **InjecterMarqueursTest** — fixture `liste/articles` 4.4.x : marqueur sur lignes ouvertes seulement ; `title` correct ; idempotence ; no-op si vide ; lignes intactes sinon.

Les fixtures HTML (5 & 6) sont des extraits figés du balisage SPIP 4.4.x : un
changement de markup en montée de version fait échouer le test (dépendance rendue
explicite).

### Tests d'intégration (`tests/integration/`, vraie base SPIP)

1. **PluginActifTest** — plugin chargé/actif.
2. **FiltrageSqlTest** — articles variés + `meta['forums_publics']` positionnée ; `sql_select` avec `condition_sql()` ; vérifie l'ensemble d'id (2 branches).
3. **MarqueursListeTest** — `recuperer_fond('prive/objets/liste/articles', …)` → marqueur présent pour les ouverts, absent pour les fermés.
4. **OngletArticlesTest** — `recuperer_fond('prive/squelettes/contenu/articles', …)` → `<li>` + URL `?exec=articles_avec_forum`.
5. **PageDedieeTest** — rend `prive/squelettes/contenu/articles_avec_forum` → seuls les articles à forum ouvert listés.

### Couverture par flux

- Flux 1 (filtrage) : unit #3 + intégration #2, #5.
- Flux 2 (onglet) : unit #5 + intégration #4.
- Flux 3 (marqueurs) : unit #6 + intégration #3.
- Sémantique « ouvert » : unit #1, #2, #4.

## 7. Méthode de travail

- Dépôt git dédié (déjà initialisé, remote `origin` = GitHub epilibre-design).
- **Commits étape par étape** (un par étape logique), pas un gros commit final.
- Cache JS de l'espace privé : hard-refresh après modif JS (pas de JS prévu en v1).

## 8. Hors périmètre (v1 / YAGNI)

- Objets autres que les articles (rubriques, brèves, sites).
- Critère de boucle réutilisable `{forum_ouvert}` (candidat v2).
- Affichage du nombre de messages du forum dans le marqueur.
- Filtrage par autorisation de modération fine du forum.
