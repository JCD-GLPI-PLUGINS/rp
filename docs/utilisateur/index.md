---
title: Guide utilisateur
nav_order: 2
has_children: true
permalink: /utilisateur/
---

# Guide utilisateur

Ce guide explique, pas à pas, comment produire et faire signer les documents d'un ticket. Chaque page tient en
quelques minutes. Vous n'avez rien à installer ni à régler : c'est le travail de l'administrateur.

## Les quatre documents

| Document | Quand | Qui signe |
|---|---|---|
| **Fiche de prise en charge** | Le client vous confie du matériel (dépôt à l'atelier, enlèvement) | Le client, et vous |
| **Rapport d'intervention** | Fin d'une intervention, sur place ou au comptoir | Le client, et vous |
| **Rapport hotline** | Assistance à distance, par téléphone ou prise en main | Personne par défaut ; le client, si vous le faites signer à distance |
| **Rapport d'atelier** | Le matériel est réparé et repart chez le client | Vous, automatiquement, avec votre signature enregistrée |

Chaque document est un **PDF** : il reprend la description du ticket et les tâches que vous choisissez, porte les
signatures, et se range dans le ticket. Le client peut le recevoir par mail.

## Où se trouve le plugin

| Où | À quoi ça sert |
|---|---|
| Dans chaque **ticket**, l'onglet **Signatures (rapports)** | Les quatre documents du ticket, leur état, les boutons **Générer**. C'est là que vous travaillez au quotidien. |
| **Gestion → Rapports d'intervention** | La liste de tous les documents produits, avec des compteurs, la preuve de chaque signature et le suivi des **signatures à distance**. |
| **Outils → Signature** | Votre signature de technicien, apposée sur vos documents. |
| Sur le **téléphone** | La page mobile du ticket (QR code, lien mobile) et les boutons flottants. |

## Les mots à connaître

- **Générer** : produire le PDF d'un document. **Régénérer** : le refaire, par exemple après une tâche de plus.
- **Charte** : l'habillage du PDF (logo, couleurs, bas de page). L'administrateur en prépare une ou plusieurs.
- **Signature déportée** : faire signer le client sur une tablette posée au comptoir, au lieu de votre écran.
- **Signature à distance** : le client signe depuis un lien reçu par e-mail, sans être en face de vous.
- **QR code** : imprimé sur le rapport d'atelier quand le matériel part en livraison ; il ouvre la page mobile du
  ticket.
- **BL** : bon de livraison, géré par le plugin **Gestion**. Avec lui, le client signe le rapport et les bons ensemble.

## Ce que vous voyez selon vos droits

Vos droits sont réglés par l'administrateur, dans votre profil GLPI. Si un écran de ce guide n'apparaît pas chez vous,
demandez-le à votre administrateur.

| Vous pouvez… | Il vous faut le droit… |
|---|---|
| Voir l'onglet et les documents d'un type | Le type (Fiche de prise en charge, Rapport d'intervention…) → Lecture |
| **Générer** un document | Le type → Créer |
| **Régénérer** un document déjà fait | Le type → Mettre à jour |
| Supprimer définitivement un document | Le type → Purger |
| Ouvrir la page mobile d'un ticket | Interface mobile (QR code) → Lecture |
| Voir et copier le **lien mobile** | Partage du lien mobile depuis le ticket → Lecture |
| Ouvrir **Gestion → Rapports d'intervention** | Liste des rapports (tableau) → Lecture |
| Faire signer un rapport à distance | Signature à distance → Envoyer, relancer, annuler |
| Suivre les demandes de signature à distance | Signature à distance → Suivre les demandes |
| Supprimer une demande annulée, expirée ou refusée | Signature à distance → Supprimer |
| Enregistrer votre signature | Signature technicien |
| Exporter les PDF de plusieurs tickets | Export massif Rapport PDF (action massive) → Créer |

## Les pages de ce guide

1. [L'onglet du ticket](onglet.md) : les cartes, le bandeau **Étape suivante**, ouvrir et supprimer un document
2. [La fiche de prise en charge](prise-en-charge.md)
3. [Le rapport d'intervention](intervention.md) : la page la plus importante
4. [Le rapport hotline](hotline.md)
5. [Le rapport d'atelier et la livraison](atelier.md)
6. [Sur le téléphone](telephone.md) : page mobile, lien mobile, boutons flottants, sans réseau
7. [Faire signer à distance](signature-a-distance.md) : le client signe depuis un lien reçu par e-mail
8. [Retrouver et exporter les rapports](retrouver.md)
9. [Les preuves de signature](preuves.md) : qui a signé, quand, et si le PDF est intact
10. [Votre signature de technicien](signature-technicien.md)
11. [Questions fréquentes et petit lexique](questions.md)
