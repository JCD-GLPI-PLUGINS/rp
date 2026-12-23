# Rapports d'intervention (RP)

[![Documentation](https://img.shields.io/badge/documentation-en%20ligne-1f6feb?style=for-the-badge)](https://jcd-glpi-plugins.github.io/rp/) ![GLPI](https://img.shields.io/badge/GLPI-10%20%7C%2011%20%7C%2012-0e8a16) ![Licence](https://img.shields.io/badge/licence-GPL%20v3%2B-6e7781)

> 📖 **Documentation complète : [lire la documentation](https://jcd-glpi-plugins.github.io/rp/)**
>
> Guide utilisateur pas à pas, guide administrateur et documentation développeur, avec des captures.

RP est un plugin pour GLPI qui produit, depuis le ticket, les documents remis au client : la **fiche de prise en charge** du matériel confié, le **rapport d'intervention** signé en fin d'intervention, le **rapport hotline** d'une assistance à distance et le **rapport d'atelier** d'une réparation. Chaque document est un PDF signé, rangé dans le ticket et, si vous le voulez, envoyé au client par mail.

![L'onglet du plugin dans un ticket](docs/images/onglet_atelier.png)

## Ce que fait le plugin

- **Fiche de prise en charge** : le reçu signé du matériel confié (accessoires, sauvegarde, session).
- **Rapport d'intervention** : les tâches choisies, signé par le client à l'écran, sur une tablette ou sur le téléphone ; avec le plugin Gestion, en une seule signature avec les bons de livraison.
- **Rapport hotline** : le compte rendu d'une assistance à distance.
- **Rapport d'atelier** : la réparation, signée par le technicien, avec un QR code pour faire signer la livraison.
- **Sur le téléphone** : page mobile du ticket, boutons flottants, scanner, signatures gardées sans réseau.
- **Envoi et export** : PDF envoyé au client par mail, rapports de plusieurs tickets en une archive ZIP, API pour les applications.
- **Signature à distance** : le client signe le rapport depuis un lien reçu par e-mail, avec un code de validation, sans compte GLPI ; plusieurs rapports du même client partent dans un seul mail.
- **Accueil en modules** : compteurs de ce qui attend, puis une carte par module (Rapports, Rapports à générer, Signature à distance), selon les droits du profil.
- **Rapports hotline à générer, déplacés de Statistiques** : la liste des tickets facturés en crédit sans rapport hotline quitte le plugin Statistiques et rejoint RP (module *Rapports à générer*).
- **Nouveau : rapports d'intervention à générer** : les tickets résolus ou clos, avec au moins une tâche, sans rapport. Les deux listes se génèrent ou partent en signature à distance, un par un ou en masse.
- **Preuve de signature** : chaque signature garde sa preuve (signataire, date, appareil, empreinte du PDF, journal des étapes), avec sa référence imprimée sur le PDF.

## Versions

| GLPI | Branche | Version du plugin | Téléchargement |
|---|---|---|---|
| 12.0.x | `GLPI_12` | 3.3.10 | `rp-3.3.10_glpi12` |
| 11.0 et 11.1 | `GLPI_11` | 3.3.10 | `rp-3.3.10_glpi11` |
| 10.0 à 10.2 | `GLPI_10` | 3.1.1 (figée) | `rp-3.1.1` |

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

Pour une mise à jour, les droits et les réglages, suivez le [guide administrateur](https://jcd-glpi-plugins.github.io/rp/administrateur/).

## Documentation

- [Guide utilisateur](https://jcd-glpi-plugins.github.io/rp/utilisateur/) : fiche, rapport d'intervention, hotline, atelier et livraison, téléphone, signature du technicien, signature à distance, preuves de signature
- [Guide administrateur](https://jcd-glpi-plugins.github.io/rp/administrateur/) : installation, droits, accès individuels, réglages des PDF, chartes, mails, API, dépannage
- [Documentation développeur](https://jcd-glpi-plugins.github.io/rp/developpeur/) : architecture, flux de génération, données, tests, différences entre GLPI 11 et GLPI 12
- [Journal des modifications](CHANGELOG.md)

## Licence

Distribué sous licence GNU GPL v3 ou ultérieure. © JCD Groupe — Joris Reinert. Le texte complet est dans le fichier [LICENSE](LICENSE). Une partie des fichiers vient de code publié sous GPL v2 ou ultérieure : cette licence permet de le distribuer sous GPL v3 ou ultérieure, et leurs en-têtes d'origine sont gardés.
