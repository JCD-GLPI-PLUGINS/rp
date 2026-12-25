---
title: Données
parent: Documentation développeur
nav_order: 2
---

# Données

## Tables

| Table | Contenu |
|---|---|
| `glpi_plugin_rp_configs` | La configuration, une seule ligne (`id = 1`) : options des PDF, signatures, titres, logo, modèle du mail au client (`gabarit`), groupe de livraison, secret du QR code (`qr_secret`). Depuis la 3.3.12 : `hotline_credit` (texte cherché dans le nom du crédit) et `hotline_entities_id` (-1 : toutes les catégories), critères d'ouverture des *Rapports hotline*. |
| `glpi_plugin_rp_chartes` | Les chartes : nom, entité, logo (`logo_id`, document GLPI), couleurs, deux lignes de bas de page, rang, charte par défaut. Installation neuve : une seule *Charte par défaut* ; mise à jour d'une base d'avant la 3.3.0 : reprise des deux chartes réglées dans l'ancienne configuration (une charte restée à ses couleurs d'origine, sans entité, logo ni bas de page, n'est pas reprise). À chaque mise à jour, si aucune charte n'est marquée par défaut, la première (rang, puis numéro) le devient (`install/update_323_330.php`). |
| `glpi_plugin_rp_cridetails` | Un document produit : ticket, document GLPI, `type` (0 fiche, 1 rapport d'intervention, 2 hotline, 3 atelier), signataire, mail, envoi, date, auteur, tâche liée (`id_task`), entité ; `name`, colonne calculée (ticket, type, signataire), lue par les listes natives de GLPI. |
| `glpi_plugin_rp_dataclient` | Coordonnées du client corrigées dans une fenêtre, par ticket (société, adresse, ville, code postal, téléphone, mail, numéro de série). |
| `glpi_plugin_rp_preparations` | Les données du rapport d'atelier, par ticket : matériel, marque et numéro de série du **premier** PC (les autres sont dans `glpi_plugin_rp_materiels`), problème, travaux, technicien, date, document. Depuis la 3.3.12 : `livraison` (0 non demandée, 1 attend la validation des PC, 2 tâche créée) et `livraison_users_id`, le technicien qui l'a demandée. |
| `glpi_plugin_rp_materiels` | Les matériels d'un ticket, une ligne par PC, dans l'ordre (`rang`) : numéro de série, marque, modèle, type, matériel GLPI lié (`itemtype`, `items_id`) et origine du numéro (`source` : `saisie`, `prise_en_charge`, `associe`, `inventaire`, `formulaire`, `texte`, `api`, `reprise`). `inventaire` = numéro d'inventaire proposé faute de mieux, pas un numéro de série. Écrite par `PluginRpMateriel::store()` seulement : rapport d'atelier = remplace, envoi différé ou intervention après l'atelier = complète. |
| `glpi_plugin_rp_signtech` | La signature enregistrée de chaque technicien (`seing`, image en data URL) et sa version. |
| `glpi_plugin_rp_accessrules` | Les règles individuelles : fonction, mode (autoriser / refuser), utilisateurs. |
| `glpi_plugin_rp_userprefs` | Les préférences des boutons flottants, par utilisateur. |
| `glpi_plugin_rp_offline_queue` | La garde des signatures rejouées : identifiant `uid`, ticket, état, tentatives, document produit. |
| `glpi_plugin_rp_proofs` | Une preuve par document signé : référence (`RP-AAAA-NNNNNN`), ticket, fiche du rapport (`items_id`) et document GLPI, signataire, mode (`onsite`, `app`, `remote`), technicien, adresse IP et appareil, empreintes SHA-256 (PDF signé, image de la signature), sceau, image de la signature, date de purge (10 ans). |
| `glpi_plugin_rp_proofevents` | Le journal des étapes d'une preuve ou d'une demande : date, étape, détail, `prev_hash` et `hash` (chaque ligne reprend l'empreinte de la précédente : une retouche se détecte). |
| `glpi_plugin_rp_signrequests` | Les demandes de signature à distance : ticket, technicien et profil, génération à rejouer (`target`, `payload`), documents présentés, jeton et code (leurs empreintes seulement), état, dates (création, expiration, ouverture, signature, relance), motif de refus. Envoi groupé : `group_id` (l'enveloppe du document), `kind = 'group'` pour l'enveloppe elle-même, état `draft` pendant la préparation. |
| `glpi_plugin_rp_hotlinetogenerates`, `glpi_plugin_rp_reporttogenerates` | **Vues** SQL des deux listes *Rapports à générer* (une ligne par ticket). Créées à l'installation, recréées quand leur définition change (empreinte gardée dans `glpi_configs`, contexte `plugin:rp`, clés `togen_view_<type>`), retirées à la désinstallation. L'interrupteur du module : clé `module_togenerate` du même contexte (absente : allumé). |

La signature à distance range ses réglages dans `glpi_configs`, contexte `plugin:esign`, **commun avec le plugin
Gestion** (modèles de mail `tpl_request`, `tpl_code`, `tpl_copy`, `tpl_notice`, délais, domaines exclus des propositions de mail client) ; l'interrupteur du module est
propre à chaque plugin (`enabled_rp`, `enabled_gestion` ; l'ancien `enabled` commun n'est plus lu qu'en repli). Les
interrupteurs des modules **Rapports** (`module_reports`) et **Rapports à générer** (`module_togenerate`) sont dans
le contexte `plugin:rp`. Elle crée le droit
`plugin_rp_esign` et quatre modèles de notification (*Signature à distance : demande de signature*, *… : code de
validation*, *… : copie des documents signés*, *… : avis au technicien*, commentaire *Created by the plugin esign*).

Le droit `plugin_rp_esign` porte quatre cases (3.3.6) : lecture (suivre les demandes), création (envoyer / relancer /
annuler depuis le ticket), mise à jour (relancer et annuler en masse), purge (supprimer depuis la liste toute demande
non signée, une demande en attente étant d'abord annulée). Les index de ces trois tables et de `glpi_plugin_rp_cridetails`
(date, document, entité et état, demande, technicien) sont posés par l'installation, et une fois à la première
utilisation sur une installation déjà en service (`PluginRpProof::ensureIndexes()`).

Ces trois tables restent dans la base à la désinstallation du plugin : les preuves ne sont pas perdues.

Les documents liés à un rapport sont des liens natifs : `glpi_documents_items`, type `PluginRpCriDetail`, déclaré dans
`document_types`. Le PDF joint au mail est rattaché à `PluginRpMailDocument` (même table, même numéro, jamais affiché) :
la file de GLPI joint tous les documents de l'objet qu'on lui donne (`itemtype_trigger`), elle ne trouve là que le PDF.

Le plugin crée aussi le modèle de notification **Rapport PDF** (commentaire *Created by the plugin RP*), supprimé à
la désinstallation.

### Modèles de mails

`PluginRpConfig::mailDefs()` décrit les modèles du plugin (sujet, HTML, texte, `previous`) ; `allMailDefs()` y ajoute ceux de la
signature à distance (`PluginRpProof::mailDefs()`). La présentation vient de `PluginRpMailtemplate`. À chaque installation ou mise à
jour, `PluginRpConfig::installMailTemplates()` :

- crée un modèle qui manque, reconnu par son nom et son commentaire (*Created by the plugin RP*) ;
- remplace sur place, sans changer son numéro, un modèle encore dans un texte livré avant. Ces textes ne sont pas dans
  le code : `previous` garde leur empreinte (`PluginRpMailtemplate::fingerprint()`, SHA-1 du sujet et du HTML sans espaces) ;
- laisse tel quel tout autre texte.

**Changer un texte livré** : ajouter d'abord l'empreinte du texte en place à `previous`, puis le modifier.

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
| `plugin_rp` | Configuration du plugin (mise à jour). Valeur par défaut posée à l'ouverture de l'onglet Profil : 31 pour une interface standard, 0 pour une interface simplifiée (`helpdesk`). Les pages de configuration contrôlent en réalité le droit GLPI `config`. |
| `plugin_rp_pdf` | Export massif (création) |
| `plugin_rp_fiche`, `plugin_rp_rapport_tech`, `plugin_rp_rapport_hotline`, `plugin_rp_rapport_preparation` | Lecture, mise à jour, création, purge |
| `plugin_rp_mobile`, `plugin_rp_lien_mobile` | Lecture |
| `plugin_rp_liste` | Lecture, mise à jour, purge |
| `plugin_rp_supervision` | Lecture (fermé par défaut) |
| `plugin_rp_boutons` | Bouton d'accueil (lecture), bouton des tickets (mise à jour) |
| `plugin_rp_Signature` | Lecture, mise à jour, création, purge |
| `plugin_rp_togenerate` | Lecture (consulter les listes *Rapports à générer*), création (y générer) — depuis la 3.3.6 |
| `plugin_rp_esign` | Lecture (liste des demandes), création (envoyer / relancer / annuler depuis le ticket, envoi groupé), mise à jour (relancer et annuler en masse), purge (suppression depuis la liste) |

Les anciennes versions confondaient la fiche et le rapport d'intervention sous `plugin_rp_rapport_tech` ; au premier
changement de profil après la mise à jour, `PluginRpProfile::migrateSplitRights()` crée les droits manquants à partir
de celui-ci.
