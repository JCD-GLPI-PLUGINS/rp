---
title: Configuration du plugin
parent: Guide administrateur
nav_order: 3
---

# Configuration du plugin

**Où :** **Configuration → Plugins**, cliquez sur **Rapport** ; ou **Configuration → Générale**, onglet **Rapport /
Prise en charge**.
Il faut le droit *Configuration du plugin*. Sur GLPI 12, la page est en *zone sensible* : GLPI redemande votre mot de
passe.

La page est faite de cartes ; le bouton **Enregistrer** en bas les enregistre toutes.

## Configuration Mail

![Configuration Mail](../images/admin_config_mail.png)

**Gabarit** : le modèle de notification GLPI du mail envoyé au client avec son PDF. L'installation crée le gabarit
**Rapport PDF** ; vous pouvez le modifier dans **Configuration → Notifications → Gabarits de notification**, ou en
choisir un autre. **Balises prises en charge** déplie la liste des balises utilisables dans le gabarit (ticket,
technicien, client, durée des tâches…).

Le mail part aussitôt, par la file d'attente des notifications de GLPI : en cas d'échec, il y reste et GLPI le renvoie
(réglages *Nombre d'essais* et *Délai entre deux essais* des courriels). Il est visible dans **Administration → File
d'attente des notifications**. Le PDF est joint au mail ; si GLPI ne peut pas le joindre (destinataire sans compte
GLPI alors que les documents ne sont pas joints aux mails des anonymes), le plugin envoie en direct : le client reçoit
toujours son PDF.

## Options et contenu des PDF

![Options et options de génération](../images/admin_config_options.png)

| Réglage | Effet |
|---|---|
| **Affichage du temps de trajet dans les rapports technicien** | Imprime le temps de trajet saisi avec le plugin **RT**. |
| **Affichage du temps de trajet supérieur à 0 dans les rapports hotline** | Idem sur le rapport hotline, seulement s'il n'est pas nul. |
| **Enregistrement de plusieurs rapports** | *Non* : régénérer **remplace** le PDF (l'ancien fichier est supprimé du serveur). *Oui* : chaque génération **ajoute** un PDF daté ; **Nombre(s) de rapport(s) affiché(s)** limite ce que montre l'onglet du ticket (5 par défaut), pas ce qui est gardé. |
| **Affichage du PDF après signature** | Ouvre le PDF dans un nouvel onglet après la génération. |
| **Les images des tâches / des suivis sont cochées par défaut** | Coche d'office *Afficher les images des tâches* (*des suivis*) dans la fenêtre, quand les tâches contiennent des images. |
| **Désactiver la date de création dans l'en-tête du PDF** | Retire la ligne *Date d'édition*. |
| **Seuls les tâches et suivis publics sont visibles lors de la génération** | Les tâches et suivis privés n'apparaissent même pas dans la fenêtre. |
| **Permettre la sélection des tâches et suivis avant la génération** | Affiche une case *Visible dans le rapport* par tâche et par suivi. Sur *Non*, tout ce qui est visible part dans le PDF. |
| **Mettre à jour les tâches, suivis et description modifiés dans la fenêtre lors de la génération** | Une correction faite dans la fenêtre est aussi enregistrée dans le ticket ; sinon elle ne vaut que pour le PDF. |
| **Les tâches publiques / privées, les suivis publics / privés sont cochés par défaut** | État de départ des cases *Visible dans le rapport*. Proposés seulement quand la sélection est permise ; les cases « privés » seulement quand le privé est visible. |
| **Seuls les tâches et suivis publics sont visibles dans les PDF générés par action massive** | Pour l'export de plusieurs tickets. |

## Signatures

| Réglage | Effet |
|---|---|
| **Signature sur la prise en charge** | Cadre de signature du client sur la fiche. |
| **Signature sur le rapport technicien** | Idem sur le rapport d'intervention. |
| **Signature sur le rapport hotline** | Idem sur le rapport hotline (*Non* par défaut). |
| **Signature du technicien sur le rapport d'atelier** | Le rapport d'atelier porte la signature enregistrée du technicien. |

Sans signature, la fenêtre n'a pas de cadre et son bouton devient **Génération du PDF**. La carte **Accès individuels
par utilisateur** qui suit est décrite dans [Droits par profil](droits.md).

## Mail, titres, livraison, logo

![Mail, titres, livraison et logo](../images/admin_config_titres.png)

| Réglage | Effet |
|---|---|
| **Possibilité d'envoyer le PDF par e-mail** | Affiche le bloc *Mail client* dans les fenêtres. |
| **Positionnement du titre** | Titre du PDF à droite ou au centre. |
| **Prise en charge, Rapport technicien, Rapport hotline, Rapport d'atelier** | Le titre imprimé en haut de chaque document. |
| **Groupe de livraison** | Le groupe qui reçoit la tâche *Matériel à livrer au client* quand un rapport d'atelier part en livraison. Sans groupe, aucune tâche n'est créée. |
| **Marge à gauche, marge au-dessus, taille du logo** | Position et largeur du logo sur le PDF, en millimètres. |

## Chartes de rapport

![API et chartes](../images/admin_config_chartes.png)

Une **charte** habille le PDF : logo, couleur des bandeaux, couleur du texte des titres, deux lignes de bas de page.
**Ajouter une charte**, ou **Modifier** une charte existante :

![Modifier une charte](../images/admin_charte.png)

- **Logo** : JPEG, PNG, GIF ou WEBP, 10 Mo au plus ; laisser vide pour garder le logo actuel.
- **Entité** : les tickets de cette entité **et de ses entités filles** prennent cette charte.
- **Charte par défaut** : celle des entités qu'aucune charte ne vise.

Dans les fenêtres, le technicien voit les chartes sous **Type de rapport** et peut en changer pour un document. Dans
l'export massif, **Mode Auto** applique à chaque ticket la charte de son entité.

{: .note }
> Une installation neuve part avec un bas de page vide : renseignez vos coordonnées dans la charte par défaut.

## API application tierce

Deux pastilles disent si l'API de GLPI est active (*High-Level* et *legacy*) ; **Voir doc API** ouvre la
documentation de l'API du plugin. Voir [API et applications](api.md).
