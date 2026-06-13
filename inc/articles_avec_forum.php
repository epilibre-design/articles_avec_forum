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
        // Le marqueur est inséré À L'INTÉRIEUR de l'ancre, juste avant </a> :
        // dans la liste privée l'ancre titre est en display:block, donc un frère
        // placé après </a> retomberait sous le titre. En enfant inline il reste
        // sur la même ligne et hérite de la couleur du lien.
        //
        // Groupe 1 = ouverture + contenu de l'ancre (motif « tempéré »
        // (?:(?!</a>).)* : traverse les balises internes comme <strong>…</strong>
        // mais s'arrête au PREMIER </a>) ; groupe 2 = le </a> de fermeture.
        // Le lookahead négatif après l'ouverture garantit l'idempotence : si le
        // marqueur est déjà présent dans l'ancre, le motif ne matche pas.
        $motif = '#(<a[^>]*id_article=' . $id . '\b[^>]*>'
            . '(?!(?:(?!</a>).)*marqueur-forum-ouvert)'
            . '(?:(?!</a>).)*)(</a>)#s';

        $marqueur = '<span class="marqueur-forum-ouvert" title="'
            . htmlspecialchars($libelle, ENT_QUOTES) . '">'
            . articles_avec_forum_icone_svg() . '</span>';

        $html = preg_replace_callback($motif, static function (array $m) use ($marqueur): string {
            return $m[1] . $marqueur . $m[2];
        }, $html, 1);
    }

    return $html;
}

/**
 * Icône SVG inline du marqueur « forum ouvert ».
 *
 * Embarquée dans le HTML (et non chargée via un mask CSS externe) afin que le
 * marqueur reste visible même si la feuille de style du plugin n'est pas chargée
 * ou est servie depuis le cache navigateur. Dimensionnée en `1em` et peinte en
 * `currentColor` : elle suit la taille et la couleur du lien titre hôte.
 */
function articles_avec_forum_icone_svg(): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"'
        . ' width="1em" height="1em" fill="currentColor"'
        . ' aria-hidden="true" focusable="false">'
        . '<path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/>'
        . '</svg>';
}

/**
 * Ajoute un onglet (<li>) dans la première barre d'onglets <ul> du HTML fourni.
 *
 * Idempotent : ne ré-injecte pas si l'URL est déjà présente. No-op si aucun
 * <ul> n'est trouvé (balisage core inattendu → dégradation silencieuse).
 */
function articles_avec_forum_injecter_onglet(string $html, string $url, string $label): string
{
    // L'URL est échappée pour l'attribut href (les URL SPIP contiennent des &).
    $url_echappee = htmlspecialchars($url, ENT_QUOTES);

    // Déjà injecté ? (idempotence basée sur l'URL échappée telle qu'écrite)
    if (str_contains($html, $url_echappee)) {
        return $html;
    }

    $li = '<li class="articles_avec_forum-onglet"><a href="' . $url_echappee . '"><span>'
        . htmlspecialchars($label, ENT_QUOTES) . '</span></a></li>';

    // Insère juste avant la première fermeture </ul>.
    $pos = strpos($html, '</ul>');
    if ($pos === false) {
        return $html;
    }

    return substr($html, 0, $pos) . $li . substr($html, $pos);
}
