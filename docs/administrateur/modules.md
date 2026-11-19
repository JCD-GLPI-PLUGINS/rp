---
title: Accueil et modules
parent: Guide administrateur
nav_order: 2.5
---

# Accueil et modules

**Où :** **Gestion → Rapports d'intervention**. Depuis la version 3.4.3 (GLPI 12) et 3.3.5 (GLPI 11), ce menu ouvre
un accueil : les compteurs de ce qui attend, puis une carte par module. Cette page dit comment le mettre en place.

![L'accueil : les compteurs, puis une carte par module](../images/accueil_modules.png)

## Ce qui change

| Avant | Maintenant |
|---|---|
| Liste *Rapports hotline à générer* dans le plugin **Statistiques** | **Déplacée dans RP** : sous-onglet **Rapports hotline** du module **Rapports à générer**. Statistiques ne la contient plus (depuis sa version 1.1.0 pour GLPI 12, 1.0.0 pour GLPI 11). |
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

**Administration → Profils**, le profil, onglet **Rapport / Prise en charge**. Deux lignes ouvrent les modules :

![Les deux lignes qui ouvrent les modules de l'accueil](../images/admin_droits_modules.png)

| Module de l'accueil | Ses pages | Il faut |
|---|---|---|
| **Rapports** | Tous les rapports | *Liste des rapports (tableau)* → Lecture |
| **Rapports à générer** | Rapports hotline, Rapports d'intervention | *Liste des rapports (tableau)* → Lecture |
| **Signature à distance** | Demandes envoyées | *Signature à distance* → Suivre les demandes |

Dans **Rapports à générer**, chaque action garde ses droits habituels :

| Action | Il faut en plus |
|---|---|
| **Générer**, un ticket ou en masse | Le type (*Rapport hotline*, *Rapport d'intervention*) → Créer, et les accès individuels |
| **Faire signer à distance**, en masse | Le type → Créer, et *Signature à distance* → Envoyer, relancer, annuler |

Aucun droit nouveau. Sans aucune de ces lignes, le menu **Gestion → Rapports d'intervention** n'apparaît pas. Un
changement de droit se voit après un changement de profil ou une reconnexion.

{: .note }
L'ancien droit Statistiques *Rapports hotline à générer* est effacé par la mise à jour de Statistiques et **n'est pas
recopié** dans RP. Donnez *Liste des rapports (tableau) → Lecture* aux profils qui s'en servaient ; ce droit ouvre
aussi **Tous les rapports**.

## 3. Régler les modules

**Configuration → Plugins**, cliquez sur **Rapport** (ou **Configuration → Générale**, onglet **Rapport / Prise en
charge**).

![La carte Modules](../images/admin_config_modules.png)

- Carte **Modules**, **Rapports à générer** : *Non* retire le module de l'accueil et du menu, et ses deux listes ne
  s'ouvrent plus. *Oui* d'origine.
- Carte **Signature à distance**, **Activer la signature à distance** : allume ou éteint le module **Signature à
  distance** et l'action de masse du même nom. Réglage commun avec le plugin Gestion.
- Même carte, **Mail client : domaines à ne pas proposer** : vos propres domaines. Les listes s'en servent pour
  trouver l'**adresse du client** : celle du premier demandeur du ticket qui en a une hors de ces domaines. Un ticket
  *sans adresse* est laissé de côté par la signature à distance en masse.

![La carte Signature à distance](../images/admin_config_distance.png)

Le module **Rapports** reste toujours là. Le détail des autres réglages est dans
[Configuration du plugin](configuration.md).

## 4. Vérifier

Avec un profil concerné, ouvrez **Gestion → Rapports d'intervention** : l'accueil montre les cartes permises, et la
carte **Rapports à générer** ses deux listes. Les listes s'ouvrent sur des critères d'origine (voir
[Rapports à générer](../utilisateur/a-generer.md)) ; chacun peut les changer et garder les siens par une recherche
sauvegardée marquée par défaut.

Si un module manque : [Dépannage](depannage.md), partie *« Rapports à générer » n'apparaît pas*.
