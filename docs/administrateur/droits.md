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
| **Configuration du plugin** | | Ouvrir et modifier la configuration | | |
| **Fiche de prise en charge** | Voir la carte et ses documents | Régénérer (plusieurs fiches) | Générer une fiche | Supprimer définitivement (PDF et ligne) |
| **Rapport d'intervention** | idem | idem | idem | idem |
| **Rapport hotline** | idem | idem | idem | idem |
| **Rapport d'atelier** | Voir la carte, et les rapports d'intervention qui concluent l'atelier | Régénérer | Générer ; ouvre aussi la production du rapport d'intervention qui conclut l'atelier | Supprimer définitivement |
| **Interface mobile (QR code)** | Boutons de signature de la page mobile | | | |
| **Partage du lien mobile depuis le ticket** | Champ *Lien mobile* du ticket et lien dans le message de création | | | |
| **Liste des rapports (tableau)** | L'accueil (**Gestion → Rapports d'intervention**), **Tous les rapports** et **Rapports à générer** | Corriger une ligne par l'action de masse **Modifier** de la liste (signataire, mail, « Envoyé par email », date, type de rapport, entité), **Renvoyer par mail** | | Supprimer une ligne |
| **Supervision des rapports en attente** | Compteurs *Ateliers sans rapport d'intervention* | | | |
| **Signature à distance** | Trois cases : *Suivre les demandes* (liste **Signatures à distance**), *Envoyer, relancer, annuler* (bouton **Faire signer à distance**) et *Supprimer* (**Supprimer définitivement** dans la liste, pour les demandes annulées, expirées ou refusées ; donnée d'office aux profils qui suppriment déjà des lignes de la liste des rapports) | | | |
| **Boutons flottants** | Deux cases : *Bouton d'accueil (scanner / rechercher)* et *Bouton sur les tickets* | | | |
| **Signature technicien** | Voir sa signature | La modifier | La créer | La supprimer |

Sous la grille, l'écran rappelle le sens de chaque case.

**Supervision des rapports en attente** est fermée par défaut, même pour le profil qui installe : elle montre les
ateliers de toutes les entités visibles. Le droit de configurer le plugin l'ouvre aussi.

**Signature à distance** est donnée d'office, à sa création, aux profils qui créent déjà des rapports
d'intervention ou des rapports hotline : décochez-la pour les profils qui ne doivent pas en envoyer.

**Rapports à générer** s'ouvre avec *Liste des rapports → Lecture* ; générer depuis cette page suit le droit
*Créer* du type (et les accès individuels), la signature à distance en masse demande en plus *Signature à distance
→ Envoyer, relancer, annuler*. Cette page remplace l'onglet *Rapports hotline à générer* du plugin Statistiques et
son droit, retirés de ce plugin. Ce droit n'est pas recopié : donnez *Liste des rapports → Lecture* aux profils qui
s'en servaient.

Sur l'accueil, un module n'apparaît qu'avec le droit d'au moins une de ses pages : **Rapports** et **Rapports à
générer** avec *Liste des rapports → Lecture*, **Signature à distance** avec *Suivre les demandes*. Sans aucun de
ces droits, l'entrée **Gestion → Rapports d'intervention** n'apparaît pas. Mise en place pas à pas, avec les
réglages : [Accueil et modules](modules.md).

Certaines colonnes ne servent qu'à une ligne : *Bouton d'accueil* et *Bouton sur les tickets* pour **Boutons
flottants** ; *Suivre les demandes*, *Envoyer, relancer, annuler* et *Supprimer* pour **Signature à distance**.
GLPI affiche les libellés propres à une ligne comme des colonnes de la grille.

## Droits conseillés

| Profil | Ce qu'il lui faut |
|---|---|
| Technicien | Fiche, Rapport d'intervention, Rapport hotline : Lecture + Créer (+ Mettre à jour pour régénérer) ; Interface mobile ; Partage du lien mobile ; Boutons flottants ; Signature technicien ; Signature à distance : Envoyer, relancer, annuler |
| Technicien d'atelier | Comme le technicien, plus **Rapport d'atelier** : Lecture + Créer |
| Hotline | Rapport hotline : Lecture + Créer ; Liste des rapports : Lecture ; Signature à distance : Envoyer, relancer, annuler |
| Responsable | Liste des rapports ; Supervision des rapports en attente ; Export massif ; Signature à distance : Suivre les demandes, Supprimer |
| Administrateur | Tout, dont Configuration du plugin et les droits Purger |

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
