---
title: Retrouver et exporter les rapports
parent: Guide utilisateur
nav_order: 7
---

# Retrouver et exporter les rapports

## La liste des rapports

**Où :** **Gestion → Rapport PDF**.

![La liste des rapports](../images/liste.png)

En haut, des **compteurs** : tous les rapports, ceux signés par le client, puis un compteur par type. Les compteurs
**Ateliers sans rapport d'intervention** et **… dont plus de 7 jours** montrent le matériel réparé dont la remise au
client n'a pas encore été signée : à relancer. Ces deux compteurs ne s'affichent qu'avec le droit *Supervision des
rapports en attente* (ou le droit de configurer le plugin).

Dessous, la liste est le moteur de recherche habituel de GLPI : filtres (entité, type de rapport, ticket, date,
signataire…), tri par colonne, colonnes au choix, export. Chaque ligne donne le ticket, le signataire, le fichier, et
le bouton **Visualiser** qui ouvre le PDF.

Les PDF sont aussi dans l'onglet **Documents** du ticket, comme n'importe quel document GLPI.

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
