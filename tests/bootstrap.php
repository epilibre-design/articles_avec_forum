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
