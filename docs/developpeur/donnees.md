---
title: Données
parent: Documentation développeur
nav_order: 2
---

# Données

## Tables

| Table | Contenu |
|---|---|
| `glpi_plugin_rp_configs` | La configuration, une seule ligne (`id = 1`) : options des PDF, signatures, titres, logo, gabarit de mail, groupe de livraison, secret du QR code (`qr_secret`). |
| `glpi_plugin_rp_chartes` | Les chartes : nom, entité, logo (`logo_id`, document GLPI), couleurs, deux lignes de bas de page, rang, charte par défaut. |
| `glpi_plugin_rp_cridetails` | Un document produit : ticket, document GLPI, `type` (0 fiche, 1 rapport d'intervention, 2 hotline, 3 atelier), signataire, mail, envoi, date, auteur, tâche liée (`id_task`), entité. |
| `glpi_plugin_rp_dataclient` | Coordonnées du client corrigées dans une fenêtre, par ticket (société, adresse, ville, code postal, téléphone, mail, numéro de série). |
| `glpi_plugin_rp_preparations` | Les données du rapport d'atelier, par ticket : matériel, marque, numéro de série, problème, travaux, technicien, date, document. |
| `glpi_plugin_rp_signtech` | La signature enregistrée de chaque technicien (`seing`, image en data URL) et sa version. |
| `glpi_plugin_rp_accessrules` | Les règles individuelles : fonction, mode (autoriser / refuser), utilisateurs. |
| `glpi_plugin_rp_userprefs` | Les préférences des boutons flottants, par utilisateur. |
| `glpi_plugin_rp_offline_queue` | La garde des signatures rejouées : identifiant `uid`, ticket, état, tentatives, document produit. |

Le plugin crée aussi le gabarit de notification **Rapport PDF** (commentaire *Created by the plugin RP*), supprimé à
la désinstallation.

## Fichiers

Sous `files/_plugins/rp/` :

| Dossier | Contenu |
|---|---|
| `fiches/<année>/<mois>/` | Fiches de prise en charge (`…_F_Ticket_<n>.pdf`) |
| `rapports/<année>/<mois>/` | Rapports d'intervention (`…_R_Ticket_<n>.pdf`) |
| `rapportsHotline/<année>/<mois>/` | Rapports hotline (`…_RH_Ticket_<n>.pdf`) |
| `rapportsPreparation/<année>/<mois>/` | Rapports d'atelier (`…_RP_Ticket_<n>.pdf`) |
| `rapportsMass/<année>/<mois>/` | PDF et archives ZIP de l'export massif |
| `logo/` | Logos des chartes |

Le mois est écrit en toutes lettres, sans accent (`novembre`), comme dans le plugin Gestion. Les PDF rangés à plat
par les anciennes versions restent lisibles : seul `glpi_documents.filepath` fait foi.

## Droits

| Droit (`glpi_profilerights.name`) | Niveaux |
|---|---|
| `plugin_rp` | Configuration du plugin (mise à jour) |
| `plugin_rp_pdf` | Export massif (création) |
| `plugin_rp_fiche`, `plugin_rp_rapport_tech`, `plugin_rp_rapport_hotline`, `plugin_rp_rapport_preparation` | Lecture, mise à jour, création, purge |
| `plugin_rp_mobile`, `plugin_rp_lien_mobile` | Lecture |
| `plugin_rp_liste` | Lecture, mise à jour, purge |
| `plugin_rp_supervision` | Lecture (fermé par défaut) |
| `plugin_rp_boutons` | Bouton d'accueil (lecture), bouton des tickets (mise à jour) |
| `plugin_rp_Signature` | Lecture, mise à jour, création, purge |

Les anciennes versions confondaient la fiche et le rapport d'intervention sous `plugin_rp_rapport_tech` ; au premier
changement de profil après la mise à jour, `PluginRpProfile::migrateSplitRights()` crée les droits manquants à partir
de celui-ci.
