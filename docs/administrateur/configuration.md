---
title: Configuration du plugin
parent: Guide administrateur
nav_order: 3
---

# Configuration du plugin

**Où :** **Configuration → Plugins**, cliquez sur **Rapport** ; ou **Configuration → Générale**, onglet **Rapport /
Prise en charge**.
Il faut le droit *Configuration* de GLPI en *Mettre à jour* (profil, onglet *Configuration*, ligne *Configuration*) ;
la ligne *Configuration du plugin* de l'onglet *Rapport / Prise en charge* du profil n'a aucun effet. Sur GLPI 12,
la page est en *zone sensible* : GLPI redemande votre mot de passe.

La page est faite de cartes ; le bouton **Sauvegarder**, en bas à droite, applique les réglages.

## Activation des modules

![La carte Activation des modules](../images/admin_config_modules.png)

| Case | Effet si elle est décochée |
|---|---|
| **Rapports** | **Tous les rapports**, son menu et sa carte d'accueil disparaissent ; les rapports se produisent toujours depuis le ticket. |
| **Rapports à générer** | Les deux listes, leur menu, leurs cartes d'accueil et la génération en masse disparaissent. |
| **Signature à distance** | Le bouton **Faire signer à distance**, la liste des demandes, sa carte, l'envoi groupé et les relances disparaissent ; les demandes en attente sont annulées, après confirmation. |

Tous allumés d'origine. Un module coupé disparaît partout (menu, accueil, pages, boutons, tâches) et ses lignes de
droits sont grisées dans les profils ; ses données restent. La mise en place pas à pas (droits, réglages, adresse du
client) : [Accueil et modules](modules.md).

## Signature à distance

![La carte Signature à distance](../images/admin_config_distance.png)

Réglages communs avec le plugin Gestion. Le module lui-même s'allume ou se coupe dans **Activation des modules**.

| Réglage | Effet |
|---|---|
| **Validité du lien (jours)** | Durée de validité du lien envoyé au client (7 d'origine). Passé ce délai, la demande est marquée *Expirée*. |
| **Nombre de relances automatiques** | Nombre de relances par e-mail tant que le client n'a ni signé ni refusé (2 d'origine ; 0 : aucune). |
| **Relance tous les (jours)** | Jours entre deux relances (2 d'origine) ; la première part après ce même délai. |
| **Mail client : domaines à ne pas proposer** | Vos domaines internes, séparés par une virgule (`exemple.fr, autre-societe.fr`). Leurs adresses ne sont jamais proposées dans **Mail client** ; une adresse se saisit toujours à la main. Vide à l'installation. |
| **Mail de demande de signature** | Le modèle de notification GLPI du mail qui porte le lien de signature (et des relances). |
| **Mail du code de validation** | Le modèle du mail qui porte le code à 6 chiffres. |
| **Mail de copie des documents signés** | Le modèle du mail qui apporte au client ses documents signés (envoi groupé, s'il demande une copie). |
| **Mail d'avis au technicien** | Le modèle du mail reçu par le technicien : document signé, signature refusée, envoi groupé terminé. |

Les quatre modèles sont créés par le plugin (*Signature à distance : demande de signature*, *… : code de validation*,
*… : copie des documents signés*, *… : avis au technicien*). Ils se modifient dans **Configuration → Notifications → Modèles de notifications** ;
vous pouvez aussi en choisir d'autres. Sans modèle choisi, le plugin envoie son texte d'origine.

| Balise | Mail | Contenu |
|---|---|---|
| `##signature.lien##` | demande | L'adresse de la page de signature. |
| `##signature.documents##` | tous | Le ou les documents. |
| `##signature.technicien##` | demande, copie, avis | Le technicien qui envoie la demande. |
| `##signature.destinataire##` | demande, copie, avis | Le nom du client, s'il est connu (vide sinon). |
| `##signature.validite##` | demande | La date et l'heure de fin de validité du lien. |
| `##signature.rappel##` | demande | Rempli pour une relance : `##IFsignature.rappel##Rappel : ##ENDIFsignature.rappel##`. |
| `##signature.code##` | code | Le code à 6 chiffres. |
| `##signature.duree##` | code | La durée de validité du code, en minutes. |
| `##signature.liste##` | copie | La liste des documents signés. |
| `##signature.sujet##`, `##signature.titre##` | avis | Le sujet et le titre de l'avis. |
| `##signature.message##` | avis | Ce qui s'est passé : document, ticket, motif du refus. |
| `##ticket.id##`, `##ticket.title##` | tous | Le numéro et le titre du ticket. |
| `##ticket.url##` | avis | L'adresse du ticket (vide si l'avis porte sur plusieurs tickets). |

{: .note }
Ces réglages sont **communs aux plugins RP et Gestion** : modifiés dans l'un, ils valent pour l'autre. Avec un seul
des deux plugins, ils se règlent dans sa configuration.

## Configuration Mail

![Configuration Mail](../images/admin_config_mail.png)

**Modèle de notification** : le modèle GLPI du mail envoyé au client avec son PDF. L'installation crée le modèle
**Rapport PDF** ; vous pouvez le modifier (voir [Modèles de mails](#modèles-de-mails)) ou en choisir un autre. Sans
modèle, le plugin envoie son texte d'origine. **Balises prises en charge** déplie la liste des balises utilisables
(ticket, client, rapport, durée des tâches…).

Le mail part aussitôt, par la file d'attente des notifications de GLPI : en cas d'échec, il y reste et GLPI le renvoie
(réglages *Nombre d'essais* et *Délai entre deux essais* des courriels). Il est visible dans **Administration → File
d'attente des notifications**. Le PDF est joint au mail ; si GLPI ne peut pas le joindre (destinataire sans compte
GLPI alors que les documents ne sont pas joints aux mails des anonymes), le plugin envoie en direct : le client reçoit
toujours son PDF.

## Modèles de mails

![La carte Modèles de mails](../images/admin_config_modeles.png)

En bas de la page, cette carte montre les modèles du plugin (mail au client et signature à distance) et leur état. Un clic sur le nom ouvre le modèle.

| État | Ce que ça veut dire |
|---|---|
| **À jour** | Le texte est celui du plugin. S'il change dans une prochaine version, il sera remplacé à la mise à jour. |
| **Modifié, texte conservé** | Vous avez changé le texte : les mises à jour n'y touchent pas. **Reprendre le nouveau modèle** remet celui du plugin et efface vos changements. |

**Ajouter votre logo.** Les modèles livrés n'ont ni logo ni nom de société. Pour chaque modèle :

1. **Configuration → Notifications → Modèles de notifications**, ouvrez le modèle, puis sa traduction.
2. Dans le texte HTML, cliquez dans la case vide à gauche du titre et insérez l'image.
3. Réglez sa taille, puis enregistrez. L'image part dans le mail : le client la voit sans se connecter.

Ajoutez de la même façon un nom ou une phrase, par exemple sous **Cordialement,**.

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

## Rapports hotline à générer

![La carte Rapports hotline à générer](../images/admin_config_hotline.png)

Visible avec le plugin *Crédit*. Ces deux réglages ne changent que les critères proposés à l'ouverture de la liste
**Rapports hotline** : chacun les modifie ensuite comme d'habitude.

| Réglage | Effet |
|---|---|
| **Crédit à facturer** | La liste s'ouvre sur les tickets dont le nom du crédit contient ce texte. Vide : tous les crédits. |
| **Catégories de l'entité** | La liste s'ouvre sur les catégories créées dans cette entité. *Toutes les catégories* : pas de critère. |

Installation neuve : rien n'est choisi. Mise à jour depuis la 3.3.11 ou avant : les critères d'avant sont repris.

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
