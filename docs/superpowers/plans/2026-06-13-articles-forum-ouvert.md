# Plugin `articles_avec_forum` — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mettre en évidence dans l'espace privé de SPIP les articles dont le forum est ouvert, via une page dédiée filtrée et des marqueurs visuels sur toutes les listes d'articles, sans surcharger aucun squelette du core.

**Architecture:** Toute la sémantique « forum ouvert » vit dans des fonctions PHP pures et testables (`inc/articles_avec_forum.php`). Trois flux la consomment : une page exec dédiée (`?exec=articles_avec_forum`) qui filtre via un `WHERE` SQL, et deux interceptions du pipeline `recuperer_fond` (injection d'onglet + injection de marqueurs), plus un pipeline `header_prive` pour le CSS. Aucune requête N+1 : une seule requête SQL par rendu de liste.

**Tech Stack:** SPIP 4.4.x · PHP ^8.2 · PHPUnit ^11 · spip/spip-cli ^2.0 (dépôt composer `get.spip.net`). Tests calqués sur le plugin `backup_img`.

---

## File Structure

| Fichier | Responsabilité unique |
|---|---|
| `paquet.xml` | Déclaration plugin, `<necessite forum>`, pipelines `recuperer_fond` + `header_prive` |
| `composer.json` | Dépendances dev (phpunit, spip-cli), scripts de test |
| `phpunit.xml` | Testsuites `unit` / `integration` |
| `.gitignore` | Déjà présent (vendor, caches, logs) |
| `README.md` | Description, installation, méthode de test |
| `inc/articles_avec_forum.php` | ★ LOGIQUE MÉTIER PURE : `accepter_effectif`, `est_ouvert`, `condition_sql`, `libelle_moderation`, `injecter_onglet`, `injecter_marqueurs` |
| `articles_avec_forum_fonctions.php` | Filtres squelette (wrappers fins sur inc/) |
| `articles_avec_forum_pipelines.php` | Pipelines `recuperer_fond` (onglet + marqueurs) et `header_prive` (CSS) |
| `prive/squelettes/contenu/articles_avec_forum.html` | Page dédiée : autorisation + onglets + liste filtrée |
| `prive/themes/spip/css/articles_avec_forum.css` | Style du marqueur |
| `prive/themes/spip/images/forum-ouvert.svg` | Icône bulle |
| `lang/articles_avec_forum_fr.php` | Chaînes UI (onglet, libellés modération, infobulle) |
| `lang/paquet-articles_avec_forum_fr.php` | Nom/slogan/description du paquet |
| `tests/bootstrap.php` | Mocks légers pour tests unitaires (sans SPIP) |
| `tests/bootstrap_integration.php` | Bootstrap SPIP réel + activation plugin |
| `tests/unit/*Test.php` | 6 suites unitaires |
| `tests/integration/*Test.php` | 5 suites d'intégration |
| `scripts/install-spip-test.sh` | Installe SPIP 4.4 + forum + active le plugin |

**Conventions copiées de `backup_img`** : `declare(strict_types=1)`, fonctions PHP préfixées `articles_avec_forum_`, fichiers langue `return [...]`, garde `if (!defined('_ECRIRE_INC_VERSION')) { return; }` en tête des pipelines.

---

## Task 1 : Échafaudage du paquet et de l'environnement de test

**Files:**
- Create: `composer.json`
- Create: `phpunit.xml`
- Create: `paquet.xml`
- Create: `tests/bootstrap.php`
- Create: `tests/unit/PaquetTest.php`

- [ ] **Step 1 : Écrire `composer.json`**

```json
{
    "name": "epilibre-design/articles-avec-forum",
    "description": "Met en évidence dans l'espace privé les articles dont le forum est ouvert",
    "type": "spip-plugin",
    "license": "GPL-3.0-or-later",
    "require": {
        "php": "^8.2"
    },
    "require-dev": {
        "phpunit/phpunit": "^11.0",
        "spip/spip-cli": "^2.0"
    },
    "repositories": [
        {
            "type": "composer",
            "url": "https://get.spip.net/composer"
        }
    ],
    "scripts": {
        "install-spip-test": "sh scripts/install-spip-test.sh",
        "tests-unit": "vendor/bin/phpunit --colors --testsuite unit",
        "tests-integration": [
            "if [ ! -f vendor/spip/spip/config/connect.php ]; then echo 'SPIP local non installé.' >&2; if [ -t 0 ]; then printf 'Lancer composer install-spip-test ? [Y/n] ' >&2; read -r r; case \"$r\" in n|N) exit 1 ;; *) composer install-spip-test || exit 1 ;; esac; else echo 'Lancez: composer install-spip-test' >&2; exit 1; fi; fi",
            "vendor/bin/phpunit --colors --testsuite integration --bootstrap tests/bootstrap_integration.php"
        ]
    },
    "config": {
        "sort-packages": true,
        "allow-plugins": {
            "composer/installers": true
        }
    }
}
```

- [ ] **Step 2 : Écrire `phpunit.xml`**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit
    bootstrap="tests/bootstrap.php"
    cacheDirectory=".phpunit.cache"
    colors="true"
>
    <testsuites>
        <testsuite name="unit">
            <directory suffix="Test.php">tests/unit</directory>
        </testsuite>
        <testsuite name="integration">
            <directory suffix="Test.php">tests/integration</directory>
        </testsuite>
    </testsuites>
</phpunit>
```

- [ ] **Step 3 : Écrire `paquet.xml`**

```xml
<paquet
    prefix="articles_avec_forum"
    categorie="edition"
    version="1.0.0"
    etat="dev"
    compatibilite="[4.4.0;4.*]"
    logo="prive/themes/spip/images/forum-ouvert.svg"
>
    <nom>Articles avec forum ouvert</nom>
    <!-- Met en évidence les articles dont le forum est ouvert dans l'espace privé -->

    <auteur>epilibre-design</auteur>
    <licence lien="http://www.gnu.org/licenses/gpl-3.0.html">GNU/GPL</licence>

    <necessite id="forum" />

    <traduire module="articles_avec_forum" reference="fr" />

    <pipeline nom="recuperer_fond" inclure="articles_avec_forum_pipelines.php" />
    <pipeline nom="header_prive"   inclure="articles_avec_forum_pipelines.php" />
</paquet>
```

- [ ] **Step 4 : Écrire `tests/bootstrap.php` (mocks légers, calqué sur backup_img)**

```php
<?php
declare(strict_types=1);

if (!defined('_ECRIRE_INC_VERSION')) {
    define('_ECRIRE_INC_VERSION', 'test');
}

if (!function_exists('include_spip')) {
    function include_spip(string $path): bool { return true; }
}

if (!function_exists('_T')) {
    // Renvoie la clé pour rendre les assertions déterministes.
    function _T(string $key, array $args = []): string { return $key; }
}

if (!function_exists('generer_url_ecrire')) {
    function generer_url_ecrire(string $exec, string $params = ''): string {
        return '?exec=' . $exec . ($params ? '&' . $params : '');
    }
}

if (!function_exists('spip_log')) {
    function spip_log(mixed $message, mixed $name = null): void {}
}
```

- [ ] **Step 5 : Écrire un test sentinelle `tests/unit/PaquetTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PaquetTest extends TestCase
{
    public function testPaquetXmlEstValide(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/paquet.xml');
        $this->assertNotFalse($xml, 'paquet.xml doit être un XML valide');
        $this->assertSame('articles_avec_forum', (string) $xml['prefix']);
    }

    public function testPaquetDeclareNecessiteForum(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/paquet.xml');
        $ids = [];
        foreach ($xml->necessite as $n) {
            $ids[] = (string) $n['id'];
        }
        $this->assertContains('forum', $ids, 'Le plugin doit dépendre de forum');
    }
}
```

- [ ] **Step 6 : Installer les dépendances et lancer le test sentinelle**

Run: `cd /src/plugins/articles_avec_forum && composer install && composer tests-unit`
Expected: `PaquetTest` PASS (2 tests). Confirme que phpunit + bootstrap fonctionnent.

- [ ] **Step 7 : Commit**

```bash
git add composer.json phpunit.xml paquet.xml tests/bootstrap.php tests/unit/PaquetTest.php
git commit -m "chore: échafaudage paquet + environnement de test PHPUnit"
```

---

## Task 2 : Logique métier — valeur effective d'ouverture

**Files:**
- Create: `inc/articles_avec_forum.php`
- Test: `tests/unit/AccepterEffectifTest.php`

- [ ] **Step 1 : Écrire le test `tests/unit/AccepterEffectifTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class AccepterEffectifTest extends TestCase
{
    public function testChampArticlePrimeSurGlobal(): void
    {
        $this->assertSame('pos', articles_avec_forum_accepter_effectif('pos', 'non'));
    }

    public function testChampVideHeriteDuGlobal(): void
    {
        $this->assertSame('abo', articles_avec_forum_accepter_effectif('', 'abo'));
    }

    public function testChampNullHeriteDuGlobal(): void
    {
        $this->assertSame('pri', articles_avec_forum_accepter_effectif(null, 'pri'));
    }

    public function testTroncatureTroisCaracteres(): void
    {
        $this->assertSame('pos', articles_avec_forum_accepter_effectif('posteriori', null));
    }

    public function testToutVideRetourneChaineVide(): void
    {
        $this->assertSame('', articles_avec_forum_accepter_effectif('', ''));
        $this->assertSame('', articles_avec_forum_accepter_effectif(null, null));
    }
}
```

- [ ] **Step 2 : Lancer le test pour vérifier l'échec**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter AccepterEffectif`
Expected: FAIL — `Call to undefined function articles_avec_forum_accepter_effectif()`

- [ ] **Step 3 : Créer `inc/articles_avec_forum.php` avec la fonction**

```php
<?php
/**
 * Logique métier pure du plugin articles_avec_forum.
 *
 * Aucune dépendance à SPIP : ces fonctions sont testables sans base ni core.
 * La seule entrée « environnement » est la valeur de configuration globale,
 * passée en paramètre (défaut : $GLOBALS['meta']['forums_publics']).
 */

if (!defined('_ECRIRE_INC_VERSION')) {
    return;
}

/**
 * Valeur effective d'acceptation des forums pour un article, sur 3 caractères.
 *
 * Le champ de l'article prime s'il est non vide ; sinon on hérite de la
 * configuration globale. Valeurs attendues : '', 'non', 'pos', 'pri', 'abo'.
 */
function articles_avec_forum_accepter_effectif(?string $champ_article, ?string $config_globale = null): string
{
    if ($config_globale === null) {
        $config_globale = $GLOBALS['meta']['forums_publics'] ?? '';
    }
    $champ_article = (string) $champ_article;
    $effectif = $champ_article !== '' ? $champ_article : (string) $config_globale;

    return substr($effectif, 0, 3);
}
```

- [ ] **Step 4 : Lancer le test pour vérifier le succès**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter AccepterEffectif`
Expected: PASS (5 tests)

- [ ] **Step 5 : Commit**

```bash
git add inc/articles_avec_forum.php tests/unit/AccepterEffectifTest.php
git commit -m "feat: valeur effective d'acceptation des forums (inc/)"
```

---

## Task 3 : Logique métier — prédicat « ouvert ? »

**Files:**
- Modify: `inc/articles_avec_forum.php`
- Test: `tests/unit/EstOuvertTest.php`

- [ ] **Step 1 : Écrire le test `tests/unit/EstOuvertTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class EstOuvertTest extends TestCase
{
    /** Ouvert ⟺ valeur effective ∉ {'', 'non'}. */
    public static function casDOuverture(): array
    {
        return [
            // champ article, config globale, attendu
            'pos explicite'         => ['pos', 'non', true],
            'pri explicite'         => ['pri', 'non', true],
            'abo explicite'         => ['abo', 'non', true],
            'non explicite'         => ['non', 'pos', false],
            'vide + global ouvert'  => ['',    'pos', true],
            'vide + global non'     => ['',    'non', false],
            'vide + global vide'    => ['',    '',    false],
            'null + global ouvert'  => [null,  'abo', true],
        ];
    }

    /** @dataProvider casDOuverture */
    public function testEstOuvert(?string $champ, ?string $global, bool $attendu): void
    {
        $this->assertSame($attendu, articles_avec_forum_est_ouvert($champ, $global));
    }
}
```

- [ ] **Step 2 : Lancer le test pour vérifier l'échec**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter EstOuvert`
Expected: FAIL — `Call to undefined function articles_avec_forum_est_ouvert()`

- [ ] **Step 3 : Ajouter la fonction dans `inc/articles_avec_forum.php`**

Ajouter après `articles_avec_forum_accepter_effectif` :

```php
/**
 * Le forum d'un article est-il ouvert ?
 *
 * Vrai si la valeur effective n'est ni vide ni 'non'.
 */
function articles_avec_forum_est_ouvert(?string $champ_article, ?string $config_globale = null): bool
{
    $effectif = articles_avec_forum_accepter_effectif($champ_article, $config_globale);

    return !in_array($effectif, ['', 'non'], true);
}
```

- [ ] **Step 4 : Lancer le test pour vérifier le succès**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter EstOuvert`
Expected: PASS (8 tests)

- [ ] **Step 5 : Commit**

```bash
git add inc/articles_avec_forum.php tests/unit/EstOuvertTest.php
git commit -m "feat: prédicat articles_avec_forum_est_ouvert"
```

---

## Task 4 : Logique métier — fragment SQL `WHERE`

**Files:**
- Modify: `inc/articles_avec_forum.php`
- Test: `tests/unit/ConditionSqlTest.php`

- [ ] **Step 1 : Écrire le test `tests/unit/ConditionSqlTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class ConditionSqlTest extends TestCase
{
    public function testGlobalOuvertIncluitLeVideHerite(): void
    {
        // Config globale ouverte : un champ vide hérite donc est inclus.
        $this->assertSame(
            "accepter_forum != 'non'",
            articles_avec_forum_condition_sql('pos')
        );
    }

    public function testGlobalFermeNExigeQueLesExplicites(): void
    {
        // Config globale 'non' : seuls les forums explicitement ouverts comptent.
        $this->assertSame(
            "accepter_forum NOT IN ('', 'non')",
            articles_avec_forum_condition_sql('non')
        );
    }

    public function testGlobalAbsentTraiteCommeFerme(): void
    {
        $this->assertSame(
            "accepter_forum NOT IN ('', 'non')",
            articles_avec_forum_condition_sql('')
        );
    }
}
```

- [ ] **Step 2 : Lancer le test pour vérifier l'échec**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter ConditionSql`
Expected: FAIL — `Call to undefined function articles_avec_forum_condition_sql()`

- [ ] **Step 3 : Ajouter la fonction dans `inc/articles_avec_forum.php`**

```php
/**
 * Fragment WHERE pour filtrer la boucle ARTICLES sur les forums ouverts.
 *
 * - config globale ouverte → le champ vide hérite (ouvert), donc on exclut
 *   seulement 'non' : `accepter_forum != 'non'` ;
 * - config globale fermée/absente → seuls les forums explicitement ouverts :
 *   `accepter_forum NOT IN ('', 'non')`.
 *
 * Renvoie une chaîne de constantes (aucune donnée externe interpolée).
 */
function articles_avec_forum_condition_sql(?string $config_globale = null): string
{
    if ($config_globale === null) {
        $config_globale = $GLOBALS['meta']['forums_publics'] ?? '';
    }
    $global_effectif = substr((string) $config_globale, 0, 3);

    if (!in_array($global_effectif, ['', 'non'], true)) {
        return "accepter_forum != 'non'";
    }

    return "accepter_forum NOT IN ('', 'non')";
}
```

- [ ] **Step 4 : Lancer le test pour vérifier le succès**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter ConditionSql`
Expected: PASS (3 tests)

- [ ] **Step 5 : Commit**

```bash
git add inc/articles_avec_forum.php tests/unit/ConditionSqlTest.php
git commit -m "feat: fragment SQL WHERE de filtrage des forums ouverts"
```

---

## Task 5 : Logique métier — libellé de modération

**Files:**
- Modify: `inc/articles_avec_forum.php`
- Test: `tests/unit/LibelleModerationTest.php`

- [ ] **Step 1 : Écrire le test `tests/unit/LibelleModerationTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class LibelleModerationTest extends TestCase
{
    public function testCodesConnus(): void
    {
        $this->assertSame('articles_avec_forum:moderation_pos', articles_avec_forum_libelle_moderation('pos'));
        $this->assertSame('articles_avec_forum:moderation_pri', articles_avec_forum_libelle_moderation('pri'));
        $this->assertSame('articles_avec_forum:moderation_abo', articles_avec_forum_libelle_moderation('abo'));
        $this->assertSame('articles_avec_forum:moderation_non', articles_avec_forum_libelle_moderation('non'));
    }

    public function testCodeInconnuFallback(): void
    {
        $this->assertSame('articles_avec_forum:moderation_inconnu', articles_avec_forum_libelle_moderation('xyz'));
        $this->assertSame('articles_avec_forum:moderation_inconnu', articles_avec_forum_libelle_moderation(''));
    }
}
```

- [ ] **Step 2 : Lancer le test pour vérifier l'échec**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter LibelleModeration`
Expected: FAIL — `Call to undefined function articles_avec_forum_libelle_moderation()`

- [ ] **Step 3 : Ajouter la fonction dans `inc/articles_avec_forum.php`**

```php
/**
 * Clé de langue décrivant le mode de modération à partir du code effectif.
 *
 * Codes connus : pos (a posteriori), pri (a priori), abo (abonnés),
 * non (fermé). Tout autre code → clé de repli 'moderation_inconnu'.
 */
function articles_avec_forum_libelle_moderation(string $effectif): string
{
    $connus = ['pos', 'pri', 'abo', 'non'];
    $code = in_array($effectif, $connus, true) ? $effectif : 'inconnu';

    return 'articles_avec_forum:moderation_' . $code;
}
```

- [ ] **Step 4 : Lancer le test pour vérifier le succès**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter LibelleModeration`
Expected: PASS (2 tests)

- [ ] **Step 5 : Commit**

```bash
git add inc/articles_avec_forum.php tests/unit/LibelleModerationTest.php
git commit -m "feat: clé de langue du libellé de modération"
```

---

## Task 6 : Injecteur HTML — onglet

**Files:**
- Modify: `inc/articles_avec_forum.php`
- Create: `tests/fixtures/articles.html`
- Test: `tests/unit/InjecterOngletTest.php`

- [ ] **Step 1 : Créer la fixture `tests/fixtures/articles.html`**

Extrait figé du balisage `onglets_simple` de SPIP 4.4.x (barre d'onglets de la page `?exec=articles`) :

```html
<div class="onglets">
<ul>
<li class="on"><a href="?exec=articles&amp;statut=tous"><span>Tous</span></a></li>
<li><a href="?exec=articles&amp;statut=mes_articles"><span>Mes articles</span></a></li>
</ul>
</div>
```

- [ ] **Step 2 : Écrire le test `tests/unit/InjecterOngletTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class InjecterOngletTest extends TestCase
{
    private function fixture(): string
    {
        return file_get_contents(dirname(__DIR__) . '/fixtures/articles.html');
    }

    public function testOngletAjouteDansLeUl(): void
    {
        $html = articles_avec_forum_injecter_onglet(
            $this->fixture(),
            '?exec=articles_avec_forum',
            'Forum ouvert'
        );

        // Un <li> supplémentaire contenant l'URL et le label.
        $this->assertStringContainsString('?exec=articles_avec_forum', $html);
        $this->assertStringContainsString('Forum ouvert', $html);
        $this->assertSame(3, substr_count($html, '<li'));
    }

    public function testIdempotent(): void
    {
        $once = articles_avec_forum_injecter_onglet($this->fixture(), '?exec=articles_avec_forum', 'Forum ouvert');
        $twice = articles_avec_forum_injecter_onglet($once, '?exec=articles_avec_forum', 'Forum ouvert');

        $this->assertSame($once, $twice, 'Double passage ne doit pas dupliquer l\'onglet');
    }

    public function testNoOpSiMotifAbsent(): void
    {
        $html = '<div>aucune barre d\'onglets ici</div>';
        $this->assertSame($html, articles_avec_forum_injecter_onglet($html, '?exec=x', 'X'));
    }
}
```

- [ ] **Step 3 : Lancer le test pour vérifier l'échec**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter InjecterOnglet`
Expected: FAIL — `Call to undefined function articles_avec_forum_injecter_onglet()`

- [ ] **Step 4 : Ajouter la fonction dans `inc/articles_avec_forum.php`**

```php
/**
 * Ajoute un onglet (<li>) dans la première barre d'onglets <ul> du HTML fourni.
 *
 * Idempotent : ne ré-injecte pas si l'URL est déjà présente. No-op si aucun
 * <ul> n'est trouvé (balisage core inattendu → dégradation silencieuse).
 */
function articles_avec_forum_injecter_onglet(string $html, string $url, string $label): string
{
    // Déjà injecté ? (idempotence basée sur l'URL de l'onglet)
    if (str_contains($html, $url)) {
        return $html;
    }

    $li = '<li class="articles_avec_forum-onglet"><a href="' . $url . '"><span>'
        . htmlspecialchars($label, ENT_QUOTES) . '</span></a></li>';

    // Insère juste avant la première fermeture </ul>.
    $pos = strpos($html, '</ul>');
    if ($pos === false) {
        return $html;
    }

    return substr($html, 0, $pos) . $li . substr($html, $pos);
}
```

- [ ] **Step 5 : Lancer le test pour vérifier le succès**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter InjecterOnglet`
Expected: PASS (3 tests)

- [ ] **Step 6 : Commit**

```bash
git add inc/articles_avec_forum.php tests/unit/InjecterOngletTest.php tests/fixtures/articles.html
git commit -m "feat: injecteur HTML de l'onglet forum ouvert"
```

---

## Task 7 : Injecteur HTML — marqueurs

**Files:**
- Modify: `inc/articles_avec_forum.php`
- Create: `tests/fixtures/liste_articles.html`
- Test: `tests/unit/InjecterMarqueursTest.php`

- [ ] **Step 1 : Créer la fixture `tests/fixtures/liste_articles.html`**

Extrait figé du balisage `prive/objets/liste/articles` de SPIP 4.4.x. Chaque ligne porte un id sur l'élément `<tr id="...-N">` et une cellule titre contenant un lien vers l'article :

```html
<table class="spip liste articles">
<tbody>
<tr id="article-12" class="row_odd">
<td class="titre"><a href="?exec=article&amp;id_article=12">Article ouvert douze</a></td>
</tr>
<tr id="article-34" class="row_even">
<td class="titre"><a href="?exec=article&amp;id_article=34">Article fermé trente-quatre</a></td>
</tr>
</tbody>
</table>
```

> **Note d'exécution :** vérifier le markup réel rendu par SPIP 4.4.x (via le test d'intégration #3 de la Task 12) et ajuster la fixture + la regex de la Step 4 si l'attribut `id` ou la structure de la cellule titre diffèrent. La fixture est volontairement un contrat explicite : un changement de markup core fait échouer ce test.

- [ ] **Step 2 : Écrire le test `tests/unit/InjecterMarqueursTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

final class InjecterMarqueursTest extends TestCase
{
    private function fixture(): string
    {
        return file_get_contents(dirname(__DIR__) . '/fixtures/liste_articles.html');
    }

    public function testMarqueurSurLesLignesOuvertesSeulement(): void
    {
        $html = articles_avec_forum_injecter_marqueurs(
            $this->fixture(),
            [12 => 'A posteriori'] // seul l'article 12 est ouvert
        );

        // Une seule occurrence du marqueur, avec l'infobulle.
        $this->assertSame(1, substr_count($html, 'marqueur-forum-ouvert'));
        $this->assertStringContainsString('title="A posteriori"', $html);
        // L'article 34 (fermé) n'est pas marqué : son titre reste intact.
        $this->assertStringContainsString('Article fermé trente-quatre</a>', $html);
    }

    public function testNoOpSiAucunOuvert(): void
    {
        $html = $this->fixture();
        $this->assertSame($html, articles_avec_forum_injecter_marqueurs($html, []));
    }

    public function testIdempotent(): void
    {
        $once = articles_avec_forum_injecter_marqueurs($this->fixture(), [12 => 'A posteriori']);
        $twice = articles_avec_forum_injecter_marqueurs($once, [12 => 'A posteriori']);

        $this->assertSame($once, $twice, 'Double passage ne doit pas dupliquer le marqueur');
    }
}
```

- [ ] **Step 3 : Lancer le test pour vérifier l'échec**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter InjecterMarqueurs`
Expected: FAIL — `Call to undefined function articles_avec_forum_injecter_marqueurs()`

- [ ] **Step 4 : Ajouter la fonction dans `inc/articles_avec_forum.php`**

```php
/**
 * Insère un marqueur (icône + infobulle) dans la cellule titre des lignes
 * d'articles à forum ouvert.
 *
 * @param string $html    HTML de la liste rendue (prive/objets/liste/articles).
 * @param array  $ouverts [id_article => libellé de modération] des seuls ouverts.
 *
 * Idempotent (ne ré-insère pas si le marqueur est déjà là). No-op si $ouverts
 * est vide. Dégradation silencieuse si une ligne ne correspond pas au motif.
 */
function articles_avec_forum_injecter_marqueurs(string $html, array $ouverts): string
{
    if (!$ouverts) {
        return $html;
    }

    foreach ($ouverts as $id => $libelle) {
        $id = (int) $id;
        // Cible le lien titre de la ligne : <a href="...id_article=ID...">LABEL</a>
        $motif = '#(<a[^>]*id_article=' . $id . '\b[^>]*>.*?</a>)#s';

        $marqueur = '<span class="marqueur-forum-ouvert" title="'
            . htmlspecialchars($libelle, ENT_QUOTES) . '"></span>';

        $html = preg_replace_callback($motif, function (array $m) use ($marqueur) {
            // Idempotence : ne pas ré-injecter si déjà présent juste après.
            if (str_contains($m[0], 'marqueur-forum-ouvert')) {
                return $m[0];
            }
            return $m[1] . $marqueur;
        }, $html, 1);
    }

    return $html;
}
```

- [ ] **Step 5 : Lancer le test pour vérifier le succès**

Run: `cd /src/plugins/articles_avec_forum && vendor/bin/phpunit --testsuite unit --filter InjecterMarqueurs`
Expected: PASS (3 tests)

- [ ] **Step 6 : Lancer toute la suite unitaire**

Run: `cd /src/plugins/articles_avec_forum && composer tests-unit`
Expected: PASS (toutes les suites unitaires : Paquet, AccepterEffectif, EstOuvert, ConditionSql, LibelleModeration, InjecterOnglet, InjecterMarqueurs)

- [ ] **Step 7 : Commit**

```bash
git add inc/articles_avec_forum.php tests/unit/InjecterMarqueursTest.php tests/fixtures/liste_articles.html
git commit -m "feat: injecteur HTML des marqueurs forum ouvert"
```

---

## Task 8 : Filtres squelette + fichiers de langue

**Files:**
- Create: `articles_avec_forum_fonctions.php`
- Create: `lang/articles_avec_forum_fr.php`
- Create: `lang/paquet-articles_avec_forum_fr.php`

- [ ] **Step 1 : Créer `articles_avec_forum_fonctions.php`**

Wrappers fins exposant la logique de `inc/` comme filtres de squelette.

```php
<?php
/**
 * Filtres de squelette du plugin articles_avec_forum.
 *
 * Wrappers fins : toute la logique vit dans inc/articles_avec_forum.php.
 */

if (!defined('_ECRIRE_INC_VERSION')) {
    return;
}

include_spip('inc/articles_avec_forum');

/**
 * Filtre : fragment WHERE pour filtrer la boucle ARTICLES sur les forums ouverts.
 * Usage : #VAL|articles_avec_forum_condition_sql
 */
function filtre_articles_avec_forum_condition_sql(): string
{
    return articles_avec_forum_condition_sql();
}
```

- [ ] **Step 2 : Créer `lang/articles_avec_forum_fr.php`**

```php
<?php
// This is a SPIP language file  --  Ceci est un fichier langue de SPIP
return [
    'onglet_forum_ouvert'   => 'Forum ouvert',
    'titre_page'            => 'Articles avec forum ouvert',
    'info_aucun'            => 'Aucun article avec forum ouvert.',

    'moderation_pos'        => 'Forum ouvert — modération a posteriori',
    'moderation_pri'        => 'Forum ouvert — modération a priori',
    'moderation_abo'        => 'Forum ouvert — réservé aux abonnés',
    'moderation_non'        => 'Forum fermé',
    'moderation_inconnu'    => 'Forum ouvert',
];
```

- [ ] **Step 3 : Créer `lang/paquet-articles_avec_forum_fr.php`**

```php
<?php
// This is a SPIP language file  --  Ceci est un fichier langue de SPIP
return [
    'articles_avec_forum_description' => 'Met en évidence dans l\'espace privé les articles dont le forum est ouvert : onglet dédié et marqueur visuel dans les listes.',
    'articles_avec_forum_slogan'      => 'Repérer les articles à forum ouvert',
];
```

- [ ] **Step 4 : Vérifier que PHP parse les nouveaux fichiers**

Run: `cd /src/plugins/articles_avec_forum && php -l articles_avec_forum_fonctions.php && php -l lang/articles_avec_forum_fr.php && php -l lang/paquet-articles_avec_forum_fr.php`
Expected: `No syntax errors detected` pour les trois.

- [ ] **Step 5 : Commit**

```bash
git add articles_avec_forum_fonctions.php lang/
git commit -m "feat: filtres squelette + fichiers de langue fr"
```

---

## Task 9 : Pipelines (onglet, marqueurs, CSS)

**Files:**
- Create: `articles_avec_forum_pipelines.php`
- Create: `prive/themes/spip/css/articles_avec_forum.css`
- Create: `prive/themes/spip/images/forum-ouvert.svg`

- [ ] **Step 1 : Créer `articles_avec_forum_pipelines.php`**

```php
<?php
/**
 * Pipelines du plugin articles_avec_forum.
 *
 * - recuperer_fond : injecte l'onglet (page articles) et les marqueurs (listes).
 * - header_prive   : charge le CSS du marqueur.
 *
 * Toute la sémantique « ouvert ? » vient de inc/articles_avec_forum.php.
 */

if (!defined('_ECRIRE_INC_VERSION')) {
    return;
}

include_spip('inc/articles_avec_forum');

/**
 * Récupère et modifie le HTML d'un flux recuperer_fond.
 * Gère les deux formes : $flux['data'] string, ou $flux['data']['texte'].
 * Renvoie [texte, setter] ; setter($nouveau) ré-injecte dans $flux.
 */
function articles_avec_forum_extraire_texte(array &$flux): array
{
    if (is_array($flux['data']) && isset($flux['data']['texte'])) {
        return [
            (string) $flux['data']['texte'],
            function (string $t) use (&$flux) { $flux['data']['texte'] = $t; },
        ];
    }
    if (is_string($flux['data'])) {
        return [
            $flux['data'],
            function (string $t) use (&$flux) { $flux['data'] = $t; },
        ];
    }
    return ['', null];
}

/**
 * Pipeline recuperer_fond : onglet sur la page articles, marqueurs sur les listes.
 */
function articles_avec_forum_recuperer_fond($flux)
{
    if (!test_espace_prive()) {
        return $flux;
    }

    $fond = $flux['args']['fond'] ?? '';

    // --- Flux 2 : onglet sur la page principale des articles ---
    if ($fond === 'prive/squelettes/contenu/articles') {
        [$texte, $set] = articles_avec_forum_extraire_texte($flux);
        if ($set !== null && $texte !== '') {
            $nouveau = articles_avec_forum_injecter_onglet(
                $texte,
                generer_url_ecrire('articles_avec_forum'),
                _T('articles_avec_forum:onglet_forum_ouvert')
            );
            $set($nouveau);
        }
        return $flux;
    }

    // --- Flux 3 : marqueurs sur les listes d'articles ---
    if ($fond === 'prive/objets/liste/articles') {
        [$texte, $set] = articles_avec_forum_extraire_texte($flux);
        if ($set === null || $texte === '') {
            return $flux;
        }

        // 1. Extraire les id_article présents dans le HTML rendu.
        if (!preg_match_all('#id_article=(\d+)#', $texte, $m)) {
            return $flux;
        }
        $ids = array_values(array_unique(array_map('intval', $m[1])));
        if (!$ids) {
            return $flux;
        }

        // 2. Une seule requête, id sécurisés via sql_in.
        $rows = sql_allfetsel(
            'id_article, accepter_forum',
            'spip_articles',
            sql_in('id_article', $ids)
        );

        // 3. Calculer l'ensemble des ouverts → [id => libellé].
        $ouverts = [];
        foreach ($rows as $row) {
            if (articles_avec_forum_est_ouvert($row['accepter_forum'])) {
                $effectif = articles_avec_forum_accepter_effectif($row['accepter_forum']);
                $ouverts[(int) $row['id_article']] = _T(articles_avec_forum_libelle_moderation($effectif));
            }
        }

        $set(articles_avec_forum_injecter_marqueurs($texte, $ouverts));
        return $flux;
    }

    return $flux;
}

/**
 * Pipeline header_prive : charge le CSS du marqueur.
 */
function articles_avec_forum_header_prive($flux)
{
    $css = find_in_path('prive/themes/spip/css/articles_avec_forum.css');
    if ($css) {
        $flux .= '<link rel="stylesheet" type="text/css" href="'
            . timestamp($css) . '" />' . "\n";
    }
    return $flux;
}
```

- [ ] **Step 2 : Créer `prive/themes/spip/css/articles_avec_forum.css`**

```css
/* Marqueur « forum ouvert » dans les listes d'articles de l'espace privé. */
.marqueur-forum-ouvert {
    display: inline-block;
    width: 1em;
    height: 1em;
    margin-inline-start: .35em;
    vertical-align: text-bottom;
    background: url('../images/forum-ouvert.svg') no-repeat center / contain;
    cursor: help;
}
```

- [ ] **Step 3 : Créer l'icône `prive/themes/spip/images/forum-ouvert.svg`**

```xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true">
  <path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/>
</svg>
```

- [ ] **Step 4 : Vérifier la syntaxe PHP du pipeline**

Run: `cd /src/plugins/articles_avec_forum && php -l articles_avec_forum_pipelines.php`
Expected: `No syntax errors detected`

- [ ] **Step 5 : Commit**

```bash
git add articles_avec_forum_pipelines.php prive/themes/spip/css/articles_avec_forum.css prive/themes/spip/images/forum-ouvert.svg
git commit -m "feat: pipelines recuperer_fond (onglet + marqueurs) et header_prive (css)"
```

---

## Task 10 : Page exec dédiée

**Files:**
- Create: `prive/squelettes/contenu/articles_avec_forum.html`

- [ ] **Step 1 : Créer le squelette `prive/squelettes/contenu/articles_avec_forum.html`**

```html
[(#AUTORISER{voir,_articles}|sinon_interdire_acces)]

<div class="articles_avec_forum">
	<h1 class="grostitre"><:articles_avec_forum:titre_page:></h1>

	#SET{where, #VAL|filtre_articles_avec_forum_condition_sql}

	<INCLURE{fond=prive/objets/liste/articles, where=#GET{where}, par=date, nb=30, env, ajax} />
</div>
```

> La liste core (`prive/objets/liste/articles`) fournit pagination, tri, recherche et AJAX. Le `WHERE` est l'unique source du filtrage. Les marqueurs apparaissent automatiquement sur cette liste via le pipeline (Task 9).

- [ ] **Step 2 : Vérifier l'absence d'erreur de parsing évidente**

Run: `cd /src/plugins/articles_avec_forum && grep -c 'INCLURE' prive/squelettes/contenu/articles_avec_forum.html`
Expected: `1` (le squelette contient bien l'inclusion ; validation réelle au rendu en intégration).

- [ ] **Step 3 : Commit**

```bash
git add prive/squelettes/contenu/articles_avec_forum.html
git commit -m "feat: page dédiée ?exec=articles_avec_forum (liste filtrée)"
```

---

## Task 11 : Script d'installation de l'environnement d'intégration

**Files:**
- Create: `scripts/install-spip-test.sh`
- Create: `tests/bootstrap_integration.php`

- [ ] **Step 1 : Créer `scripts/install-spip-test.sh` (forum activé en dépendance)**

```sh
#!/usr/bin/env sh
set -eu

ROOT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
SPIP_ROOT="$ROOT_DIR/vendor/spip/spip"
SPIP_BIN="$ROOT_DIR/vendor/bin/spip"
DEPOT_PRINCIPAL="https://plugins.spip.net/depots/principal.xml"
PLUGIN_PREFIX="articles_avec_forum"
PLUGIN_DEPS="forum"

is_plugin_active() {
    "$SPIP_BIN" plugins:lister | grep -Eiq "^[[:space:]]*$1[[:space:]]"
}

activate_or_install_plugin() {
    plugin_prefix="$1"
    is_plugin_active "$plugin_prefix" && return 0
    "$SPIP_BIN" plugins:activer "$plugin_prefix" -y && is_plugin_active "$plugin_prefix" && return 0
    echo "Downloading $plugin_prefix via SVP..." >&2
    "$SPIP_BIN" plugins:svp:telecharger "$plugin_prefix" -y || true
    "$SPIP_BIN" plugins:activer "$plugin_prefix" -y || true
    is_plugin_active "$plugin_prefix"
}

mkdir -p "$ROOT_DIR/vendor/spip"

if [ ! -f "$SPIP_ROOT/ecrire/inc_version.php" ]; then
    "$SPIP_BIN" core:telecharger -d "$SPIP_ROOT" -b 4.4
fi

cd "$SPIP_ROOT"
"$SPIP_BIN" core:preparer
SPIP_BIN_SPIP() { (cd "$SPIP_ROOT" && "$ROOT_DIR/vendor/bin/spip" "$@"); }

if [ ! -f "$SPIP_ROOT/config/connect.php" ]; then
    SPIP_BIN_SPIP core:installer \
        --db-server=sqlite3 \
        --db-host='' --db-login='' --db-pass='' \
        --db-database='spip_test' \
        --db-prefix=spip \
        --admin-nom='Admin Test' \
        --admin-login='admin' \
        --admin-email='admin@example.test' \
        --admin-pass='adminadmin' \
        --adresse-site='http://localhost'
fi

SPIP_BIN_SPIP plugins:svp:depoter "$DEPOT_PRINCIPAL" || true

# Rendre le plugin disponible via un symlink dans le répertoire plugins/ de SPIP
PLUGIN_LINK="$SPIP_ROOT/plugins/$PLUGIN_PREFIX"
if [ ! -L "$PLUGIN_LINK" ]; then
    mkdir -p "$SPIP_ROOT/plugins"
    ln -sf "$ROOT_DIR" "$PLUGIN_LINK"
    echo "Symlink créé : $PLUGIN_LINK -> $ROOT_DIR"
fi

for plugin_dep in $PLUGIN_DEPS; do
    activate_or_install_plugin "$plugin_dep" || { echo "Failed: $plugin_dep" >&2; exit 1; }
done

SPIP_BIN_SPIP plugins:activer "$PLUGIN_PREFIX" -y
echo "Integration environment ready."
```

- [ ] **Step 2 : Créer `tests/bootstrap_integration.php`**

```php
<?php
declare(strict_types=1);

$spipRoot = dirname(__DIR__) . '/vendor/spip/spip';

if (!defined('_SPIP_TEST_INC'))   { define('_SPIP_TEST_INC',   $spipRoot); }
if (!defined('_SPIP_TEST_CHDIR')) { define('_SPIP_TEST_CHDIR', $spipRoot); }

putenv('APP_ENV=test');
chdir($spipRoot);

if (is_file($spipRoot . '/vendor/autoload.php')) {
    require_once $spipRoot . '/vendor/autoload.php';
}
require_once $spipRoot . '/ecrire/inc_version.php';

include_spip('inc/plugin');
_chemin(dirname(__DIR__));
actualise_plugins_actifs();

include_spip('inc/meta');
lire_metas();
```

- [ ] **Step 3 : Rendre le script exécutable et lancer l'installation**

Run: `cd /src/plugins/articles_avec_forum && chmod +x scripts/install-spip-test.sh && composer install-spip-test`
Expected: se termine par `Integration environment ready.` ; SPIP 4.4 installé dans `vendor/spip/spip`, plugins `forum` et `articles_avec_forum` actifs.

- [ ] **Step 4 : Commit**

```bash
git add scripts/install-spip-test.sh tests/bootstrap_integration.php
git commit -m "test: environnement d'intégration SPIP (forum + plugin actifs)"
```

---

## Task 12 : Tests d'intégration

**Files:**
- Create: `tests/integration/PluginActifTest.php`
- Create: `tests/integration/FiltrageSqlTest.php`
- Create: `tests/integration/MarqueursListeTest.php`
- Create: `tests/integration/OngletArticlesTest.php`
- Create: `tests/integration/PageDedieeTest.php`

- [ ] **Step 1 : `tests/integration/PluginActifTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PluginActifTest extends TestCase
{
    public function testSpipEstBootstrappe(): void
    {
        $this->assertTrue(defined('_SPIP_TEST_INC'), 'Bootstrap SPIP non chargé');
        $this->assertTrue(defined('_ECRIRE_INC_VERSION'), 'SPIP core non initialisé');
    }

    public function testPluginEstActif(): void
    {
        include_spip('inc/plugin');
        $plugins = liste_plugin_actifs();
        $prefixes = array_map('strtolower', array_keys($plugins));
        $this->assertContains('articles_avec_forum', $prefixes, 'Le plugin n\'est pas actif');
    }

    public function testForumEstActif(): void
    {
        include_spip('inc/plugin');
        $plugins = liste_plugin_actifs();
        $prefixes = array_map('strtolower', array_keys($plugins));
        $this->assertContains('forum', $prefixes, 'La dépendance forum n\'est pas active');
    }
}
```

- [ ] **Step 2 : `tests/integration/FiltrageSqlTest.php`** — vérifie les deux branches du WHERE contre une vraie base

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/inc/articles_avec_forum.php';

/**
 * Insère des articles aux valeurs accepter_forum variées, puis vérifie que
 * condition_sql() sélectionne le bon ensemble d'id dans les deux branches.
 */
final class FiltrageSqlTest extends TestCase
{
    private array $ids = [];

    protected function setUp(): void
    {
        include_spip('base/abstract_sql');
        foreach (['pos', 'pri', 'abo', 'non', ''] as $valeur) {
            $this->ids[$valeur] = sql_insertq('spip_articles', [
                'titre'          => 'AAF test ' . ($valeur ?: 'vide'),
                'statut'         => 'publie',
                'accepter_forum' => $valeur,
            ]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->ids) {
            sql_delete('spip_articles', sql_in('id_article', array_map('intval', $this->ids)));
        }
    }

    private function selectionne(string $where): array
    {
        $rows = sql_allfetsel('id_article', 'spip_articles',
            [$where, sql_in('id_article', array_map('intval', $this->ids))]);
        return array_map('intval', array_column($rows, 'id_article'));
    }

    public function testBrancheGlobalOuvert(): void
    {
        // global ouvert → tout sauf 'non' (le vide hérite, donc inclus).
        $selection = $this->selectionne(articles_avec_forum_condition_sql('pos'));

        $this->assertContains($this->ids['pos'], $selection);
        $this->assertContains($this->ids['abo'], $selection);
        $this->assertContains($this->ids[''],  $selection, 'Le vide hérite du global ouvert');
        $this->assertNotContains($this->ids['non'], $selection);
    }

    public function testBrancheGlobalFerme(): void
    {
        // global fermé → seuls les explicitement ouverts.
        $selection = $this->selectionne(articles_avec_forum_condition_sql('non'));

        $this->assertContains($this->ids['pos'], $selection);
        $this->assertContains($this->ids['pri'], $selection);
        $this->assertNotContains($this->ids[''],  $selection, 'Le vide est exclu si global fermé');
        $this->assertNotContains($this->ids['non'], $selection);
    }
}
```

- [ ] **Step 3 : `tests/integration/MarqueursListeTest.php`** — rend la liste core et vérifie les marqueurs

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Rend prive/objets/liste/articles et vérifie que le marqueur n'apparaît que
 * pour les articles à forum ouvert. Sert aussi de garde sur le markup core :
 * si la regex d'extraction d'id ne matche plus, ce test échoue.
 */
final class MarqueursListeTest extends TestCase
{
    private int $idOuvert;
    private int $idFerme;

    protected function setUp(): void
    {
        include_spip('base/abstract_sql');
        $GLOBALS['meta']['forums_publics'] = 'non'; // global fermé → explicites seuls
        $this->idOuvert = sql_insertq('spip_articles', [
            'titre' => 'AAF ouvert', 'statut' => 'publie', 'accepter_forum' => 'pos',
        ]);
        $this->idFerme = sql_insertq('spip_articles', [
            'titre' => 'AAF ferme', 'statut' => 'publie', 'accepter_forum' => 'non',
        ]);
    }

    protected function tearDown(): void
    {
        sql_delete('spip_articles', sql_in('id_article', [$this->idOuvert, $this->idFerme]));
    }

    public function testMarqueurPresentPourOuvertSeulement(): void
    {
        include_spip('inc/utils');
        $recuperer_fond = charger_fonction('recuperer_fond', 'inc');
        $html = $recuperer_fond('prive/objets/liste/articles', [
            'id_article' => [$this->idOuvert, $this->idFerme],
        ]);

        $this->assertStringContainsString('marqueur-forum-ouvert', $html,
            'Le marqueur doit apparaître pour l\'article ouvert');
        // Le marqueur doit être rattaché à l'id ouvert, pas au fermé.
        $this->assertSame(1, substr_count($html, 'marqueur-forum-ouvert'),
            'Un seul marqueur attendu (article ouvert uniquement)');
    }
}
```

> **Note d'exécution :** si l'assertion sur `id_article` échoue parce que la liste filtre/ignore l'env, ajuster l'env passé (`['where' => ...]` ou critère équivalent) selon le squelette `prive/objets/liste/articles` réel de 4.4.x. L'objectif testé reste : marqueur présent pour l'ouvert, absent pour le fermé.

- [ ] **Step 4 : `tests/integration/OngletArticlesTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class OngletArticlesTest extends TestCase
{
    public function testOngletInjecteSurPageArticles(): void
    {
        include_spip('inc/utils');
        $recuperer_fond = charger_fonction('recuperer_fond', 'inc');
        $html = $recuperer_fond('prive/squelettes/contenu/articles', []);

        $this->assertStringContainsString('exec=articles_avec_forum', $html,
            'L\'onglet doit pointer vers la page dédiée');
    }
}
```

- [ ] **Step 5 : `tests/integration/PageDedieeTest.php`**

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Rend la page dédiée et vérifie qu'elle ne liste que les articles à forum
 * ouvert (l'article fermé ne doit pas apparaître).
 */
final class PageDedieeTest extends TestCase
{
    private int $idOuvert;
    private int $idFerme;

    protected function setUp(): void
    {
        include_spip('base/abstract_sql');
        $GLOBALS['meta']['forums_publics'] = 'non';
        $this->idOuvert = sql_insertq('spip_articles', [
            'titre' => 'AAF page ouvert', 'statut' => 'publie', 'accepter_forum' => 'pos',
        ]);
        $this->idFerme = sql_insertq('spip_articles', [
            'titre' => 'AAF page ferme', 'statut' => 'publie', 'accepter_forum' => 'non',
        ]);
    }

    protected function tearDown(): void
    {
        sql_delete('spip_articles', sql_in('id_article', [$this->idOuvert, $this->idFerme]));
    }

    public function testPageNeListeQueLesOuverts(): void
    {
        include_spip('inc/utils');
        $recuperer_fond = charger_fonction('recuperer_fond', 'inc');
        $html = $recuperer_fond('prive/squelettes/contenu/articles_avec_forum', []);

        $this->assertStringContainsString('AAF page ouvert', $html);
        $this->assertStringNotContainsString('AAF page ferme', $html,
            'L\'article à forum fermé ne doit pas apparaître');
    }
}
```

- [ ] **Step 6 : Lancer toute la suite d'intégration**

Run: `cd /src/plugins/articles_avec_forum && composer tests-integration`
Expected: PASS (PluginActif, FiltrageSql, MarqueursListe, OngletArticles, PageDediee). En cas d'écart de markup core, ajuster fixtures/regex (Tasks 6, 7) puis ré-exécuter unit + intégration.

- [ ] **Step 7 : Commit**

```bash
git add tests/integration/
git commit -m "test: tests d'intégration (filtrage SQL, onglet, marqueurs, page dédiée)"
```

---

## Task 13 : README et finalisation

**Files:**
- Create: `README.md`

- [ ] **Step 1 : Créer `README.md`**

```markdown
# Articles avec forum ouvert

Plugin SPIP (4.4.x, PHP ^8.2) qui met en évidence, dans l'espace privé, les
articles dont le forum est ouvert — quel que soit le mode de modération.

## Fonctionnalités

- Onglet **« Forum ouvert »** sur la page `?exec=articles`, menant à une page
  dédiée listant uniquement ces articles.
- **Marqueur visuel** (icône + infobulle indiquant le mode de modération) à côté
  du titre des articles à forum ouvert, dans toutes les listes de l'espace privé.

Le plugin est purement additif : il ne surcharge aucun squelette du core et
dépend du plugin `forum`.

## Définition « forum ouvert »

Valeur effective ≠ `non` : le champ `accepter_forum` de l'article s'il est non
vide, sinon la configuration globale `forums_publics`.

## Développement et tests

```bash
composer install
composer tests-unit            # tests unitaires (sans SPIP)
composer install-spip-test     # installe SPIP 4.4 + forum dans vendor/
composer tests-integration     # tests sur une vraie instance SPIP
```

## Licence

GNU/GPL.
```

- [ ] **Step 2 : Lancer toute la suite de tests (unit + intégration)**

Run: `cd /src/plugins/articles_avec_forum && composer tests-unit && composer tests-integration`
Expected: tout PASS.

- [ ] **Step 3 : Commit**

```bash
git add README.md
git commit -m "docs: README du plugin articles_avec_forum"
```

- [ ] **Step 4 : Pousser la branche**

```bash
git push origin main
```

Expected: push réussi via SSH (clé `~/.ssh/id_rsa`, compte epilibre-design).

---

## Couverture spec → tâches (auto-revue)

| Exigence spec | Tâche(s) |
|---|---|
| §3 `accepter_effectif` | Task 2 |
| §3 `est_ouvert` | Task 3 |
| §3 `condition_sql` (2 branches) | Task 4 + Task 12 #2 |
| §3 `libelle_moderation` | Task 5 |
| §3 `injecter_onglet` (idempotent, no-op) | Task 6 |
| §3 `injecter_marqueurs` (idempotent, no-op) | Task 7 |
| §4 Flux 1 — page dédiée | Task 10 + Task 12 #5 |
| §4 Flux 2 — onglet via recuperer_fond | Task 9 + Task 12 #4 |
| §4 Flux 3 — marqueurs via recuperer_fond (1 requête, sql_in) | Task 9 + Task 12 #3 |
| §4 CSS via header_prive + icône | Task 9 |
| §4 data string vs ['texte'] | Task 9 (`extraire_texte`) |
| §5 dépendance forum / dégradation | Task 1 (`<necessite>`) + Task 4 (branche fermée) |
| §6 testsuites unit/integration, install-spip-test | Tasks 1, 11, 12 |
| §7 commits étape par étape, dépôt dédié, push SSH | toutes (un commit par tâche) + Task 13 #4 |

**Hors périmètre confirmé (v1)** : autres objets, critère `{forum_ouvert}`, comptage des messages, modération fine — non planifiés (cf. spec §8).
```

