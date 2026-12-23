---
title: Installation et mise à jour
parent: Guide administrateur
nav_order: 1
---

# Installation et mise à jour

## Prérequis

| Composant | GLPI 11 (branche `GLPI_11`) | GLPI 12 (branche `GLPI_12`) |
|---|---|---|
| GLPI | 11.0.x | 12.0.x |
| Version du plugin | 3.3.x | 3.3.x (même numéro que pour GLPI 11) |
| PHP | 8.2 ou plus | 8.3 ou plus |
| Bibliothèque PDF | Fournie avec le plugin (FPDF) | idem |
| Facultatif | Plugin **Gestion** (bons de livraison, tablettes), plugin **RT** (temps de trajet) | idem |

Les deux séries ne sont pas interchangeables : une version pour GLPI 11 ne s'installe pas sur GLPI 12, et
inversement.

## Installer

1. Téléchargez l'archive de la version qui correspond à votre GLPI, depuis les
   releases du dépôt.
2. Décompressez-la dans le dossier `plugins` de GLPI : le dossier doit s'appeler `rp`.
3. **Configuration → Plugins** : **Installer**, puis **Activer** le plugin **Rapport**.

L'installation crée :

- les tables du plugin (voir [Données](../developpeur/donnees.md)) ;
- le modèle de notification **Rapport PDF**, utilisé pour le mail au client ;
- le droit **Signature à distance**, ses quatre modèles de notification (demande de signature, code de validation,
  copie des documents signés, avis au technicien) et la tâche automatique **esign** (relances, expiration des liens) ;
- les dossiers des PDF dans `files/_plugins/rp/` : `fiches`, `rapports`, `rapportsHotline`, `rapportsPreparation`,
  `rapportsMass` et `logo`. Chaque PDF est rangé par année et par mois : `rapports/2026/novembre/…` ;
- les droits du plugin pour le profil qui installe.

Ouvrez ensuite les droits aux autres profils (voir [Droits](droits.md)) et préparez la charte (voir
[Configuration](configuration.md)). Une installation neuve part avec une seule charte, la **Charte par défaut**, au
bas de page vide : renseignez-le dans cette charte.

## Mettre à jour

1. Remplacez le dossier `plugins/rp` par celui de la nouvelle version.
2. **Configuration → Plugins** : cliquez sur **Mettre à jour** en face du plugin.

En ligne de commande, la mise à jour se lance par `php bin/console plugin:install rp --force` (en tant qu'utilisateur
du serveur web), y compris pour rejouer une version dont le numéro n'a pas changé.

Les migrations de base sont jouées par cette étape ; vos réglages, chartes, signatures et documents sont conservés.
Le journal des modifications (`CHANGELOG.md`) dit, version par version, s'il y a quelque chose à faire après la mise à
jour.

{: .note }
> Les anciennes versions créaient un gabarit **Rapport PDF** de plus à chaque mise à jour. Corrigé depuis la 3.3.3
> (GLPI 11) et la 3.4.1 (GLPI 12, numéro d'avant le numéro commun) ; les doublons déjà créés se suppriment à la main dans **Configuration →
> Notifications → Modèles de notifications** s'ils ne servent à rien.

## Désinstaller

**Configuration → Plugins → Désinstaller** supprime les tables du plugin (réglages, chartes, signatures des
techniciens, historique des rapports), ses droits et son gabarit de notification. Les **PDF déjà produits restent**
dans les documents des tickets.

Les **preuves de signature** et le suivi des demandes à distance ne sont pas supprimés non plus : leurs trois tables
(`glpi_plugin_rp_proofs`, `glpi_plugin_rp_proofevents`, `glpi_plugin_rp_signrequests`) restent dans la base, et une
réinstallation les retrouve.
