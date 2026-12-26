---
title: Avec Contrôle départ
parent: Guide utilisateur
nav_order: 5.5
---

# Avec Contrôle départ

**Contrôle départ** est un autre plugin. Il vérifie qu'un PC a été contrôlé avant de partir. S'il est installé, une carte
**Contrôle départ** s'ajoute dans les fenêtres de RP. Sans lui, rien ne change.

## Dans le rapport d'atelier

![La liste d'un PC dans le rapport d'atelier](../images/controle_depart_atelier.png)

Si l'administrateur fait contrôler ce rapport, une courte liste s'affiche pour chaque PC de la partie **Matériel** : type d'appareil, PC ouvert ou non, puis **OK**,
**Défaut** ou **Non applicable** pour chaque point. Un défaut demande une phrase.

- Un PC ajouté dans **Matériel** ajoute sa liste. Un numéro corrigé garde les réponses. Corrigé sur la fiche de Contrôle départ, il
  l'est aussi dans le rapport.
- Un défaut est enregistré, mais aucune demande ne part : la carte le dit.
- **Génération du PDF** enregistre le contrôle, produit le rapport et prévient les responsables. Réponse oubliée : rien n'est
  envoyé, la fenêtre dit laquelle et garde la saisie.
- Le PDF imprime le résultat de chaque PC.

**Il part en livraison** : au niveau 4, la tâche de livraison se crée quand **tous** les PC du ticket sont validés. Avant, le choix est
noté. Au niveau 3, elle se crée tout de suite. Si vous choisissez ensuite **Le client repart avec**, cette livraison est annulée et la fenêtre le dit. Un PC envoyé
chez le constructeur attend son retour et son nouveau contrôle.

## Dans le rapport d'intervention

L'administrateur choisit les rapports contrôlés. Pas de carte ici ? Votre rapport d'intervention se signe comme avant. Un bon de
livraison signé avec lui attend toujours la validation de son PC.

![Signature fermée, en attente d'un responsable](../images/controle_depart_ferme.png)

| Ce que montre la carte | Ce que vous faites |
|---|---|
| **Validé** | Faites signer |
| **En attente d'un responsable** | La signature est fermée. Elle s'ouvre toute seule dès la validation : gardez la fenêtre ouverte |
| Une liste à remplir | Répondez, puis **Demander la validation** |
| **Refusé** | Corrigez, puis refaites le contrôle dans la carte |

Un rapport **sans signature du client** se produit toujours : ce n'est qu'un document, le PC ne part pas avec.

Quand le client signe le rapport, ses PC sont notés **partis**. Un PC qui est sur un bon de livraison pas encore signé part avec
ce bon.

## À distance, sur tablette, sans réseau

- **Signature à distance** : la demande part seulement si le PC est validé. Si la validation est annulée ensuite, la page du client
  dit que le document n'est pas encore prêt. Le même lien resservira.
- **Tablette** : même règle.
- **Sans réseau** : la signature est **toujours gardée**. À son arrivée, au niveau 4, un PC pas validé est noté « départ non contrôlé »
  et les responsables sont prévenus.

## Sur le téléphone

La page ouverte par le QR code dit si le PC attend encore. Le bouton **Livré — faire signer** s'ouvre tout seul à la validation. Si
l'administrateur ne fait pas contrôler votre rapport d'intervention, le bouton reste ouvert pour lui, et la page ne parle que des bons
de livraison qui attendent.
