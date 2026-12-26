# Journal des changements

## 3.4.0 — 2026-12-26

### Plusieurs numéros de série par ticket

Un ticket peut porter **plusieurs numéros de série**, un par PC, chacun avec sa marque et son modèle.

- **Rapport d'atelier et rapport d'intervention** : tous les numéros trouvés dans le ticket sont proposés (fiche de
  prise en charge, matériels associés, formulaire, texte). Le technicien confirme, ajoute (**Ajouter un PC**) ou retire.
- **Douchette** : la touche Entrée passe à la ligne suivante et n'envoie jamais le formulaire. Un numéro déjà saisi est
  signalé tout de suite.
- La marque affichée est toujours celle du même PC. Un numéro d'inventaire est signalé : il faut scanner le vrai numéro.
- Un numéro retiré, par exemple celui d'un écran, ne revient pas tout seul.
- **PDF** : une ligne par PC, avec l'en-tête répété sur chaque page. Un seul PC : même présentation qu'avant.
- **Le client repart avec** : le numéro de série est obligatoire, comme sur le rapport d'atelier.
- **Rapport d'intervention après l'atelier** : il complète la liste de l'atelier et n'en retire rien. Un numéro corrigé
  remplace le sien.
- **Rapports à générer**, en masse : personne n'a relu les numéros, la liste du ticket ne change donc pas.
- **API `ticket_generate`** : nouveau champ `materiels` (facultatif).
- Le bouton **Scanner / Rechercher** trouve un ticket par n'importe lequel de ses numéros.

### Contrôle avant départ

RP se relie au nouveau plugin **Contrôle départ** : un PC ne part pas avec le client tant qu'il n'est pas validé. Sans ce
plugin, rien ne change.

- **Rapport d'atelier** : la liste à vérifier s'affiche pour chaque PC. Le PDF imprime le résultat.
- **Rapport d'intervention** : la signature s'ouvre toute seule dès que le PC est validé, sans perdre la saisie.
- **Il part en livraison** : la tâche de livraison se crée quand tous les PC du ticket sont validés.
- **Page mobile** et **signature à distance** : elles disent quand le PC attend encore.
- **Rapports contrôlés**, dans les réglages de Contrôle départ : l'atelier, l'intervention, ou les deux. Sans l'intervention, la
  hotline signe ses rapports sans carte ni attente. L'atelier et les bons de livraison restent contrôlés.
- **Sans réseau** : une signature déjà prise est toujours gardée. Les responsables sont prévenus si le PC n'était pas validé.
- **API** : `ticket_generate` et `ticket_sign` répondent 403 `controle_depart` avec une phrase à montrer.
- Signature à distance : une relance à la main est refusée, avec sa raison, tant que le document n'est pas prêt.
- `ticket_sign` en mode `auto` : quand le rapport seul est refusé par Contrôle départ, c'est cette raison qui est rendue.

### Réglages et corrections

- **Rapports hotline à générer** : le crédit et les catégories proposés à l'ouverture se règlent dans la configuration. Vos
  critères actuels sont repris.
- Correction, avec ou sans Contrôle départ : à la signature, un texte tapé juste avant dans un éditeur (commentaire interne,
  descriptions) pouvait ne pas être enregistré.
- Correction, avec ou sans Contrôle départ : une signature envoyée après l'expiration de la session GLPI était perdue sans
  message. La fenêtre demande maintenant de se reconnecter, et garde la saisie et le tracé.
- Correction : une photo marquée **Privé** dans le ticket n'est plus imprimée dans le rapport.
- Correction : corriger le texte d'une tâche depuis le rapport ne rouvre plus un ticket résolu.
- Correction, avec ou sans Contrôle départ : avec un **thème sombre** de GLPI, les fenêtres de rapport sont lisibles.

**Mise à jour** : une table et quatre colonnes s'ajoutent, et les numéros déjà saisis sont repris. Copier le dossier de la version prévue pour votre GLPI, puis choisir « Mettre à jour » et « Activer » dans **Configuration → Plugins**. Après la mise à jour de RP, réactiver aussi RP Auto s'il apparaît désactivé.

## 3.3.10 — 2026-12-23

Tous les mails du plugin ont la même présentation, simple et neutre : ni logo ni nom de société. Vous les ajoutez dans
chaque modèle (voir *Configuration du plugin*).

- **Mise à jour** : un modèle que vous n'avez jamais modifié reçoit le nouveau texte, sans changer de numéro. Un modèle
  modifié est gardé tel quel.
- **Carte « Modèles de mails »**, en bas de la configuration : l'état de chaque modèle, et le bouton **Reprendre le
  nouveau modèle** pour ceux que vous aviez modifiés.
- **Signature à distance** : la copie des documents signés et l'avis au technicien ont maintenant leur modèle.
- Une image placée dans un modèle s'affiche chez le client, même quand le mail part en direct.
- Mail du rapport : une vraie version texte, la date au format jour/mois/année, et les accents acceptés dans le nom et
  l'adresse du client. Modèle absent ou vide : le texte d'origine part.

Copier le dossier de la version prévue pour votre GLPI, puis choisir « Mettre à jour » et « Activer » dans **Configuration → Plugins**. Après la mise à jour de RP, réactiver aussi RP Auto s'il apparaît désactivé.

## 3.3.9 — 2026-12-10

Les paramètres des rapports, de la signature, de l’envoi et des accès sont présentés dans des cartes. Les modules s’activent avec des cases à cocher.

- **Rapport d'atelier** (*Il part en livraison*) : carte **Options d'affichage**, comme dans les autres rapports : temps
  d'intervention total, images des tâches, images des suivis.
- **Rapport d'atelier** : les suivis du ticket sont proposés, chacun avec sa case **Visible dans le rapport**, décochée au
  départ. Un suivi coché s'imprime après les travaux effectués, avec ses images si la case des images est cochée.
- API `ticket_generate`, rapport d'atelier : les suivis (`include_followups` ou `followup_ids`) et le temps total
  (`show_total_time`) ne s'impriment que si l'appel les demande.

Copier le dossier de la version prévue pour votre GLPI, puis choisir « Mettre à jour » et « Activer » dans **Configuration → Plugins**. Après la mise à jour de RP, réactiver aussi RP Auto s’il apparaît désactivé.

## 3.3.8 — 2026-12-07

**Mise à jour** : correctifs de sécurité, aucune modification de la base. Après la copie des fichiers, cliquer
« Mettre à jour » puis « Activer » dans *Configuration › Plugins* (GLPI le propose, car le numéro change), puis
réactiver RP Auto si GLPI l'a désactivé. À la main, une fois : décocher *Configuration du plugin* dans les profils
d'interface simplifiée (voir la dernière puce). Avec Gestion 1.8.9, vérifier aussi, avant de déployer, le profil du
compte de l'application tablette : pour signer le rapport et les bons ensemble, il lui faut dans Gestion
*Documents à signer → Signer* et l'accès au bon (ticket lisible, ou entité du bon) : voir *Avec Gestion 1.8.9*.

- **Onglet « Signatures (rapports) »** : son contenu vérifie de nouveau le droit de l'onglet (*Lecture* ou *Créer* sur
  la fiche, le rapport d'intervention, le rapport hotline ou le rapport d'atelier). Un compte sans ce droit, par
  exemple un client en interface simplifiée qui ouvre l'onglet par son adresse, n'y voit plus rien : ni les rapports,
  ni le bloc **Signature à distance en attente** (adresse du client, documents envoyés). Rien ne change pour les
  techniciens.
- **`front/cri.send.php` désactivé** : il répond « accès refusé ». Il laissait tout utilisateur connecté télécharger
  n'importe quel fichier des plugins rangé dans `files/_plugins`, sans contrôle de droit ni d'entité. Aucun écran ni
  mail du plugin ne s'en servait : les rapports s'ouvrent toujours par le document GLPI du ticket.
- **Suivis du rapport** : la fenêtre, le PDF, l'export massif et l'API (`ticket_prepare`, `ticket_generate`) ne
  prennent plus que les suivis du ticket. Le suivi d'un changement ou d'un problème qui portait le même numéro pouvait
  apparaître dans le rapport, et la fenêtre pouvait le modifier et le rattacher au ticket.
- **Bouton Scanner / Rechercher** (accueil, avec le plugin Gestion) : un bon déjà dans GLPI pour un ticket ou un
  client que vous ne voyez pas n'est plus montré. Avant : à partir de son numéro, son nom, son état (*Signé*, *À
  signer*), le numéro de son ticket et le bouton vers sa fiche ; maintenant : rien de ce bon. Si vous avez tapé son
  numéro complet et que rien d'autre n'est trouvé, la fenêtre affiche « Ce BL est déjà enregistré pour un ticket ou
  un client auquel vous n'avez pas accès. ». Règle de Gestion : son ticket lisible, ou à défaut son entité ; avec un
  Gestion plus ancien, RP l'applique lui-même.
- **Avec Gestion 1.8.9** :
  - API `ticket_sign`, mode `both` (ou `auto` quand le ticket a des bons) : le compte de l'application doit avoir
    *Documents à signer → Signer* dans Gestion et l'accès au bon (ticket lisible, ou entité du bon). Sinon, refus clair :
    403 `combined_sign_failed`, la raison dans `message`, rien n'est signé ni généré. Avec Gestion 1.8.8, ni ce
    droit ni cet accès n'étaient demandés : un compte sans ce droit, ou limité à d'autres entités, signait sans
    erreur ; il reçoit maintenant ce refus. Vérifiez le profil du compte de l'application tablette avant de déployer.
  - Le PDF qui réunit le rapport et les bons signés est rangé dans l'entité du ticket, sans récursivité. Il était à
    la racine, visible de toutes les entités. La mise à jour de Gestion déplace de même les PDF de bons déjà produits.
  - Carte *Signature déportée (tablette)* : un refus s'affiche en une phrase, par exemple « Ticket introuvable ou non
    accessible ». Avant : la réponse brute du serveur, « HTTP 403: {"ok":false,…} ».
- **Carte *Signature déportée (tablette)* de la fenêtre de signature** (plugin Gestion). Avant : RP l'affichait selon
  ses propres tests ; elle restait visible quand le module *Bons de livraison* de Gestion était coupé, et *Demander la
  signature* était alors refusé. Maintenant : elle suit la règle de Gestion, celle des pages qu'elle appelle : Gestion
  utilisable (actif, module *Bons de livraison* allumé), signature déportée activée, et vous parmi les *Utilisateurs
  GLPI autorisés à déclencher*. Avec un Gestion plus ancien, RP applique lui-même cette règle. La fonction
  `isCurrentUserAuthorized()`, déclarée à chaque affichage de la fenêtre, est retirée : deux fenêtres dans la même
  requête (avec celle de Gestion, par exemple) pouvaient donner l'erreur « Cannot redeclare ».
- **Module *Bons de livraison* de Gestion coupé** : RP ne le voyait pas toujours. Quand GLPI initialise RP avant
  Gestion (RP installé le premier), la réponse « Gestion utilisable » était retenue avant le chargement de Gestion,
  pour toute la requête : le bandeau *Étape suivante*, la page mobile, le scanner, les boutons flottants, l'API
  `ticket_sign` et la carte de la tablette pouvaient encore proposer les bons. Maintenant, RP lit le réglage une fois
  Gestion chargé.
- **Fenêtre de signature, module *Bons de livraison* de Gestion coupé** : elle ne charge plus le JavaScript de
  Gestion. Avant : elle le chargeait dès que Gestion était actif, alors que Gestion lui-même ne le charge plus quand ce
  module est coupé ; à l'ouverture d'un ticket, ce script lançait un appel à Gestion (`auto_associate_bl.php`), refusé
  et sans effet. Maintenant : module coupé, la fenêtre est celle de RP sans Gestion. Rien ne change à l'écran : la
  carte de la tablette et le choix *Rapport + BL* n'y étaient déjà plus.
- **Droits par défaut d'un profil Self-Service** : à la première ouverture de l'onglet *Rapport / Prise en charge*
  d'un profil d'interface simplifiée, RP ne coche plus rien. Il cochait d'office *Configuration du plugin*. Les
  profils d'interface standard (techniciens, administrateurs) reçoivent les mêmes droits qu'avant.
- **Ouvrir l'onglet RP d'un autre profil** ne change plus vos propres droits pendant votre session.
- **Mail client : domaines à ne pas proposer** (réglage de la signature à distance, commun à RP et Gestion). Avant :
  deux domaines y étaient posés d'office à la première mise en service ; maintenant : la liste est vide, à remplir
  avec vos domaines internes. Un réglage déjà enregistré ne change pas.
- **À faire une fois, à la main** (la mise à jour ne touche pas aux droits déjà enregistrés) : *Administration ›
  Profils › Self-Service*, onglet *Rapport / Prise en charge* : décocher *Configuration du plugin*, puis
  *Sauvegarder*. Faire de même pour chaque autre profil d'interface simplifiée. Laisser les autres cases telles
  quelles : l'ancienne version ne cochait d'office que celle-ci. C'est du ménage, pas une faille : ce droit
  n'ouvrait rien à un client, car la configuration du plugin demande le droit *Configuration* de GLPI.

## 3.3.7 — 2026-11-30

**Mise à jour** : une colonne calculée (`name` des rapports). Après la copie des fichiers, cliquer « Mettre à jour » puis
« Activer » dans *Configuration › Plugins*, puis réactiver RP Auto si GLPI l'a désactivé.

- **Documents liés** : sur la fiche d'un rapport, un onglet pour ajouter un fichier ou associer un document de GLPI,
  comme l'onglet *Documents* des autres fiches. Le lien se voit des deux côtés : GLPI → Documents → *Éléments rattachés*
  propose les rapports, et un rapport choisi là apparaît sur sa fiche. Le PDF du rapport n'y est pas compté.
- **Bouton « Document lié »** sur la fiche, à côté de *Renvoyer par mail*, seulement s'il y en a : il ouvre le document,
  ou l'onglet quand il y en a plusieurs.
- **Les documents liés ne partent jamais dans les mails au client** : le PDF joint au mail d'un rapport est rattaché à
  part. Envoyer un rapport n'efface plus les documents rattachés à sa fiche. Les mails encore en file gardent leur PDF.
- Fiche d'un document GLPI : quand c'est le PDF d'un rapport, *Éléments rattachés* le dit, avec le lien vers le rapport.
- Ajouter, associer ou dissocier demande *Liste des rapports → Mettre à jour*, d'où qu'on le fasse. Un rapport supprimé
  laisse ses documents liés en place ; un PDF lié à une autre fiche n'est plus supprimé avec le rapport.
- **Accueil, Scanner / Rechercher** (avec Gestion 1.8.8) : un bon pas encore dans GLPI est cherché dans Sage, comme dans
  *Signature BL* ; **Signer le BL** l'enregistre et ouvre la signature. Le numéro seul (*210944*) est reconnu, et la
  fenêtre dit quand Sage ne répond pas.
- Fenêtre d'un rapport : **Afficher les images des tâches** (et **des suivis**) ne compte plus que les images de la tâche
  ou du suivi ; un document rattaché à un autre objet portant le même numéro faisait apparaître la case.
- **API** : sur GLPI 12, `ticket_generate` et `ticket_sign` s'arrêtaient sur une erreur ; corrigé. `ticket_generate`
  répond `generate_not_persisted` quand la génération est refusée, au lieu d'un « ok » avec l'ancien rapport.

## 3.3.6 — 2026-11-20

**Mise à jour** : aucune colonne nouvelle ; des droits et des réglages. Après la copie des fichiers, cliquer
« Mettre à jour » puis « Activer » dans *Configuration › Plugins*, puis réactiver RP Auto si GLPI l'a désactivé.

- **Activation des modules** : nouvelle carte en haut des réglages, un interrupteur par module — **Rapports** (Tous
  les rapports), **Rapports à générer**, **Signature à distance**. Un module coupé disparaît partout : carte
  d'accueil, menu, pages (refusées même par leur adresse), boutons, tâche automatique. Ses lignes de droits sont
  grisées dans les profils : gardées, elles se modifient quand le module est rallumé. L'interrupteur de la
  signature à distance, commun avec Gestion jusqu'ici, est propre à chaque plugin (il reprend la valeur d'avant) ;
  le couper annule les demandes en attente, après une confirmation qui donne leur nombre.
- **Nouveau droit « Rapports à générer »** : *Lecture* pour consulter les deux listes, *Créer* pour y générer (il
  faut aussi *Créer* sur le type de rapport, comme dans le ticket). À la mise à jour : *Lecture* aux profils qui
  lisaient la liste des rapports, *Créer* à ceux qui produisaient aussi des rapports hotline ou d'intervention.
  *Liste des rapports (tableau) → Lecture* n'ouvre plus que **Tous les rapports**. En consultation seule, la liste
  dit quelle case manque.
- **Droit « Signature à distance » en colonnes standard de GLPI**, une case par geste : *Lecture* = la liste des
  demandes, sa carte et son compteur (jusqu'ici, n'importe quelle case l'ouvrait) ; *Créer* = envoyer, relancer,
  annuler depuis le ticket, et l'envoi groupé ; *Mettre à jour* (nouveau) = actions de masse **Relancer** et
  **Annuler la demande** de la liste ; *Purger* = la suppression depuis la liste. À la mise à
  jour, *Mettre à jour* est donné aux profils qui avaient *Lecture* et *Créer*.
- **Suppression des demandes** : toute demande non signée se supprime ; une demande en attente est d'abord annulée
  (le lien du client ne fonctionne plus). Une demande signée reste gardée avec la preuve du document.
- Avec **Gestion 1.8.7** : son module **Bons de livraison** coupé, RP fait comme si Gestion était absent (ni bons
  dans le ticket, ni signature commune, ni scan de bon).

## 3.3.5 — 2026-11-20

Licence (20/11/2026) : GNU GPL v3 ou ultérieure, la même pour tous les plugins ; texte complet dans `LICENSE` (le code d'origine sous GPL v2 ou ultérieure le permet, ses en-têtes sont gardés).

**Numéro commun avec GLPI 11.** La version pour GLPI 12 porte désormais le même numéro que celle pour GLPI 11 : **3.3.5** (elle s'appelait 3.4.3). Seule l'étiquette dit la série : `rp-3.3.5_glpi11` et `rp-3.3.5_glpi12`.

Même code que la 3.4.3.

Aucun changement de base. Mise à jour : remplacer le dossier du plugin, puis « Mettre à jour » dans Configuration → Plugins (GLPI le propose, le numéro ayant changé), puis « Activer ».

## 3.4.3 — 2026-11-18

**Mise à jour de la base** : une colonne (envoi groupé) et deux vues SQL. Après la copie des fichiers, cliquer
« Mettre à jour » puis « Activer » dans *Configuration › Plugins*, puis réactiver RP Auto si GLPI l'a désactivé.

- **Accueil en modules** : *Gestion → Rapports d'intervention* ouvre un accueil (même présentation que Print
  Gestion) : les compteurs de ce qui attend, puis une carte par module — **Rapports** (tous les rapports),
  **Rapports à générer**, **Signature à distance** (demandes envoyées). Chaque page d'un module a sa barre
  *Accueil* ; un module n'apparaît qu'avec le droit d'au moins une de ses pages. Les liens texte du haut de la
  liste des rapports sont retirés. Réglage nouveau : carte **Modules**, *Rapports à générer* (Oui / Non).
- **Rapports hotline à générer : déplacés du plugin Statistiques vers RP.** La liste des tickets facturés en crédit
  sans rapport hotline devient le sous-onglet **Rapports hotline** du nouveau module **Rapports à générer** ;
  Statistiques 1.0.0 ne la contient plus. L'ancien droit de Statistiques n'est pas recopié : donner *Liste des
  rapports (tableau) → Lecture* aux profils qui s'en servaient.
- **Nouveau : rapports d'intervention à générer.** Second sous-onglet, présenté et utilisé de la même façon : les
  tickets résolus ou clos, avec au moins une tâche, sans rapport et sans crédit consommé.
- Dans les deux listes : bouton **Générer** par ligne ; actions de masse **Générer les rapports** et **Faire signer à
  distance**.
- Grille des droits : la légende cite l'accueil et les listes *Rapports à générer*.
- Documentation : page *Accueil et modules* du guide administrateur (mise en place pas à pas, avec captures).
- **Installation neuve** : la *Charte par défaut* est de nouveau créée (une « Charte 2 » verte, non marquée par
  défaut, la remplaçait) ; une base où aucune charte n'est marquée par défaut voit la première le devenir, sans
  changement sur les PDF. Les colonnes `multi_display`, `margin_left`, `margin_top`, `cut` et `gabarit` des
  réglages sont créées comme la mise à jour les laisse (obligatoires, 0 par défaut).
- **Adresse du client** : celle du premier demandeur du ticket qui en a une, hors des domaines exclus dans les
  réglages ; *sans adresse* sinon, et le ticket est laissé de côté par la signature à distance en masse.
- **Envoi groupé** : plusieurs rapports du même client partent dans un seul mail, avec un seul code. Sur sa page,
  un menu à gauche liste ses documents (à signer, signé, refusé) ; il les signe l'un après l'autre et peut en
  refuser un. Chaque document garde sa preuve et sa ligne dans le suivi (mention *Envoi groupé* dans le ticket) ;
  une seule relance automatique et un seul e-mail au technicien pour l'ensemble ; une seule copie au client.
- La liste **Signatures à distance** et ses compteurs comptent un document par ligne, sans les enveloppes ni les
  envois en préparation.

## 3.4.2 — 2026-11-16

**Mise à jour de la base** : trois tables nouvelles, des index, un droit de profil, deux modèles de notification. Après la
copie des fichiers, cliquer « Mettre à jour » puis « Activer » dans *Configuration › Plugins*.

- **Preuve de signature** : à chaque signature d'un client, le plugin garde le nom du signataire, la date, le
  technicien, l'appareil et l'adresse IP, l'image de la signature, l'empreinte SHA-256 du PDF et un journal des
  étapes dont toute retouche se détecte. Rien ne change pour le technicien, et une preuve qui échouerait ne bloque
  jamais une signature.
- **Référence sur le PDF** : une ligne tout en bas de la dernière page (« Référence RP-2026-000123 - empreinte … »),
  sans répéter la date ni le nom déjà imprimés.
- **Signature à distance** du rapport d'intervention et du rapport hotline : bouton **Faire signer à distance**
  dans la carte « Mail client » de la fenêtre, à droite de l'adresse. Le client reçoit un lien (valable 7 jours d'origine),
  confirme son adresse par un code à 6 chiffres, lit le document affiché dans la page, saisit son nom et approuve,
  ou refuse avec un motif. Le document n'est rangé dans le ticket qu'une fois signé, par le même traitement qu'une
  signature sur place ; il porte le nom du client, sa signature avec la mention « Signature électronique », et
  la date et l'heure (le rapport hotline n'a
  alors qu'un cadre, celui du client). L'envoi se fait en arrière-plan : rond de chargement sur le bouton, puis la
  page se recharge. La fiche de prise en charge se signe sur place : elle n'a pas ce bouton.
  Une seule demande à la fois par ticket : celle qui est en cours s'annule avant d'en envoyer une autre.
- **Droit « Signature à distance »** dans les profils (*Suivre les demandes* ; *Envoyer, relancer, annuler* ; *Supprimer*),
  donné d'office aux profils qui créent déjà des rapports d'intervention ou des rapports hotline.
- **Réglages** (carte « Signature à distance » de la configuration, communs avec le plugin Gestion) : activer ou
  non la signature à distance ; validité du lien (7 jours d'origine) ; nombre de relances automatiques et jours
  entre deux (2 relances, tous les 2 jours, d'origine) ; modèle de notification du mail de demande et du mail du
  code (deux modèles créés, modifiables dans GLPI) ; domaines à ne pas proposer dans « Mail client ».
- **Suivi des demandes** : liste native **Signatures à distance** (lien en haut de la liste des rapports, vignette
  *Signatures à distance en attente*), avec compteurs, recherche, et actions de masse *Relancer* et *Annuler la
  demande*. Les colonnes **Documents** et **Preuve** ouvrent la fiche du rapport et sa preuve. **Supprimer
  définitivement** (action native de GLPI, case *Supprimer* du droit) retire les demandes annulées, expirées ou
  refusées ; une demande signée se garde avec sa preuve.
- **Mail client** : les adresses des demandeurs du ticket sont proposées en plus de celles de l'entité ; celles
  des domaines exclus dans les réglages ne le sont plus. La saisie reste libre.
- **Onglet du ticket renommé « Signatures (rapports) »** (« Rapport / Prise en charge » avant) : il sert à signer.
  Une demande à distance en cours s'y affiche en haut (« Relancer », « Annuler la demande ») et disparaît une fois
  traitée. Un rapport hotline signé à distance y porte le badge « Signé ».
- **Menu renommé « Rapports d'intervention »** (*Gestion*, « Rapport PDF » avant ; le nouveau nom apparaît à la
  connexion suivante). La liste gagne la colonne **Preuve** : la référence, qui ouvre la preuve. Elle s'ajoute aux
  colonnes par défaut ; les colonnes choisies par chacun ne changent pas.
- **Fiche d'un rapport** : présentée comme celle d'un bon de livraison. Titre au nom du PDF (« N/A » avant), lien
  **Voir le Document**, bouton au nom du document, bouton **Renvoyer par mail** (gabarit de mail du plugin,
  adresses du client proposées), onglets **Historique** et **Preuve** (état du fichier, journal, certificat PDF,
  vérification d'un PDF). La fiche se lit seulement : signataire, e-mail, « Envoyé par email », date,
  type de rapport et entité se corrigent par l'action de masse **Modifier** de la liste (droit *Mise à jour*),
  et chaque changement s'écrit dans l'historique de la fiche. **Renvoyer par mail** accepte des adresses en copie (CC).
- **Liste des rapports** : les compteurs par type (intervention, hotline, atelier, prise en charge) passent dans un
  volet repliable à gauche du tableau ; la barre du haut garde ceux qui se suivent au quotidien.
- **Historique de GLPI** : chaque signature est écrite dans l'historique du ticket et dans celui du rapport ; la
  référence de la preuve y est cliquable.
- **Tâche automatique `esign`** (toutes les heures) : relances, expiration des liens, suppression des preuves de
  plus de 10 ans.
- **Index des tables** : les tables des preuves, des demandes et des rapports reçoivent les index de leurs
  listes et de leurs recherches (date, entité, état, document), et la colonne **Preuve** des listes lit ses
  références par tranches : les écrans restent rapides avec des dizaines de milliers de documents.
- **Avec le plugin Gestion** : une seule demande à distance pour le rapport et les bons de livraison.
- **Fiche de prise en charge régénérée** (correction) : la personne en charge du matériel et ses coordonnées sont
  reprises de la fiche déjà faite sur le ticket. Le champ se préremplissait avec un morceau de libellé de cette
  fiche (« du matériel est différent de la personne »).

## 3.4.1 — 2026-11-02

### Republication du 08/11/2026 (même numéro de version)

Copier les fichiers suffit : aucune modification de base.

- **Fiche de prise en charge** : le PDF et la tâche du ticket affichaient les balises HTML en toutes lettres
  (`<h1>`, `<div><strong>`…). La fiche est écrite en vrai HTML, valeurs échappées ; accents rétablis (« matériel »,
  « série », « Modèle ») et accessoires listés (« Sacoche, Alimentation »).
- **Mot de passe de session** : il reste sur la fiche PDF signée, mais n'est plus recopié dans la tâche du ticket,
  qui est publique (visible du demandeur, reprise par les notifications) : elle indique « (renseigné, voir la fiche
  PDF signée) ». Les tâches déjà créées ne changent pas.
- **Barres obliques** : plus de `l\'accueil` dans le nom des documents créés (fiches, rapports, export massif), ni dans
  les tâches, suivis et description réécrits depuis la fenêtre de génération.
- **Configuration** : la page s'arrêtait sur « Une erreur est survenue » dès que « Permettre la sélection des tâches
  et suivis avant la génération » valait Non (colonne inexistante dans la requête). Coquilles des libellés corrigées ; marges et taille du logo
  exprimées en millimètres (« dpi » avant).
- **Droits du profil** : l'aide situait la liste des rapports dans le menu Outils ; elle est dans
  *Gestion › Rapport PDF*.
- **Nom du client prérempli** : sur une seule ligne quand le commentaire de l'entité en compte plusieurs (les mots se
  collaient).
- **Installation neuve** : pied de page vide par défaut ; il recevait l'adresse et le téléphone d'une société.
- Le lien du plugin (Configuration → Plugins) mène à sa documentation.
- **Documentation** (guides utilisateur, administrateur et développeur) :
  https://jcd-glpi-plugins.github.io/rp/
- CI : les règles ci-dessus sont vérifiées sur un vrai GLPI (`.github/ci/test_regles.php`).

**Après la mise à jour : cliquer « Mettre à jour » dans Configuration → Plugins.**

- Rapport (fiche de prise en charge) : plus d'avertissements « Undefined array key "model" / "idsession" /
  "DataSave" / "DataFormatting" » quand ces champs manquent à l'envoi (API, formulaire plus ancien).
- Mails texte sans pièce jointe envoyés par la file d'attente de GLPI : plus d'avertissement « Undefined array
  key "attach_documents_to_notifications_for_anonymous" » quand ce réglage manque dans la base de GLPI.
- Mise à jour lancée en console (`bin/console plugin:install`) : la version était lue dans la session, absente
  en console, et les migrations ne jouaient pas. Elle est lue désormais dans la constante du plugin (même
  valeur sur le web), comparée avec `version_compare`.
- Dépôt : workflows modèles retirés (Codacy, CodeQL, Defender, Fortify, SonarCloud, SonarQube, PHPMD,
  rust-clippy) : sans configuration ni secrets, ils échouaient chaque semaine. Remplacés par la CI.
- CI : syntaxe sur PHP 8.3 à 8.5, installation réelle dans GLPI 12.0.1, chargement de chaque classe,
  parcours des pages et de leurs onglets.
- **Gabarit « Rapport PDF » en double à chaque mise à jour** : un test inversé (`$existeColumn == 'false'`, une
  chaîne) créait un gabarit de plus à chaque mise à jour et remettait la configuration sur le premier, effaçant le
  gabarit choisi. Il n'est créé que s'il n'existe pas, et le choix est conservé. Les doublons déjà créés restent :
  à supprimer dans *Configuration → Notifications → Gabarits de notification* s'ils ne servent à rien.

## 3.4.0, ancienne numérotation de GLPI 12 — 2026-10-12

Première version pour GLPI 12 (12.0.x). La série 3.3.x reste celle de GLPI 11.

- **Compatible GLPI 12 uniquement.** GLPI 12 déclare le type des propriétés de ses classes (`$rightname`,
  `$dohistory`…) ; une classe du plugin qui les redéfinit doit porter le même type, ce que GLPI 11 refuse. Les deux
  séries ne sont donc pas interchangeables.
- API retirées par GLPI 12 remplacées : `Plugin::getWebDir()`, `Html::entities_deep()`, `Html::display*Error()`,
  `Toolbox::sendFile()`, `Toolbox::addslashes_deep()`, `Glpi\Toolbox\Sanitizer`.
- **File d'attente des signatures hors-ligne sans jeton** (`rp_outbox.js`, jumeau de celui de Gestion).
  `ajax/csrf.php` est supprimé.
- **API du plugin et API v3 de GLPI** : les écrans et la documentation pointent vers `/api.php/v3.0/token`.
  `ticket_prepare` ouvre une session temporaire, comme l'API de GLPI ; `ticket_generate` et `ticket_sign` gardent une
  session enregistrée, nécessaire au générateur qu'ils rejouent.
- Documents créés par le plugin : la taille du fichier est renseignée (nouvelle colonne de GLPI 12).
- Correction : `front/profile.form.php` contrôlait un droit inexistant.
- **Plus de jeton CSRF.** GLPI 12 contrôle l'origine de la requête (en-têtes `Sec-Fetch-Site` / `Origin`) : les
  champs `_glpi_csrf_token`, les en-têtes `X-Glpi-Csrf-Token` et les appels à `Session::checkCSRF()` /
  `getNewCSRFToken()` sont retirés.
- Inclusion de `inc/includes.php` retirée (obsolète).
- Aucune migration de base.

## 3.3.2 — 2026-10-06

- **Garanties d'envoi** : si la file d'attente est indisponible (écriture refusée, erreur de base), le mail part en direct comme avant — la file n'empêche jamais un envoi. Un mail envoyé aussitôt est mis en file avec une heure d'envoi décalée de 5 minutes, pour que la tâche « queuednotification » ne l'envoie pas une seconde fois pendant l'envoi immédiat.
- **Mail du rapport au client envoyé par la file d'attente des notifications de GLPI**, aussitôt : le message
  « Mail envoyé à … » s'affiche toujours tout de suite. En cas d'échec, le mail reste en file et GLPI le renvoie
  automatiquement (avertissement à l'écran). Le PDF du rapport est joint par GLPI : il est rattaché à la ligne du
  rapport (pas au ticket : il n'apparaît pas dans les documents du ticket ni dans ses autres notifications).
- **Repli en envoi direct, comme avant**, quand GLPI ne pourrait pas joindre le PDF : destinataire sans compte
  GLPI alors que l'option « Ajouter les documents aux notifications envoyées aux utilisateurs anonymes » est
  désactivée (Configuration → Notifications → Configuration des suivis par courriels), ou rattachement impossible.
  Le client reçoit toujours son PDF.
- Aucune migration de base.
