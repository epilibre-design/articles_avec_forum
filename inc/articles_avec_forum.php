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
