---
title: Droits par profil
parent: Guide administrateur
nav_order: 2
---

# Droits par profil

**Où :** **Administration → Profils**, choisissez un profil, onglet du plugin.

![Les droits du plugin dans un profil](../images/admin_droits.png)

## Les droits, ligne par ligne

| Ligne | Lecture | Mettre à jour | Créer | Purger |
|---|---|---|---|---|
| **Export massif Rapport PDF (action massive)** | | | Action **Rapport PDF** de la liste des tickets | |
| **Configuration du plugin** | | Sans effet : la configuration demande le droit *Configuration* de GLPI (*Mettre à jour*) | | |
| **Fiche de prise en charge** | Voir la carte et ses documents | Régénérer (plusieurs fiches) | Générer une fiche | Supprimer définitivement (PDF et ligne) |
| **Rapport d'intervention** | idem | idem | idem | idem |
| **Rapport hotline** | idem | idem | idem | idem |
| **Rapport d'atelier** | Voir la carte, et les rapports d'intervention qui concluent l'atelier | Régénérer | Générer ; ouvre aussi la production du rapport d'intervention qui conclut l'atelier | Supprimer définitivement |
| **Interface mobile (QR code)** | Boutons de signature de la page mobile | | | |
| **Partage du lien mobile depuis le ticket** | Champ *Lien mobile* du ticket et lien dans le message de création | | | |
| **Liste des rapports (tableau)** | L'accueil (**Gestion → Rapports d'intervention**) et **Tous les rapports** | Corriger une ligne par l'action de masse **Modifier** de la liste (signataire, mail, « Envoyé par email », date, type de rapport, entité), **Renvoyer par mail** ; ajouter, associer ou dissocier les **documents liés** d'un rapport (les voir : *Lecture* ici et le droit **Documents** de GLPI en lecture) | | Supprimer une ligne |
| **Supervision des rapports en attente** | Compteurs *Ateliers sans rapport d'intervention* | | | |
| **Rapports à générer** | Consulter les listes **Rapports hotline** et **Rapports d'intervention** à générer | | **Générer**, par ligne ou en masse ; il faut aussi *Créer* sur le type de rapport | |
| **Signature à distance** | La liste **Demandes envoyées**, sa carte et son compteur | Actions de masse **Relancer** et **Annuler la demande** de la liste | Dans le ticket, **Faire signer à distance** (envoyer), relancer, annuler ; envoi groupé depuis **Rapports à générer** | **Supprimer définitivement** dans la liste : une demande en attente est d'abord annulée, une demande signée est gardée |
| **Boutons flottants** | Deux cases : *Bouton d'accueil (scanner / rechercher)* et *Bouton sur les tickets* | | | |
| **Signature technicien** | Voir sa signature | La modifier | La créer | La supprimer |

Sous la grille, l'écran rappelle le sens de chaque case.

L'onglet **Signatures (rapports)** du ticket s'affiche avec *Lecture* ou *Créer* sur au moins une des quatre lignes de
document (fiche, rapport d'intervention, rapport hotline, rapport d'atelier), par le profil ou par un accès
individuel. Sans ce droit, l'onglet reste vide, même ouvert par son adresse : un client en interface simplifiée n'y lit
ni les rapports ni les demandes de signature en attente.

**Supervision des rapports en attente** est fermée par défaut, même pour le profil qui installe : elle montre les
ateliers de toutes les entités visibles. Le droit *Configuration* de GLPI (*Mettre à jour*) l'ouvre aussi.

Un profil d'interface simplifiée (Self-Service) ne reçoit aucun droit RP par défaut, même quand on ouvre son onglet
pour la première fois : les rapports lui parviennent par mail ou par les documents du ticket. Si une ancienne
version a coché *Configuration du plugin* pour ce profil, décochez-la : ce droit n'ouvre rien, mais il n'a rien
à y faire.

**Signature à distance** est donnée d'office, à sa création, aux profils qui créent déjà des rapports
d'intervention ou des rapports hotline (Lecture, Créer, Mettre à jour) : décochez-la pour les profils qui ne doivent
pas en envoyer. *Lecture* seule ouvre la liste : un technicien qui n'a que *Créer* envoie, relance et annule depuis
son ticket, sans voir les demandes des autres. *Mettre à jour* et *Purger* agissent dans la
liste : ils vont avec *Lecture*.

**Rapports à générer** (depuis la 3.3.6) : *Lecture* pour consulter les deux listes, *Créer* pour y générer.
Générer demande aussi *Créer* sur le type (et les accès individuels) : la liste n'ouvre jamais plus que le ticket.
La signature à distance en masse demande en plus *Signature à distance → Créer*. À la mise à jour vers la 3.3.6,
*Lecture* est donnée aux profils qui lisaient la liste des rapports, *Créer* à ceux qui produisaient aussi des
rapports hotline ou d'intervention : personne ne perd rien. Cette page remplace l'onglet *Rapports hotline à
générer* du plugin Statistiques, dont le droit n'a pas été recopié.

Sur l'accueil, un module n'apparaît que s'il est allumé dans les réglages et avec le droit d'au moins une de ses
pages : **Rapports** avec *Liste des rapports → Lecture*, **Rapports à générer** avec *Rapports à générer →
Lecture*, **Signature à distance** avec *Signature à distance → Lecture*. Sans aucun de ces droits, l'entrée
**Gestion → Rapports d'intervention** n'apparaît pas. Mise en place pas à pas, avec les réglages :
[Accueil et modules](modules.md).

Deux colonnes ne servent qu'à une ligne : *Bouton d'accueil* et *Bouton sur les tickets*, pour **Boutons
flottants** (GLPI affiche les libellés propres à une ligne comme des colonnes de la grille).

## Module coupé : lignes grisées

Quand un module est coupé dans les réglages (**Activation des modules**), ses lignes passent sous la grille, dans un
bloc grisé **Modules coupés** : **Liste des rapports** et **Supervision** pour **Rapports**, **Rapports à générer**,
**Signature à distance**. Les droits y restent tels quels, mais ne se modifient pas tant que le module est coupé ;
l'enregistrement du profil ne les touche pas. Rallumé, le module retrouve les droits d'avant.

![Les lignes d'un module coupé, grisées sous la grille](../images/admin_droits_coupe.png)

## Droits conseillés

| Profil | Ce qu'il lui faut |
|---|---|
| Technicien | Fiche, Rapport d'intervention, Rapport hotline : Lecture + Créer (+ Mettre à jour pour régénérer) ; Interface mobile ; Partage du lien mobile ; Boutons flottants ; Signature technicien ; Signature à distance : Créer |
| Technicien d'atelier | Comme le technicien, plus **Rapport d'atelier** : Lecture + Créer |
| Hotline | Rapport hotline : Lecture + Créer ; Liste des rapports : Lecture ; Rapports à générer : Lecture + Créer ; Signature à distance : Créer |
| Responsable | Liste des rapports ; Rapports à générer : Lecture ; Supervision des rapports en attente ; Export massif ; Signature à distance : Lecture, Mettre à jour, Purger |
| Administrateur | Tout, dont les droits Purger ; pour configurer le plugin, le droit *Configuration* de GLPI (*Mettre à jour*) |

## Accès individuels par utilisateur

Pour ouvrir ou fermer une fonction à **quelques personnes** sans créer un profil de plus : **Configuration → onglet
Rapport**, carte **Accès individuels par utilisateur**.

![Accès individuels par utilisateur](../images/admin_config_signature.png)

Pour chaque fonction (fiche, rapport d'intervention, hotline, atelier, interface mobile, partage du lien mobile), un
**mode** et une liste d'utilisateurs :

| Mode | Effet |
|---|---|
| **Droits du profil GLPI (par défaut)** | Rien ne change : le profil décide. |
| **Autoriser les utilisateurs sélectionnés** | Les personnes listées ont accès, **même sans** le droit dans leur profil, à tous les niveaux (lecture, création, mise à jour, suppression). |
| **Refuser les utilisateurs sélectionnés** | Les personnes listées **perdent** l'accès, même avec le droit dans leur profil. |

Deux façons de s'en servir :

- droit ouvert dans le profil + **Refuser** quelques personnes ;
- droit fermé dans le profil + **Autoriser** quelques personnes, qui sont alors les seules à y accéder.

Un profil **super-administrateur** (interface standard, droit « Profils » en mise à jour) n'est jamais concerné par ces
règles, même s'il est listé : ses droits de profil font seuls foi. L'export massif et la supervision restent des droits
de profil purs.

La règle s'applique partout : boutons, onglet, page mobile, scanner, bouton flottant, API.
