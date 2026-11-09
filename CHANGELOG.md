# Journal des changements

## 3.4.1 — 2026-11-02

### Republication du 08/11/2026 (même numéro de version)

Copier les fichiers suffit : aucune modification de base.

- **Fiche de prise en charge** : le PDF et la tâche du ticket affichaient les balises HTML en toutes lettres
  (`<h1>`, `<div><strong>`…). La fiche est écrite en vrai HTML, valeurs échappées ; accents rétablis (« matériel »,
  « série », « Modèle ») et accessoires listés (« Sacoche, Alimentation »).
- **Mot de passe de session** : il reste sur la fiche PDF signée, mais n'est plus recopié dans la tâche du ticket,
  qui est publique (visible du demandeur, reprise par les notifications) : elle indique « (renseigné, voir la fiche
  PDF signée) ». Les tâches déjà créées ne changent pas.
- **Barres obliques** : plus de `l\'accueil` dans le nom des documents créés (fiches, rapports, export massif), ni dans
  les tâches, suivis et description réécrits depuis la fenêtre de génération.
- **Configuration** : la page s'arrêtait sur « Une erreur est survenue » dès que « Permettre la sélection des tâches
  et suivis avant la génération » valait Non (colonne inexistante dans la requête). Coquilles des libellés corrigées ; marges et taille du logo
  exprimées en millimètres (« dpi » avant).
- **Droits du profil** : l'aide situait la liste des rapports dans le menu Outils ; elle est dans
  *Gestion › Rapport PDF*.
- **Nom du client prérempli** : sur une seule ligne quand le commentaire de l'entité en compte plusieurs (les mots se
  collaient).
- **Installation neuve** : pied de page vide par défaut ; il recevait l'adresse et le téléphone d'une société.
- Le lien du plugin (Configuration → Plugins) mène à sa documentation.
- **Documentation** : https://glpi-jcd.github.io/rp/ (guides utilisateur, administrateur et développeur).
- CI : les règles ci-dessus sont vérifiées sur un vrai GLPI (`.github/ci/test_regles.php`).

**Après la mise à jour : cliquer « Mettre à jour » dans Configuration → Plugins.**

- Rapport (fiche de prise en charge) : plus d'avertissements « Undefined array key "model" / "idsession" /
  "DataSave" / "DataFormatting" » quand ces champs manquent à l'envoi (API, formulaire plus ancien).
- Mails texte sans pièce jointe envoyés par la file d'attente de GLPI : plus d'avertissement « Undefined array
  key "attach_documents_to_notifications_for_anonymous" » quand ce réglage manque dans la base de GLPI (vu en
  production le 02/11/2026).
- Mise à jour lancée en console (`bin/console plugin:install`) : la version était lue dans la session, absente
  en console, et les migrations ne jouaient pas. Elle est lue désormais dans la constante du plugin (même
  valeur sur le web), comparée avec `version_compare`.
- Dépôt : workflows modèles retirés (Codacy, CodeQL, Defender, Fortify, SonarCloud, SonarQube, PHPMD,
  rust-clippy) : sans configuration ni secrets, ils échouaient chaque semaine. Remplacés par la CI.
- CI GitHub : syntaxe sur PHP 8.3 à 8.5, installation réelle dans GLPI 12.0.1, chargement de chaque classe,
  parcours des pages et de leurs onglets.
- **Gabarit « Rapport PDF » en double à chaque mise à jour** : un test inversé (`$existeColumn == 'false'`, une
  chaîne) créait un gabarit de plus à chaque mise à jour et remettait la configuration sur le premier, effaçant le
  gabarit choisi. Il n'est créé que s'il n'existe pas, et le choix est conservé. Les doublons déjà créés restent :
  à supprimer dans *Configuration → Notifications → Gabarits de notification* s'ils ne servent à rien.

## 3.4.0 — 2026-10-12

Première version pour GLPI 12 (12.0.x). La série 3.3.x reste celle de GLPI 11.

- **Compatible GLPI 12 uniquement.** GLPI 12 déclare le type des propriétés de ses classes (`$rightname`,
  `$dohistory`…) ; une classe du plugin qui les redéfinit doit porter le même type, ce que GLPI 11 refuse. Les deux
  séries ne sont donc pas interchangeables.
- API retirées par GLPI 12 remplacées : `Plugin::getWebDir()`, `Html::entities_deep()`, `Html::display*Error()`,
  `Toolbox::sendFile()`, `Toolbox::addslashes_deep()`, `Glpi\Toolbox\Sanitizer`.
- **File d'attente des signatures hors-ligne sans jeton** (`rp_outbox.js`, jumeau de celui de Gestion).
  `ajax/csrf.php` est supprimé.
- **API du plugin et API v3 de GLPI** : les écrans et la documentation pointent vers `/api.php/v3.0/token`.
  `ticket_prepare` ouvre une session temporaire, comme l'API de GLPI ; `ticket_generate` et `ticket_sign` gardent une
  session enregistrée, nécessaire au générateur qu'ils rejouent.
- Documents créés par le plugin : la taille du fichier est renseignée (nouvelle colonne de GLPI 12).
- Correction : `front/profile.form.php` contrôlait un droit inexistant.
- **Plus de jeton CSRF.** GLPI 12 contrôle l'origine de la requête (en-têtes `Sec-Fetch-Site` / `Origin`) : les
  champs `_glpi_csrf_token`, les en-têtes `X-Glpi-Csrf-Token` et les appels à `Session::checkCSRF()` /
  `getNewCSRFToken()` sont retirés.
- Inclusion de `inc/includes.php` retirée (obsolète).
- Aucune migration de base.

## 3.3.2 — 2026-10-06

- **Garanties d'envoi** : si la file d'attente est indisponible (écriture refusée, erreur de base), le mail part en direct comme avant — la file n'empêche jamais un envoi. Un mail envoyé aussitôt est mis en file avec une heure d'envoi décalée de 5 minutes, pour que la tâche « queuednotification » ne l'envoie pas une seconde fois pendant l'envoi immédiat.
- **Mail du rapport au client envoyé par la file d'attente des notifications de GLPI**, aussitôt : le message
  « Mail envoyé à … » s'affiche toujours tout de suite. En cas d'échec, le mail reste en file et GLPI le renvoie
  automatiquement (avertissement à l'écran). Le PDF du rapport est joint par GLPI : il est rattaché à la ligne du
  rapport (pas au ticket : il n'apparaît pas dans les documents du ticket ni dans ses autres notifications).
- **Repli en envoi direct, comme avant**, quand GLPI ne pourrait pas joindre le PDF : destinataire sans compte
  GLPI alors que l'option « Ajouter les documents aux notifications envoyées aux utilisateurs anonymes » est
  désactivée (Configuration → Notifications → Configuration des suivis par courriels), ou rattachement impossible.
  Le client reçoit toujours son PDF.
- Aucune migration de base.
