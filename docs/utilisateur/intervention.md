---
title: Le rapport d'intervention
parent: Guide utilisateur
nav_order: 3
---

# Le rapport d'intervention

**Quand :** à la fin d'une intervention, sur place ou au comptoir. Le rapport dit ce que vous avez fait ; le client le
signe.

**Où :** dans le ticket, onglet **Signatures (rapports)**, carte **Rapport d'intervention**, bouton **Générer**,
ou le bandeau **Étape suivante**. Sur le téléphone : le bouton flottant du ticket ou la page mobile (voir
[Sur le téléphone](telephone.md)).

{: .note }
> Avec le plugin **Gestion** (module *Bons de livraison* allumé), quand le ticket a des **bons de livraison** à
> faire signer, le bouton ouvre la fenêtre de Gestion : le client signe le rapport **et** les bons en une seule fois,
> sur un seul PDF. Cette fenêtre est décrite dans la documentation de Gestion, page *Faire signer un bon*.

## 1. Choisir ce qui figure dans le rapport

![La fenêtre du rapport d'intervention](../images/rapport_formulaire.png)

- **Type de rapport** : la charte du PDF.
- **Matériel** : une ligne par PC (numéro de série, marque, modèle), remplie d'avance quand le plugin les trouve.
  Facultatif, sauf quand la fenêtre vient du rapport d'atelier (**Le client repart avec**) : le PC est là, son numéro est
  alors obligatoire. Pour scanner, ajouter ou retirer des lignes, voir [Plusieurs PC](atelier.md#plusieurs-pc). Si le
  ticket a déjà un rapport d'atelier, les PC saisis ici s'ajoutent à sa liste ; ils n'en retirent aucun.
- **Description du Problème** : la description du ticket. **Visible dans le rapport** l'imprime sur le PDF.
- **Tâche N°1, N°2…** : chaque tâche du ticket, avec sa date et son auteur. **Visible dans le rapport** décide si elle
  figure sur le PDF. Une tâche **Privée** (cadenas rouge) n'est pas cochée d'office : ne la cochez que si le client
  peut la lire. Les suivis du ticket apparaissent ensuite de la même façon (**Suivi N°1**…).
- Vous pouvez **corriger le texte** d'une tâche dans la fenêtre avant de l'imprimer. Selon le réglage de
  l'administrateur, la correction est aussi enregistrée dans le ticket, ou ne vaut que pour le PDF.
- **Options d'affichage** : **Afficher le temps d'intervention** imprime la durée totale des tâches cochées ; quand
  des tâches ou des suivis contiennent des images, **Afficher les images des tâches** (**des suivis**) les imprime.
  Avec le plugin **RT**, le temps de trajet peut aussi figurer (réglage de l'administrateur).
- **Commentaire interne** : une note pour l'équipe ; elle est ajoutée au ticket comme **suivi privé** et n'apparaît
  pas sur le PDF. Laissez vide pour ne rien ajouter.

## 2. Faire signer

En bas de la fenêtre, comme pour la fiche de prise en charge :

1. **Nom / Prénom du client**.
2. **Signature client** dans le cadre (**Agrandir** pour signer en plein écran), ou **Signature déportée (tablette)**.
3. **Mail client** : **Envoyer le PDF par email** à l'adresse choisie.
4. **Signature du PDF**.

![La signature du client, et le bouton Faire signer à distance](../images/signature_rapport.png)

Le client n'est pas en face de vous ? **Faire signer à distance**, à droite de l'adresse, lui envoie un lien pour
signer depuis son téléphone ou son ordinateur : voir [Faire signer à distance](signature-a-distance.md).

Un voile *Signature en cours, veuillez patienter…* couvre l'écran le temps de produire le PDF : ne cliquez pas une
seconde fois. Le PDF s'ouvre ensuite dans un nouvel onglet ; quand vous revenez sur le ticket, la page se met à jour
d'elle-même.

## 3. Après la signature

- Le PDF est rangé dans la carte **Rapport d'intervention** (badge **Signé**) et dans les documents du ticket.
- Si vous avez coché **Mail client**, le message *Mail envoyé à …* s'affiche. En cas d'échec d'envoi, GLPI réessaie
  tout seul (file d'attente des notifications) ; un avertissement vous le dit.
- Le bandeau **Étape suivante** disparaît : le dossier est conclu. Si une tâche est ajoutée plus tard, il revient et
  propose de refaire le rapport.

{: .note }
> L'administrateur peut désactiver la signature du client sur ce rapport. La fenêtre n'a alors pas de cadre de
> signature et le bouton devient **Génération du PDF**.
