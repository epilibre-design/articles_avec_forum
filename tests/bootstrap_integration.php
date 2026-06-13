<?php
declare(strict_types=1);

$spipRoot = dirname(__DIR__) . '/vendor/spip/spip';

if (!defined('_SPIP_TEST_INC'))   { define('_SPIP_TEST_INC',   $spipRoot); }
if (!defined('_SPIP_TEST_CHDIR')) { define('_SPIP_TEST_CHDIR', $spipRoot); }

// Les pipelines du plugin (onglet, marqueurs) ne s'exécutent que dans
// l'espace privé : test_espace_prive() lit la constante _ESPACE_PRIVE.
if (!defined('_ESPACE_PRIVE')) { define('_ESPACE_PRIVE', 1); }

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

// Les squelettes privés rendus via recuperer_fond appellent session_get() ;
// on charge la fonction de session pour éviter une erreur d'exécution.
include_spip('inc/session');
