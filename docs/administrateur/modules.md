---
title: Accueil et modules
parent: Guide administrateur
nav_order: 2.5
---

# Accueil et modules

**Où :** **Gestion → Rapports d'intervention**. Depuis la version 3.3.5 (GLPI 11 et GLPI 12), ce menu ouvre
un accueil : les compteurs de ce qui attend, puis une carte par module. Cette page dit comment le mettre en place.

![L'accueil : les compteurs, puis une carte par module](../images/accueil_modules.png)

## Ce qui change

| Avant | Maintenant |
|---|---|
| Liste *Rapports hotline à générer* dans le plugin **Statistiques** | **Déplacée dans RP** : sous-onglet **Rapports hotline** du module **Rapports à générer**. Statistiques ne la contient plus (depuis sa version 1.0.0). |
| Rien pour les rapports d'intervention | **Nouveau** : sous-onglet **Rapports d'intervention**. Les tickets résolus ou clos, avec au moins une tâche, sans rapport et sans crédit consommé. |
| Liens texte en haut de la liste des rapports | Une carte par module sur l'accueil ; une barre **Accueil** en haut de chaque page. |

Les deux listes s'utilisent de la même façon : **Générer** par ligne, génération en masse, signature à distance en
masse avec un seul mail par client. Mode d'emploi : [Rapports à générer](../utilisateur/a-generer.md).

## 1. Mettre à jour RP et Statistiques ensemble

Mettez les deux plugins à jour le même jour : la mise à jour de Statistiques retire son ancienne liste, celle de RP
apporte la nouvelle. Pour Statistiques, **remplacez son dossier** (des fichiers sont retirés). Voir
[Installation et mise à jour](installation.md).

Le sous-onglet **Rapports hotline** demande le plugin **Crédit** : sans lui, seul **Rapports d'intervention** est
proposé.

## 2. Ouvrir les droits

**Administration → Profils**, le profil, onglet **Rapport / Prise en charge**. Une ligne par module :

![Les lignes qui ouvrent les modules de l'accueil](../images/admin_droits_modules.png)

| Module de l'accueil | Ses pages | Il faut |
|---|---|---|
| **Rapports** | Tous les rapports | *Liste des rapports (tableau)* → Lecture |
| **Rapports à générer** | Rapports hotline, Rapports d'intervention | *Rapports à générer* → Lecture |
| **Signature à distance** | Demandes envoyées | *Signature à distance* → Lecture |

Dans **Rapports à générer**, consulter et générer sont deux cases :

| Action | Il faut |
|---|---|
| Consulter les listes | *Rapports à générer* → Lecture |
| **Générer**, un ticket ou en masse | *Rapports à générer* → Créer, et le type (*Rapport hotline*, *Rapport d'intervention*) → Créer, avec les accès individuels |
| **Faire signer à distance**, en masse | Comme **Générer**, et *Signature à distance* → Créer |

En consultation seule, la liste dit en haut quelle case manque. Sans aucune de ces lignes, le menu **Gestion →
Rapports d'intervention** n'apparaît pas. Un changement de droit se voit après un changement de profil ou une
reconnexion.

{: .note }
À la mise à jour vers la 3.3.6, *Rapports à générer* est repris des droits d'avant : *Lecture* pour les profils qui
lisaient la liste des rapports, *Créer* pour ceux qui produisaient aussi des rapports hotline ou d'intervention.
L'ancien droit Statistiques *Rapports hotline à générer*, lui, n'a pas été recopié.

## 3. Régler les modules

**Configuration → Plugins**, cliquez sur **Rapport** (ou **Configuration → Générale**, onglet **Rapport / Prise en
charge**).

![La carte Activation des modules](../images/admin_config_modules.png)

Carte **Activation des modules**, un interrupteur par module, tous allumés d'origine :

| Module | Coupé, cela disparaît |
|---|---|
| **Rapports** | **Tous les rapports** (liste des PDF, renvoi par mail, suppression, supervision des retards), son menu, sa carte d'accueil. Les rapports se produisent toujours depuis le ticket. |
| **Rapports à générer** | Les deux listes, leur menu, leurs cartes d'accueil, la génération en masse. |
| **Signature à distance** | Le bouton **Faire signer à distance** du rapport, la liste **Demandes envoyées**, sa carte, l'envoi groupé, les relances automatiques. Les demandes en attente sont **annulées** (le lien du client ne fonctionne plus) : la page le demande, avec leur nombre, avant d'enregistrer. |

Un module coupé l'est pour tout le monde, quels que soient les droits : ses pages sont refusées même par leur
adresse, et ses lignes de droits sont grisées dans les profils (voir [Droits](droits.md)). Ses données restent.
L'interrupteur **Signature à distance** de RP ne règle que les rapports seuls ; celui de Gestion règle les bons (bon
seul, ou rapport + bons).

Carte **Signature à distance** (réglages communs avec le plugin Gestion), **Mail client : domaines à ne pas
proposer** : vos propres domaines. Les listes s'en servent pour trouver l'**adresse du client** : celle du premier
demandeur du ticket qui en a une hors de ces domaines. Un ticket *sans adresse* est laissé de côté par la signature à
distance en masse.

![La carte Signature à distance](../images/admin_config_distance.png)

Le détail des autres réglages est dans [Configuration du plugin](configuration.md).

## 4. Vérifier

Avec un profil concerné, ouvrez **Gestion → Rapports d'intervention** : l'accueil montre les cartes permises, et la
carte **Rapports à générer** ses deux listes. Les listes s'ouvrent sur des critères d'origine (voir
[Rapports à générer](../utilisateur/a-generer.md)) ; chacun peut les changer et garder les siens par une recherche
sauvegardée marquée par défaut.

Si un module manque : [Dépannage](depannage.md), partie *« Rapports à générer » n'apparaît pas*.
