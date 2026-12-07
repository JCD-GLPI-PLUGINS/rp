---
title: Retrouver et exporter les rapports
parent: Guide utilisateur
nav_order: 7
---

# Retrouver et exporter les rapports

## La liste des rapports

**Où :** **Gestion → Rapports d'intervention** → **Tous les rapports** (module **Rapports** de l'accueil).

![La liste des rapports](../images/liste.png)

En haut, les **compteurs** qui se suivent au quotidien : tous les rapports et ceux signés par le client. Les
compteurs **par type** (rapports d'intervention, hotline, atelier, fiches de prise en charge) sont dans le volet à
gauche du tableau : replié, une icône et un nombre par type ; la double flèche du bas le déplie avec les libellés.
Un clic sur un compteur filtre la liste. La vignette
**Signatures à distance en attente** ouvre le suivi des demandes envoyées aux clients (voir
[Faire signer à distance](signature-a-distance.md)). Les compteurs
**Ateliers sans rapport d'intervention** et **… dont plus de 7 jours** montrent le matériel réparé dont la remise au
client n'a pas encore été signée : à relancer. Ces deux compteurs ne s'affichent qu'avec le droit *Supervision des
rapports en attente* (ou le droit *Configuration* de GLPI en *Mettre à jour*).

Dessous, la liste est le moteur de recherche habituel de GLPI : filtres (entité, type de rapport, ticket, date,
signataire…), tri par colonne, colonnes au choix, export. Chaque ligne donne le ticket, le signataire, le fichier, et
le bouton **Visualiser** qui ouvre le PDF. La colonne **Preuve** donne la référence de la preuve de signature : un
clic l'ouvre (voir [Les preuves de signature](preuves.md)).

Les PDF sont aussi dans l'onglet **Documents** du ticket, comme n'importe quel document GLPI.

Le module **Rapports à générer** de l'accueil donne l'inverse : les tickets terminés qui n'ont pas encore leur
rapport (voir [Rapports à générer](a-generer.md)).

## La fiche d'un rapport

Un clic sur le numéro de la colonne **ID** ouvre la fiche du rapport, présentée comme celle d'un bon de livraison :
nom du document, type, ticket, date, technicien, signataire.

![La fiche d'un rapport](../images/fiche_rapport.png)

- **Voir le Document**, à droite, et le bouton au nom du fichier ouvrent le PDF ;
- **Renvoyer par mail** renvoie le PDF à l'adresse de votre choix (les adresses du client sont proposées), avec le
  même message qu'à la génération ; le champ **Copie (CC)** reçoit d'autres adresses, séparées par des virgules.
  Il faut le droit de modifier la liste des rapports ;
- **Document lié**, présent seulement s'il y en a, ouvre le document lié (ou l'onglet, quand il y en a plusieurs) ;
- l'onglet **Documents liés** (voir plus bas) ;
- l'onglet **Historique** garde la trace des signatures et des renvois ;
- l'onglet **Preuve** montre la preuve de signature (voir [Les preuves de signature](preuves.md)).

La fiche se lit, rien ne s'y modifie. Pour corriger une ligne, cochez-la dans la liste puis **Actions → Modifier**
(droit de modifier la liste des rapports) : nom du signataire, adresse e-mail, **Envoyé par email** (Oui / Non),
date, type de rapport ou entité. Chaque changement est inscrit dans l'onglet **Historique** de la fiche ; le PDF
signé et sa preuve ne changent pas.

## Les documents liés

L'onglet **Documents liés** rattache au rapport d'autres documents : photo, mesures, plan, accord du client…

![L'onglet Documents liés d'un rapport](../images/fiche_documents.png)

- **Ajouter un document** : déposez un fichier, puis **Ajouter un nouveau fichier** ;
- **Associer un document existant** : choisissez un document déjà dans GLPI, puis **Associer** ;
- pour dissocier : cochez la ligne, **Actions → Supprimer définitivement la relation**. Le document reste dans GLPI.
- pour plusieurs rapports à la fois : cochez-les dans la liste, **Actions → Ajouter un document** ou **Supprimer un
  document** (le lien seulement, le document reste dans GLPI).

Cela marche aussi dans l'autre sens : **Gestion → Documents**, la fiche d'un document, onglet **Éléments rattachés** →
type *Rapports*. Le lien apparaît aussitôt sur la fiche du rapport. Le PDF du rapport lui-même n'est pas un document lié : il a
déjà son bouton, et sa fiche dans **Gestion → Documents** dit à quel rapport il appartient.

**Les documents liés ne partent pas dans les mails au client** : seul le PDF du rapport est joint.

Voir les documents liés demande *Liste des rapports → Lecture* et le droit **Documents** de GLPI en lecture ; en ajouter
ou en dissocier, *Liste des rapports → Mettre à jour*. Supprimer un rapport ne supprime pas ses documents liés.

## Exporter les rapports de plusieurs tickets

Pour remettre à un client, en une fois, les rapports d'une série d'interventions :

1. Dans la liste des **tickets**, cochez les tickets voulus.
2. **Actions → Rapport PDF**.
3. Choisissez le **Type de rapport** : **Mode Auto** (chaque ticket prend la charte de son entité) ou une charte
   précise.
4. **Envoyer**.

![L'action massive Rapport PDF](../images/export_masse.png)

Le plugin produit un PDF par ticket, sans signature, rangé dans le ticket (carte **Rapport d'intervention hotline**),
puis les réunit dans une **archive ZIP** : le message *Documents enregistrés avec succès* donne le lien **Télécharger
les rapports en ZIP**. L'archive est aussi gardée comme document GLPI. Il faut le droit *Export massif Rapport PDF*.

Selon le réglage de l'administrateur, seules les tâches et suivis **publics** figurent dans ces PDF.
