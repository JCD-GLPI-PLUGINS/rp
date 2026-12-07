---
title: Documentation développeur
nav_order: 4
has_children: true
permalink: /developpeur/
---

# Documentation développeur

Pour qui reprend le code du plugin. Clé technique : `rp` (dossier, tables, droits) ; nom affiché : « Rapport » ;
onglet du ticket : « Signatures (rapports) » ; menus : *Gestion → Rapports d'intervention* et *Outils → Signature*.

| Page | Contenu |
|---|---|
| [Architecture](architecture.md) | Fichiers, classes, crochets GLPI, accueil et modules, Rapports à générer, envoi groupé, flux de génération (schémas), étape suivante, accès |
| [Données](donnees.md) | Tables, dossiers de fichiers, configuration, droits |
| [Tests et CI](tests.md) | Ce que vérifie la CI, le test des règles, publier une version |

Le `README.md` du dépôt présente le plugin ; le `CHANGELOG.md` garde l'historique et les notes de conception de
chaque version.

## En bref

- Un **document** est un PDF produit par `front/cripdf.form.php`, rangé comme document GLPI du ticket, et décrit par
  une ligne de `glpi_plugin_rp_cridetails` (`type` : 0 fiche, 1 rapport d'intervention, 2 hotline, 3 atelier).
- Toutes les portes (onglet, bandeau, bouton flottant, scanner, page mobile) ouvrent la **même fenêtre**, chargée par
  `ajax/cri.php` ; elle poste vers le même générateur. L'API (`public/api/*.php`) rejoue ce générateur avec la session
  de l'utilisateur.
- L'**étape suivante** est calculée à un seul endroit, `PluginRpTicketActions::build()`, pour l'onglet, le bouton
  flottant et le scanner.
- Les **droits** passent par `PluginRpAccess::canUse()` : droit de profil, corrigé par les règles individuelles
  (*Autoriser* / *Refuser*), jamais appliquées à un super-administrateur.
- Avec le plugin **Gestion**, le rapport et les bons de livraison se signent ensemble ; chaque plugin fonctionne seul
  et n'interroge les tables de l'autre que si elles existent. `pluginRpGestionUsable()` (`setup.php`) dit si Gestion
  est utilisable : actif, module *Bons de livraison* allumé. Sa réponse n'est retenue pour la requête qu'une fois les
  classes de Gestion chargeables : GLPI initialise les plugins dans l'ordre de leur installation, et RP peut passer
  avant Gestion (3.3.8).
- L'**accueil** (`front/index.php`, `PluginRpHub`) ouvre l'entrée du menu : compteurs, puis une carte par module
  (*Rapports*, *Rapports à générer*, *Signature à distance*), selon les droits et les interrupteurs.
- **Rapports à générer** : deux listes natives sur des vues SQL ; la génération et la signature à distance en masse
  passent par la même fenêtre et le même générateur que depuis le ticket, ticket par ticket (`front/togenerate.job.php`).
- **Envoi groupé** : plusieurs documents d'un même client partent dans un seul mail, avec un seul code
  (`PluginRpProof`, enveloppe `kind = 'group'`).

## Deux branches, deux versions de GLPI

| Branche | GLPI | Version | Particularités |
|---|---|---|---|
| `GLPI_11` | 11.0.x | 3.3.x | Branche par défaut ; ce site est publié depuis son dossier `docs/`. Jetons CSRF (`ajax/csrf.php`, en-tête `X-Glpi-Csrf-Token` pour le rejeu hors ligne et les appels de *Rapports à générer*) ; API de GLPI v2.2 (`/api.php/v2.2/token`). |
| `GLPI_12` | 12.0.x | 3.3.x | Propriétés typées (`static string $rightname`…) ; pas de jeton CSRF (contrôle `Sec-Fetch-Site` / `Origin`), `ajax/csrf.php` supprimé ; API retirées par GLPI 12 remplacées (`Plugin::getWebDir()`, `Html::entities_deep()`, `Toolbox::sendFile()`, `Sanitizer`…) ; API v3 (`/api.php/v3.0/token`), session temporaire pour `ticket_prepare` ; taille des documents renseignée. |

Toute correction se fait sur les **deux** branches. La révision des fichiers JS/CSS (`PLUGIN_RP_ASSETS_REV` dans
`setup.php`) est montée à chaque modification d'un fichier de `public/js` ou `public/css` : elle force les navigateurs à
recharger le fichier sans changer la version du plugin.
