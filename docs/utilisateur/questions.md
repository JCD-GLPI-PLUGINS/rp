---
title: Questions fréquentes
parent: Guide utilisateur
nav_order: 9
---

# Questions fréquentes

## Je ne vois pas l'onglet Signatures (rapports), ou pas toutes les cartes.

Chaque carte suit un droit de votre profil (voir le tableau du [guide utilisateur](index.md)). L'administrateur peut
aussi ouvrir ou fermer une fonction à quelques personnes précises. Demandez-lui.

## Le bouton Générer de la carte Rapport d'intervention ouvre une fenêtre « Rapport + BL ».

Le ticket a des bons de livraison à faire signer (plugin Gestion, module *Bons de livraison* allumé) : le client
signe le rapport et les bons en une fois. C'est voulu.

## J'ai ajouté une tâche après la signature : le bandeau me redemande le rapport.

Le rapport signé ne contient pas la nouvelle tâche. Régénérez-le et faites-le signer de nouveau ; selon le réglage, il
remplace l'ancien ou s'ajoute à côté.

## Le client a signé, mais le PDF n'apparaît pas encore.

Le PDF se produit pendant quelques secondes, dans l'onglet qui s'est ouvert. Revenez sur le ticket : la page se
recharge d'elle-même. Sur le téléphone, sans réseau, la signature attend dans le téléphone et part au retour du
réseau (voir [Sur le téléphone](telephone.md)).

## Le client n'a pas reçu le mail.

Vérifiez l'adresse choisie dans **Mail client**. Un envoi qui échoue reste dans la file d'attente des notifications de
GLPI, qui réessaie tout seul ; l'administrateur la consulte dans **Administration → File d'attente des
notifications**.

## Pourquoi le mot de passe de session n'est-il pas dans la tâche du ticket ?

La tâche est publique : le demandeur la voit et elle part dans les notifications. Le mot de passe ne figure que sur la
fiche PDF signée, le reçu du client.

## Le QR code ne s'ouvre pas : « QR code invalide ou lien expiré ».

Le lien a été produit avec une autre clé (rapport ancien, réinstallation). Régénérez le rapport d'atelier pour
obtenir un nouveau QR code.

## Le scanner n'affiche pas les boutons de signature.

Vous êtes peut-être sur un profil sans le droit *Interface mobile*, ou sur un grand écran : les boutons flottants ne
s'affichent par défaut que sur un téléphone. Voir **Mes préférences → Boutons flottants**.

## Ma signature de technicien est vide sur le PDF.

Vous n'avez pas encore enregistré de signature : **Outils → Signature** (voir
[Votre signature de technicien](signature-technicien.md)).

# Petit lexique

| Mot | Sens |
|---|---|
| **Fiche de prise en charge** | Reçu signé par le client quand il confie du matériel |
| **Rapport d'intervention** | Compte rendu signé par le client en fin d'intervention |
| **Rapport hotline** | Compte rendu d'une assistance à distance, sans signature par défaut |
| **Rapport d'atelier** | Compte rendu d'une réparation, signé par le technicien d'atelier |
| **Charte** | Habillage du PDF : logo, couleurs, bas de page |
| **Étape suivante** | Le bandeau qui dit ce qu'il reste à faire sur le ticket |
| **Signature déportée** | Signature recueillie sur une tablette du comptoir (plugin Gestion) |
| **Page mobile** | La page du ticket pour téléphone, ouverte par le QR code ou le lien mobile |
| **BL** | Bon de livraison (plugin Gestion) |
