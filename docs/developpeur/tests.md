---
title: Tests et CI
parent: Documentation développeur
nav_order: 3
---

# Tests et CI

Le workflow `.github/workflows/ci.yml` est prévu pour tourner à chaque poussée sur la branche (`GLPI_11` ou
`GLPI_12`), sur les demandes de fusion, et à la demande (*workflow_dispatch*).
Quand Actions est coupé dans le dépôt, la CI ne tourne pas. Lancez au moins la syntaxe et le test des règles avant chaque version.

| Tâche | Ce qu'elle vérifie |
|---|---|
| **Syntaxe** | `php -l` sur chaque fichier, PHP 8.2 à 8.5 (GLPI 11) ou 8.3 à 8.5 (GLPI 12). |
| **GLPI — installation** | Vrai GLPI (11.0.12 ou 12.0.1) sur MariaDB, plugin installé et activé. |
| **GLPI — mise à jour** | Même chose en partant de la dernière release de la branche, puis `plugin:install --force`. |
| **Chargement des classes** | `.github/ci/load_classes.php` : chaque classe chargée contre le code de GLPI. |
| **Parcours des pages** | `.github/ci/smoke.py` : pages et onglets de GLPI (ticket, configuration, profil, préférences…) et pages du plugin ; échoue sur une erreur 500 ou une ligne nouvelle dans `php-errors.log`. |
| **Règles du plugin** | `.github/ci/test_regles.php` (ci-dessous). |
| **Plusieurs numéros de série** | `.github/ci/test_materiels.php` : détection, liste confirmée, envoi différé, numéro corrigé, limite de 100, champs d'avant, API, reprise des anciens numéros. |
| **Failles des dépendances** | `composer audit` ; non bloquant. |

## Le test des règles

`php .github/ci/test_regles.php <dossier GLPI>` démarre le noyau de GLPI et vérifie :

| Règle | Contrôle |
|---|---|
| Configuration | Chaque requête écrite en dur dans l'écran de configuration ne cite que des colonnes existantes, et passe réellement sur la base. |
| Installation neuve | Pas de coordonnées de société dans le pied de page par défaut. |
| Nom du client prérempli | Le commentaire de l'entité est ramené sur une ligne. |
| Mot de passe de session | Absent de la tâche du ticket (format actuel et ancien format), présent sur la fiche ; création et mise à jour de la tâche passent par le masquage. |
| Fiche en vrai HTML | Plus de balises encodées ; valeurs échappées. |
| Personne en charge du matériel | Lue dans le texte du ticket : lignes « Nom » / « Prénom » de l'app Technicien, « Contact : … », « Utilisateur : … » ; reprise de la fiche déjà faite sur le ticket ; jamais un libellé pris pour un nom. |
| Écritures dans GLPI | Aucun `addslashes()` dans le générateur, l'export massif et l'archive ZIP. |
| Libellés et code | Plus de coquilles connues dans la configuration ; aucune adresse de serveur interne dans le code. |
| Carte *Signature déportée* (Gestion) | La fenêtre ne l'affiche que par `PluginRpCri::canShowGestionRemoteCard()` : `pluginRpGestionUsable()`, puis `PluginGestionRemoteSign::canTrigger()` derrière `method_exists` ; sans utilisateur connecté, carte cachée, sans erreur. |
| Script de Gestion dans la fenêtre | Dans `inc/cri.class.php`, chaque mention de `scripts_gestion.js` et de `window.GLPI_PLUG_RP` (hors commentaires) est dans un bloc dont la condition appelle `pluginRpGestionUsable()`, et non plus `Plugin::isPluginActive("gestion")` seul. |
| Fonctions dans une méthode | Plus de `isCurrentUserAuthorized()` ; toute fonction nommée déclarée dans une fonction est gardée par `function_exists()` (sinon « Cannot redeclare » au second affichage). |
| Contrôle départ | Le contrôle passe avant toute écriture dans `cripdf.form.php` ; le plugin n'appelle que la façade `PluginControledepartPasserelle` ; sans Contrôle départ, tout passe. |
| Scanner / Rechercher | Dans `ajax/scan.php`, chaque bon trouvé par son numéro passe `rp_scan_bl_visible()` avant d'être montré, et les deux requêtes lisent `entities_id` ; `rp_scan_bl_visible()` suit `PluginGestionCri::canAccessBl()` quand Gestion l'a (sinon : ticket lisible, ou entité du bon). |

La génération des PDF n'a pas de test automatique : elle se vérifie en produisant chaque document sur le GLPI 12 de
test (tickets fictifs MAIRIEEXEMPLE et CABINETDEMO : fiche, atelier avec QR code, signature sur téléphone, hotline,
export massif, génération et signature à distance en masse, envoi groupé, accueil selon les droits) avant toute mise en production, puis en comparant le journal `php-errors.log` avant et après.

## Avant de pousser

- `php -l` sur les fichiers touchés et `node --check public/js/*.js` ;
- fins de ligne : tous les fichiers sont en LF (Unix), `inc/cri.class.php` compris ; les garder ainsi, et contrôler
  avec `git ls-files --eol` ;
- appliquer d'abord sur `GLPI_12`, puis sur `GLPI_11` : les deux branches reçoivent les mêmes corrections ;
- monter `PLUGIN_RP_ASSETS_REV` si un fichier de `public/js` ou `public/css` change.

## Publier une version

1. Monter `PLUGIN_RP_VERSION` dans `setup.php` et écrire la section du `CHANGELOG.md`.
2. Si la base change : ajouter le script de migration dans `install/` et son appel dans `hook.php`, garder la mise à
   jour rejouable. Le contrôler sur des bases neuves, jamais sur une base en service : une installation neuve et une
   montée depuis la version précédente (et depuis une version plus ancienne) doivent donner la même base (tables,
   colonnes, index, vues, droits, réglages, chartes), et rejouer l'installation (`plugin:install --force`) ne doit
   plus rien changer. Le `CREATE TABLE` d'une installation neuve suit les types que la migration pose.
3. Lancer les tests (voir plus haut), pousser sur la branche, puis créer la release (`rp-x.y.z_glpi11` et
   `rp-x.y.z_glpi12`, même numéro sur les deux branches) avec l'archive du dossier `rp`.
