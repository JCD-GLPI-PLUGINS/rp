---
title: API et applications
parent: Guide administrateur
nav_order: 4
---

# API et applications

Une application (mobile, tablette, outil maison) peut produire et faire signer les documents de RP sans passer par
l'interface de GLPI. Elle appelle trois points d'entrée du plugin ; la lecture détaillée du ticket se fait, elle, par
l'API de GLPI.

La documentation complète, avec des exemples prêts à copier, est dans GLPI : **Configuration → onglet Rapport / Prise
en charge**, carte *API application tierce*, bouton **Voir doc API**.

## Les points d'entrée

| Adresse | Méthode | Rôle |
|---|---|---|
| `/plugins/rp/api/ticket_prepare.php` | GET (ou POST JSON) | Prépare un document : titre, description, entité, tâches et suivis, mail du client, derniers documents. |
| `/plugins/rp/api/ticket_generate.php` | POST JSON | Produit le document (avec la signature quand il en faut une) par le même générateur que l'interface. |
| `/plugins/rp/api/ticket_sign.php` | POST JSON | Signature : `mode` `report` (rapport seul), `both` (rapport + bons de livraison par le plugin Gestion), `auto` (le meilleur chemin disponible). |

Les fichiers sont dans `plugins/rp/public/api/`.

## Authentification

L'application s'authentifie comme un utilisateur GLPI ; elle n'a pas plus de droits que lui (droits de profil et
accès individuels du plugin).

| GLPI | Jeton moderne | Jeton historique |
|---|---|---|
| GLPI 11 | OAuth 2 (`Authorization: Bearer …`), jeton obtenu sur `/api.php/v2.2/token` | `App-Token` + `user_token` ou `Session-Token` |
| GLPI 12 | OAuth 2 (`Authorization: Bearer …`), jeton obtenu sur `/api.php/v3.0/token` | `App-Token` + `user_token` ou `Session-Token` |

Les pastilles *API High-Level active* et *API legacy active* de la carte disent si l'API correspondante est ouverte
dans **Configuration → Générale → API**.

## Types de documents

| `document_type` | Document |
|---|---|
| `intervention_report` | Rapport d'intervention (valeur par défaut) |
| `charge_sheet` | Fiche de prise en charge |
| `hotline_report` | Rapport hotline |
| `preparation_report` | Rapport d'atelier |

Champs principaux de `ticket_generate` : `ticket_id`, `document_type`, `signature` (image PNG en *data URL*),
`signer_name`, `signer_email`, `users_id_tech`, `task_ids`, `followup_ids`, `include_followups`, `description`.
Pour le rapport d'atelier, les suivis et le temps total (`show_total_time`) ne s'impriment que si l'appel les demande.

### Plusieurs numéros de série

`materiels` (facultatif, rapport d'atelier et rapport d'intervention) est une liste : un numéro de série, ou un objet
`{"numero_serie": "…", "marque": "…", "modele": "…", "type": "…"}`, seul `numero_serie` étant obligatoire. Une à 100
lignes, 255 caractères par valeur ; un numéro répété ne compte qu'une fois.

```json
{"ticket_id":40,"document_type":"preparation_report",
 "materiels":["5CG0000EX1",{"numero_serie":"5CG0000EX2","marque":"Exemple","modele":"Portable 14"}]}
```

- **Rapport d'atelier** : la liste remplace celle du ticket. Sans `materiels`, la liste enregistrée est reprise.
- **Rapport d'intervention** : la liste s'ajoute à celle du rapport d'atelier, s'il y en a un, sans rien en retirer. Sans
  `materiels`, le PDF n'a pas de rubrique *Matériel*, comme avant.
- Liste vide ou mal formée, ou autre type de document : réponse 422 `invalid_materiels`, avec la raison dans `message`.
  Rien n'est enregistré.

`serialnumber` reste accepté, avec le même effet qu'avant (fiche de prise en charge).

Erreurs les plus fréquentes : `missing_ticket_id`, `invalid_document_type`, `ticket_not_found`, et
`generate_not_persisted` quand la génération a été refusée (rien n'est enregistré).

`ticket_sign` en mode `both`, ou `auto` quand le ticket a des bons de livraison, passe par le plugin Gestion. Le compte
de l'application doit alors avoir aussi **Documents à signer → Signer** dans Gestion, et l'accès au bon (ticket lisible, ou
entité du bon). Sinon la réponse est un refus 403 `combined_sign_failed`, avec la raison dans `message` : rien n'est
signé ni généré. En mode `auto`, ce refus ne fait pas repasser au rapport seul.

### Avec le plugin Contrôle départ

Un rapport d'intervention **signé** fait partir le PC. Si Contrôle départ est actif et qu'un PC du ticket n'est pas validé
(niveau 4), et si ses réglages font contrôler ce rapport pour ce compte, `ticket_generate` et `ticket_sign` répondent :

```json
{"ok": false, "error": "controle_depart", "message": "5CG0000EX1 : en attente d'un responsable."}
```

avec le statut **403**. Rien n'est signé ni généré. L'application montre `message` à la personne, garde la saisie, et peut
renvoyer la même demande après la validation.

- Bon de livraison signé avec `ticket_sign` : toujours contrôlé, même quand les réglages ne font pas contrôler le rapport
  d'intervention.
- Rapport d'atelier, fiche de prise en charge, rapport hotline, rapport sans signature : jamais refusés pour cela.
- Un rapport d'atelier envoyé par l'API ne contient pas les réponses du contrôle. Il est accepté, mais il ne valide rien : le
  contrôle se fait dans GLPI.
- `sign_replayed` à vrai, pour une signature déjà recueillie sans réseau : elle est **toujours acceptée**. Le départ d'un PC pas
  validé est noté « non contrôlé » et les responsables sont prévenus. À n'envoyer que dans ce cas.

## Exemple

```bash
# Préparer un rapport d'intervention
curl -X GET "https://glpi.exemple.fr/plugins/rp/api/ticket_prepare.php?ticket_id=40&document_type=intervention_report&include_tasks=1" \
  -H "Authorization: Bearer <jeton>" -H "Accept: application/json"

# Le produire avec la signature du client
curl -X POST "https://glpi.exemple.fr/plugins/rp/api/ticket_generate.php" \
  -H "Authorization: Bearer <jeton>" -H "Content-Type: application/json" \
  -d '{"ticket_id":40,"document_type":"intervention_report","signer_name":"Claire Exemple","signature":"data:image/png;base64,..."}'
```

Une application qui renvoie une requête après une coupure réseau doit d'abord vérifier, avec `ticket_prepare`
(`last_documents`), que le document n'a pas déjà été produit : l'API ne reconnaît pas d'elle-même un second envoi de la
même signature. La file d'attente hors ligne de l'interface web, elle, le fait (voir le guide utilisateur, *Sur le
téléphone*).
