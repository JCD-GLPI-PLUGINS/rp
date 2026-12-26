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
| `front/index.php` | **L'accueil** du plugin, page de l'entrée du menu (`PluginRpHub`). |
| `front/cripdf.form.php` | **Le générateur** : reçoit la fenêtre postée, écrit le PDF, crée le document, la ligne du rapport, les tâches et suivis, envoie le mail. |
| `front/` (autres) | Configuration, chartes, liste des rapports (`cridetail.php`), signature du technicien (`generatecri.php`), page mobile (`mobile.php`), export massif (`export.massive.php`, `download.export.php`), documentation de l'API (`api_docs.php`). `cri.send.php` est désactivé (403, depuis la 3.3.8) : les PDF s'ouvrent par `front/document.send.php?docid=…` de GLPI. |
| `ajax/` | `cri.php` (charge les fenêtres), `ticket_actions.php` (bouton flottant du ticket), `scan.php` (scanner : un bon n'y est montré que s'il est accessible, règle de Gestion), `mobilelink.php`, `offline_status.php`, `togenerate.php` (contrôle, rattachement et envoi groupé de *Rapports à générer*) ; `csrf.php` sur GLPI 11 seulement. |
| `front/togenerate.php`, `front/hotlinetogenerate.php`, `front/reporttogenerate.php`, `front/togenerate.job.php` | *Rapports à générer* : entrée *À générer* du menu (ouvre la première liste permise), les deux listes, page de suivi d'une génération ou d'un envoi en masse. |
| `public/api/` | `ticket_prepare.php`, `ticket_generate.php`, `ticket_sign.php`. |
| `public/js/` | `scripts_rp.js` (fenêtres, cadre de signature, envoi), `fab_rp.js` (boutons flottants), `scan_rp.js` (scanner), `mobilelink_rp.js` (lien dans le message de création), `rp_outbox.js` (file hors ligne, jumelle de celle de Gestion). |
| `fpdf/` | FPDF et son extension HTML, embarqués. |

## Les classes

| Classe | Rôle |
|---|---|
| `PluginRpCriDetail` | Onglet du ticket (cartes, bandeau), liste *Tous les rapports*, purge d'un document. `canSeeTab()` : droit de l'onglet, relu par `getTabNameForItem()` **et** par `displayTabContentForItem()`, car `ajax/common.tabs.php` affiche un onglet forcé par son adresse sans repasser par le premier. |
| `PluginRpHub` | Accueil en modules (`front/index.php`) : compteurs, une carte par module, barre *Accueil* des pages, entrée du menu (une option par page, fil d'Ariane et *Chercher dans le menu*), interrupteur *Rapports à générer*. Gabarit commun avec Gestion. |
| `PluginRpProof` | Preuves de signature et signature à distance : dossier de preuve, journal chaîné, page du client (`public/sign.php`), rejeu de la génération une fois le document signé, onglet **Preuve** de la fiche d'un rapport, colonne **Preuve** de la liste, lignes cliquables de l'historique, tâche automatique `esign`. |
| `PluginRpSignrequest` | Liste native « Signatures à distance » (suivi des demandes) : options de recherche, actions de masse *Relancer* et *Annuler la demande*, suppression définitive native des demandes closes (annulées, expirées, refusées). La logique reste dans `PluginRpProof`. |
| `PluginRpTogenerate` | *Rapports à générer* : base commune des deux listes (vue SQL par liste, options de recherche, colonnes, bouton **Générer**, actions de masse *Générer les rapports* et *Faire signer à distance*, page de suivi). Lecture seule : une ligne est un ticket. |
| `PluginRpHotlinetogenerate`, `PluginRpReporttogenerate` | Les deux sous-onglets : vue SQL, critères d'ouverture, colonnes propres (crédit ; tâches). |
| `PluginRpCri` | Fenêtres de la fiche, du rapport d'intervention et du rapport hotline. Carte *Signature déportée (tablette)* de Gestion : `canShowGestionRemoteCard()` (3.3.8), soit `pluginRpGestionUsable()` puis `PluginGestionRemoteSign::canTrigger()`, appelée derrière `method_exists` ; pour un Gestion sans `canTrigger()`, `gestionRemoteLegacyRule()` relit `RemoteSignatureOn` et `RemoteSignatureUsers` (entiers ou chaînes de chiffres). Le bloc Gestion de la fenêtre (racine `window.GLPI_PLUG_RP`, `scripts_gestion.js`, carte) ne s'exécute que si `pluginRpGestionUsable()` (3.3.8 ; avant, dès que Gestion était actif) : module *Bons de livraison* coupé, la fenêtre est celle de RP sans Gestion. Le tracé de la signature reste celui de RP (`scripts_rp.js`) ; `scripts_gestion.js` y sert au bouton et à la relève de la carte, et à la bascule *Rapport / Rapport + BL*. Aucune fonction déclarée dans `showForm()`. |
| `PluginRpPreparation` | Fenêtre et données du rapport d'atelier ; question « Que devient le matériel ? ». |
| `PluginRpTicketActions` | Actions de signature possibles sur un ticket et **étape suivante** (source unique). |
| `PluginRpMateriel` | Les matériels d'un ticket : lignes du formulaire, lecture de l'envoi, enregistrement. Un envoi qui ne parle pas du matériel (`fromPost()` rend `null`) ne change rien ; les champs d'avant (`prep_serial`, `rp_serial`) restent compris, car une signature hors ligne peut encore les envoyer. |
| `PluginRpDepart` | Lien facultatif avec le plugin Contrôle départ : cartes des fenêtres, contrôle avant une signature, départ après. Voir *Contrôle départ* plus bas. |
| `PluginRpTicketInfo` | Préremplissage : données déjà saisies, matériel associé, formulaire GLPI, texte du ticket, demandeur. `detect()` rend un seul matériel (utilisé aussi par le plugin Gestion), `detectAll()` les rend tous. |
| `PluginRpAccess` | Droits effectifs : profil + règles individuelles ; `canProduce()` pour la porte atelier → intervention. |
| `PluginRpConfig`, `PluginRpCharte` | Configuration (une ligne) et chartes. |
| `PluginRpQrcode` | Jeton HMAC du ticket, QR code dessiné dans le PDF (bacon/bacon-qr-code de GLPI). |
| `PluginRpMobilelink` | Champ *Lien mobile* et lien dans le message de création. |
| `PluginRpScanSearch` | Recherche « Par mot-clé » du scanner. |
| `PluginRpOfflineQueue` | Garde d'idempotence des signatures rejouées après une coupure. |
| `PluginRpMailqueue` | Mail au client par la file des notifications de GLPI, repli en envoi direct. |
| `PluginRpMailtemplate` | Présentation commune des mails, suivi des modèles (état, mise à jour, carte de la configuration), images d'un modèle intégrées aux envois directs. |
| `PluginRpMailDocument` | Pièce jointe du mail d'un rapport : le PDF y est rattaché, jamais les documents liés. |
| `PluginRpLinkeddoc` | Onglet **Documents liés** d'un rapport, bouton de la fiche, rappel dans la fiche d'un document (`pre_show_tab`), droit de modification exigé sur chaque lien (`pre_item_add`, `item_can`). Jumeau de `PluginGestionLinkeddoc`. |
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
| `menu_toadd` | *Gestion → Rapports d'intervention* (`PluginRpCriDetail`, dont `getMenuContent()` rend celui de `PluginRpHub` : l'accueil et une option par page), *Outils → Signature* (`PluginRpGenerateCRI`). |
| `post_item_form` | Champ *Lien mobile* dans la fiche du ticket. |
| `item_add` (Ticket) | Note le ticket créé pour ajouter le lien mobile au message de création. |
| `add_javascript`, `add_css`, `add_header_tag` | Scripts, styles, balises `meta` de réglage (`rp:fab`, `rp:outbox`, `rp:mobilelink`). |
| `use_massive_action` | Action *Rapport PDF* sur les tickets. |
| `change_profile` | Recharge des droits du plugin dans la session. |
| `plugin_rp_addDefaultWhere` | Liste *Signatures à distance* : une ligne par document, sans les enveloppes ni les envois en préparation. |

## L'accueil et ses modules

`front/index.php` est la page de l'entrée **Gestion → Rapports d'intervention**. `PluginRpHub::modules()` décrit les
modules et leurs pages (clé, libellé, icône, adresse, droit déjà calculé) ; `moduleOn()` lit l'interrupteur de chacun, `checkModule()` refuse la page d'un module coupé ; `visibleModules()` ne garde que les pages
permises, une fois par page servie. Le même tableau construit l'accueil (`showHub()` : compteurs, puis une carte par
module), la barre du module en haut de chaque page (`showTabBar()` : *Accueil*, puis les pages du module) et l'entrée
du menu (`menuContent()`, rendue par `PluginRpCriDetail::getMenuContent()`) : une option par page pour le fil
d'Ariane et *Chercher dans le menu*, une seule (*À générer*) pour les deux listes.

| Module | Pages | Visible si |
|---|---|---|
| **Rapports** | *Tous les rapports* (`cridetail.php`) | interrupteur `module_reports` (`glpi_configs`, contexte `plugin:rp`), `plugin_rp_liste` → Lecture |
| **Rapports à générer** | *Rapports hotline*, *Rapports d'intervention* | interrupteur `module_togenerate` (`plugin:rp`), `plugin_rp_togenerate` → Lecture (générer : → Créer, et le type → Créer), plugins sources présents |
| **Signature à distance** | *Demandes envoyées* (`signrequest.php`) | interrupteur `enabled_rp` (contexte `plugin:esign`, propre à RP depuis la 3.3.6) et droit `plugin_rp_esign` → Lecture |

Un module sans page permise n'a ni carte ni option du menu ; sans aucun module, l'entrée disparaît. Les compteurs de
l'accueil sont ceux des listes : `PluginRpTogenerate::pendingCount()` passe la recherche par défaut d'une liste au
moteur de GLPI, le nombre affiché est donc celui des lignes de la liste à son ouverture. GLPI garde le menu en
session : `refreshMenu()`, appelé avant `Html::header()`, refait celui qui ne porte pas la révision `MENU_REV` (clé
`plugin_rp_hub` de l'entrée), à monter quand les options du menu changent. La classe est rendue, comme
`PluginGestionHub`, depuis un gabarit commun aux deux plugins.

## Rapports à générer

Chaque liste est un objet de recherche natif branché sur une vue SQL (`glpi_plugin_rp_hotlinetogenerates`,
`glpi_plugin_rp_reporttogenerates`) : une ligne par ticket, sous son numéro. Critères, tri, colonnes, exports et
recherches sauvegardées sont ceux de GLPI ; `ensureView()` recrée la vue quand sa définition change (empreinte
`togen_view_<type>`). Les actions de masse ne produisent rien elles-mêmes : elles confient les tickets à
`front/togenerate.job.php`, qui les traite un par un dans le navigateur, exactement comme un technicien.

```mermaid
sequenceDiagram
    participant P as Page de suivi (togenerate.job.php)
    participant A as ajax/cri.php
    participant G as front/cripdf.form.php
    participant T as ajax/togenerate.php
    P->>T: check (le ticket a-t-il déjà son rapport ?)
    P->>A: fenêtre du rapport, avec ses réglages
    P->>G: envoi tel quel, sans mail au client<br/>(à distance : esign_remote, esign_group)
    P->>T: finalize (PDF rattaché au ticket) ou item (document ajouté à l'envoi du client)
    P->>T: send (à distance : un mail par client)
```

Un ticket qui a déjà son rapport est passé : relancer ne crée pas de doublon. Les messages laissés en session par le
générateur sont rendus à la ligne du ticket (`takeSessionMessages()`). Sous GLPI 11, les appels AJAX portent l'en-tête
`X-Glpi-Csrf-Token`, que GLPI garde d'un appel à l'autre ; l'envoi au générateur, un POST ordinaire, porte le jeton de
la fenêtre, neuf à chaque ticket.

## L'envoi groupé

Une signature à distance en masse prépare d'abord chaque document comme une demande ordinaire, à l'état `draft`
(rien n'est envoyé, rien n'est visible), rattachée par `group_id` à une **enveloppe** par client (`kind = 'group'`,
sans ticket). L'envoi (`PluginRpProof::jobSend()`) met l'enveloppe et ses documents en attente et envoie un seul
mail ; l'enveloppe porte le lien et le code, ses documents suivent son état. Le client signe chaque document : sa
génération est rejouée comme pour une demande seule, avec sa propre preuve. Quand plus aucun document n'attend,
`groupCheck()` clôt l'enveloppe, prévient le technicien une fois et envoie la copie demandée. Une enveloppe d'un
seul document redevient une demande ordinaire. La préparation suit, en session, l'envoi en cours
(`PluginRpProof::jobOpen()`, `jobItem()`) ; la tâche `esign` retire les préparations abandonnées depuis un jour.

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
- aucune écriture ne passe par `addslashes()` : GLPI échappe lui-même ;
- les suivis se lisent toujours avec `itemtype = 'Ticket'` (fenêtre, générateur, export massif, API) : un changement
  ou un problème peut porter le même numéro que le ticket.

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

## Contrôle départ

`PluginRpDepart` est le seul endroit qui parle au plugin Contrôle départ, et seulement à sa classe
`PluginControledepartPasserelle`. Plugin absent, désactivé ou trop ancien : chaque méthode rend une valeur neutre.

| Moment | Appel | Effet |
|---|---|---|
| Fenêtre du rapport d'atelier ou d'intervention | `carte()` | Pose la carte. `signature` à faux quand la fenêtre n'en recueille pas : rien n'est alors fermé |
| Envoi d'un rapport (`front/cripdf.form.php`) | `controlerEnvoi()` | **Avant toute écriture.** Refus : 403 en JSON (`error: controle_depart`, `message`, `csrf`) pour un `fetch`, retour au ticket avec le message sinon |
| Rapport d'atelier | `enregistrerControle()`, puis `pourRapport()` | Contrôle enregistré avant le PDF, résultat imprimé dedans |
| Rapport signé et rangé | `enregistrerSortie()` | Les PC sont notés partis. Ne lève jamais d'erreur |
| « Il part en livraison » | `demanderLivraison()`, crochet `controledepart_ticket` | Tâche créée tout de suite, ou à la dernière validation. `annulerLivraison()` quand le client repart finalement avec. Attend aussi le retour d'un PC envoyé chez le constructeur |
| Numéro corrigé sur la fiche | Crochet `controledepart_ticket`, clé `numeros` | `PluginRpMateriel::renommer()` : la liste du ticket suit. Fenêtre déjà ouverte : `numerosAJour()` à l'envoi |

Un rapport vaut remise (`vautRemise()`) quand c'est un rapport d'intervention et que le client y a vraiment signé. L'image d'une
zone laissée vide compte comme une absence de signature.

**Jamais refusés**, parce que la signature existe déjà : `sign_replayed`, le rejeu d'une signature à distance
(`PLUGIN_ESIGN_CONTEXT`), une signature prise à l'instant sur la tablette. Le départ est alors enregistré comme « non contrôlé ».

**Demande de signature** : `marquer()` note, à sa création, si elle vient d'un compte de l'atelier (`cd_par_atelier`, toujours écrit par
le serveur). La page du client et la relance (`demandeBloquee()`) s'en servent, jamais du compte connecté à ce moment-là. `etat()` rend
aussi `rapports` : rapport d'intervention sans contrôle, l'étape proposée et la page mobile ne font attendre que les bons.

**Rapport et bon ensemble** : un seul contrôle avant les deux, et c'est Gestion qui enregistre le départ
(`PLUGIN_CONTROLEDEPART_PORTE_PAR_GESTION`).

`rp_outbox.js` reconnaît ce refus à son code, renouvelle le jeton de la page et affiche la phrase dans la carte. Les autres 403
sont traités comme avant.

## La file hors ligne

`rp_outbox.js` intercepte l'envoi d'une fenêtre de signature, le tente réellement, et ne le met en file (IndexedDB du
navigateur, base commune avec Gestion) que s'il échoue. Le rejeu est la **même requête**, vers la même adresse, avec
un identifiant `sign_uid` forgé avant le premier envoi ; `PluginRpOfflineQueue` (table
`glpi_plugin_rp_offline_queue`) refuse de produire deux fois le même document.
