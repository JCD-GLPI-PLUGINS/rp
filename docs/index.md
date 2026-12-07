---
title: Accueil
nav_order: 1
permalink: /
---

# Rapports d'intervention

RP est un plugin pour GLPI qui produit, depuis le ticket, les **documents remis au client** : la **fiche de prise en
charge** quand il vous confie du matériel, le **rapport d'intervention** qu'il signe en fin d'intervention, le
**rapport hotline** d'une assistance à distance et le **rapport d'atelier** d'une réparation. Chaque document est un
PDF signé, rangé dans le ticket et, si vous le voulez, envoyé au client par mail.

![L'onglet du plugin dans un ticket](images/onglet_atelier.png)

## Par où commencer ?

| Vous êtes… | Lisez | Ce que vous y trouverez |
|---|---|---|
| **Utilisateur** : technicien, accueil, atelier, hotline | [Guide utilisateur](utilisateur/index.md) | Faire signer chaque document, pas à pas, au bureau comme sur le téléphone |
| **Administrateur** : vous installez et réglez le plugin | [Guide administrateur](administrateur/index.md) | Installation, droits, réglages des PDF, chartes, mails, API |
| **Développeur** : vous reprenez le code | [Documentation développeur](developpeur/index.md) | Architecture, flux de génération, données, tests, différences GLPI 11 / 12 |

## Le parcours d'un matériel confié, en une image

```mermaid
flowchart LR
    A["Fiche de prise en charge<br/>signée au dépôt"] --> B["Réparation<br/>(tâches du ticket)"]
    B --> C["Rapport d'atelier<br/>signé par le technicien"]
    C -->|"Il part en livraison"| D["QR code scanné<br/>chez le client"]
    C -->|"Le client repart avec"| E["Rapport d'intervention<br/>signé au comptoir"]
    D --> E
    E --> F["PDF dans le ticket<br/>et mail au client"]
```

Pour une intervention sur place, il n'y a qu'une étape : le **rapport d'intervention**, signé par le client en fin de
visite. Pour une assistance à distance, le **rapport hotline**. Avec le plugin **Gestion**, le client signe le rapport
**et** les bons de livraison en une seule fois.

## Nouveau dans la version 3.3.8

- **Correctifs de sécurité** : l'onglet *Signatures (rapports)* vérifie de nouveau le droit de l'onglet ;
  `front/cri.send.php` est désactivé ; un rapport ne prend plus que les suivis du ticket.
- **Droits Self-Service** : un profil d'interface simplifiée ne reçoit plus d'office *Configuration du plugin*.
- **Carte *Signature déportée (tablette)*** (plugin Gestion) : elle suit la règle de Gestion et disparaît quand le
  module *Bons de livraison* est coupé ; avec Gestion 1.8.9, un refus s'y affiche en une phrase
  ([Fiche de prise en charge](utilisateur/prise-en-charge.md)).
- **Avec Gestion 1.8.9** : le compte de l'application tablette doit avoir *Documents à signer → Signer* dans Gestion
  ([API et applications](administrateur/api.md)).
- **Une action à la main**, une seule fois : *Administration › Profils › Self-Service*, onglet *Rapport / Prise en
  charge* : décocher *Configuration du plugin*, puis *Sauvegarder*. De même pour chaque autre profil d'interface
  simplifiée ([Droits](administrateur/droits.md)).

## Nouveau dans la version 3.3.7

- **Documents liés** à un rapport : ajouter un fichier ou associer un document de GLPI, visibles des deux côtés, jamais
  envoyés au client ([Retrouver et exporter les rapports](utilisateur/retrouver.md#les-documents-liés)).
- **Scanner / Rechercher** de l'accueil trouve aussi les bons de Sage (avec le plugin Gestion).

## Nouveau dans la version 3.3.6

- **Activation des modules** : chaque module (**Rapports**, **Rapports à générer**, **Signature à distance**) s'allume
  ou se coupe dans les réglages ; coupé, il disparaît partout et ses droits sont grisés dans les profils.
- **Droit « Rapports à générer »** : consulter (Lecture) et générer (Créer) sont deux cases.
- **Signature à distance** : une case par geste — suivre (Lecture), envoyer depuis le ticket (Créer), relancer et
  annuler en masse (Mettre à jour), supprimer (Purger).

Mise en place : [Accueil et modules](administrateur/modules.md) et [Droits](administrateur/droits.md).

## Nouveau dans la version 3.3.5

- **Accueil en modules** : **Gestion → Rapports d'intervention** ouvre les compteurs, puis une carte par module.
- **Rapports hotline à générer** : la liste quitte le plugin Statistiques et rejoint RP.
- **Nouveau : rapports d'intervention à générer**, présentés et utilisés comme les rapports hotline.
- **Envoi groupé** : plusieurs rapports du même client, un seul mail et un seul code.

Mode d'emploi : [Rapports à générer](utilisateur/a-generer.md). Mise en place (droits, réglages) :
[Accueil et modules](administrateur/modules.md).

## Versions

| GLPI | Version du plugin | Branche |
|---|---|---|
| GLPI 11.0.x | 3.3.8 | `GLPI_11` |
| GLPI 12.0.x | 3.3.8 | `GLPI_12` |

Les écrans sont les mêmes dans les deux versions. Les captures de cette documentation viennent d'une instance de
test : **toutes les données sont fictives** (clients, tickets, matériel, signatures).
