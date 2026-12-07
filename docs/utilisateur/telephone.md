---
title: Sur le téléphone
parent: Guide utilisateur
nav_order: 6
---

# Sur le téléphone

GLPI s'utilise aussi sur un téléphone. RP y ajoute de quoi faire signer vite, debout, devant le client : la **page
mobile** d'un ticket, des **boutons flottants**, et une **file d'attente** quand le réseau ne passe pas.

## La page mobile d'un ticket

On y arrive de trois façons :

- en scannant le **QR code** d'un rapport d'atelier (voir [Le rapport d'atelier et la livraison](atelier.md)) ;
- par le **lien mobile** du ticket, collé dans un message ou un planning ;
- par le scanner du bouton flottant (plus bas).

![La page mobile d'un ticket](../images/mobile.png)

Elle montre le ticket, le client, le statut et l'état des bons de livraison (plugin Gestion), puis deux boutons :

- **Compléter l'intervention** : ouvre le ticket avec le formulaire de tâche déplié ; une fois la tâche enregistrée,
  la signature du rapport est proposée aussitôt ;
- **Livré — faire signer** : ouvre la fenêtre du rapport d'intervention (ou *Rapport + BL* avec Gestion), adaptée au
  téléphone.

![La signature sur le téléphone](../images/signature_mobile.png)

Il faut être connecté à GLPI et pouvoir voir le ticket. Les boutons ne s'affichent que pour qui a le droit
*Interface mobile* ; toute autre personne (le client qui scanne le QR code, par exemple) arrive sur le ticket, dans
son interface habituelle. Si vous avez plusieurs profils GLPI, la page vous le rappelle : passez sur votre profil de
technicien avant de rouvrir le lien.

## Le lien mobile

Le **lien mobile** ouvre la même page que le QR code. On le copie :

- dans la fiche du ticket, champ **Lien mobile** du panneau de droite (bouton de copie à côté) ;
- dans le message **Élément ajouté** qui suit la création d'un ticket, sans même ouvrir le ticket.

![Le champ Lien mobile](../images/lien_mobile.png)

Pratique pour l'envoyer au technicien qui part en intervention : il aura la page de signature sans chercher le
ticket. Il faut le droit *Partage du lien mobile depuis le ticket*.

## Les boutons flottants

Deux boutons ronds flottent en bas à droite de l'écran. On peut les déplacer du doigt ; ils retiennent leur place.

| Bouton | Où | À quoi il sert |
|---|---|---|
| **Scanner / Rechercher** | Page d'accueil | Trouver un ticket ou un bon de livraison sans passer par les menus |
| **Signatures** | Fiche d'un ticket | Toutes les signatures possibles sur ce ticket, l'étape conseillée en tête |

![Le bouton Scanner / Rechercher sur la page d'accueil](../images/accueil_mobile.png)

**Scanner / Rechercher** a deux onglets :

- **BL / Ticket** : tapez un numéro de ticket ou de bon, ou scannez le QR code d'un rapport avec l'appareil photo
  (bouton à droite du champ) ; les actions de signature s'affichent sous le résultat. Avec le plugin Gestion, un bon pas
  encore dans GLPI est cherché dans **Sage** : **Signer le BL** l'enregistre et ouvre la signature ;
- **Par mot-clé** : cherche dans le contenu des tickets (titre, description, tâches, suivis), le numéro de série du
  matériel, les bons de livraison et les entités. Pratique pour « où ai-je vu ce numéro de série ? ».

Un bon déjà dans GLPI pour un ticket ou un client que vous ne voyez pas n'est pas montré. Si vous avez tapé son
numéro complet et que rien d'autre n'est trouvé, la fenêtre affiche « Ce BL est déjà enregistré pour un ticket ou un
client auquel vous n'avez pas accès. »

![Le scanner avec un résultat](../images/scanner.png) ![Un bon trouvé dans Sage](../images/scanner_sage.png)

Le bouton **Signatures** d'un ticket reprend l'onglet du ticket en version téléphone :

![Le bouton Signatures d'un ticket](../images/bouton_ticket.png)

Par défaut, les boutons n'apparaissent que sur un petit écran. Chacun règle leur affichage dans **Mes préférences →
Boutons flottants** : sur mobile uniquement, toujours, ou jamais ; onglets du scanner ; **Réinitialiser la position
des boutons**. La même page règle l'affichage du **lien mobile** (champ du ticket, message de création) pour vous
seul.

![Les préférences](../images/preferences.png)

## Sans réseau

Dans un sous-sol ou un local technique, le réseau peut manquer au moment d'envoyer la signature. RP ne la perd pas :

1. un message dit *Le réseau est indisponible. La signature est conservée sur cet appareil* ;
2. la signature attend dans le navigateur du téléphone (badge **En attente**) ;
3. dès que le réseau revient, elle part toute seule : *Signature transmise après la coupure réseau*.

Le plugin reconnaît une signature déjà arrivée : pas de second rapport ni de second mail. Un formulaire qui contient
un fichier joint ne peut pas être mis en attente : le message le dit, il faut renvoyer une fois le réseau revenu.
