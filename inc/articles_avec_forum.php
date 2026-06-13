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
