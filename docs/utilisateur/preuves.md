---
title: Les preuves de signature
parent: Guide utilisateur
nav_order: 7.5
---

# Les preuves de signature

**À quoi ça sert :** si un client conteste un jour avoir signé, vous retrouvez en quelques secondes qui a signé,
quand, comment, et vous vérifiez que le PDF n'a pas été modifié depuis.

**Ce que vous avez à faire :** rien. La preuve s'enregistre toute seule à chaque signature d'un client, sur place
comme à distance.

## Ce qui est gardé

- le nom du signataire, et son adresse e-mail quand elle est connue ;
- la date et l'heure, le technicien, le mode (sur place, application ou tablette, à distance) ;
- l'appareil et l'adresse IP : ceux du client pour une signature à distance, ceux de l'appareil du technicien pour
  une signature sur place ;
- l'image de la signature ;
- l'empreinte du PDF signé : une suite de caractères qui change dès qu'on touche au fichier ;
- le journal des étapes. Chaque ligne est liée à la précédente : une retouche se voit.

## Où les retrouver

Dans le ticket, l'onglet **Signatures (rapports)** sert à signer. Les preuves se consultent depuis la liste des
rapports :

- **Gestion → Rapports d'intervention** : la colonne **Preuve** donne la référence de chaque rapport signé. Un clic
  ouvre la preuve.
- **Sur la fiche d'un rapport**, onglet **Preuve**.
- **Dans l'historique** du ticket et du rapport : une ligne par signature. Sa référence est cliquable.

![La colonne Preuve de la liste des rapports](../images/liste.png)

![Les signatures dans l'historique du ticket](../images/preuve_historique.png)

{: .note }
La colonne **Preuve** est ajoutée aux colonnes par défaut de la liste. Si vous avez choisi vos propres colonnes,
ajoutez-la avec le bouton des colonnes, en haut à droite de la liste. Les documents signés avant cette version
n'ont pas de preuve : leur case reste vide.

## L'onglet Preuve

- En haut, l'état : **Document intact depuis la signature**, ou une alerte si le fichier rangé dans GLPI ne
  correspond plus.
- Quand un rapport a été signé plusieurs fois (régénéré), les signatures précédentes restent consultables en bas.
- Trois cartes : le signataire, la signature, le document.
- Le journal.
- **Télécharger le certificat** : un PDF d'une page qui reprend tout cela.
- **Vérifier un PDF** : choisissez un fichier, GLPI vous dit s'il s'agit bien du document signé.

![L'onglet Preuve de la fiche d'un rapport](../images/preuve_fiche.png)

## Sur le PDF

Une ligne discrète, tout en bas de la dernière page : `Référence RP-2026-000123 - empreinte 3c9e41f07ab2`. La
référence suffit à retrouver la preuve.

## Pour l'administrateur

- La mise à jour crée trois tables : « Mettre à jour » puis « Activer » dans *Configuration › Plugins*.
- Le droit **Signature à distance** des profils et les réglages (activation, modèles de mail, domaines exclus) :
  voir [Droits](../administrateur/droits.md) et [Configuration](../administrateur/configuration.md).
- La tâche automatique **esign** (toutes les heures) envoie les relances, ferme les liens expirés et supprime les
  preuves de plus de 10 ans.
- La page ouverte par le client est `plugins/rp/sign.php`. Le lien envoyé reprend l'**URL de l'application**
  réglée dans GLPI : elle doit être joignable par vos clients. Les documents s'y affichent avec la bibliothèque
  pdf.js (chargée depuis cdn.jsdelivr.net) ; si elle n'est pas joignable, le navigateur affiche le PDF lui-même.
- Les e-mails partent par la messagerie de GLPI. Sur une instance d'essai où les notifications sont coupées, le
  lien est montré au technicien et le code affiché sur la page, pour pouvoir essayer.
- L'onglet **Preuve** et la colonne **Preuve** demandent le droit de lecture sur la liste des rapports, et le
  module **Rapports** allumé.
- Les nouveaux noms du menu apparaissent à la connexion suivante : GLPI garde le menu en mémoire le temps de la
  session.

## Ce que cette preuve vaut

C'est une signature électronique dite « simple », accompagnée d'un dossier de preuve. Le code prouve l'accès à la
boîte mail, pas l'identité de la personne. Pour un rapport ou un bon de livraison, c'est le niveau des outils de signature
courants ; ce n'est pas une signature qualifiée.
