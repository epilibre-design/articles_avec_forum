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
