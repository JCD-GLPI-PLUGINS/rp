---
title: L'onglet du ticket
parent: Guide utilisateur
nav_order: 1
---

# L'onglet du ticket

**Où :** dans le ticket, onglet **Signatures (rapports)**. Le chiffre à côté du nom de l'onglet compte les
documents déjà produits.

![L'onglet d'un ticket](../images/onglet.png)

{: .note }
L'onglet s'appelait « Rapport / Prise en charge » avant la version 3.3.4 (numérotée 3.4.2 pour GLPI 12 avant le numéro commun).

## Une signature à distance en attente

Quand une demande de signature à distance attend la réponse du client, un bloc **Signature à distance en attente**
s'affiche tout en haut de l'onglet, avec **Relancer** et **Annuler la demande**. Il disparaît dès que le client a
signé ou refusé. Voir [Faire signer à distance](signature-a-distance.md).

## Le bandeau Étape suivante

En haut de l'onglet, un bandeau dit **ce qu'il reste à faire** sur ce ticket, et son bouton **Continuer** ouvre
directement la bonne fenêtre :

![Le bandeau Étape suivante](../images/etape_suivante.png)

| Le ticket… | Le bandeau propose |
|---|---|
| n'a encore aucune tâche (matériel qui vient d'arriver) | Signer la fiche de prise en charge |
| a des tâches et des bons de livraison non signés (plugin Gestion) | Signer le BL + le rapport |
| a des tâches, sans bon à signer | Signer le rapport d'intervention |
| a son rapport signé, mais il reste des bons | Signer le bon de livraison |

Quand le rapport est signé **et** qu'aucune tâche ni aucun suivi n'a été ajouté depuis, le dossier est conclu : le
bandeau disparaît. Si vous ajoutez une tâche après coup, il revient et propose de refaire le rapport.

Le même conseil apparaît dans le bouton flottant du téléphone et dans le scanner : les trois écrans disent toujours la
même chose (voir [Sur le téléphone](telephone.md)).

## Les quatre cartes

Une carte par type de document : **Fiche de prise en charge**, **Rapport d'intervention**, **Rapport d'intervention
hotline**, **Rapport d'atelier**. Vous ne voyez que les cartes que vos droits vous ouvrent.

Dans chaque carte :

- le bouton **Générer** (ou **Régénérer** quand un document existe déjà) ouvre la fenêtre du document ;
- chaque document produit est une ligne : nom du fichier, **signataire**, date (**Signé le** quand le client a signé,
  **Généré le** sinon), et le bouton **Ouvrir** qui affiche le PDF ;
- le badge vert **Signé** à côté du titre dit que le document est signé.

La carte **Rapport d'atelier** liste aussi les rapports d'intervention du ticket, sous le sous-titre *Rapport
d'intervention – généré par GLPI*, avec le badge **Intervention signée** : le technicien d'atelier voit ainsi ce que le
client a signé à la livraison.

![Un ticket d'atelier complet : fiche, rapport d'atelier, rapport d'intervention signé](../images/onglet_atelier.png)

## Un ou plusieurs exemplaires

Selon le réglage de l'administrateur :

- **un seul exemplaire** (le cas par défaut) : **Régénérer** remplace le PDF précédent ;
- **plusieurs exemplaires** : chaque génération ajoute un PDF daté, rien n'est supprimé ; l'onglet n'affiche que les
  derniers.

## Supprimer un document

Cochez la ligne, puis **Actions → Supprimer définitivement de GLPI**. Le PDF est effacé du serveur **et** la ligne
disparaît : il n'y a pas de retour possible. Il faut le droit **Purger** sur ce type de document.

Un PDF qui réunit le rapport **et** des bons de livraison signés (plugin Gestion) n'appartient pas qu'au rapport :
dans ce cas, la suppression retire la ligne du rapport mais garde le fichier, pour ne pas emporter les bons signés.
