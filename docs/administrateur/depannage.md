---
title: Dépannage
parent: Guide administrateur
nav_order: 5
---

# Dépannage

## Où regarder

- `files/_log/plugin-rp.log` : les incidents propres au plugin (dossier impossible à créer, document sans fichier…).
- `files/_log/plugin-rp-esign.log` : les incidents de la signature à distance et des preuves de signature.
- `files/_log/php-errors.log` et `sql-errors.log` : les erreurs PHP et SQL de GLPI.
- **Administration → File d'attente des notifications** : les mails au client en attente ou en échec.

## La page de configuration s'arrête sur « Une erreur est survenue »

Version publiée avant le 08/11/2026 : la page plantait dès que *Permettre la sélection des tâches et suivis avant la
génération* valait **Non**. Mettez à jour les fichiers du plugin ; la page se rouvre normalement.

## La fiche de prise en charge affiche des balises (`<h1>`, `<div>`…)

Même cause ancienne : le contenu de la fiche était écrit dans un format de GLPI 10. Corrigé par la republication du
08/11/2026 ; régénérez la fiche après la mise à jour. Les tâches déjà créées gardent leur ancien affichage.

## Un nom de document contient des barres obliques (`l\'accueil`)

Document produit avant la republication du 08/11/2026. Les nouveaux documents ont un nom propre ; corrigez les anciens
à la main dans leur fiche **Document** si besoin.

## « Fichier introuvable sur le disque » sur un rapport

Le PDF n'a pas pu être écrit. Vérifiez que le serveur web peut écrire dans `files/_plugins/rp/` et ses sous-dossiers
(le plugin y crée un dossier par année et par mois). En cas d'échec, il range le PDF à plat dans le dossier du type et
le note dans `plugin-rp.log`.

## Le client ne reçoit pas le mail

1. **Possibilité d'envoyer le PDF par e-mail** est-elle sur *Oui* ? Le technicien a-t-il coché **Mail client** ?
2. Le bon modèle est-il choisi dans *Configuration Mail* ? Sans modèle, le plugin envoie son texte d'origine.
3. Regardez la file d'attente des notifications : une ligne en échec y reste et GLPI la renvoie.
4. Destinataire sans compte GLPI, alors que *Ajouter les documents aux notifications envoyées aux utilisateurs
   anonymes* est désactivé (**Configuration → Notifications → Configuration des suivis par courriels**) : GLPI ne
   pourrait pas joindre le PDF, le plugin envoie donc directement, sans passer par la file.

## La fiche ne demande pas le matériel, les accessoires ni la session

Ces blocs ne sont demandés que pour un ticket de source **Helpdesk** qui ne vient pas d'un formulaire GLPI. Pour un
ticket créé par téléphone ou par mail, changez sa source en **Helpdesk** avant de générer la fiche, sinon la section
matériel du PDF reste vide.

## « QR code invalide ou lien expiré »

Le lien a été signé avec une autre clé (ancienne installation, clé régénérée). Régénérez le rapport d'atelier pour
obtenir un nouveau QR code ; le lien mobile du ticket est, lui, toujours à jour.

## Le scanner ne lit pas le QR code sur iPhone

Safari ne sait pas lire les QR codes en direct : le scanner passe par une photo, décodée par une petite bibliothèque
chargée depuis `cdn.jsdelivr.net`. Si le téléphone n'a pas accès à Internet hors de votre réseau, tapez le numéro du
ticket à la place.

## Les boutons flottants n'apparaissent pas

Par défaut, ils ne s'affichent que sur un petit écran. Chaque utilisateur peut les forcer dans **Mes préférences →
Boutons flottants** ; le droit *Boutons flottants* doit être ouvert dans son profil.

## Message « Il est nécessaire de recréer votre signature »

Après la refonte du plugin, les anciennes signatures de technicien ne sont plus reprises : le message propose
**Créer ma signature** (**Outils → Signature**).

## Signature à distance : le client ne reçoit rien, ou son lien ne s'ouvre pas

1. Les notifications de GLPI sont-elles actives ? Quand elles sont coupées, aucun mail ne part : le lien est montré
   au technicien, à transmettre lui-même.
2. L'adresse est-elle la bonne ? Elle se lit dans le bloc **Signature à distance en attente** du ticket ; **Relancer**
   envoie un nouveau lien, et l'ancien cesse de fonctionner.
3. Le lien reprend l'**URL de l'application** réglée dans GLPI (**Configuration → Générale**) : elle doit être
   joignable par vos clients, hors de votre réseau.
4. Un lien expiré, annulé ou remplacé par une relance n'est plus valable : renvoyez une demande.
5. Les relances et l'expiration des liens sont faites par la tâche automatique **esign** (**Configuration → Actions
   automatiques**) : vérifiez qu'elle tourne.

## « Rapports à générer » n'apparaît pas

1. Le profil a-t-il *Rapports à générer → Lecture* ? (depuis la 3.3.6 ; l'ancien droit de Statistiques n'a pas été
   recopié).
2. Carte **Activation des modules** de la configuration : *Rapports à générer* est-il allumé ?
3. Le droit vient d'être donné : changez de profil ou reconnectez-vous.
4. Les listes s'ouvrent mais **Générer** manque : la liste dit en haut quelle case manque (*Rapports à générer →
   Créer*, ou *Créer* sur le type de rapport).
5. Seul le sous-onglet **Rapports hotline** manque : le plugin **Crédit** n'est pas actif.

Voir [Accueil et modules](modules.md).

## Un ticket est « sans adresse » dans Rapports à générer

Aucun demandeur du ticket n'a d'adresse hors des **domaines à ne pas proposer** (carte *Signature à distance*). Ajoutez
le client comme demandeur, ou saisissez l'adresse dans la fenêtre du rapport : la signature à distance en masse laisse
ce ticket de côté.

## Modèles « Rapport PDF » en double

Créés par les anciennes mises à jour. Le plugin tient à jour tous ceux qui n'ont pas été modifiés, sans en supprimer.
Supprimez ceux qui ne servent pas dans **Configuration → Notifications → Modèles de notifications**, et vérifiez le
modèle choisi dans *Configuration Mail*.

## L'application tablette reçoit `combined_sign_failed` (403)

La signature du rapport **et** des bons (`ticket_sign`, mode `both` ou `auto`) passe par le plugin Gestion. Le compte
de l'application doit avoir **Documents à signer → Signer** dans Gestion, et l'accès au ticket ou à l'entité du bon. Le champ
`message` de la réponse dit lequel manque : corrigez le profil du compte. Voir [API et applications](api.md).
