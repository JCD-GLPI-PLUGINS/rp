---
title: Le rapport d'atelier et la livraison
parent: Guide utilisateur
nav_order: 5
---

# Le rapport d'atelier et la livraison

**Quand :** le matériel confié à l'atelier est réparé. Le rapport d'atelier dit ce qui a été fait ; il est signé par
le technicien d'atelier, automatiquement. Le client, lui, signera le **rapport d'intervention** quand il récupérera
son matériel.

**Où :** dans le ticket, onglet **Signatures (rapports)**, carte **Rapport d'atelier**, bouton **Générer**.

## 1. Que devient le matériel ?

La fenêtre commence par cette question :

![La fenêtre du rapport d'atelier](../images/atelier_formulaire.png)

| Choix | Ce qui se passe |
|---|---|
| **Il part en livraison** | Vous produisez le **rapport d'atelier**. Il porte un **QR code** ; une **tâche de livraison** est attribuée au groupe des livraisons. Chez le client, le livreur scanne le QR code et fait signer le rapport d'intervention. |
| **Le client repart avec** | La fenêtre passe au **rapport d'intervention** (avec les bons de livraison si le plugin Gestion est installé) : le client le signe au comptoir. Voir [Le rapport d'intervention](intervention.md). |

## 2. Remplir le rapport d'atelier

- **Type de rapport** : la charte du PDF.
- **Matériel** : une ligne par PC, avec son **numéro de série** (obligatoire), sa **marque** et son **modèle**. Voir
  [Plusieurs PC](#plusieurs-pc) ci-dessous.
- **Description du Problème** : la description du ticket ; **Visible dans le rapport** pour l'imprimer.
- **Tâches** : les tâches cochées deviennent les **travaux effectués** du rapport. Décochez la tâche de la fiche de
  prise en charge : elle n'a rien à faire dans le compte rendu des travaux.
- **Suivis** : aucun n'est coché au départ. Cochez **Visible dans le rapport** sur un suivi pour l'imprimer après les
  travaux effectués.
- **Options d'affichage** : **Afficher le temps d'intervention** imprime la durée totale des tâches cochées ; quand des
  tâches ou des suivis contiennent des images, **Afficher les images des tâches** (**des suivis cochés**) les imprime.
- **Commentaire interne** : suivi privé ajouté au ticket, absent du PDF.

Cliquez sur **Génération du PDF**. Il n'y a pas de signature à recueillir : le PDF porte **votre signature de
technicien**, celle que vous avez enregistrée dans **Outils → Signature** (voir
[Votre signature de technicien](signature-technicien.md)).

![Le rapport d'atelier, avec son QR code et la signature du technicien](../images/atelier_pdf.png)

### Plusieurs PC

Le plugin propose tous les numéros trouvés dans le ticket : fiche de prise en charge, matériels associés, réponses d'un
formulaire, texte de la demande. **Vérifiez la liste avant de produire le rapport.**

![Trois PC dans le même rapport](../images/atelier_plusieurs_pc.png)

- **Scanner** : placez le curseur dans une ligne et scannez les PC à la suite. La douchette passe seule à la ligne
  suivante ; elle n'envoie jamais le formulaire.
- **Ajouter un PC** : une ligne vide de plus. Une ligne laissée vide ne gêne pas.
- **Retirer** : enlève le numéro d'un écran ou d'une pièce remplacée. Il ne reviendra pas tout seul ; un bouton permet de
  le remettre.
- **Ce numéro est déjà à la ligne 2** : le même numéro est saisi deux fois. Retirez une des deux lignes.
- **C'est le numéro d'inventaire** : GLPI ne connaît pas le numéro de série de ce PC. Scannez celui de l'étiquette : il
  remplace le numéro affiché.
- **Changer de document** en haut de la fenêtre (atelier, intervention, avec bon de livraison) garde les lignes saisies.
- Un ticket porte **100 PC au plus**. Au-delà, faites un second ticket.

Le PDF liste tous les PC. Le bouton **Scanner / Rechercher** retrouve ensuite le ticket par n'importe lequel d'entre eux.

## 3. La tâche de livraison

Quand le matériel part en livraison, le plugin ajoute au ticket une tâche **privée** *Matériel à livrer au client*,
**à faire**, attribuée au groupe choisi par l'administrateur. Elle apparaît dans le planning et la liste de travail
de ce groupe. Il n'y en a qu'une par ticket, même si vous régénérez le rapport.

Avec le plugin **Contrôle départ**, la tâche attend que tous les PC du ticket soient validés. Voir
[Avec Contrôle départ](controle-depart.md).

La tâche ne se ferme pas toute seule : la personne qui livre la passe à **Fait** une fois le matériel remis.

## 4. Chez le client : le QR code

1. Le livreur scanne le QR code du rapport avec son téléphone : la **page mobile** du ticket s'ouvre (connexion à
   GLPI demandée si besoin).
2. Il touche **Livré — faire signer** : la fenêtre du rapport d'intervention s'ouvre sur le téléphone.
3. Le client signe ; le rapport d'intervention signé se range dans le ticket, et la carte **Rapport d'atelier** affiche
   le badge **Intervention signée**.

![La page mobile ouverte par le QR code](../images/mobile.png)

Le détail de la page mobile est dans [Sur le téléphone](telephone.md).

{: .note }
> Le QR code ne donne accès à rien sans compte GLPI : il faut se connecter, et voir le ticket. Un client qui le scanne
> arrive sur son ticket, dans son interface habituelle ; seuls les techniciens qui ont le droit *Interface mobile*
> voient les boutons de signature.
