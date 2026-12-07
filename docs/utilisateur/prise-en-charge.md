---
title: La fiche de prise en charge
parent: Guide utilisateur
nav_order: 2
---

# La fiche de prise en charge

**Quand :** le client vous confie du matériel, par exemple un ordinateur déposé à l'atelier. La fiche dit ce que vous
avez reçu, dans quel état, avec quels accessoires, et ce que le client autorise. Il la signe : c'est son reçu.

**Où :** dans le ticket, onglet **Signatures (rapports)**, carte **Fiche de prise en charge**, bouton
**Générer**. Sur un ticket qui n'a encore aucune tâche, le bandeau **Étape suivante** la propose aussi.

## 1. Le haut de la fiche

![Le haut de la fiche de prise en charge](../images/fiche_haut.png)

- **Type de rapport** : la charte du PDF (logo, couleurs, bas de page). Gardez celle qui est cochée, sauf consigne
  contraire.
- **Description du Problème** : la description du ticket, modifiable. **Visible dans le rapport** l'imprime sur le
  PDF.
- **Informations PC** : le **numéro de série** (obligatoire) et la **marque / le modèle**. Ils sont déjà remplis
  quand le plugin les trouve : matériel associé au ticket, réponses du formulaire qui a créé le ticket, ou texte du
  ticket (« S/N », « N° série »…). Vérifiez-les.
- **Personne en charge du matériel** : qui vous confie le matériel, et comment le joindre. Déjà remplie quand le
  ticket l'indique (« Contact : … », ou les lignes « Nom » et « Prénom » d'un ticket créé par l'app Technicien),
  sinon d'après le demandeur du ticket s'il n'est pas vous. Quand une fiche a déjà été faite sur ce ticket, la
  personne et ses coordonnées sont reprises de cette fiche. Vérifiez-la.
- **Utilisateur différent** : cochez si la personne qui utilise le matériel n'est pas celle qui le dépose ; deux champs
  de plus s'affichent pour elle.

## 2. Accessoires, sauvegarde, session, client

![Accessoires, sauvegarde, session et client](../images/fiche_milieu.png)

- **Accessoires** : cochez ce que le client laisse avec le matériel ; **Autres** pour le reste (câble, étui…).
- **Sauvegarde et formatage** : le client demande-t-il une sauvegarde de ses données ? Autorise-t-il un formatage ?
  Sa réponse est imprimée et signée.
- **Informations de session** : le nom d'ouverture de session et le **mot de passe** du poste, dont l'atelier aura
  besoin. Le mot de passe est obligatoire.
- **Informations client** : nom, adresse, ville, code postal et téléphone. Ils viennent de l'entité du ticket ; si
  vous les corrigez, le plugin retient vos corrections pour les prochains documents de ce ticket.

{: .warning }
> Le mot de passe est imprimé **en clair sur la fiche PDF** : c'est le reçu du client, rangé dans le ticket et envoyé
> par mail si vous cochez **Mail client**. Il n'est **pas** recopié dans la tâche du ticket (voir plus bas).

Les blocs *Informations PC* à *Informations de session* ne sont demandés que pour un ticket saisi dans GLPI
(source **Helpdesk**) qui ne vient pas d'un formulaire GLPI : quand le ticket vient d'un formulaire, le demandeur a
déjà donné ces informations.

## 3. La signature

![La signature du client](../images/signature.png)

1. Saisissez le **nom et le prénom du client**.
2. Le client signe dans le cadre, au doigt ou à la souris. **Agrandir** ouvre le cadre en grand, plus confortable sur
   un téléphone ; **Supprimer la signature** efface le tracé pour recommencer.
3. Ou bien faites signer sur une **tablette** du comptoir : choisissez-la dans **Signature déportée (tablette)** puis
   **Demander la signature** ; la signature revient toute seule dans la fenêtre. Ce bloc n'apparaît qu'avec le plugin
   **Gestion**, son module *Bons de livraison* allumé et la signature déportée activée, et seulement pour les
   utilisateurs que Gestion autorise à la déclencher. Sans tablette active, il l'indique. Si la demande est refusée,
   la ligne à côté du bouton en donne la raison (Gestion 1.8.9 et plus), par exemple « Ticket introuvable ou non
   accessible ».
4. **Mail client** : cochez **Envoyer le PDF par email** et choisissez l'adresse pour que le client reçoive sa fiche.
5. Cliquez sur **Signature du PDF**.

## 4. Ce que vous obtenez

![La fiche de prise en charge signée](../images/fiche_pdf.png)

- Le **PDF** s'ouvre dans un nouvel onglet (réglage de l'administrateur) et se range dans la carte **Fiche de prise en
  charge**, marqué **Signé**.
- Une **tâche publique de 5 minutes** reprend le contenu de la fiche dans le ticket, pour garder une trace lisible
  sans ouvrir le PDF. Le mot de passe y est remplacé par *(renseigné, voir la fiche PDF signée)*.
- Si vous régénérez la fiche dans l'heure, la même tâche est mise à jour au lieu d'en créer une seconde.
- Tout en bas du PDF, une ligne discrète donne la **référence** de la preuve de signature (voir
  [Les preuves de signature](preuves.md)).

![La tâche ajoutée au ticket](../images/tache_fiche.png)
