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

## Architecture

Toute la sémantique « ouvert ? » vit dans des fonctions PHP pures
(`inc/articles_avec_forum.php`), testables sans SPIP. Trois flux la consomment :

- une page exec dédiée (`?exec=articles_avec_forum`) qui filtre la liste via un
  fragment `WHERE` SQL ;
- une interception du pipeline `recuperer_fond` pour injecter l'onglet et les
  marqueurs (une seule requête SQL par rendu de liste, pas de N+1) ;
- le pipeline `header_prive` pour charger le CSS du marqueur.

## Développement et tests

```bash
composer install
composer tests-unit            # tests unitaires (sans SPIP)
composer install-spip-test     # installe SPIP 4.4 + forum dans vendor/
composer tests-integration     # tests sur une vraie instance SPIP
```

## Licence

GNU/GPL.
