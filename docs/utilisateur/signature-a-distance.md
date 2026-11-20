---
title: Faire signer à distance
parent: Guide utilisateur
nav_order: 6.5
---

# Faire signer à distance

**Quand :** le client n'est pas en face de vous : assistance par téléphone, signataire absent le jour de
l'intervention.

**Ce que ça fait :** le client reçoit un lien par e-mail, confirme son adresse par un code, lit le document et le
signe en saisissant son nom. Le document signé se range alors dans le ticket, comme après une signature sur votre
écran.

**Pour quels documents :** le **rapport d'intervention** et le **rapport hotline**. La fiche de prise en charge se
signe au dépôt du matériel (le client est là), et le rapport d'atelier n'est pas signé par le client.

## Envoyer la demande

1. Dans le ticket, onglet **Signatures (rapports)**, ouvrez la fenêtre du rapport comme d'habitude et
   remplissez-la.
2. Dans **Mail client**, choisissez ou saisissez l'adresse du client.
3. Cliquez **Faire signer à distance**, à droite de l'adresse.

![Le bouton, à droite de l'adresse du client](../images/distance_bouton.png)

Un rond de chargement tourne sur le bouton le temps de l'envoi, puis la page se recharge : le ticket affiche
« Demande de signature envoyée ». Rien n'est encore rangé dans le ticket : le document n'existe qu'une fois signé.

Une seule demande à la fois par ticket : tant qu'une demande attend la réponse du client, le bouton est remplacé
par **Demande déjà en attente**. Annulez la demande en cours pour en envoyer une nouvelle.

{: .note }
D'origine, le lien est valable 7 jours et le client est relancé deux fois, tous les 2 jours. L'administrateur règle
la validité du lien, le nombre de relances et leur rythme.

### Les adresses proposées

Le champ **Mail client** propose l'adresse de l'entité du ticket, celles de ses utilisateurs et celles des
**demandeurs du ticket** (utilisateur GLPI, ou adresse ajoutée à la main parmi les demandeurs). Les adresses de vos
propres domaines n'y figurent pas (réglage de l'administrateur). Une autre adresse se saisit toujours à la main.

## Ce que voit le client

Il n'a besoin ni d'un compte GLPI, ni d'une application : un navigateur suffit, sur téléphone ou sur ordinateur.

| 1. Le code reçu par e-mail | 2. La lecture |
|---|---|
| ![Saisie du code de vérification](../images/distance_code.png) | ![Le document affiché dans la page](../images/distance_lecture.png) |

| 3. La signature | 4. La fin |
|---|---|
| ![Signature par le nom](../images/distance_signature.png) | ![Le document signé affiché dans la page](../images/distance_termine.png) |

1. **Le code** : un code à 6 chiffres part à la même adresse. Il prouve que c'est bien cette personne qui ouvre le
   lien.
2. **La lecture** : le document est affiché directement dans la page. Il continue quand il a lu.
3. **La signature** : il saisit son nom, et l'aperçu de sa signature se dessine, avec la mention
   « Signature électronique » dessous. Le bouton **Signer** reste grisé
   tant que la case « J'ai lu le document et je l'approuve » n'est pas cochée. Il peut demander une copie par e-mail.
   **Refuser de signer** ouvre le champ du motif (facultatif), puis **Confirmer le refus**.
4. **La fin** : un message lui confirme que sa signature électronique est apposée ; le document signé est
   affiché, et il peut le télécharger.

Sur le PDF, le cadre du client porte son nom, sa signature suivie de la mention « Signature électronique » (on
voit ainsi qu'elle a été donnée à distance), et la date et l'heure : « Signature (16/11/2026 14:36) ».

Un rapport hotline signé à distance ne porte qu'un cadre de signature : celui du client.

## Suivre les demandes

**Dans le ticket.** Tant que le client n'a pas répondu, le bloc **Signature à distance en attente** s'affiche en
haut de l'onglet **Signatures (rapports)** :

![La demande en attente, en haut de l'onglet](../images/signatures_onglet.png)

- **État** : Envoyée, Ouverte par le client, puis Code validé ;
- **Relancer** : envoie un nouveau lien, l'ancien cesse de fonctionner ;
- **Annuler la demande** : le lien ne fonctionne plus.

Le bloc disparaît dès que la demande est signée, refusée, annulée ou expirée.

**Toutes les demandes.** **Gestion → Rapports d'intervention** → **Demandes envoyées** (module **Signature à
distance** de l'accueil) — ou la vignette *Signatures à distance en attente* des compteurs.

![Le suivi des demandes](../images/suivi_demandes.png)

- les vignettes (En attente, Signées, Refusées, Expirées ou annulées) filtrent la liste d'un clic ;
- c'est une liste GLPI ordinaire : recherche, tri, colonnes, recherches sauvegardées, export ;
- la colonne **Documents** ouvre la fiche du rapport (le PDF, son historique), la colonne **Preuve** ouvre
  directement sa preuve ; pour un rapport signé avec des bons, chaque document mène à sa propre fiche ;
- pour relancer ou annuler, cochez la ou les demandes, puis **Actions** (case *Mettre à jour* du droit
  *Signature à distance*) ;
- pour faire le ménage, **Actions → Supprimer définitivement** (case *Purger*) : une demande
  close part telle quelle ; une demande en attente est d'abord annulée, son lien ne fonctionne plus ; une demande
  signée ne se supprime pas, elle se garde avec la preuve du document.

Vous recevez un e-mail quand le client signe ou refuse, et chaque étape est inscrite dans l'historique du ticket
(le refus avec son motif).

Une fois signé, le rapport apparaît sur sa carte avec le badge **Signé**, le nom du client et la date de signature.
Sa preuve se consulte depuis la liste des rapports : voir [Les preuves de signature](preuves.md).

## Avec des bons de livraison

Depuis la fenêtre « Rapport + BL » du plugin Gestion, le même bouton envoie **une seule demande** pour le rapport
et les bons : le client les lit et les signe ensemble. Ces demandes se suivent dans la liste de Gestion ; une
vignette y mène depuis le suivi des rapports.

## Plusieurs rapports pour le même client

Depuis [Rapports à générer](a-generer.md), l'action de masse **Faire signer à distance** envoie **un seul mail
et un seul code** au client pour tous ses rapports. Sur sa page, un menu à gauche liste ses documents, chacun
*À signer*, *Signé* ou *Refusé* :

| Les documents l'un après l'autre | La fin |
|---|---|
| ![Le menu des documents, à gauche](../images/distance_groupe.png) | ![Tous les documents signés](../images/distance_groupe_fin.png) |

- il confirme son adresse **une fois**, puis lit et signe chaque document ; son nom reste prérempli, et la page
  passe d'elle-même au document suivant ;
- il peut en refuser un (avec un motif) et signer les autres ;
- à la fin, il télécharge chaque document signé ; s'il a demandé une copie, il les reçoit tous dans un seul mail.

De votre côté, chaque rapport reste une demande à part : une ligne dans le suivi, sa preuve, son ticket. Dans le
ticket, le bloc en attente porte la mention **Envoi groupé · 2 documents**. **Relancer** envoie un nouveau lien
pour tous les documents encore à signer ; **Annuler la demande** retire ce seul document, les autres restent à
signer. Les relances automatiques partent une fois pour l'ensemble, et vous recevez **un seul e-mail** quand le
client a terminé (ce qu'il a signé, ce qu'il a refusé).

## Questions fréquentes

**Je ne vois pas le bouton Faire signer à distance.** Trois causes possibles : le document n'est ni un rapport
d'intervention ni un rapport hotline ; votre profil n'a pas *Signature à distance → Créer* ; le module **Signature à
distance** est coupé dans les réglages du plugin.

**Je ne vois pas la liste Demandes envoyées.** Elle demande *Signature à distance → Lecture*. Sans elle, vous
envoyez, relancez et annulez depuis le ticket (bloc **Signature à distance en attente**).

**Le bouton affiche « Demande déjà en attente ».** Une demande attend la réponse du client sur ce ticket (envoyée
depuis l'un ou l'autre plugin). Annulez-la depuis le bloc en attente, puis renvoyez.

**Le client n'a pas reçu le mail.** Vérifiez l'adresse dans le bloc en attente, puis cliquez **Relancer**.

**Peut-on corriger le document après l'envoi ?** Non : le client signe ce qu'il a lu. Annulez la demande, corrigez,
renvoyez.

**Le client s'est trompé en saisissant son nom.** Il peut le corriger tant qu'il n'a pas signé. Après, refaites
une demande.
