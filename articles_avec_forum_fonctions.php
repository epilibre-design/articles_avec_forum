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
