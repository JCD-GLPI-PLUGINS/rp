---
title: Rapports à générer
parent: Guide utilisateur
nav_order: 6.8
---

# Rapports à générer

**Où :** **Gestion → Rapports d'intervention**, module **Rapports à générer** de l'accueil. La liste *Rapports
hotline à générer* du plugin Statistiques est désormais ici ; le sous-onglet **Rapports d'intervention** est
nouveau.

**Ce que c'est :** les tickets terminés qui n'ont pas encore leur rapport, en deux sous-onglets. Depuis la liste,
vous générez les rapports ou les faites signer à distance, un par un ou en masse. Un ticket quitte la liste dès que
son rapport existe.

![Les deux sous-onglets et la liste des rapports d'intervention](../images/a_generer_liste.png)

## Les deux sous-onglets

| Sous-onglet | Tickets listés | À l'ouverture |
|---|---|---|
| **Rapports hotline** | Résolus ou clos, qui ont consommé du crédit (plugin *Crédit*), sans rapport hotline. | Plus d'un crédit consommé sur un crédit *à Mettre en facturation* ; catégories *EASI SUPPORT* quand cette entité existe ; dernières clôtures d'abord. |
| **Rapports d'intervention** | Résolus ou clos, avec au moins une tâche, sans rapport d'intervention ni rapport hotline, et sans crédit consommé. | Résolus depuis trois mois ; dernières résolutions d'abord. |

Un ticket qui a consommé du crédit est donc dans le premier sous-onglet, pas dans le second. Le sous-onglet
**Rapports hotline** n'apparaît qu'avec le plugin *Crédit*.

Les deux listes se présentent et s'utilisent de la même façon : ce sont des listes GLPI ordinaires (critères, tri,
colonnes au choix, recherches sauvegardées, export). Les critères d'ouverture se modifient comme partout ; une
recherche sauvegardée marquée par défaut les remplace.

| Colonne | Contenu |
|---|---|
| **Adresse du client** | Celle qui recevra la demande de signature (voir ci-dessous), ou *sans adresse*. |
| **Signature à distance** | *En attente* quand une demande attend déjà la réponse du client. |
| **Rapport hotline** / **Rapport d'intervention** | Le bouton **Générer** de la ligne. |

### L'adresse du client

C'est l'adresse du **premier demandeur** du ticket qui en a une : l'adresse ajoutée à la main parmi les demandeurs,
sinon celle de l'utilisateur GLPI. Les adresses de vos propres domaines sont écartées (réglage *domaines à ne pas
proposer* de l'administrateur) : un collègue enregistré comme demandeur ne reçoit jamais la demande.

*Sans adresse* : aucun demandeur n'a d'adresse de client. Le ticket se génère normalement, mais la signature à
distance en masse le laisse de côté. Pour le faire signer, ouvrez le ticket et saisissez l'adresse dans la fenêtre du
rapport.

## Générer

- **Un ticket** : le bouton **Générer** de la ligne ouvre la fenêtre habituelle du rapport. Après la génération, la
  page se recharge et le ticket quitte la liste.
- **Plusieurs tickets** : cochez-les, puis **Actions → Générer les rapports** et **Lancer la génération**. Une page
  suit la génération ticket par ticket.

![La génération en masse, ticket par ticket](../images/a_generer_generation.png)

Chaque rapport est produit par la même fenêtre que depuis le ticket, avec ses réglages, et rangé dans le ticket. Un
ticket qui a déjà son rapport est passé (*déjà présent*) : relancer ne crée jamais de doublon. La génération peut être
arrêtée puis reprise. En masse, **aucun mail** n'est envoyé au client.

## Faire signer à distance, en masse

1. Cochez les tickets, puis **Actions → Faire signer à distance**.
2. La fenêtre donne le compte : tant de rapports pour tant de clients. **Détail par client** et **laissés de côté**
   se déplient : un ticket sans adresse, ou dont une demande attend déjà le client, est laissé de côté avec la raison.

   ![Le compte avant l'envoi](../images/a_generer_action.png)

3. **Préparer et envoyer les demandes** : la page de suivi prépare chaque rapport, puis envoie **un seul mail par
   client** pour tous ses rapports.

![Préparation puis envoi : une ligne par client](../images/a_generer_envoi.png)

Le client reçoit un lien et un code pour l'ensemble de ses rapports, et les signe l'un après l'autre depuis la même
page : voir [Faire signer à distance](signature-a-distance.md), partie *Plusieurs rapports pour le même client*.
Rien n'est rangé dans les tickets avant sa signature.

**Arrêter après ce ticket** suspend la préparation, **Reprendre** la relance ; **Envoyer les demandes préparées**
envoie ce qui est déjà prêt. Une préparation abandonnée (page fermée avant l'envoi) n'envoie rien et s'efface
d'elle-même au bout d'un jour.

{: .note }
Un client qui n'a qu'un rapport dans l'envoi reçoit une demande ordinaire, comme depuis le ticket.

## Les droits

| Vous pouvez… | Il vous faut le droit… |
|---|---|
| Ouvrir **Rapports à générer** (consulter) | Rapports à générer → Lecture |
| **Générer**, un par un ou en masse | Rapports à générer → Créer, et le type (Rapport hotline, Rapport d'intervention) → Créer |
| **Faire signer à distance** en masse | Comme **Générer**, et Signature à distance → Créer |

En consultation seule, un bandeau en haut de la liste dit quelle case manque.

{: .note }
L'administrateur peut couper le module (configuration du plugin, carte **Activation des modules**) : il disparaît
alors de l'accueil et du menu.
