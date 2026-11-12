# Rapports d'intervention (RP)

[![Documentation](https://img.shields.io/badge/documentation-en%20ligne-1f6feb?style=for-the-badge)](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/index.md) ![GLPI](https://img.shields.io/badge/GLPI-10%20%7C%2011%20%7C%2012-0e8a16) ![Licence](https://img.shields.io/badge/licence-GPL%20v2%2B-6e7781)

> 📖 **Documentation complète : [lire la documentation](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/index.md)**
>
> Guide utilisateur pas à pas, guide administrateur et documentation développeur, avec des captures.

RP est un plugin pour GLPI qui produit, depuis le ticket, les documents remis au client : la **fiche de prise en charge** du matériel confié, le **rapport d'intervention** signé en fin d'intervention, le **rapport hotline** d'une assistance à distance et le **rapport d'atelier** d'une réparation. Chaque document est un PDF signé, rangé dans le ticket et, si vous le voulez, envoyé au client par mail.

![L'onglet du plugin dans un ticket](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/images/onglet_atelier.png)

## Ce que fait le plugin

- **Fiche de prise en charge** : le reçu signé du matériel confié (accessoires, sauvegarde, session).
- **Rapport d'intervention** : les tâches choisies, signé par le client à l'écran, sur une tablette ou sur le téléphone ; avec le plugin Gestion, en une seule signature avec les bons de livraison.
- **Rapport hotline** : le compte rendu d'une assistance à distance.
- **Rapport d'atelier** : la réparation, signée par le technicien, avec un QR code pour faire signer la livraison.
- **Sur le téléphone** : page mobile du ticket, boutons flottants, scanner, signatures gardées sans réseau.
- **Envoi et export** : PDF envoyé au client par mail, rapports de plusieurs tickets en une archive ZIP, API pour les applications.

## Versions

| GLPI | Branche | Version du plugin | Téléchargement |
|---|---|---|---|
| 12.0.x | [`GLPI_12`](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_12) | 3.4.1 | pas encore publiée |
| 11.0 à 11.2 | [`GLPI_11`](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11) | 3.3.3 | [rp-GLPI_11-3.3.3](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/releases/tag/rp-GLPI_11-3.3.3) |
| 10.0 à 10.2 | [`GLPI_10`](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_10) | 3.1.1 (figée) | [rp-3.1.1](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/releases/tag/rp-3.1.1) |

Prenez la version qui correspond à votre GLPI : une version prévue pour une série de GLPI ne s'installe pas sur une autre.
La version pour GLPI 10 est figée : elle ne reçoit plus de correctifs. Seules les versions pour GLPI 11 et GLPI 12 évoluent.

## Prérequis

- GLPI : la série indiquée dans le tableau des versions, avec la version de PHP qu'elle demande.
- La bibliothèque PDF (FPDF) est fournie avec le plugin : rien à installer en plus.
- Facultatif : le plugin **Gestion** (bons de livraison, tablettes de signature), le plugin **RT** (temps de trajet sur les rapports).

## Installation

1. Téléchargez l'archive de la version qui correspond à votre GLPI (tableau ci-dessus).
2. Décompressez-la dans le dossier `plugins` de GLPI : le dossier doit s'appeler `rp`.
3. Dans GLPI, ouvrez **Configuration > Plugins**, cliquez sur **Installer**, puis sur **Activer**.

Pour une mise à jour, les droits et les réglages, suivez le [guide administrateur](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/administrateur/index.md).

## Documentation

- [Guide utilisateur](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/utilisateur/index.md) : fiche, rapport d'intervention, hotline, atelier et livraison, téléphone, signature du technicien
- [Guide administrateur](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/administrateur/index.md) : installation, droits, accès individuels, réglages des PDF, chartes, mails, API, dépannage
- [Documentation développeur](https://jcd-forgejo.francecentral.cloudapp.azure.com/GLPI_PLUGIN_JORIS/rp/src/branch/GLPI_11/docs/developpeur/index.md) : architecture, flux de génération, données, tests, différences entre GLPI 11 et GLPI 12

## Licence

Distribué sous licence GNU GPL v2 ou ultérieure, comme l'indiquent les en-têtes des fichiers. © JCD Groupe — Joris Reinert.
