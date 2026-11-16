---
title: Architecture
parent: Documentation développeur
nav_order: 1
---

# Architecture

## Les fichiers

| Dossier / fichier | Rôle |
|---|---|
| `setup.php` | Version, bornes GLPI, crochets (`plugin_init_rp`), fonctions utilitaires : `pluginRpDatedFolder()` (rangement `<type>/<année>/<mois>/`), `pluginRpFixDocumentFile()` (chemin et empreinte du document réécrits après `Document::add()`), `pluginRpDocumentSharedWithBl()` (PDF partagé avec des bons signés), `pluginRpMaskSessionPassword()` (mot de passe retiré de la tâche de la fiche). |
| `hook.php` | Installation, désinstallation, migrations (`install/*.php`), actions massives. |
| `inc/` | Classes `PluginRp*` (ci-dessous). |
| `front/cripdf.form.php` | **Le générateur** : reçoit la fenêtre postée, écrit le PDF, crée le document, la ligne du rapport, les tâches et suivis, envoie le mail. |
| `front/` (autres) | Configuration, chartes, liste des rapports (`cridetail.php`), signature du technicien (`generatecri.php`), page mobile (`mobile.php`), export massif (`export.massive.php`, `download.export.php`), documentation de l'API (`api_docs.php`). |
| `ajax/` | `cri.php` (charge les fenêtres), `ticket_actions.php` (bouton flottant du ticket), `scan.php` (scanner), `mobilelink.php`, `offline_status.php` ; `csrf.php` sur GLPI 11 seulement. |
| `public/api/` | `ticket_prepare.php`, `ticket_generate.php`, `ticket_sign.php`. |
| `public/js/` | `scripts_rp.js` (fenêtres, cadre de signature, envoi), `fab_rp.js` (boutons flottants), `scan_rp.js` (scanner), `mobilelink_rp.js` (lien dans le message de création), `rp_outbox.js` (file hors ligne, jumelle de celle de Gestion). |
| `fpdf/` | FPDF et son extension HTML, embarqués. |

## Les classes

| Classe | Rôle |
|---|---|
| `PluginRpCriDetail` | Onglet du ticket (cartes, bandeau), liste *Gestion → Rapports d'intervention*, purge d'un document. |
| `PluginRpProof` | Preuves de signature et signature à distance : dossier de preuve, journal chaîné, page du client (`public/sign.php`), rejeu de la génération une fois le document signé, onglet **Preuve** de la fiche d'un rapport, colonne **Preuve** de la liste, lignes cliquables de l'historique, tâche automatique `esign`. |
| `PluginRpSignrequest` | Liste native « Signatures à distance » (suivi des demandes) : options de recherche, actions de masse *Relancer* et *Annuler la demande*, suppression définitive native des demandes closes (annulées, expirées, refusées). La logique reste dans `PluginRpProof`. |
| `PluginRpCri` | Fenêtres de la fiche, du rapport d'intervention et du rapport hotline. |
| `PluginRpPreparation` | Fenêtre et données du rapport d'atelier ; question « Que devient le matériel ? ». |
| `PluginRpTicketActions` | Actions de signature possibles sur un ticket et **étape suivante** (source unique). |
| `PluginRpTicketInfo` | Préremplissage : données déjà saisies, matériel associé, formulaire GLPI, texte du ticket, demandeur. |
| `PluginRpAccess` | Droits effectifs : profil + règles individuelles ; `canProduce()` pour la porte atelier → intervention. |
| `PluginRpConfig`, `PluginRpCharte` | Configuration (une ligne) et chartes. |
| `PluginRpQrcode` | Jeton HMAC du ticket, QR code dessiné dans le PDF (bacon/bacon-qr-code de GLPI). |
| `PluginRpMobilelink` | Champ *Lien mobile* et lien dans le message de création. |
| `PluginRpScanSearch` | Recherche « Par mot-clé » du scanner. |
| `PluginRpOfflineQueue` | Garde d'idempotence des signatures rejouées après une coupure. |
| `PluginRpMailqueue` | Mail au client par la file des notifications de GLPI, repli en envoi direct. |
| `PluginRpApiAuth` | Authentification des points d'entrée de l'API (OAuth 2 ou legacy). |
| `PluginRpProfile`, `PluginRpUserpref` | Droits du profil, préférences de l'utilisateur. |
| `PluginRpCommon` | Action massive *Rapport PDF*, archive ZIP. |
| `PluginRpGenerateCRI` | Menu *Outils → Signature*. |
| `PluginRpRichText` | Éditeur riche des fenêtres, décodage des anciens contenus. |

## Crochets GLPI

| Crochet | Effet |
|---|---|
| `registerClass` | Onglets : ticket (`PluginRpCriDetail`), fiche d'un rapport (`PluginRpProof`), profil, préférences, configuration générale. |
| `Firewall::addPluginStrategyForLegacyScripts` + `SessionManager::registerPluginStatelessPath` | `public/sign.php` : la page du client, sans session GLPI. |
| `menu_toadd` | *Gestion → Rapports d'intervention* (`PluginRpCriDetail`), *Outils → Signature* (`PluginRpGenerateCRI`). |
| `post_item_form` | Champ *Lien mobile* dans la fiche du ticket. |
| `item_add` (Ticket) | Note le ticket créé pour ajouter le lien mobile au message de création. |
| `add_javascript`, `add_css`, `add_header_tag` | Scripts, styles, balises `meta` de réglage (`rp:fab`, `rp:outbox`, `rp:mobilelink`). |
| `use_massive_action` | Action *Rapport PDF* sur les tickets. |
| `change_profile` | Recharge des droits du plugin dans la session. |

## Le flux de génération

```mermaid
sequenceDiagram
    participant U as Technicien
    participant T as Onglet / bouton flottant / page mobile
    participant A as ajax/cri.php
    participant G as front/cripdf.form.php
    participant D as Documents GLPI
    U->>T: Générer / Continuer
    T->>A: fenêtre du type (fiche, rapport, hotline, atelier)
    A-->>U: formulaire prérempli (PluginRpTicketInfo)
    U->>G: envoi (nouvel onglet), signature en data URL
    G->>G: contenu + PDF (FPDF), charte de l'entité
    G->>D: fichier rangé par type, année et mois, Document du ticket
    G->>G: ligne glpi_plugin_rp_cridetails
    G->>G: tâche (fiche), suivi privé (commentaire interne), tâche de livraison (atelier)
    G-->>U: PDF affiché, mail au client (PluginRpMailqueue)
```

Points d'attention :

- le contenu de la fiche est construit en **vrai HTML**, valeurs échappées ; il sert au PDF (nettoyé par `ClearHtml()`)
  et à la tâche, où le mot de passe est masqué ;
- `Document::add()` de GLPI 11/12 retire `filepath` et `sha1sum` de l'entrée : `pluginRpFixDocumentFile()` les réécrit
  ensuite, et le fichier est vérifié sur le disque avant ;
- en mode un seul exemplaire (`multi_doc = 0`), régénérer réécrit la ligne du document vers le nouveau PDF puis
  supprime l'ancien fichier, sauf s'il est partagé avec des bons signés ;
- aucune écriture ne passe par `addslashes()` : GLPI échappe lui-même.

## L'étape suivante

`PluginRpTicketActions::build()` renvoie la liste des actions possibles et la clé `next`. Ordre suivi : fiche (dossier
sans tâche) → atelier (pour qui n'a pas le droit du rapport d'intervention) → rapport + bons (Gestion) → rapport seul
→ hotline → bons restants. Un dossier est **conclu** quand un rapport d'intervention ou hotline existe et qu'aucune tâche
ni aucun suivi n'a été ajouté ou modifié depuis (`PluginRpCriDetail::countChangesSinceReport()`, même comptage que
Gestion). L'onglet, le bouton flottant et le scanner lisent tous cette source.

## La page mobile et le QR code

```mermaid
flowchart LR
    Q["QR code / lien mobile<br/>mobile.php?id=…&k=HMAC"] --> J{"Jeton HMAC valide ?"}
    J -->|non| E["QR code invalide"]
    J -->|oui| S{"Session GLPI<br/>et ticket visible ?"}
    S -->|non| L["Connexion / refus"]
    S -->|oui| M{"Droit Interface mobile ?"}
    M -->|oui| P["Écran d'action :<br/>compléter, faire signer"]
    M -->|non| N["Ticket dans l'interface<br/>habituelle"]
```

Le jeton (`PluginRpQrcode`) est un HMAC du numéro de ticket avec le secret `qr_secret` de la configuration ; il empêche
l'énumération des tickets. Le lien mobile du ticket est exactement celui du QR code.

## La file hors ligne

`rp_outbox.js` intercepte l'envoi d'une fenêtre de signature, le tente réellement, et ne le met en file (IndexedDB du
navigateur, base commune avec Gestion) que s'il échoue. Le rejeu est la **même requête**, vers la même adresse, avec
un identifiant `sign_uid` forgé avant le premier envoi ; `PluginRpOfflineQueue` (table
`glpi_plugin_rp_offline_queue`) refuse de produire deux fois le même document.
