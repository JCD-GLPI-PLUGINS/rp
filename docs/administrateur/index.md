---
title: Guide administrateur
nav_order: 3
has_children: true
permalink: /administrateur/
---

# Guide administrateur

Ce guide s'adresse à la personne qui **installe**, **règle** et **ouvre les droits** de RP. Il suppose de connaître
GLPI (profils, entités, groupes, notifications, documents).

## Mise en route, dans l'ordre

| Étape | Où | Détail |
|---|---|---|
| 1. Installer et activer le plugin | Configuration → Plugins | [Installation](installation.md) |
| 2. Ouvrir les droits aux profils | Administration → Profils → onglet du plugin | [Droits](droits.md) |
| 3. Mettre en place l'accueil : modules, Rapports à générer, signature à distance | Configuration → onglet Rapport, cartes *Modules* et *Signature à distance* | [Accueil et modules](modules.md) |
| 4. Préparer la charte : logo, couleurs, bas de page | Configuration → onglet Rapport, *Chartes de rapport* | [Configuration](configuration.md) |
| 5. Choisir ce que contiennent les PDF et qui signe | Même page, options de génération et de signature | [Configuration](configuration.md) |
| 6. Régler l'envoi au client par mail | Même page, *Configuration Mail* et *Options d'envoi par mail* | [Configuration](configuration.md) |
| 7. Si vous avez un atelier : le groupe de livraison | Même page, *Livraison* | [Configuration](configuration.md) |
| 8. Demander à chaque technicien d'enregistrer sa signature | Outils → Signature | [Guide utilisateur](../utilisateur/signature-technicien.md) |
| 9. Si besoin : applications mobiles | Même page, *API application tierce* | [API et applications](api.md) |

## Les plugins qui travaillent avec RP

| Plugin | Ce qu'il ajoute |
|---|---|
| **Gestion** | Bons de livraison signés avec le rapport (un seul PDF), tablettes de signature déportée, étapes « BL » du bandeau et de la page mobile |
| **RT** | Temps de trajet imprimé sur les rapports |
| **Contrôle départ** | Vérification des PC dans le rapport d'atelier, signature ouverte seulement quand le PC est validé. Les rapports contrôlés se choisissent dans **Configuration → Générale**, onglet **Contrôle départ**, rubrique **Matériel**. Voir [ce qui change](../utilisateur/controle-depart.md) |

Aucun n'est obligatoire : sans eux, RP fonctionne seul et les écrans correspondants n'apparaissent pas.

## Les pages de ce guide

- [Installation et mise à jour](installation.md)
- [Droits par profil](droits.md)
- [Accueil et modules](modules.md)
- [Configuration du plugin](configuration.md)
- [API et applications](api.md)
- [Dépannage](depannage.md)
