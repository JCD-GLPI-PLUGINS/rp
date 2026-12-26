<?php
/**
 * Preuves de signature et signature à distance du plugin rp.
 *
 * Deux services, un seul fichier :
 *
 *  1. LE DOSSIER DE PREUVE. À chaque signature d'un client, le plugin garde qui a signé, quand, depuis quel
 *     appareil, l'image de la signature, l'empreinte SHA-256 du PDF produit et un journal des étapes. Le journal
 *     est chaîné : chaque ligne porte l'empreinte de la précédente, une retouche se voit. Chaque signature est
 *     aussi écrite dans l'historique natif de GLPI (ticket, et bon de livraison pour Gestion).
 *
 *  2. LA SIGNATURE À DISTANCE. Le technicien envoie un lien personnel au client. Celui-ci confirme son adresse
 *     par un code à 6 chiffres, lit le ou les documents, saisit son nom et approuve. Le plugin REJOUE alors
 *     l'envoi du technicien, à l'identique, avec ce nom pour signature : le document est produit par le même
 *     traitement qu'une signature sur place (mise en page, mails, rangement).
 *
 * Rien ici ne doit pouvoir empêcher une signature : tout appel venu des traitements est enveloppé, une preuve
 * qui échoue s'écrit au journal du plugin et le document part quand même.
 *
 * Copie propre à ce plugin : la même classe existe, au nom près, dans l'autre plugin de signature — chacun
 * tourne sans l'autre. Une demande à distance qui porte un rapport ET des bons appartient à Gestion, qui sait
 * déjà orchestrer les deux.
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginRpProof extends CommonDBTM {

   static $rightname = 'plugin_rp_liste';

   const PLUGIN     = 'rp';
   /** Préfixe des références : distingue d'un coup d'œil un rapport d'un bon. */
   const REF_PREFIX = 'RP';

   /** Le document signé : sa classe GLPI et le genre de preuve qu'il porte. */
   const ITEM_CLASS = 'PluginRpCriDetail';
   const ITEM_KIND  = 'report';

   const T_PROOF   = 'glpi_plugin_rp_proofs';
   const T_EVENT   = 'glpi_plugin_rp_proofevents';
   const T_REQUEST = 'glpi_plugin_rp_signrequests';

   /** Durée de vie d'un lien de signature, en jours, tant qu'elle n'est pas réglée. */
   const LINK_DAYS = 7;
   /** Relances automatiques tant qu'elles ne sont pas réglées : leur nombre, et l'intervalle en jours. */
   const REMIND_COUNT = 2;
   const REMIND_EVERY = 2;
   /** Conservation des preuves (années). */
   const KEEP_YEARS = 10;
   /** Validité d'un code de vérification (minutes) et essais permis par code. */
   const CODE_MINUTES = 10;
   const CODE_TRIES   = 5;
   /** Codes envoyés au plus pour une demande. */
   const CODE_SENDS   = 8;

   /** Droit du profil : suivre les demandes (READ) ; en envoyer, relancer, annuler (CREATE). */
   const REMOTE_RIGHT = 'plugin_rp_esign';
   /** Réglages COMMUNS aux deux plugins de signature (glpi_configs) : réglés dans l'un, ils valent pour l'autre. */
   const CFG = 'plugin:esign';
   /** Commentaire des modèles de notification créés ici : sert à les retrouver. */
   const TPL_COMMENT = 'Created by the plugin esign';
   /** Version de la liste des modèles de mail : 1 = demande et code, 2 = plus la copie au client et l'avis au technicien. */
   const TPL_INIT = 2;
   /** Domaines exclus des propositions de « Mail client » à la première mise en service : aucun (à remplir). */
   const MAIL_EXCLUDE_START = '';
   /** Enveloppe d'un envoi groupé : un mail et un code pour plusieurs documents (lignes rattachées par group_id). */
   const GROUP_KIND = 'group';
   /** Envois en masse en cours de préparation, en session : clé => documents, résultats. */
   const SESSION_JOBS = 'plugin_rp_esign_jobs';
   /** Droits dont celui-ci hérite à sa création : qui fait déjà signer ces documents garde la signature à distance. */
   const RIGHT_SOURCES = ['plugin_rp_rapport_tech', 'plugin_rp_rapport_hotline'];
   /** Qui supprime déjà des rapports peut supprimer une demande close (annulée, expirée, refusée). */
   const PURGE_SOURCES = ['plugin_rp_liste'];

   /** Preuves créées pendant cette requête : leur empreinte est relue en fin de requête. */
   private static $created = [];
   private static $shutdown_set = false;
   /** Preuves par document pour la colonne « Preuve » des listes, lues par tranches de fiches. */
   private static $cells = null;
   /** Tranches déjà lues (numéro de tranche => vrai). */
   private static $cell_slices = [];
   /** Nombre de fiches par tranche : une page de liste en demande une ou deux. */
   const CELL_SLICE = 200;
   /** Écart (secondes) entre l'horloge de la base et le temps universel, mesuré une fois par requête. */
   private static $clock = null;
   /** Dernier lien généré : montré au technicien quand ce GLPI n'envoie pas d'e-mails. */
   private static $last_url = '';
   /** Code montré sur la page quand ce GLPI n'envoie pas d'e-mails (instance d'essai). */
   private static $shown_code = '';

   static function getTypeName($nb = 0) {
      return _n('Preuve de signature', 'Preuves de signature', $nb, 'rp');
   }

   public static function getNameField() {
      return 'reference';
   }

   static function getIcon() {
      return 'ti ti-shield-check';
   }

   // ======================================================================
   //  Schéma
   // ======================================================================

   static function installSchema(): void {
      global $DB;

      $cs   = DBConnection::getDefaultCharset();
      $co   = DBConnection::getDefaultCollation();
      $ks   = DBConnection::getDefaultPrimaryKeySignOption();
      $tail = ") ENGINE=InnoDB DEFAULT CHARSET={$cs} COLLATE={$co} ROW_FORMAT=DYNAMIC";

      if (!$DB->tableExists(self::T_PROOF)) {
         $DB->doQuery("CREATE TABLE `" . self::T_PROOF . "` (
            `id` int {$ks} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$ks} NOT NULL DEFAULT '0',
            `tickets_id` int {$ks} NOT NULL DEFAULT '0',
            `kind` varchar(20) NOT NULL DEFAULT '',
            `items_id` int {$ks} NOT NULL DEFAULT '0',
            `documents_id` int {$ks} NOT NULL DEFAULT '0',
            `document_name` varchar(255) DEFAULT NULL,
            `reference` varchar(40) DEFAULT NULL,
            `status` tinyint NOT NULL DEFAULT '0',
            `mode` varchar(20) NOT NULL DEFAULT 'onsite',
            `signer_name` varchar(255) DEFAULT NULL,
            `signer_email` varchar(255) DEFAULT NULL,
            `users_id` int {$ks} NOT NULL DEFAULT '0',
            `signed_at` timestamp NULL DEFAULT NULL,
            `ip` varchar(64) DEFAULT NULL,
            `user_agent` varchar(255) DEFAULT NULL,
            `sha256_original` char(64) DEFAULT NULL,
            `sha256_signed` char(64) DEFAULT NULL,
            `sha256_signature` char(64) DEFAULT NULL,
            `seal` char(64) DEFAULT NULL,
            `signature_png` mediumtext,
            `copy_sent` tinyint NOT NULL DEFAULT '0',
            `signrequests_id` int {$ks} NOT NULL DEFAULT '0',
            `request_label` varchar(60) DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_purge` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `tickets_id` (`tickets_id`),
            KEY `entities_id` (`entities_id`),
            KEY `reference` (`reference`),
            KEY `item` (`kind`, `items_id`),
            KEY `date_purge` (`date_purge`)
         {$tail}") or die($DB->error());
      }

      if (!$DB->tableExists(self::T_EVENT)) {
         $DB->doQuery("CREATE TABLE `" . self::T_EVENT . "` (
            `id` int {$ks} NOT NULL AUTO_INCREMENT,
            `proofs_id` int {$ks} NOT NULL DEFAULT '0',
            `signrequests_id` int {$ks} NOT NULL DEFAULT '0',
            `date_event` timestamp NULL DEFAULT NULL,
            `step` varchar(60) NOT NULL DEFAULT '',
            `detail` varchar(255) DEFAULT NULL,
            `prev_hash` char(64) DEFAULT NULL,
            `hash` char(64) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `proofs_id` (`proofs_id`),
            KEY `signrequests_id` (`signrequests_id`)
         {$tail}") or die($DB->error());
      }

      if (!$DB->tableExists(self::T_REQUEST)) {
         $DB->doQuery("CREATE TABLE `" . self::T_REQUEST . "` (
            `id` int {$ks} NOT NULL AUTO_INCREMENT,
            `group_id` int {$ks} NOT NULL DEFAULT '0',
            `tickets_id` int {$ks} NOT NULL DEFAULT '0',
            `entities_id` int {$ks} NOT NULL DEFAULT '0',
            `users_id` int {$ks} NOT NULL DEFAULT '0',
            `profiles_id` int {$ks} NOT NULL DEFAULT '0',
            `kind` varchar(20) NOT NULL DEFAULT '',
            `target` varchar(60) NOT NULL DEFAULT '',
            `payload` longtext,
            `docs` text,
            `result` text,
            `signer_name` varchar(255) DEFAULT NULL,
            `signer_email` varchar(255) DEFAULT NULL,
            `token_hash` char(64) DEFAULT NULL,
            `code_hash` char(64) DEFAULT NULL,
            `code_expire` timestamp NULL DEFAULT NULL,
            `code_tries` tinyint NOT NULL DEFAULT '0',
            `code_sent` tinyint NOT NULL DEFAULT '0',
            `access_hash` char(64) DEFAULT NULL,
            `status` varchar(20) NOT NULL DEFAULT 'pending',
            `sign_uid` varchar(100) DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_expire` timestamp NULL DEFAULT NULL,
            `date_opened` timestamp NULL DEFAULT NULL,
            `date_signed` timestamp NULL DEFAULT NULL,
            `date_reminder` timestamp NULL DEFAULT NULL,
            `reminders` tinyint NOT NULL DEFAULT '0',
            `refuse_reason` varchar(255) DEFAULT NULL,
            `ip` varchar(64) DEFAULT NULL,
            `user_agent` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `token_hash` (`token_hash`),
            KEY `tickets_id` (`tickets_id`),
            KEY `status` (`status`),
            KEY `group_id` (`group_id`)
         {$tail}") or die($DB->error());
      }

      // Envoi groupé (18/11/2026) : la ligne d'un document désigne son enveloppe.
      if ($DB->tableExists(self::T_REQUEST) && !$DB->fieldExists(self::T_REQUEST, 'group_id', false)) {
         $DB->doQuery("ALTER TABLE `" . self::T_REQUEST . "` ADD `group_id` int {$ks} NOT NULL DEFAULT '0' AFTER `id`, ADD KEY `group_id` (`group_id`)");
      }

      // Index des listes et des recherches : posés ici, et une fois sur une installation déjà en service.
      self::ensureIndexes();

      // Relances, expiration des liens et purge des preuves échues : une fois par heure.
      CronTask::register(self::class, 'esign', HOUR_TIMESTAMP, [
         'comment' => 'Signature à distance : relances, expiration, conservation des preuves',
         'mode'    => CronTask::MODE_EXTERNAL,
      ]);
      // Droit du profil et modèles de mail : posés aussi par l'installation (et par la mise à jour forcée).
      self::ensureSetup();
      // Un modèle encore dans un texte livré avant reçoit le texte actuel ; un modèle modifié est gardé.
      self::upgradeTemplates();
   }

   static function uninstallSchema(): void {
      global $DB;
      foreach ([self::T_EVENT, self::T_REQUEST, self::T_PROOF] as $t) {
         $DB->doQuery("DROP TABLE IF EXISTS `{$t}`");
      }
   }

   /**
    * Index attendus, par table : nom => colonnes (« (191) » limite la longueur d'un texte long).
    *
    * Choisis d'après les requêtes réellement faites : listes natives (tri par date, filtre par entité, par état,
    * par technicien), compteurs, colonne « Preuve », recherche d'un document par son nom ou son fichier.
    */
   private static function wantedIndexes(): array {
      $out = [
         self::T_PROOF   => [
            'documents_id'    => ['documents_id'],
            'signrequests_id' => ['signrequests_id'],
            'status_date'     => ['status', 'date_creation'],
         ],
         self::T_REQUEST => [
            'entities_status' => ['entities_id', 'status'],
            'date_creation'   => ['date_creation'],
            'users_id'        => ['users_id'],
            'sign_uid'        => ['sign_uid'],
         ],
      ];
      $out['glpi_plugin_rp_cridetails'] = [
         'id_ticket_type' => ['id_ticket', 'type'],
         'id_documents'   => ['id_documents'],
         'date'           => ['date'],
      ];
      return $out;
   }

   /**
    * Pose les index manquants : listes et recherches restent rapides quand les documents se comptent par
    * dizaines de milliers.
    *
    * Un index déjà présent (sous ce nom, ou commençant par les mêmes colonnes) n'est pas refait ; une colonne
    * absente d'une base plus ancienne est ignorée ; un échec est noté au journal et ne bloque rien.
    *
    * @return int nombre d'index ajoutés
    */
   static function ensureIndexes(): int {
      global $DB;
      $added = 0;
      foreach (self::wantedIndexes() as $table => $keys) {
         try {
            if (!$DB->tableExists($table)) {
               continue;
            }
            $have = [];
            $res  = $DB->doQuery("SHOW INDEX FROM `{$table}`");
            while ($res && ($row = $res->fetch_assoc())) {
               $have[(string)$row['Key_name']][(int)$row['Seq_in_index']] = (string)$row['Column_name'];
            }
            $starts = [];
            foreach ($have as $cols) {
               ksort($cols);
               $starts[] = implode(',', $cols) . ',';
            }
            foreach ($keys as $name => $cols) {
               $plain = array_map(static fn(string $c): string => (string)preg_replace('/\(\d+\)$/', '', $c), $cols);
               if (isset($have[$name])) {
                  continue;
               }
               $want = implode(',', $plain) . ',';
               foreach ($starts as $s) {
                  if (strpos($s, $want) === 0) {
                     continue 2;
                  }
               }
               foreach ($plain as $c) {
                  if (!$DB->fieldExists($table, $c)) {
                     continue 2;
                  }
               }
               $list = implode(', ', array_map(
                  static fn(string $c): string => (string)preg_replace('/^(\w+)(\(\d+\))?$/', '`$1`$2', $c),
                  $cols
               ));
               try {
                  if ($DB->doQuery("ALTER TABLE `{$table}` ADD KEY `{$name}` ({$list})")) {
                     $added++;
                  }
               } catch (\Throwable $e) {
                  self::log('index ' . $table . '.' . $name . ' : ' . $e->getMessage());
               }
            }
         } catch (\Throwable $e) {
            self::log('index ' . $table . ' : ' . $e->getMessage());
         }
      }
      return $added;
   }

   /** Les tables existent-elles ? Avant « Mettre à jour », le plugin doit continuer de signer comme avant. */
   static function ready(): bool {
      static $ok = null;
      if ($ok === null) {
         global $DB;
         try {
            $ok = $DB->tableExists(self::T_PROOF) && $DB->tableExists(self::T_REQUEST);
         } catch (\Throwable $e) {
            $ok = false;
         }
         if ($ok) {
            self::ensureSetup();
         }
      }
      return $ok;
   }

   /** L'envoi groupé est-il possible ? (colonne posée par la mise à jour du plugin) */
   static function groupsReady(): bool {
      static $ok = null;
      if ($ok === null) {
         global $DB;
         try {
            $ok = self::ready() && $DB->fieldExists(self::T_REQUEST, 'group_id', false);
         } catch (\Throwable $e) {
            $ok = false;
         }
      }
      return $ok;
   }

   /** Envoi en masse possible pour ce profil : réglage, droit « Envoyer », mise à jour faite. */
   static function canMassRemote(): bool {
      return self::ready() && self::remoteSwitch() && self::canRemote() && self::groupsReady();
   }

   /**
    * Date et heure courantes, À L'HORLOGE DE LA BASE.
    *
    * La page du client et la tâche automatique tournent sans session : PHP n'y a pas forcément le fuseau des
    * techniciens. Un journal dont les lignes changeraient d'heure selon qui les écrit ne prouverait rien :
    * toutes les dates de ce fichier passent donc par ici, et se comparent entre elles comme des textes.
    *
    * @param int $shift décalage en secondes (échéance d'un code, d'un lien…)
    */
   static function now(int $shift = 0): string {
      if (self::$clock === null) {
         self::$clock = 0;
         try {
            global $DB;
            $row = $DB->doQuery('SELECT NOW() AS n')->fetch_assoc();
            $db  = strtotime((string)($row['n'] ?? '') . ' UTC');
            if ($db !== false) {
               self::$clock = (int)(round(($db - time()) / 900) * 900);
            }
         } catch (\Throwable $e) {
            self::$clock = (int)date('Z');
         }
      }
      return gmdate('Y-m-d H:i:s', time() + self::$clock + $shift);
   }

   private static function log(string $msg): void {
      try {
         Toolbox::logInFile('plugin-rp-esign', $msg . "\n");
      } catch (\Throwable $e) {
         // un journal illisible ne doit rien bloquer
      }
   }

   // ======================================================================
   //  Droit du profil, réglages et modèles de mail
   // ======================================================================

   /**
    * Posés une fois : le droit « Signature à distance » et les modèles de mail.
    *
    * Faits à la première utilisation ET par l'installation : la mise à jour ne change pas de numéro de version.
    * Tout passe par les fonctions de GLPI (droits des profils, modèles de notification, glpi_configs).
    */
   static function ensureSetup(): void {
      static $done = false;
      if ($done) {
         return;
      }
      $done = true;
      // GLPI date ses écritures avec l'horloge de la session : sans session (page du client, tâche automatique),
      // celle de la base est posée le temps de ces créations.
      $clock_set = empty($_SESSION['glpi_currenttime']);
      try {
         global $DB;
         $cfg = Config::getConfigurationValues(self::CFG);
         if (!empty($cfg['rights_rp']) && (int)($cfg['tpl_init'] ?? 0) >= self::TPL_INIT && array_key_exists('mail_exclude', $cfg)
             && !empty($cfg['purge_rp']) && !empty($cfg['index_rp']) && !empty($cfg['update_rp'])
             && array_key_exists('enabled_rp', $cfg)) {
            return;
         }
         if ($clock_set) {
            $_SESSION['glpi_currenttime'] = self::now();
         }
         if (empty($cfg['rights_rp'])) {
            if (countElementsInTable('glpi_profilerights', ['name' => self::REMOTE_RIGHT]) === 0) {
               ProfileRight::addProfileRights([self::REMOTE_RIGHT]);
            }
            $ids = [];
            foreach ($DB->request(['SELECT' => ['profiles_id', 'rights'], 'FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::RIGHT_SOURCES]]) as $row) {
               if (((int)$row['rights'] & CREATE) === CREATE) {
                  $ids[(int)$row['profiles_id']] = true;
               }
            }
            if ($ids !== []) {
               $DB->update('glpi_profilerights', ['rights' => READ | CREATE | UPDATE], ['name' => self::REMOTE_RIGHT, 'profiles_id' => array_keys($ids), 'rights' => 0]);
            }
            Config::setConfigurationValues(self::CFG, ['rights_rp' => 1]);
         }
         if ((int)($cfg['tpl_init'] ?? 0) < self::TPL_INIT) {
            self::ensureTemplates($cfg);
         }
         // Règle d'exclusion de départ : vide, à remplir dans les réglages. Un réglage déjà enregistré est gardé.
         if (!array_key_exists('mail_exclude', $cfg)) {
            Config::setConfigurationValues(self::CFG, ['mail_exclude' => self::MAIL_EXCLUDE_START]);
         }
         // « Supprimer » (demandes closes) : donné une fois aux profils qui suppriment déjà ces documents et qui
         // suivent ou envoient des demandes. Il se décoche ensuite dans le profil, comme les autres.
         if (empty($cfg['purge_rp'])) {
            Config::setConfigurationValues(self::CFG, ['purge_rp' => 1]);
            $ids = [];
            foreach ($DB->request(['SELECT' => ['profiles_id', 'rights'], 'FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::PURGE_SOURCES]]) as $row) {
               if (((int)$row['rights'] & PURGE) === PURGE) {
                  $ids[(int)$row['profiles_id']] = true;
               }
            }
            if ($ids !== []) {
               foreach ($DB->request(['SELECT' => ['id', 'rights'], 'FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::REMOTE_RIGHT, 'profiles_id' => array_keys($ids)]]) as $row) {
                  $have = (int)$row['rights'];
                  if ($have !== 0 && ($have & PURGE) === 0) {
                     $DB->update('glpi_profilerights', ['rights' => $have | PURGE], ['id' => (int)$row['id']]);
                  }
               }
            }
         }
         // Index des tables : posés une fois sur une installation déjà en service (l'installation les pose aussi).
         if (empty($cfg['index_rp'])) {
            Config::setConfigurationValues(self::CFG, ['index_rp' => 1]);
            self::ensureIndexes();
         }
         // Module « Signature à distance » propre à ce plugin : il reprend l'interrupteur commun d'avant, partagé
         // avec l'autre plugin de signature. Coupé, plus aucune demande ne reste en attente (liens des clients coupés).
         if (!array_key_exists('enabled_rp', $cfg)) {
            $on = (string)($cfg['enabled'] ?? '1') !== '0';
            Config::setConfigurationValues(self::CFG, ['enabled_rp' => $on ? 1 : 0]);
            self::$switch = null;
            if (!$on) {
               self::cancelAllPending();
            }
         }
         // « Mettre à jour » (actions massives Relancer et Annuler de la liste des demandes) : donné une fois aux
         // profils qui suivent ET envoient des demandes ; ils faisaient ces gestes jusqu'ici avec « Envoyer ».
         if (empty($cfg['update_rp'])) {
            Config::setConfigurationValues(self::CFG, ['update_rp' => 1]);
            foreach ($DB->request(['SELECT' => ['id', 'rights'], 'FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::REMOTE_RIGHT]]) as $row) {
               $have = (int)$row['rights'];
               if (($have & (READ | CREATE)) === (READ | CREATE) && ($have & UPDATE) === 0) {
                  $DB->update('glpi_profilerights', ['rights' => $have | UPDATE], ['id' => (int)$row['id']]);
               }
            }
         }
      } catch (\Throwable $e) {
         self::log('ensureSetup : ' . $e->getMessage());
      } finally {
         if ($clock_set && isset($_SESSION['glpi_currenttime'])) {
            unset($_SESSION['glpi_currenttime']);
         }
      }
   }

   /** Droit « Signature à distance » du profil actif, lu dans la base : valable sans se reconnecter. */
   private static function remoteRights(): int {
      static $cache = [];
      $pid = (int)($_SESSION['glpiactiveprofile']['id'] ?? 0);
      if ($pid <= 0 || !self::ready()) {
         return 0;
      }
      if (!isset($cache[$pid])) {
         $cache[$pid] = 0;
         try {
            global $DB;
            $row = $DB->request(['SELECT' => ['rights'], 'FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $pid, 'name' => self::REMOTE_RIGHT], 'LIMIT' => 1])->current();
            $cache[$pid] = (int)($row['rights'] ?? 0);
         } catch (\Throwable $e) {
            self::log('remoteRights : ' . $e->getMessage());
         }
      }
      return $cache[$pid];
   }

   /*
    * Droit « Signature à distance » du profil, une case par geste, et rien quand le module est coupé :
    *   Lecture        : la liste des demandes, sa carte d'accueil, son entrée de menu, ses compteurs ;
    *   Créer          : envoyer, relancer, annuler depuis le ticket, et l'envoi groupé ;
    *   Mettre à jour  : les actions massives « Relancer » et « Annuler » de la liste (avec Lecture) ;
    *   Purger         : la suppression définitive dans la liste (avec Lecture).
    */

   /** Envoyer, relancer, annuler une demande depuis le ticket (et l'envoi groupé) : case « Créer ». */
   static function canRemote(): bool {
      return self::remoteSwitch() && (self::remoteRights() & CREATE) === CREATE;
   }

   /** Suivre les demandes (liste, carte d'accueil, menu, compteurs) : case « Lecture ». */
   static function canFollow(): bool {
      return self::remoteSwitch() && (self::remoteRights() & READ) === READ;
   }

   /** Relancer et annuler en masse depuis la liste : cases « Lecture » et « Mettre à jour ». */
   static function canMassUpdate(): bool {
      return self::canFollow() && (self::remoteRights() & UPDATE) === UPDATE;
   }

   /** Supprimer définitivement depuis la liste : cases « Lecture » et « Purger ». */
   static function canPurgeRequests(): bool {
      return self::canFollow() && (self::remoteRights() & PURGE) === PURGE;
   }

   /** Sans le droit du profil, la demande est refusée : le message est posé pour le technicien. */
   private static function denyRemote(): bool {
      if (!self::remoteSwitch()) {
         Session::addMessageAfterRedirect('La signature à distance est désactivée dans les réglages du plugin.', true, ERROR);
         return true;
      }
      if (self::canRemote()) {
         return false;
      }
      Session::addMessageAfterRedirect("Signature à distance : votre profil ne permet pas d'envoyer une demande.", true, ERROR);
      return true;
   }

   /**
    * Seuls le rapport d'intervention et le rapport hotline se signent à distance : la fiche de prise en charge
    * se signe au dépôt du matériel, le client est là. Une seule demande à la fois par ticket. En cas de refus,
    * le message est posé pour le technicien.
    */
   static function remoteAllowed(string $form, int $tickets_id = 0): bool {
      if (!in_array($form, ['FormRapport', 'FormRapportHotline'], true)) {
         Session::addMessageAfterRedirect("Signature à distance : seuls le rapport d'intervention et le rapport hotline se signent à distance.", true, ERROR);
         return false;
      }
      return !self::denyRemote() && !self::refusePending($tickets_id);
   }

   /** Un réglage commun (glpi_configs, contexte « plugin:esign »). */
   static function cfg(string $name) {
      try {
         $cfg = Config::getConfigurationValues(self::CFG, [$name]);
         return $cfg[$name] ?? null;
      } catch (\Throwable $e) {
         return null;
      }
   }

   /**
    * Les modèles de mail tels qu'ils sont créés : la demande de signature (et ses relances), le code, la copie des
    * documents signés, l'avis au technicien. « previous » : empreintes des textes livrés avant.
    */
   private static function defaultTemplates(): array {
      $request = PluginRpMailtemplate::p('Bonjour,')
         . PluginRpMailtemplate::p('##signature.technicien## vous invite à lire et signer :')
         . PluginRpMailtemplate::strong('##signature.documents##')
         . PluginRpMailtemplate::button('Lire et signer', '##signature.lien##')
         . PluginRpMailtemplate::small('Lien personnel, valable jusqu\'au ##signature.validite##. Un code vous sera envoyé à cette adresse pour confirmer que c\'est bien vous.');
      $code = PluginRpMailtemplate::frame('Votre code de signature',
         PluginRpMailtemplate::p('Voici le code à saisir pour signer :')
         . PluginRpMailtemplate::strong('##signature.documents##')
         . PluginRpMailtemplate::code('##signature.code##')
         . PluginRpMailtemplate::small('Code valable ##signature.duree## minutes. Si vous n\'avez rien demandé, ignorez ce message.'),
         'Ticket ##ticket.id##.');
      $copy = PluginRpMailtemplate::frame('Vos documents signés',
         PluginRpMailtemplate::p('Bonjour,')
         . PluginRpMailtemplate::p('Voici les documents que vous avez signés, en pièces jointes :')
         . PluginRpMailtemplate::block('##signature.liste##')
         . PluginRpMailtemplate::p('Nous restons à votre disposition.')
         . PluginRpMailtemplate::p('Cordialement,'));
      // Le bouton disparaît quand l'avis porte sur plusieurs tickets.
      $notice = PluginRpMailtemplate::frame('##signature.titre##',
         PluginRpMailtemplate::block('##signature.message##')
         . '##IFticket.url##' . PluginRpMailtemplate::button('Ouvrir le ticket', '##ticket.url##') . '##ENDIFticket.url##');
      return [
         'tpl_request' => [
            'name'     => 'Signature à distance : demande de signature',
            'subject'  => '##IFsignature.rappel##Rappel : ##ENDIFsignature.rappel##Document à signer, ticket ##ticket.id##',
            'html'     => PluginRpMailtemplate::frame('Document à signer', $request, 'Ticket ##ticket.id##. ' . PluginRpMailtemplate::linkFoot('##signature.lien##')),
            'text'     => PluginRpMailtemplate::text(PluginRpMailtemplate::frame('Document à signer', $request, 'Ticket ##ticket.id##.')),
            'previous' => ['d6ee24db91b65869a6025096b7779bcaabe1b5be'],
         ],
         'tpl_code' => [
            'name'     => 'Signature à distance : code de validation',
            'subject'  => 'Votre code de vérification : ##signature.code##',
            'html'     => $code,
            'text'     => PluginRpMailtemplate::text($code),
            'previous' => ['6da8ffa7931c056eb07719fd6df432bd8837711c'],
         ],
         'tpl_copy' => [
            'name'     => 'Signature à distance : copie des documents signés',
            'subject'  => 'Vos documents signés',
            'html'     => $copy,
            'text'     => PluginRpMailtemplate::text($copy),
            'previous' => [],
         ],
         'tpl_notice' => [
            'name'     => 'Signature à distance : avis au technicien',
            'subject'  => '##signature.sujet##',
            'html'     => $notice,
            'text'     => PluginRpMailtemplate::text($notice),
            'previous' => [],
         ],
      ];
   }

   /**
    * Modèles de mail de la signature à distance, pour la carte « Modèles de mails » des réglages. Communs aux plugins
    * RP et Gestion.
    *
    * @return array<string,array> clé (préfixe « esign_ ») => modèle, voir PluginRpMailtemplate
    */
   public static function mailDefs(): array {
      $defs = [];
      foreach (self::defaultTemplates() as $key => $d) {
         $defs['esign_' . $key] = $d + ['id' => self::templateIds($key)[0] ?? 0, 'label' => $d['name']];
      }
      return $defs;
   }

   /**
    * Numéros du modèle dans GLPI, celui des réglages en premier. Reconnu par son commentaire et son nom, ou par le
    * réglage s'il a été renommé. Un modèle étranger au plugin n'est jamais rendu.
    */
   private static function templateIds(string $key): array {
      global $DB;
      $names = array_map(static fn($d) => $d['name'], self::defaultTemplates());
      $used  = (int)self::cfg($key);
      $ids   = [];
      foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_notificationtemplates', 'WHERE' => ['comment' => self::TPL_COMMENT], 'ORDER' => 'id ASC']) as $t) {
         $id = (int)$t['id'];
         if ((string)$t['name'] === $names[$key] || ($id === $used && !in_array((string)$t['name'], $names, true))) {
            $ids[] = $id;
         }
      }
      usort($ids, static fn($a, $b) => ($b === $used) <=> ($a === $used));
      return $ids;
   }

   /** Mise à jour du plugin : chaque exemplaire encore dans un texte livré avant reçoit le texte actuel, sur place. */
   private static function upgradeTemplates(): void {
      try {
         foreach (self::defaultTemplates() as $key => $d) {
            PluginRpMailtemplate::upgrade(array_map(static fn($id) => ['id' => $id] + $d, self::templateIds($key)));
         }
      } catch (\Throwable $e) {
         self::log('upgradeTemplates : ' . $e->getMessage());
      }
   }

   /**
    * Crée les modèles de notification de GLPI (une fois pour les deux plugins) et les retient dans les réglages. Ils se
    * modifient ensuite dans Configuration › Notifications › Modèles de notifications. Un réglage déjà écrit est gardé.
    */
   private static function ensureTemplates(array $cfg): void {
      $set = ['tpl_init' => self::TPL_INIT];
      foreach (self::defaultTemplates() as $key => $d) {
         if (array_key_exists($key, $cfg)) {
            continue;
         }
         $id = self::templateIds($key)[0] ?? PluginRpMailtemplate::create($d['name'], 'Ticket', self::TPL_COMMENT, $d);
         if ($id > 0) {
            $set[$key] = $id;
         }
      }
      Config::setConfigurationValues(self::CFG, $set);
   }

   /**
    * Sujet, corps HTML et corps texte d'un mail, d'après le modèle de notification choisi dans les réglages —
    * ou celui d'origine si aucun n'est choisi. Les balises sont remplacées par le moteur de modèles de GLPI.
    *
    * @param string $key  tpl_request | tpl_code | tpl_copy | tpl_notice
    * @param array  $tags balise (sans ##) => valeur
    * @param array  $blocks balise (sans ##) => HTML déjà préparé (liste, tableau), mis tel quel dans le mail
    * @return array{0:string,1:string,2:string}
    */
   private static function templateMail(string $key, array $tags, array $blocks = []): array {
      $d = self::defaultTemplates()[$key];
      [$subject, $html, $text] = [$d['subject'], $d['html'], $d['text']];
      try {
         global $DB;
         $id = (int)self::cfg($key);
         if ($id > 0) {
            $row = null;
            foreach ($DB->request(['FROM' => 'glpi_notificationtemplatetranslations', 'WHERE' => ['notificationtemplates_id' => $id], 'ORDER' => 'id ASC']) as $tr) {
               if ($row === null || (string)$tr['language'] === '') {
                  $row = $tr;
               }
            }
            if ($row && trim((string)$row['subject']) !== '' && trim(PluginRpMailtemplate::text((string)$row['content_html']) . (string)$row['content_text']) !== '') {
               $subject = (string)$row['subject'];
               $h       = (string)$row['content_html'];
               if ($h !== '' && strpos($h, '<') === false && strpos($h, '&lt;') !== false) {
                  $h = html_entity_decode($h, ENT_QUOTES, 'UTF-8');
               }
               $text = trim((string)$row['content_text']) !== '' ? (string)$row['content_text'] : PluginRpMailtemplate::text($h);
               $html = $h !== '' ? $h : nl2br(htmlspecialchars($text, ENT_QUOTES));
            }
         }
      } catch (\Throwable $e) {
         self::log('templateMail : ' . $e->getMessage());
      }
      $plain = [];
      $safe  = [];
      foreach ($tags as $k => $v) {
         $plain['##' . $k . '##'] = (string)$v;
         $safe['##' . $k . '##']  = htmlspecialchars((string)$v, ENT_QUOTES);
      }
      foreach ($blocks as $k => $v) {
         $plain['##' . $k . '##'] = PluginRpMailtemplate::text((string)$v);
         $safe['##' . $k . '##']  = (string)$v;
      }
      return [
         trim((string)NotificationTemplate::process($subject, $plain)),
         (string)NotificationTemplate::process($html, $safe, true),
         (string)NotificationTemplate::process($text, $plain),
      ];
   }

   /**
    * Réglages de la signature à distance, à poser dans la page de configuration du plugin : les deux modèles
    * de mail. Sélecteurs natifs de GLPI ; valeurs communes aux deux plugins de signature.
    *
    * @param string $layout « table » (lignes d'un tableau) ou « grid » (colonnes de la grille Bootstrap)
    */
   static function showConfig(string $layout = 'table'): void {
      if (!self::ready()) {
         return;
      }
      $fields = [
         'tpl_request' => [$layout === 'grid' ? 'Signature à distance : mail de demande de signature' : 'Mail de demande de signature',
            'Modèle de notification du mail qui porte le lien (et des relances). Balises : ##signature.lien##, ##signature.documents##, ##signature.technicien##, ##signature.destinataire##, ##signature.validite##, ##signature.rappel##, ##ticket.id##, ##ticket.title##. Réglage commun aux plugins RP et Gestion.'],
         'tpl_code'    => [$layout === 'grid' ? 'Signature à distance : mail du code de validation' : 'Mail du code de validation',
            'Modèle de notification du mail qui porte le code à 6 chiffres. Balises : ##signature.code##, ##signature.duree##, ##signature.documents##, ##ticket.id##, ##ticket.title##. Réglage commun aux plugins RP et Gestion.'],
      ];
      $tip   = static fn(string $help): string => " <i class='fa-solid fa-circle-info text-secondary ms-1' data-bs-toggle='tooltip' data-bs-placement='top' title=\"" . htmlspecialchars($help, ENT_QUOTES) . "\"></i>";
      $open  = static fn(string $label, string $help): string => $layout === 'grid'
         ? "<div class='col-md-6'><label class='form-label mb-1'>" . $label . $tip($help) . '</label>'
         : "<tr class='tab_bg_1'><td>" . $label . $tip($help) . '</td><td>';
      $close = $layout === 'grid' ? '</div>' : '</td></tr>';


      $pre = $layout === 'grid' ? 'Signature à distance : ' : '';
      echo $open($pre . ($pre === '' ? 'Validité du lien (jours)' : 'validité du lien (jours)'),
         'Passé ce délai, le lien ne fonctionne plus et la demande est marquée Expirée. Réglage commun aux plugins RP et Gestion.');
      Dropdown::showNumber('esign_link_days', ['value' => self::linkDays(), 'min' => 1, 'max' => 90]);
      echo $close;
      echo $open($pre . ($pre === '' ? 'Nombre de relances automatiques' : 'nombre de relances automatiques'),
         "Le client est relancé par e-mail tant qu'il n'a ni signé ni refusé et que le lien est valable. 0 : aucune relance. Réglage commun aux plugins RP et Gestion.");
      Dropdown::showNumber('esign_remind_count', ['value' => self::remindCount(), 'min' => 0, 'max' => 10]);
      echo $close;
      echo $open($pre . ($pre === '' ? 'Relance tous les (jours)' : 'relance tous les (jours)'),
         'Jours entre deux relances ; la première part après ce même délai. Réglage commun aux plugins RP et Gestion.');
      Dropdown::showNumber('esign_remind_every', ['value' => self::remindEvery(), 'min' => 1, 'max' => 30]);
      echo $close;

      echo $open($layout === 'grid' ? 'Mail client : domaines à ne pas proposer' : 'Mail client : domaines à ne pas proposer',
         "Les adresses de ces domaines (vos adresses internes) ne sont jamais proposées dans « Mail client » des fenêtres de signature et d'envoi. Séparez les domaines par une virgule. Une adresse se saisit toujours librement. Réglage commun aux plugins RP et Gestion.");
      echo Html::input('esign_mail_exclude', ['value' => (string)self::cfg('mail_exclude'), 'class' => 'form-control', 'placeholder' => 'exemple.fr, autre-domaine.fr']);
      echo $close;

      foreach ($fields as $name => [$label, $help]) {
         echo $open($label, $help);
         Dropdown::show('NotificationTemplate', [
            'name'                => 'esign_' . $name,
            'value'               => (int)self::cfg($name),
            'display_emptychoice' => 1,
            'emptylabel'          => "Modèle d'origine du plugin",
            'entity_restrict'     => 0,
         ]);
         echo $close;
      }
   }

   /** Validité d'un lien de signature, en jours (réglage commun). */
   static function linkDays(): int {
      $v = (int)self::cfg('link_days');
      return ($v >= 1 && $v <= 90) ? $v : self::LINK_DAYS;
   }

   /** Nombre de relances automatiques (réglage commun ; 0 : aucune). */
   static function remindCount(): int {
      $v = self::cfg('remind_count');
      return ($v !== null && $v !== '' && (int)$v >= 0 && (int)$v <= 10) ? (int)$v : self::REMIND_COUNT;
   }

   /** Intervalle entre deux relances automatiques, en jours (réglage commun). */
   static function remindEvery(): int {
      $v = (int)self::cfg('remind_every');
      return ($v >= 1 && $v <= 30) ? $v : self::REMIND_EVERY;
   }

   /** Interrupteur du module, lu une fois par page. */
   private static ?bool $switch = null;

   /**
    * Le module « Signature à distance » de ce plugin est-il allumé ? Chaque plugin de signature a le sien
    * (« enabled_rp ») ; tant qu'il n'est pas écrit, l'ancien interrupteur commun fait foi. Oui par défaut.
    */
   static function remoteSwitch(): bool {
      if (self::$switch === null) {
         $v = self::cfg('enabled_' . self::PLUGIN);
         if ($v === null || $v === '') {
            $v = self::cfg('enabled');
         }
         self::$switch = (string)$v !== '0' && self::hostModuleOn();
      }
      return self::$switch;
   }

   /**
    * Le plugin hôte laisse-t-il tourner la signature à distance ? Gestion : son module « Bons de livraison » doit être
    * allumé (on y fait signer des bons). RP : toujours.
    */
   private static function hostModuleOn(): bool {
      return self::PLUGIN !== 'gestion' || !class_exists('PluginGestionHub') || PluginGestionHub::moduleOn('bl');
   }

   /**
    * Allume ou coupe le module. Coupé : les demandes en attente sont annulées (le lien du client ne fonctionne
    * plus). Renvoie le nombre de demandes annulées.
    */
   static function setRemoteSwitch(bool $on): int {
      $was = self::remoteSwitch();
      Config::setConfigurationValues(self::CFG, ['enabled_' . self::PLUGIN => $on ? 1 : 0]);
      self::$switch = $on;
      return ($was && !$on) ? self::cancelAllPending() : 0;
   }

   /** Demandes encore en attente du client, toutes entités (documents, sans les enveloppes des envois groupés). */
   static function pendingTotal(): int {
      if (!self::ready()) {
         return 0;
      }
      $n = 0;
      try {
         global $DB;
         foreach ($DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['status' => ['pending', 'opened', 'verified']]]) as $r) {
            if ((string)($r['kind'] ?? '') !== self::GROUP_KIND) {
               $n++;
            }
         }
      } catch (\Throwable $e) {
         self::log('pendingTotal : ' . $e->getMessage());
      }
      return $n;
   }

   /** Annule toutes les demandes en attente de ce plugin (module coupé). Renvoie leur nombre. */
   static function cancelAllPending(): int {
      if (!self::ready()) {
         return 0;
      }
      $n = self::pendingTotal();
      try {
         global $DB;
         $rows = iterator_to_array($DB->request(['SELECT' => ['id'], 'FROM' => self::T_REQUEST,
            'WHERE' => ['status' => ['pending', 'opened', 'verified']], 'ORDER' => 'id']), false);
         foreach ($rows as $r) {
            self::cancelRequest((int)$r['id']);
         }
         if ($n > 0) {
            self::log("Module coupé : $n demande(s) en attente annulée(s).");
         }
      } catch (\Throwable $e) {
         self::log('cancelAllPending : ' . $e->getMessage());
      }
      return $n;
   }

   /** Enregistre les réglages postés par la page de configuration du plugin. */
   static function saveConfig(array $post): void {
      try {
         $set = [];
         foreach (['link_days' => [1, 90], 'remind_count' => [0, 10], 'remind_every' => [1, 30]] as $name => [$min, $max]) {
            if (isset($post['esign_' . $name]) && is_numeric($post['esign_' . $name])) {
               $set[$name] = max($min, min($max, (int)$post['esign_' . $name]));
            }
         }
         if (isset($post['esign_mail_exclude'])) {
            $domains = [];
            foreach (preg_split('/[\s,;]+/', mb_strtolower((string)$post['esign_mail_exclude'])) ?: [] as $d) {
               $d = ltrim(trim($d), '@');
               if ($d !== '') {
                  $domains[$d] = true;
               }
            }
            $set['mail_exclude'] = implode(', ', array_keys($domains));
         }
         foreach (['tpl_request', 'tpl_code', 'tpl_copy', 'tpl_notice'] as $name) {
            if (isset($post['esign_' . $name])) {
               $set[$name] = max(0, (int)$post['esign_' . $name]);
            }
         }
         if ($set !== []) {
            Config::setConfigurationValues(self::CFG, $set);
         }
      } catch (\Throwable $e) {
         self::log('saveConfig : ' . $e->getMessage());
      }
   }

   // ======================================================================
   //  Suivi des demandes : compteurs et adresse de la liste native
   // ======================================================================

   /** Adresse de la liste « Signatures à distance », filtrée sur un ou plusieurs états (option de recherche 4). */
   static function requestsUrl(array $statuses = []): string {
      $url = PLUGIN_RP_WEBDIR . '/front/signrequest.php?reset=reset';
      foreach (array_values($statuses) as $i => $s) {
         $url .= '&criteria[' . $i . '][link]=' . ($i === 0 ? 'AND' : 'OR') . '&criteria[' . $i . '][field]=4'
               . '&criteria[' . $i . '][searchtype]=equals&criteria[' . $i . '][value]=' . rawurlencode((string)$s);
      }
      return $url;
   }

   /** Nombre de demandes par groupe d'états, dans les entités actives. */
   static function requestCounts(): array {
      $n = ['open' => 0, 'signed' => 0, 'refused' => 0, 'closed' => 0];
      try {
         global $DB;
         $map = ['pending' => 'open', 'opened' => 'open', 'verified' => 'open', 'signed' => 'signed', 'refused' => 'refused'];
         foreach ($DB->request([
            'SELECT'  => ['status', 'COUNT' => 'id AS n'],
            'FROM'    => self::T_REQUEST,
            'WHERE'   => getEntitiesRestrictCriteria(self::T_REQUEST) + (self::groupsReady() ? self::rowsWhere() : []),
            'GROUPBY' => 'status',
         ]) as $row) {
            $n[$map[(string)$row['status']] ?? 'closed'] += (int)$row['n'];
         }
      } catch (\Throwable $e) {
         self::log('requestCounts : ' . $e->getMessage());
      }
      return $n;
   }

   /** Vignette « en attente » pour la barre de compteurs de la liste des documents : elle ouvre le suivi. */
   static function statCard(): ?array {
      if (!self::ready() || !self::canFollow()) {
         return null;
      }
      $open = self::requestCounts()['open'];
      // Signature à distance coupée dans les réglages : la vignette ne reste que s'il y a encore des demandes à suivre.
      if (!self::remoteSwitch() && $open === 0) {
         return null;
      }
      return [
         'url'     => self::requestsUrl(['pending', 'opened', 'verified']),
         'label'   => 'Signatures à distance en attente',
         'count'   => $open,
         'color'   => 'orange',
         'icon'    => 'ti ti-send',
         'tooltip' => 'Demandes de signature à distance en attente de réponse du client',
      ];
   }

   /** Barre de compteurs de la liste « Signatures à distance » : chaque vignette filtre la liste. */
   static function showRequestStats(): void {
      $n     = self::requestCounts();
      $cards = [
         ['url' => self::requestsUrl(['pending', 'opened', 'verified']), 'label' => 'En attente', 'count' => $n['open'], 'color' => 'orange', 'icon' => 'ti ti-hourglass'],
         ['url' => self::requestsUrl(['signed']), 'label' => 'Signées', 'count' => $n['signed'], 'color' => 'success', 'icon' => 'ti ti-circle-check'],
         ['url' => self::requestsUrl(['refused']), 'label' => 'Refusées', 'count' => $n['refused'], 'color' => 'danger', 'icon' => 'ti ti-circle-x'],
         ['url' => self::requestsUrl(['expired', 'cancelled']), 'label' => 'Expirées ou annulées', 'count' => $n['closed'], 'color' => 'secondary', 'icon' => 'ti ti-clock-off'],
         ['url' => self::requestsUrl(), 'label' => 'Toutes', 'count' => array_sum($n), 'color' => 'primary', 'icon' => 'ti ti-list'],
      ];
      // L'autre plugin de signature tient ses propres demandes : une vignette mène à son suivi.
      $other = self::PLUGIN === 'rp' ? 'PluginGestionProof' : 'PluginRpProof';
      if (class_exists($other) && $other::ready() && $other::canFollow()) {
         $cards[] = [
            'url'     => $other::requestsUrl(['pending', 'opened', 'verified']),
            'label'   => self::PLUGIN === 'rp' ? 'En attente côté bons de livraison' : 'En attente côté rapports seuls',
            'count'   => $other::requestCounts()['open'],
            'color'   => 'azure',
            'icon'    => 'ti ti-arrows-exchange',
            'tooltip' => self::PLUGIN === 'rp'
               ? 'Demandes envoyées depuis la fenêtre des bons de livraison (bon seul, ou rapport + bon)'
               : "Demandes envoyées depuis la fenêtre d'un rapport seul",
         ];
      }
      echo '<div class="card mb-2"><div class="card-body py-2 px-3 d-flex flex-wrap align-items-center">';
      foreach ($cards as $i => $c) {
         echo ($i > 0 ? '<div class="vr mx-3 my-1"></div>' : '')
            . '<a href="' . htmlspecialchars($c['url'], ENT_QUOTES) . '" class="d-flex align-items-center gap-2 text-decoration-none text-reset py-1" title="' . htmlspecialchars($c['tooltip'] ?? $c['label'], ENT_QUOTES) . '">'
            . '<span class="avatar avatar-sm bg-' . $c['color'] . '-lt"><i class="' . $c['icon'] . '"></i></span>'
            . '<span class="d-flex flex-column lh-sm"><span class="h2 fw-bold mb-0">' . (int)$c['count'] . '</span>'
            . '<span class="text-muted small">' . htmlspecialchars($c['label']) . '</span></span></a>';
      }
      echo '</div></div>';
   }

   // ======================================================================
   //  Dossier de preuve : appels des traitements de signature
   // ======================================================================

   /**
    * Avant de produire le PDF : ouvre la preuve et rend la ligne à imprimer.
    *
    * Rend null — et le traitement continue sans preuve — s'il n'y a pas de signature de client (document
    * généré sans signature), si les tables manquent, ou à la moindre erreur.
    *
    * @param array $d tickets_id, entities_id, kind, items_id, signer_name, signature (data-URL ou chemin PNG),
    *                 original_file (PDF présenté, s'il existe), users_id
    * @return array{id:int,reference:string,seal:string,line:string}|null
    */
   static function begin(array $d): ?array {
      try {
         if (!self::ready()) {
            return null;
         }
         $png = self::signatureBytes((string)($d['signature'] ?? ''));
         if ($png === '') {
            return null;
         }
         global $DB;

         $ctx  = self::context();
         $now  = self::now();
         $orig = (string)($d['original_file'] ?? '');
         $name = mb_substr(trim((string)($d['signer_name'] ?? '')), 0, 255);

         $row = [
            'entities_id'      => (int)($d['entities_id'] ?? 0),
            'tickets_id'       => (int)($d['tickets_id'] ?? 0),
            'kind'             => (string)($d['kind'] ?? ''),
            'items_id'         => (int)($d['items_id'] ?? 0),
            'status'           => 0,
            'mode'             => $ctx ? 'remote' : self::localMode(),
            'signer_name'      => $name,
            'users_id'         => (int)($d['users_id'] ?? Session::getLoginUserID()),
            'signed_at'        => $now,
            'ip'               => $ctx ? (string)$ctx['ip'] : self::clientIp(),
            'user_agent'       => mb_substr($ctx ? (string)$ctx['user_agent'] : (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'sha256_original'  => ($orig !== '' && is_file($orig)) ? hash_file('sha256', $orig) : null,
            'sha256_signature' => hash('sha256', $png),
            'signature_png'    => base64_encode($png),
            'signrequests_id'  => ($ctx && $ctx['owner'] === self::PLUGIN) ? (int)$ctx['request_id'] : 0,
            'request_label'    => $ctx ? mb_substr((string)$ctx['label'], 0, 60) : null,
            'date_creation'    => $now,
            'date_purge'       => date('Y-m-d H:i:s', strtotime($now . ' +' . self::KEEP_YEARS . ' years')),
         ];
         if (!$DB->insert(self::T_PROOF, $row)) {
            return null;
         }
         $id   = (int)$DB->insertId();
         $ref  = self::REF_PREFIX . '-' . substr($now, 0, 4) . '-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
         $seal = hash('sha256', implode('|', [$ref, $name, $now, $row['sha256_signature'], (string)$row['sha256_original']]));
         $DB->update(self::T_PROOF, ['reference' => $ref, 'seal' => $seal], ['id' => $id]);

         return [
            'id'        => $id,
            'reference' => $ref,
            'seal'      => $seal,
            // Écrite telle quelle par FPDF dans sa police de base : l'accent est donné en Windows-1252.
            'line'      => mb_convert_encoding('Référence ', 'Windows-1252', 'UTF-8') . $ref . ' - empreinte ' . substr($seal, 0, 12),
         ];
      } catch (\Throwable $e) {
         self::log('begin : ' . $e->getMessage());
         return null;
      }
   }

   /**
    * Une fois le document enregistré : complète la preuve, écrit le journal et l'historique de GLPI.
    *
    * @param array|null $c ce qu'a rendu begin()
    * @param array      $d file (PDF signé), documents_id, document_name, items_id, signer_email, copy_sent
    */
   static function commit(?array $c, array $d = []): void {
      if (!$c) {
         return;
      }
      try {
         global $DB;
         $id   = (int)$c['id'];
         $file = (string)($d['file'] ?? '');
         $upd  = [
            'status'        => 1,
            'documents_id'  => (int)($d['documents_id'] ?? 0),
            'document_name' => mb_substr((string)($d['document_name'] ?? ''), 0, 255),
            'signer_email'  => mb_substr(trim((string)($d['signer_email'] ?? '')), 0, 255),
            'copy_sent'     => !empty($d['copy_sent']) ? 1 : 0,
         ];
         if (!empty($d['items_id'])) {
            $upd['items_id'] = (int)$d['items_id'];
         }
         if ($file !== '' && is_file($file)) {
            $upd['sha256_signed'] = hash_file('sha256', $file);
         }
         $DB->update(self::T_PROOF, $upd, ['id' => $id]);

         $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $id]])->current();
         if (!$p) {
            return;
         }
         $req = (int)$p['signrequests_id'];
         $ctx = self::context();

         // Parcours à distance tenu par l'AUTRE plugin : ses étapes sont recopiées ici, à leurs dates.
         if ($ctx && $ctx['owner'] !== self::PLUGIN) {
            foreach ((array)($ctx['journey'] ?? []) as $ev) {
               self::addEvent($id, 0, (string)$ev['step'], (string)$ev['detail'], (string)$ev['date']);
            }
         }
         self::addEvent($id, $req, 'Signature reçue', self::modeLabel((string)$p['mode']));
         self::addEvent($id, $req, 'Document signé', (string)$upd['document_name']);
         self::addEvent($id, $req, 'Preuve enregistrée', (string)$p['reference']);
         if ($upd['copy_sent'] && $upd['signer_email'] !== '') {
            self::addEvent($id, $req, 'Copie par e-mail', 'demandée pour ' . $upd['signer_email']);
         }

         self::history((int)$p['tickets_id'], self::signedMessage($p), (int)$p['items_id'], $id);

         self::$created[] = $id;
         $GLOBALS['PLUGIN_ESIGN_CREATED'][] = [
            'plugin'    => self::PLUGIN,
            'id'        => $id,
            'reference' => (string)$p['reference'],
            'name'      => (string)$upd['document_name'],
         ];
         if (!self::$shutdown_set) {
            self::$shutdown_set = true;
            register_shutdown_function([self::class, 'resync']);
         }
      } catch (\Throwable $e) {
         self::log('commit : ' . $e->getMessage());
      }
   }

   /**
    * Fin de requête : l'empreinte est reprise sur le fichier que GLPI détient RÉELLEMENT.
    *
    * Une signature groupée fusionne le rapport et les bons en un seul PDF après coup : l'empreinte prise au
    * moment de l'écriture ne serait plus celle du document rangé. Sans fichier local (bon déposé sur
    * SharePoint), l'empreinte prise à l'écriture reste.
    */
   static function resync(): void {
      $ids = self::$created;
      self::$created = [];
      foreach ($ids as $id) {
         try {
            global $DB;
            $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => (int)$id]])->current();
            if (!$p) {
               continue;
            }
            $doc_id = self::currentDocumentId($p);
            if ($doc_id !== (int)$p['documents_id']) {
               $DB->update(self::T_PROOF, ['documents_id' => $doc_id], ['id' => (int)$id]);
               $p['documents_id'] = $doc_id;
            }
            // La fiche du document n'était pas encore connue à l'écriture (rapport) : on la rattache maintenant,
            // et la signature s'inscrit aussi dans SON historique.
            if ((int)$p['items_id'] <= 0) {
               $item_id = self::itemIdOf($p);
               if ($item_id > 0) {
                  $DB->update(self::T_PROOF, ['items_id' => $item_id], ['id' => (int)$id]);
                  self::history(0, self::signedMessage($p), $item_id, (int)$id);
               }
            }
            $path = self::documentPath($doc_id);
            if ($path === '') {
               continue;
            }
            $sha = hash_file('sha256', $path);
            if ($sha !== (string)$p['sha256_signed']) {
               $DB->update(self::T_PROOF, ['sha256_signed' => $sha], ['id' => (int)$id]);
            }
         } catch (\Throwable $e) {
            self::log('resync : ' . $e->getMessage());
         }
      }
   }

   private static function signedMessage(array $p): string {
      return sprintf(
         'Signature : %s signé par %s (%s), preuve %s',
         (string)$p['document_name'] !== '' ? (string)$p['document_name'] : 'document',
         (string)$p['signer_name'],
         self::modeLabel((string)$p['mode']),
         (string)$p['reference']
      );
   }

   /** Fiche (bon, rapport) à laquelle la preuve se rattache ; 0 si elle n'existe plus. */
   private static function itemIdOf(array $p): int {
      if ((int)($p['items_id'] ?? 0) > 0) {
         return (int)$p['items_id'];
      }
      if (self::PLUGIN === 'rp' && (int)($p['documents_id'] ?? 0) > 0) {
         global $DB;
         $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_plugin_rp_cridetails',
            'WHERE'  => ['id_documents' => (int)$p['documents_id']],
            'ORDER'  => 'date DESC',
            'LIMIT'  => 1,
         ])->current();
         return (int)($row['id'] ?? 0);
      }
      return 0;
   }

   /** Adresse où lire une preuve : la fiche de son document, sur l'onglet « Preuve ». */
   static function proofUrl(array $p): string {
      $item_id = self::itemIdOf($p);
      if ($item_id > 0) {
         return PLUGIN_RP_WEBDIR . '/front/cridetail.form.php?id=' . $item_id . '&forcetab=' . rawurlencode(self::class . '$1');
      }
      return self::formUrl() . '?id=' . (int)$p['id'];
   }

   /** Adresse de la fiche d'un document (rapport ou bon) de ce plugin. */
   static function recordUrl(int $item_id): string {
      return PLUGIN_RP_WEBDIR . '/front/cridetail.form.php?id=' . $item_id;
   }

   /** Fiche et preuve d'un document signé, pour les listes de GLPI ; [] si la preuve n'existe plus. */
   static function recordLinks(int $proof_id): array {
      global $DB;
      $p = $proof_id > 0 ? $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $proof_id]])->current() : null;
      if (!$p) {
         return [];
      }
      $item_id = self::itemIdOf($p);
      return ['item' => $item_id > 0 ? self::recordUrl($item_id) : '', 'proof' => self::proofUrl($p)];
   }

   /**
    * Documents d'une demande de signature à distance, pour les listes de GLPI.
    *
    * Demande signée : chaque document mène à sa fiche (rapport ou bon de livraison), et sa preuve à l'onglet
    * « Preuve » de cette fiche, chacun dans le plugin qui le range. Avant la signature, seul un bon de livraison
    * a déjà une fiche : le rapport n'existe pas encore.
    *
    * @return array [['label' => ..., 'url' => fiche ou '', 'reference' => preuve ou '', 'proof' => adresse ou ''], ...]
    */
   static function requestDocs(array $r): array {
      $out = [];
      if ((string)($r['status'] ?? '') === 'signed') {
         foreach ((array)json_decode((string)($r['result'] ?? ''), true) as $m) {
            $cls   = 'Plugin' . ucfirst((string)($m['plugin'] ?? '')) . 'Proof';
            $link  = class_exists($cls) ? $cls::recordLinks((int)($m['id'] ?? 0)) : [];
            $out[] = [
               'label'     => (string)($m['name'] ?? '') !== '' ? (string)$m['name'] : 'Document',
               'url'       => (string)($link['item'] ?? ''),
               'reference' => (string)($m['reference'] ?? ''),
               'proof'     => (string)($link['proof'] ?? ''),
            ];
         }
         if ($out !== []) {
            return $out;
         }
      }
      foreach ((array)json_decode((string)($r['docs'] ?? ''), true) as $d) {
         $cls   = 'Plugin' . ucfirst((string)($d['plugin'] ?? '')) . 'Proof';
         $item  = (int)($d['item'] ?? 0);
         // Demande enregistrée avant que la fiche soit gardée : un bon de livraison se retrouve par son nom.
         $bl = 'Plugin' . 'GestionProof';
         if ($item <= 0 && strpos((string)($d['label'] ?? ''), 'Bon de livraison ') === 0 && method_exists($bl, 'blByName')) {
            $cls  = $bl;
            $item = (int)$bl::blByName(substr((string)$d['label'], 17), (int)($r['tickets_id'] ?? 0));
         }
         $out[] = [
            'label'     => (string)($d['label'] ?? 'Document'),
            'url'       => $item > 0 && class_exists($cls) ? $cls::recordUrl($item) : '',
            'reference' => '',
            'proof'     => '',
         ];
      }
      return $out;
   }

   /** Document GLPI qui porte aujourd'hui le PDF signé de cette preuve. */
   private static function currentDocumentId(array $p): int {
      global $DB;
      $doc_id = (int)$p['documents_id'];

      if (self::PLUGIN === 'gestion' && (int)$p['items_id'] > 0) {
         $row = $DB->request([
            'SELECT' => ['doc_id'],
            'FROM'   => 'glpi_plugin_gestion_surveys',
            'WHERE'  => ['id' => (int)$p['items_id']],
         ])->current();
         if ($row && (int)$row['doc_id'] > 0) {
            return (int)$row['doc_id'];
         }
      }
      if (self::PLUGIN === 'rp' && $doc_id > 0) {
         $still = $DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_documents', 'WHERE' => ['id' => $doc_id]])->current();
         if (!$still && (int)$p['tickets_id'] > 0 && $DB->tableExists('glpi_plugin_rp_cridetails')) {
            // Le rapport a été fusionné avec des bons : sa ligne désigne le PDF commun.
            $row = $DB->request([
               'SELECT' => ['id_documents'],
               'FROM'   => 'glpi_plugin_rp_cridetails',
               'WHERE'  => ['id_ticket' => (int)$p['tickets_id']],
               'ORDER'  => 'date DESC',
               'LIMIT'  => 1,
            ])->current();
            if ($row && (int)$row['id_documents'] > 0) {
               return (int)$row['id_documents'];
            }
         }
      }
      return $doc_id;
   }

   /** Chemin absolu du fichier d'un document GLPI, '' s'il n'est pas sur ce serveur. */
   private static function documentPath(int $doc_id): string {
      global $DB;
      if ($doc_id <= 0) {
         return '';
      }
      $row = $DB->request(['SELECT' => ['filepath'], 'FROM' => 'glpi_documents', 'WHERE' => ['id' => $doc_id]])->current();
      $rel = trim((string)($row['filepath'] ?? ''));
      if ($rel === '' || str_contains($rel, '..')) {
         return '';
      }
      $abs = GLPI_DOC_DIR . '/' . ltrim($rel, '/');
      return is_file($abs) ? $abs : '';
   }

   /** Contexte posé par le rejeu d'une signature à distance (null pour une signature sur place). */
   private static function context(): ?array {
      $c = $GLOBALS['PLUGIN_ESIGN_CONTEXT'] ?? null;
      return (is_array($c) && !empty($c['owner'])) ? $c : null;
   }

   private static function signatureBytes(string $sig): string {
      $sig = trim($sig);
      if ($sig === '') {
         return '';
      }
      $prefix = 'data:image/png;base64,';
      if (str_starts_with($sig, $prefix)) {
         $bin = base64_decode(substr($sig, strlen($prefix)), true);
         return ($bin !== false && strlen($bin) > 60) ? $bin : '';
      }
      if (strlen($sig) < 1024 && is_file($sig)) {
         $bin = (string)@file_get_contents($sig);
         return strlen($bin) > 60 ? $bin : '';
      }
      return '';
   }

   static function clientIp(): string {
      foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
         foreach (explode(',', (string)($_SERVER[$k] ?? '')) as $ip) {
            $ip = trim($ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
               return $ip;
            }
         }
      }
      return '';
   }

   /** Sur place, ou envoi par une application (tablette, mobile) qui passe par le serveur lui-même. */
   private static function localMode(): string {
      $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
      $self   = [(string)($_SERVER['SERVER_ADDR'] ?? ''), '127.0.0.1', '::1'];
      return ($remote !== '' && in_array($remote, $self, true)) ? 'app' : 'onsite';
   }

   static function modeLabel(string $mode): string {
      switch ($mode) {
         case 'remote':
            return 'à distance, lien et code par e-mail';
         case 'app':
            return 'application ou tablette';
         default:
            return "sur place, écran du technicien";
      }
   }

   // ======================================================================
   //  Journal chaîné et historique de GLPI
   // ======================================================================

   static function addEvent(int $proofs_id, int $requests_id, string $step, string $detail = '', string $date = ''): void {
      try {
         global $DB;
         $where = $requests_id > 0
            ? ['signrequests_id' => $requests_id]
            : ['proofs_id' => $proofs_id, 'signrequests_id' => 0];
         $last = $DB->request([
            'SELECT' => ['hash'],
            'FROM'   => self::T_EVENT,
            'WHERE'  => $where,
            'ORDER'  => 'id DESC',
            'LIMIT'  => 1,
         ])->current();
         $prev   = (string)($last['hash'] ?? '');
         $date   = $date !== '' ? $date : self::now();
         $step   = mb_substr($step, 0, 60);
         $detail = mb_substr($detail, 0, 255);
         $DB->insert(self::T_EVENT, [
            'proofs_id'       => $proofs_id,
            'signrequests_id' => $requests_id,
            'date_event'      => $date,
            'step'            => $step,
            'detail'          => $detail,
            'prev_hash'       => $prev !== '' ? $prev : null,
            'hash'            => self::eventHash($prev, $requests_id, $date, $step, $detail),
         ]);
      } catch (\Throwable $e) {
         self::log('addEvent : ' . $e->getMessage());
      }
   }

   private static function eventHash(string $prev, int $requests_id, string $date, string $step, string $detail): string {
      return hash('sha256', implode('|', [$prev, $requests_id, $date, $step, $detail]));
   }

   /** Étapes d'une preuve, dans l'ordre, avec l'état de la chaîne. @return array{0:array,1:bool} */
   static function eventsOf(array $p): array {
      global $DB;
      $req = (int)$p['signrequests_id'];
      $it  = $DB->request([
         'FROM'  => self::T_EVENT,
         'WHERE' => $req > 0 ? ['signrequests_id' => $req] : ['proofs_id' => (int)$p['id'], 'signrequests_id' => 0],
         'ORDER' => 'id ASC',
      ]);
      $rows  = [];
      $ok    = true;
      $prev  = '';
      foreach ($it as $ev) {
         $calc = self::eventHash($prev, (int)$ev['signrequests_id'], (string)$ev['date_event'], (string)$ev['step'], (string)$ev['detail']);
         if ($calc !== (string)$ev['hash'] || (string)$ev['prev_hash'] !== $prev) {
            $ok = false;
         }
         $prev = (string)$ev['hash'];
         // Une demande à distance porte plusieurs documents : on ne montre que les étapes communes et les siennes.
         if ($req > 0 && (int)$ev['proofs_id'] > 0 && (int)$ev['proofs_id'] !== (int)$p['id']) {
            continue;
         }
         $rows[] = $ev;
      }
      return [$rows, $ok];
   }

   /**
    * Ligne dans l'historique natif de GLPI : celui du ticket, et celui du document (bon, rapport).
    *
    * Une ligne qui parle d'une preuve est écrite comme entrée DE CE PLUGIN : GLPI demande alors à
    * getHistoryEntry() de l'afficher, ce qui permet d'y rendre la référence cliquable. Un message simple, lui,
    * est affiché tel quel : aucun lien n'y est possible.
    */
   static function history(int $tickets_id, string $msg, int $item_id = 0, int $proof_id = 0): void {
      // Ni ticket ni fiche (enveloppe d'un envoi groupé : chacun de ses documents écrit dans son ticket) : rien à écrire.
      if ($tickets_id <= 0 && $item_id <= 0) {
         return;
      }
      try {
         $msg     = mb_substr($msg, 0, 250);
         $changes = [0, $proof_id > 0 ? (string)$proof_id : '', $msg];
         $link    = $proof_id > 0 ? self::class : '';
         $action  = $proof_id > 0 ? Log::HISTORY_PLUGIN + 1 : Log::HISTORY_LOG_SIMPLE_MESSAGE;
         // GLPI date la ligne avec l'horloge de la session : sans session (page du client), celle de la base.
         $clock_set = empty($_SESSION['glpi_currenttime']);
         if ($clock_set) {
            $_SESSION['glpi_currenttime'] = self::now();
         }
         try {
            if ($tickets_id > 0) {
               Log::history($tickets_id, 'Ticket', $changes, $link, $action);
            }
            if ($item_id > 0) {
               Log::history($item_id, self::ITEM_CLASS, $changes, $link, $action);
            }
         } finally {
            if ($clock_set) {
               unset($_SESSION['glpi_currenttime']);
            }
         }
      } catch (\Throwable $e) {
         self::log('history : ' . $e->getMessage());
      }
   }

   /**
    * Affichage d'une ligne d'historique de ce plugin (appelé par GLPI) : le message, référence cliquable.
    * La référence ouvre la fiche du document, sur son onglet « Preuve ».
    */
   static function getHistoryEntry($data) {
      $msg = htmlspecialchars((string)($data['new_value'] ?? ''), ENT_QUOTES);
      try {
         $pid = (int)($data['old_value'] ?? 0);
         if ($pid <= 0 || !self::ready()) {
            return $msg;
         }
         global $DB;
         $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $pid]])->current();
         if (!$p || (string)$p['reference'] === '') {
            return $msg;
         }
         $ref  = htmlspecialchars((string)$p['reference'], ENT_QUOTES);
         $link = "<a href='" . htmlspecialchars(self::proofUrl($p), ENT_QUOTES) . "'>" . $ref . '</a>';
         return str_contains($msg, $ref) ? str_replace($ref, $link, $msg) : $msg . ' ' . $link;
      } catch (\Throwable $e) {
         return $msg;
      }
   }

   // ======================================================================
   //  Signature à distance : la demande du technicien
   // ======================================================================

   /** Le bouton « Envoyer pour signature à distance » doit-il être proposé ? */
   static function remoteEnabled(): bool {
      return self::ready();
   }

   /**
    * Bouton à poser dans une fenêtre de signature (même formulaire, autre issue). Vide sans le droit du profil,
    * ou quand la signature à distance est coupée dans les réglages. Il prend la hauteur de la ligne où il est posé.
    *
    * Une seule demande à la fois par ticket : tant qu'une demande attend la réponse du client, le bouton est
    * remplacé par une mention grisée — il faut annuler la demande en cours pour en envoyer une nouvelle.
    *
    * Au clic, la demande part EN ARRIÈRE-PLAN : un rond de chargement remplace l'icône, les boutons de la fenêtre
    * sont grisés (le bouton principal compris), puis la page se recharge pour montrer le message et la demande en
    * attente. Aucune page blanche, que la fenêtre ouvre d'ordinaire son PDF dans un nouvel onglet ou non. Sans
    * JavaScript récent, le bouton reste un envoi de formulaire ordinaire.
    *
    * @param int $tickets_id le ticket de la fenêtre (0 : inconnu, le contrôle se fait alors à l'envoi)
    */
   static function remoteButton(int $tickets_id = 0): string {
      if (!self::remoteEnabled() || !self::remoteSwitch() || !self::canRemote()) {
         return '';
      }
      $style = ' style="height:auto;min-height:0;padding-top:0;padding-bottom:0;display:inline-flex;align-items:center;white-space:nowrap"';
      if (self::pendingOnTicket($tickets_id)) {
         return '<button type="button" class="btn btn-outline-secondary" disabled' . $style
              . ' title="Une demande de signature à distance attend déjà la réponse du client sur ce ticket. Annulez-la pour en envoyer une nouvelle.">'
              . '<i class="ti ti-hourglass me-1"></i>Demande déjà en attente</button>';
      }
      $msg  = "Indiquez l'adresse e-mail du client (Mail client) pour lui envoyer le lien de signature.";
      $fail = "La demande n'a pas pu être envoyée. Vérifiez la connexion, puis réessayez.";
      $ended = "Votre session GLPI a expiré. Reconnectez-vous dans un autre onglet, puis rechargez cette page.";
      $js   = "var b=this,f=b.form;if(!f||!window.fetch||!window.FormData){return true;}"
            . "var m=f.querySelector('[name=email]');"
            . "if(m&&!/^\\S+@\\S+\\.\\S+$/.test((m.value||'').trim())){alert(" . json_encode($msg) . ");m.focus();return false;}"
            . "if(b.getAttribute('data-busy')){return false;}b.setAttribute('data-busy','1');"
            . "try{if(window.tinymce){tinymce.triggerSave();}}catch(e){}"
            . "var d=new FormData(f);d.set('esign_remote','1');"
            . "var s=f.querySelectorAll('[type=submit]'),h=b.innerHTML,i;"
            // Grisés À L'ŒIL aussi : la feuille de style du bouton principal ne distingue pas l'état désactivé.
            . "function g(on){for(i=0;i<s.length;i++){s[i].disabled=on;s[i].style.opacity=on?'.45':'';s[i].style.filter=on?'grayscale(1)':'';s[i].style.cursor=on?'not-allowed':'';}}"
            . "g(true);"
            . "b.innerHTML='<span class=\\'spinner-border spinner-border-sm me-1\\' role=\\'status\\'></span>Envoi en cours…';"
            . "fetch(f.getAttribute('action'),{method:'POST',body:d,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','X-Glpi-Csrf-Token':(document.querySelector('meta[property=\"glpi:csrf_token\"]')||{content:''}).content}})"
            // Signalé AJAX : une session expirée répond 401, au lieu de la page de connexion prise pour un succès.
            // Refus de Contrôle départ : sa phrase.
            . ".then(function(r){if(r.ok){window.location.reload();return;}return r.json().catch(function(){return{};}).then(function(j){"
            . "var e=new Error(r.status);e.cd=j&&j.error==='controle_depart'?j:(r.status===401?{message:" . json_encode($ended) . "}:null);throw e;});})"
            . ".catch(function(e){g(false);b.innerHTML=h;b.removeAttribute('data-busy');"
            . "if(e&&e.cd&&window.ControleDepart&&ControleDepart.refus(f,e.cd.message)){return;}"
            . "alert(e&&e.cd?e.cd.message:" . json_encode($fail) . ");});"
            . "return false;";
      return '<button type="submit" name="esign_remote" value="1" formnovalidate class="btn btn-outline-secondary"' . $style
           . ' title="Le client reçoit un lien à cette adresse, confirme par un code, lit le document et le signe."'
           . ' onclick="' . htmlspecialchars($js, ENT_QUOTES) . '">'
           . '<i class="ti ti-send me-1"></i>Faire signer à distance</button>';
   }

   /**
    * Une demande de signature à distance attend-elle déjà la réponse du client sur ce ticket ?
    * Les deux plugins de signature sont regardés : jamais deux demandes en même temps sur un ticket.
    */
   static function pendingOnTicket(int $tickets_id): bool {
      if ($tickets_id <= 0 || !self::ready()) {
         return false;
      }
      try {
         $where = ['tickets_id' => $tickets_id, 'status' => ['pending', 'opened', 'verified'], 'date_expire' => ['>=', self::now()]];
         if (countElementsInTable(self::T_REQUEST, $where) > 0) {
            return true;
         }
         $other = self::PLUGIN === 'rp' ? 'PluginGestionProof' : 'PluginRpProof';
         return class_exists($other) && $other::ready() && countElementsInTable($other::T_REQUEST, $where) > 0;
      } catch (\Throwable $e) {
         self::log('pendingOnTicket : ' . $e->getMessage());
         return false;
      }
   }

   /**
    * Refuse une nouvelle demande quand une autre est en attente sur le ticket (message posé pour le technicien).
    * Un envoi rejoué à l'identique (même identifiant de la file hors-ligne) n'est pas une nouvelle demande.
    */
   private static function refusePending(int $tickets_id): bool {
      global $DB;
      $uid = mb_substr((string)($_POST['sign_uid'] ?? ''), 0, 100);
      if ($uid !== '' && countElementsInTable(self::T_REQUEST, ['sign_uid' => $uid]) > 0) {
         return false;
      }
      if (!self::pendingOnTicket($tickets_id)) {
         return false;
      }
      Session::addMessageAfterRedirect("Signature à distance : une demande attend déjà la réponse du client sur ce ticket. Annulez-la avant d'en envoyer une nouvelle.", true, ERROR);
      return true;
   }

   /**
    * Emplacement du bouton, à droite de l'adresse du client. Toujours présent, vide sans le droit : quand Gestion
    * embarque la fenêtre de RP, il y pose SON bouton — c'est le droit du plugin qui traite la demande qui décide.
    *
    * @param int $tickets_id le ticket de la fenêtre
    */
   static function remoteSlot(int $tickets_id = 0): string {
      // Le conteneur du champ laisse un vide sous lui : mis en boîte flexible, la ligne a la hauteur du champ.
      return '<span class="esign-remote-slot" style="display:flex"><style>.esign-mail-row .email-combo-container{display:flex}</style>'
           . self::remoteButton($tickets_id) . '</span>';
   }

   /**
    * Adresses proposées dans « Mail client » : celles que la fenêtre a déjà trouvées (entité du ticket,
    * utilisateurs de l'entité), plus les DEMANDEURS du ticket (utilisateur GLPI, ou adresse saisie à la main),
    * moins les domaines exclus dans les réglages (adresses internes : ce ne sont pas des clients).
    * Ce ne sont que des propositions : une autre adresse se saisit toujours librement.
    *
    * @param array|null $known adresses déjà trouvées par la fenêtre ; null : elles sont cherchées ici
    */
   static function clientEmails(int $tickets_id, ?array $known = null): array {
      global $DB;
      $list = (array)$known;
      try {
         if ($known === null && $tickets_id > 0) {
            $t = $DB->request(['SELECT' => ['entities_id'], 'FROM' => 'glpi_tickets', 'WHERE' => ['id' => $tickets_id], 'LIMIT' => 1])->current();
            if ($t) {
               $e = $DB->request(['SELECT' => ['email'], 'FROM' => 'glpi_entities', 'WHERE' => ['id' => (int)$t['entities_id']], 'LIMIT' => 1])->current();
               $list[] = (string)($e['email'] ?? '');
               foreach ($DB->request([
                  'SELECT'     => ['glpi_useremails.email'],
                  'DISTINCT'   => true,
                  'FROM'       => 'glpi_profiles_users',
                  'INNER JOIN' => [
                     'glpi_users'      => ['ON' => ['glpi_users' => 'id', 'glpi_profiles_users' => 'users_id']],
                     'glpi_useremails' => ['ON' => ['glpi_useremails' => 'users_id', 'glpi_users' => 'id']],
                  ],
                  'WHERE'      => ['glpi_profiles_users.entities_id' => (int)$t['entities_id'], 'glpi_users.is_deleted' => 0],
               ]) as $row) {
                  $list[] = (string)$row['email'];
               }
            }
         }
         if ($tickets_id > 0) {
            foreach ($DB->request([
               'SELECT' => ['users_id', 'alternative_email'],
               'FROM'   => 'glpi_tickets_users',
               'WHERE'  => ['tickets_id' => $tickets_id, 'type' => CommonITILActor::REQUESTER],
               'ORDER'  => 'id ASC',
            ]) as $actor) {
               $mail = trim((string)$actor['alternative_email']);
               if ($mail === '' && (int)$actor['users_id'] > 0) {
                  $mail = (string)UserEmail::getDefaultForUser((int)$actor['users_id']);
               }
               $list[] = $mail;
            }
         }
      } catch (\Throwable $e) {
         self::log('clientEmails : ' . $e->getMessage());
      }

      $excluded = self::excludedDomains();
      $out      = [];
      $seen     = [];
      foreach ($list as $mail) {
         $mail = trim((string)$mail);
         $key  = mb_strtolower($mail);
         if ($mail === '' || isset($seen[$key]) || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            continue;
         }
         $domain = substr($key, (int)strrpos($key, '@') + 1);
         foreach ($excluded as $d) {
            if ($domain === $d || str_ends_with($domain, '.' . $d)) {
               continue 2;
            }
         }
         $seen[$key] = true;
         $out[]      = $mail;
      }
      return $out;
   }

   /** Domaines exclus des propositions de « Mail client » (réglage commun aux deux plugins). */
   static function excludedDomains(): array {
      $out = [];
      foreach (preg_split('/[\s,;]+/', mb_strtolower((string)self::cfg('mail_exclude'))) ?: [] as $d) {
         $d = ltrim(trim($d), '@');
         if ($d !== '') {
            $out[] = $d;
         }
      }
      return array_values(array_unique($out));
   }

   /** Adresse d'un domaine exclu des propositions de « Mail client » (adresses internes) ? */
   static function mailExcluded(string $mail): bool {
      $key    = mb_strtolower(trim($mail));
      $domain = substr($key, (int)strrpos($key, '@') + 1);
      foreach (self::excludedDomains() as $d) {
         if ($domain === $d || str_ends_with($domain, '.' . $d)) {
            return true;
         }
      }
      return false;
   }

   /**
    * Adresse du client pour un envoi en masse : celle du premier DEMANDEUR du ticket qui en a une (adresse saisie
    * parmi les demandeurs, sinon adresse par défaut de l'utilisateur), hors domaines exclus dans les réglages.
    * Vide quand aucun demandeur n'a d'adresse de client : rien n'est alors envoyé pour ce ticket.
    */
   static function requesterEmail(int $tickets_id): string {
      global $DB;
      if ($tickets_id <= 0) {
         return '';
      }
      try {
         foreach ($DB->request([
            'SELECT' => ['users_id', 'alternative_email'],
            'FROM'   => 'glpi_tickets_users',
            'WHERE'  => ['tickets_id' => $tickets_id, 'type' => CommonITILActor::REQUESTER],
            'ORDER'  => 'id ASC',
         ]) as $actor) {
            $mail = trim((string)$actor['alternative_email']);
            if ($mail === '' && (int)$actor['users_id'] > 0) {
               $mail = trim((string)UserEmail::getDefaultForUser((int)$actor['users_id']));
            }
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) && !self::mailExcluded($mail)) {
               return $mail;
            }
         }
      } catch (\Throwable $e) {
         self::log('requesterEmail : ' . $e->getMessage());
      }
      return '';
   }

   /**
    * Ce que donnerait un envoi en masse de tickets : regroupés par adresse du client (un mail chacun), et ceux
    * laissés de côté avec la raison.
    *
    * @param int[] $tickets
    * @param bool  $handover rapport d'intervention : il vaut remise du PC, Contrôle départ peut l'arrêter
    * @return array{groups: array<string, int[]>, skipped: array<string, string>}
    */
   static function ticketsPlan(array $tickets, bool $handover = false): array {
      $groups  = [];
      $skipped = [];
      foreach (array_unique(array_map('intval', $tickets)) as $tid) {
         if ($tid <= 0) {
            continue;
         }
         $t = new Ticket();
         if (!$t->getFromDB($tid) || !$t->canViewItem()) {
            $skipped['Ticket ' . $tid] = 'ticket inaccessible';
            continue;
         }
         if (self::pendingOnTicket($tid)) {
            $skipped['Ticket ' . $tid] = 'une demande attend déjà la réponse du client';
            continue;
         }
         if ($handover && ($why = PluginRpDepart::blocage($tid, false)) !== '') {
            $skipped['Ticket ' . $tid] = $why;
            continue;
         }
         $mail = self::requesterEmail($tid);
         if ($mail === '') {
            $skipped['Ticket ' . $tid] = 'aucun demandeur avec une adresse de client';
            continue;
         }
         $groups[mb_strtolower($mail)][] = $tid;
      }
      return ['groups' => $groups, 'skipped' => $skipped];
   }

   /**
    * Résumé d'un envoi en masse, avant de l'envoyer : le compte d'abord ; le détail par client et ce qui est
    * laissé de côté, repliés.
    *
    * @param array<string, array> $groups  adresse => documents
    * @param array<string, string> $skipped document => raison
    */
   static function planSummary(array $groups, array $skipped, string $unit = 'document'): string {
      $docs = array_sum(array_map('count', $groups));
      $out  = "<div class='mb-2'><strong>" . $docs . '</strong> ' . $unit . ($docs > 1 ? 's' : '') . ' pour <strong>' . count($groups)
            . '</strong> client' . (count($groups) > 1 ? 's' : '')
            . " <i class='ti ti-info-circle text-muted' title=\"Un seul mail et un seul code par client : il signe ses documents l'un après l'autre, depuis le même lien.\"></i></div>";
      if ($groups !== []) {
         $out .= "<details class='mb-2'><summary class='text-muted'>Détail par client</summary><ul class='list-unstyled mb-0 mt-1'>";
         foreach ($groups as $mail => $items) {
            $out .= '<li>' . htmlspecialchars((string)$mail) . ' : ' . count($items) . '</li>';
         }
         $out .= '</ul></details>';
      }
      if ($skipped !== []) {
         $out .= "<details class='mb-2'><summary class='text-muted'>" . count($skipped) . ' laissé' . (count($skipped) > 1 ? 's' : '')
               . " de côté</summary><ul class='list-unstyled mb-0 mt-1'>";
         foreach ($skipped as $what => $why) {
            $out .= '<li>' . htmlspecialchars((string)$what) . ' : ' . htmlspecialchars((string)$why) . '</li>';
         }
         $out .= '</ul></details>';
      }
      return $out;
   }

   /** Le formulaire soumis demande-t-il une signature à distance (et pas un rejeu) ? */
   static function remoteAsked(): bool {
      return !empty($_POST['esign_remote']) && self::context() === null && self::ready();
   }

   /**
    * Enregistre la demande et envoie le lien.
    *
    * @param string $kind   report | bl | combined
    * @param string $target clé du traitement à rejouer (cf. targets())
    * @param array  $docs   documents à faire lire : [['label' => ..., 'file' => chemin absolu du PDF], ...]
    * @param int    $tickets_id
    * @return bool false si la demande n'a pas pu partir (le message est posé pour le technicien)
    */
   static function createRequest(string $kind, string $target, array $docs, int $tickets_id): bool {
      global $DB;

      if (self::denyRemote()) {
         return false;
      }

      // Envoi en masse : le document rejoint l'enveloppe de son client, rien ne part encore (cf. jobSend()).
      if (!empty($_POST['esign_group'])) {
         return self::requestInGroup($kind, $target, $docs, $tickets_id);
      }

      $email = trim((string)($_POST['email'] ?? ''));
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
         Session::addMessageAfterRedirect("Signature à distance : indiquez l'adresse e-mail du client.", true, ERROR);
         return false;
      }
      if ($docs === []) {
         Session::addMessageAfterRedirect("Signature à distance : aucun document à faire signer.", true, ERROR);
         return false;
      }

      // Un envoi rejoué par la file hors-ligne porte le même identifiant : pas de seconde demande.
      $uid = mb_substr((string)($_POST['sign_uid'] ?? ''), 0, 100);
      if ($uid !== '') {
         $dup = $DB->request(['SELECT' => ['id'], 'FROM' => self::T_REQUEST, 'WHERE' => ['sign_uid' => $uid], 'LIMIT' => 1])->current();
         if ($dup) {
            return true;
         }
      }
      // Jamais deux demandes en même temps sur un ticket : la demande en cours s'annule d'abord.
      if (self::refusePending($tickets_id)) {
         return false;
      }

      $payload = $_POST;
      foreach (['esign_remote', '_glpi_csrf_token', 'sign_uid', 'sign_captured_at', 'url', 'url_rapport'] as $k) {
         unset($payload[$k]);
      }
      $name = trim((string)($_POST['name'] ?? ''));
      if ($name === '-') {
         $name = '';
      }

      $now = self::now();
      $DB->insert(self::T_REQUEST, [
         'tickets_id'    => $tickets_id,
         'entities_id'   => (int)($_SESSION['glpiactive_entity'] ?? 0),
         'users_id'      => (int)Session::getLoginUserID(),
         'profiles_id'   => (int)($_SESSION['glpiactiveprofile']['id'] ?? 0),
         'kind'          => $kind,
         'target'        => $target,
         'payload'       => json_encode(PluginRpDepart::marquer($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
         'signer_name'   => mb_substr($name, 0, 255),
         'signer_email'  => mb_substr($email, 0, 255),
         'status'        => 'pending',
         'sign_uid'      => $uid !== '' ? $uid : null,
         'date_creation' => $now,
         'date_expire'   => self::now(self::linkDays() * DAY_TIMESTAMP),
      ]);
      $id = (int)$DB->insertId();
      if ($id <= 0) {
         Session::addMessageAfterRedirect("Signature à distance : la demande n'a pas pu être enregistrée.", true, ERROR);
         return false;
      }

      // Les documents présentés sont COPIÉS et gardés avec la demande : c'est ce que le client aura lu.
      $stored = self::storeDocs($id, $docs);
      if ($stored === []) {
         $DB->delete(self::T_REQUEST, ['id' => $id]);
         Session::addMessageAfterRedirect("Signature à distance : le document à présenter est introuvable.", true, ERROR);
         return false;
      }

      self::addEvent(0, $id, 'Demande créée', getUserName((int)Session::getLoginUserID()) . ', ticket ' . $tickets_id);
      foreach ($stored as $s) {
         self::addEvent(0, $id, 'Document présenté', $s['label'] . ', empreinte ' . substr($s['sha256'], 0, 12));
      }

      $sent = self::sendLink($id, false);
      self::history($tickets_id, 'Signature à distance : lien envoyé à ' . $email . ' (' . count($stored) . ' document(s))');
      if ($sent) {
         $msg = 'Demande de signature envoyée à ' . htmlspecialchars($email) . '. Lien valable ' . self::linkDays() . ' jours.';
      } elseif (!self::mailOn()) {
         $msg = "Les e-mails sont désactivés sur ce GLPI : transmettez vous-même ce lien au client.<br>"
              . "<input type='text' readonly class='form-control mt-1' onclick='this.select()' value='" . htmlspecialchars(self::$last_url, ENT_QUOTES) . "'>";
      } else {
         $msg = "La demande est enregistrée, mais l'e-mail n'a pas pu partir : relancez-la depuis l'onglet de signature du ticket.";
      }
      Session::addMessageAfterRedirect($msg, true, ($sent || !self::mailOn()) ? INFO : WARNING);
      return true;
   }

   /**
    * Copie les documents présentés dans le dossier de la demande : c'est ce que le client aura lu.
    *
    * @return array documents gardés (libellé, fichier, empreinte, plugin, fiche) ; vide si aucun n'a pu l'être
    */
   private static function storeDocs(int $id, array $docs): array {
      global $DB;
      $dir    = self::requestDir($id, true);
      $stored = [];
      foreach (array_values($docs) as $i => $doc) {
         $src = (string)($doc['file'] ?? '');
         if ($src === '' || !is_file($src)) {
            continue;
         }
         $dst = $dir . '/doc' . ($i + 1) . '.pdf';
         if (@copy($src, $dst)) {
            $stored[] = [
               'label'  => mb_substr((string)($doc['label'] ?? 'Document'), 0, 120),
               'file'   => 'doc' . ($i + 1) . '.pdf',
               'sha256' => hash_file('sha256', $dst),
               // Pour les listes : le plugin qui range ce document, et sa fiche quand elle existe déjà (un bon).
               'plugin' => (string)($doc['plugin'] ?? self::PLUGIN),
               'item'   => (int)($doc['item'] ?? 0),
            ];
         }
      }
      if ($stored !== []) {
         $DB->update(self::T_REQUEST, ['docs' => json_encode($stored, JSON_UNESCAPED_UNICODE)], ['id' => $id]);
      }
      return $stored;
   }

   // ======================================================================
   //  Envoi groupé : plusieurs documents, un seul mail et un seul code par client
   // ======================================================================
   //
   //  Une ENVELOPPE (kind « group », sans ticket) porte le lien, le code et l'adresse du client ; chaque document
   //  est une demande ordinaire rattachée à l'enveloppe (group_id) : son ticket, le traitement à rejouer, ses
   //  documents, son état. Le client les signe l'un après l'autre depuis le même lien. Un envoi en masse prépare
   //  d'abord ses documents (état « draft » : invisibles, rien n'est envoyé), puis jobSend() envoie UN mail par
   //  client ; une enveloppe d'un seul document redevient une demande ordinaire.

   /** Critères des listes et des compteurs : une ligne par document, ni enveloppe, ni envoi en préparation. */
   static function rowsWhere(string $table = ''): array {
      $p = $table !== '' ? $table . '.' : '';
      return [$p . 'kind' => ['<>', self::GROUP_KIND], $p . 'status' => ['<>', 'draft']];
   }

   /**
    * Ouvre un envoi en masse.
    *
    * @param array<int, string> $items ticket => adresse du client
    * @return string sa clé
    */
   static function jobOpen(array $items, array $meta = []): string {
      $key  = bin2hex(random_bytes(8));
      $jobs = (array)($_SESSION[self::SESSION_JOBS] ?? []);
      $jobs[$key] = ['items' => $items, 'meta' => $meta, 'results' => [], 'created' => time()];
      // Les dix derniers suffisent : la session ne doit pas grossir sans fin.
      $_SESSION[self::SESSION_JOBS] = array_slice($jobs, -10, null, true);
      return $key;
   }

   static function job(string $key): ?array {
      if (!preg_match('/^[a-f0-9]{16}$/', $key)) {
         return null;
      }
      $job = $_SESSION[self::SESSION_JOBS][$key] ?? null;
      return is_array($job) ? $job : null;
   }

   /** Résultat de la préparation d'un ticket, lu par la page de suivi de l'envoi. */
   static function jobItem(string $key, int $tickets_id): ?array {
      $job = self::job($key);
      return $job['results'][$tickets_id] ?? null;
   }

   private static function jobNote(string $key, int $tickets_id, bool $ok, string $msg): void {
      if (isset($_SESSION[self::SESSION_JOBS][$key])) {
         $_SESSION[self::SESSION_JOBS][$key]['results'][$tickets_id] = ['ok' => $ok, 'message' => $msg];
      }
   }

   /** Demande envoyée par la page de suivi d'un envoi en masse : le formulaire du ticket, tel quel. */
   private static function requestInGroup(string $kind, string $target, array $docs, int $tickets_id): bool {
      $key   = (string)$_POST['esign_group'];
      $job   = self::job($key);
      $email = (string)($job['items'][$tickets_id] ?? '');
      if ($email === '') {
         self::jobNote($key, $tickets_id, false, "cet envoi n'existe plus (session expirée), ou ce ticket n'en fait pas partie");
         return false;
      }
      $payload = $_POST;
      foreach (['esign_remote', 'esign_group', '_glpi_csrf_token', 'sign_uid', 'sign_captured_at', 'url', 'url_rapport', 'mailtoclient'] as $k) {
         unset($payload[$k]);
      }
      $payload['email'] = $email;
      // Plusieurs documents dans le même lien : chacun dit de quel ticket il vient.
      foreach ($docs as $i => $d) {
         $docs[$i]['label'] = (string)($d['label'] ?? 'Document') . ' (ticket ' . $tickets_id . ')';
      }
      [$ok, $msg] = self::addToGroup($key, $email, $kind, $target, $docs, $tickets_id, $payload, 't' . $tickets_id);
      self::jobNote($key, $tickets_id, $ok, $msg);
      return $ok;
   }

   /** Enveloppe d'un client pour un envoi en masse ; créée avec son premier document. */
   private static function envelope(string $key, string $email): int {
      global $DB;
      $uid = 'grp-' . $key . '-' . substr(hash('sha256', mb_strtolower($email)), 0, 16);
      $row = $DB->request(['SELECT' => ['id'], 'FROM' => self::T_REQUEST, 'WHERE' => ['sign_uid' => $uid, 'kind' => self::GROUP_KIND], 'LIMIT' => 1])->current();
      if ($row) {
         return (int)$row['id'];
      }
      $DB->insert(self::T_REQUEST, [
         'tickets_id'    => 0,
         'entities_id'   => (int)($_SESSION['glpiactive_entity'] ?? 0),
         'users_id'      => (int)Session::getLoginUserID(),
         'profiles_id'   => (int)($_SESSION['glpiactiveprofile']['id'] ?? 0),
         'kind'          => self::GROUP_KIND,
         'target'        => '',
         'signer_email'  => mb_substr($email, 0, 255),
         'status'        => 'draft',
         'sign_uid'      => $uid,
         'date_creation' => self::now(),
         'date_expire'   => self::now(self::linkDays() * DAY_TIMESTAMP),
      ]);
      return (int)$DB->insertId();
   }

   /**
    * Ajoute un document à l'enveloppe de son client, sans rien envoyer : l'envoi part à la fin (jobSend()).
    *
    * @param array  $payload  envoi à rejouer quand le client aura signé (comme celui du formulaire du ticket)
    * @param string $item_key ce qui distingue ce document dans l'envoi (un ticket, un bon) : pas de doublon
    * @return array{0:bool,1:string} préparé ou non, et pourquoi
    */
   static function addToGroup(string $key, string $email, string $kind, string $target, array $docs, int $tickets_id, array $payload, string $item_key): array {
      global $DB;
      if (!self::groupsReady()) {
         return [false, "la mise à jour du plugin n'est pas faite (Configuration > Plugins)"];
      }
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
         return [false, 'adresse du client invalide'];
      }
      if ($docs === []) {
         return [false, 'aucun document à faire signer'];
      }
      $uid = 'grp-' . $key . '-' . $item_key;
      if (countElementsInTable(self::T_REQUEST, ['sign_uid' => $uid]) > 0) {
         return [true, 'préparé'];
      }
      if (self::pendingOnTicket($tickets_id)) {
         return [false, 'une demande attend déjà la réponse du client sur ce ticket'];
      }
      $env = self::envelope($key, $email);
      if ($env <= 0) {
         return [false, "l'envoi n'a pas pu être préparé"];
      }
      $DB->insert(self::T_REQUEST, [
         'group_id'      => $env,
         'tickets_id'    => $tickets_id,
         'entities_id'   => (int)($_SESSION['glpiactive_entity'] ?? 0),
         'users_id'      => (int)Session::getLoginUserID(),
         'profiles_id'   => (int)($_SESSION['glpiactiveprofile']['id'] ?? 0),
         'kind'          => $kind,
         'target'        => $target,
         'payload'       => json_encode(PluginRpDepart::marquer($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
         'signer_email'  => mb_substr($email, 0, 255),
         'status'        => 'draft',
         'sign_uid'      => $uid,
         'date_creation' => self::now(),
         'date_expire'   => self::now(self::linkDays() * DAY_TIMESTAMP),
      ]);
      $id = (int)$DB->insertId();
      if ($id <= 0) {
         return [false, "la demande n'a pas pu être enregistrée"];
      }
      $stored = self::storeDocs($id, $docs);
      if ($stored === []) {
         self::dropRequest($id);
         return [false, 'le document à présenter est introuvable'];
      }
      self::addEvent(0, $id, 'Demande créée', getUserName((int)Session::getLoginUserID()) . ', ticket ' . $tickets_id . ', envoi en masse');
      foreach ($stored as $s) {
         self::addEvent(0, $id, 'Document présenté', $s['label'] . ', empreinte ' . substr($s['sha256'], 0, 12));
      }
      return [true, 'préparé'];
   }

   /**
    * Envoie ce qu'un envoi en masse a préparé : UN mail par client, avec tous ses documents.
    *
    * @return array une ligne par client : email, documents, tickets, ok, url (lien à transmettre quand ce GLPI
    *               n'envoie pas d'e-mails)
    */
   static function jobSend(string $key): array {
      global $DB;
      $out = [];
      if (!self::groupsReady() || !preg_match('/^[a-f0-9]{16}$/', $key)) {
         return $out;
      }
      $envs = iterator_to_array($DB->request([
         'FROM'  => self::T_REQUEST,
         'WHERE' => ['kind' => self::GROUP_KIND, 'status' => 'draft', 'sign_uid' => ['LIKE', 'grp-' . $key . '-%']],
         'ORDER' => 'id ASC',
      ]), false);
      foreach ($envs as $env) {
         $env_id = (int)$env['id'];
         $kids   = iterator_to_array($DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['group_id' => $env_id, 'status' => 'draft'], 'ORDER' => 'id ASC']), false);
         if ($kids === []) {
            self::dropRequest($env_id);
            continue;
         }
         $email   = (string)$env['signer_email'];
         $expire  = self::now(self::linkDays() * DAY_TIMESTAMP);
         $tickets = array_values(array_unique(array_map(static fn($k) => (int)$k['tickets_id'], $kids)));
         if (count($kids) === 1) {
            // Un seul document : une demande ordinaire, sans menu de documents.
            $one = (int)$kids[0]['id'];
            $DB->update(self::T_REQUEST, ['group_id' => 0, 'status' => 'pending', 'date_expire' => $expire, 'date_creation' => self::now(), 'sign_uid' => null], ['id' => $one]);
            self::dropRequest($env_id);
            $sent = self::sendLink($one, false);
         } else {
            $DB->update(self::T_REQUEST, ['status' => 'pending', 'date_expire' => $expire, 'date_creation' => self::now()], ['id' => $env_id]);
            $DB->update(self::T_REQUEST, ['status' => 'pending', 'date_expire' => $expire], ['group_id' => $env_id, 'status' => 'draft']);
            $sent = self::sendLink($env_id, false);
         }
         foreach ($kids as $k) {
            self::history((int)$k['tickets_id'], 'Signature à distance : lien envoyé à ' . $email
               . (count($kids) > 1 ? ' (envoi groupé : ' . count($kids) . ' documents)' : ''));
         }
         $out[] = ['email' => $email, 'documents' => count($kids), 'tickets' => $tickets, 'ok' => $sent, 'url' => $sent ? '' : self::$last_url];
      }
      unset($_SESSION[self::SESSION_JOBS][$key]);
      return $out;
   }

   /** Documents (encore ouverts, ou tous hors préparation) d'une enveloppe, et leurs tickets. @return array{0:array,1:int[]} */
   private static function groupDocs(int $env_id, bool $open_only = true): array {
      global $DB;
      $docs    = [];
      $tickets = [];
      $status  = $open_only ? ['pending', 'opened', 'verified'] : ['<>', 'draft'];
      foreach ($DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['group_id' => $env_id, 'status' => $status], 'ORDER' => 'id ASC']) as $k) {
         foreach ((array)json_decode((string)$k['docs'], true) as $d) {
            $docs[] = $d;
         }
         $tickets[] = (int)$k['tickets_id'];
      }
      return [$docs, array_values(array_unique($tickets))];
   }

   /** Nombre de documents d'une enveloppe (hors préparation). */
   static function groupSize(int $env_id): int {
      return $env_id > 0 ? countElementsInTable(self::T_REQUEST, ['group_id' => $env_id, 'status' => ['<>', 'draft']]) : 0;
   }

   /** Mention « envoi groupé » d'un document, dans le bloc du ticket. */
   private static function groupBadge(array $r): string {
      $n = (int)($r['group_id'] ?? 0) > 0 ? self::groupSize((int)$r['group_id']) : 0;
      return $n > 1
         ? " <span class='badge bg-azure-lt ms-1' title=\"Un seul mail et un seul code pour ces documents\">Envoi groupé · " . $n . ' documents</span>'
         : '';
   }

   /** Étape d'une demande ; pour une enveloppe, inscrite aussi au journal de chacun de ses documents encore ouverts. */
   private static function groupEvent(array $r, string $step, string $detail = ''): void {
      self::addEvent(0, (int)$r['id'], $step, $detail);
      if ((string)($r['kind'] ?? '') === self::GROUP_KIND) {
         self::kidsEvent((int)$r['id'], $step, $detail);
      }
   }

   private static function kidsEvent(int $env_id, string $step, string $detail = ''): void {
      global $DB;
      foreach ($DB->request(['SELECT' => ['id'], 'FROM' => self::T_REQUEST, 'WHERE' => ['group_id' => $env_id, 'status' => ['pending', 'opened', 'verified']]]) as $k) {
         self::addEvent(0, (int)$k['id'], $step, $detail);
      }
   }

   /** Les documents encore ouverts d'une enveloppe suivent son état (envoyée, ouverte, code validé). */
   private static function groupStatus(int $env_id, string $status): void {
      global $DB;
      $DB->update(self::T_REQUEST, ['status' => $status], ['group_id' => $env_id, 'status' => ['pending', 'opened', 'verified']]);
   }

   private static function isOpen(array $r): bool {
      return in_array((string)($r['status'] ?? ''), ['pending', 'opened', 'verified'], true);
   }

   /** Contrôle départ : demandes dont un PC attend sa validation, déjà regardées par cette page. */
   private static array $waiting = [];

   /**
    * Contrôle départ : le PC n'est pas encore validé, le document n'est pas à signer maintenant. Le lien resservira. Pour
    * un envoi groupé : vrai quand tous les documents encore à signer attendent.
    */
   private static function waiting(array $r): bool {
      $id = (int)$r['id'];
      if (!isset(self::$waiting[$id])) {
         if ((string)($r['kind'] ?? '') === self::GROUP_KIND) {
            $open = array_filter(self::groupKids($id), self::isOpen(...));
            self::$waiting[$id] = $open !== [] && array_filter($open, static fn(array $k): bool => !self::waiting($k)) === [];
         } else {
            self::$waiting[$id] = self::isOpen($r) && PluginRpDepart::demandeBloquee($r);
         }
      }
      return self::$waiting[$id];
   }

   /** Contrôle départ : pourquoi cette demande ne se relance pas encore. Vide : rien ne l'empêche. */
   static function reminderRefusal(int $id): string {
      global $DB;
      $r = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $id]])->current();
      if ($r && (int)($r['group_id'] ?? 0) > 0) {
         return self::reminderRefusal((int)$r['group_id']);
      }
      return $r && self::waiting($r)
         ? "Pas de relance pour l'instant : un PC attend encore sa validation (Contrôle départ). Le lien déjà envoyé fonctionnera dès qu'il sera validé."
         : '';
   }

   /** Documents d'une enveloppe, dans l'ordre d'envoi (hors préparation). */
   private static function groupKids(int $env_id): array {
      global $DB;
      return iterator_to_array($DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['group_id' => $env_id, 'status' => ['<>', 'draft']], 'ORDER' => 'id ASC']), false);
   }

   /**
    * Une enveloppe dont plus aucun document n'attend : close, technicien prévenu UNE fois (ce qui est signé,
    * refusé, annulé), et copie au client s'il l'a demandée.
    */
   private static function groupCheck(int $env_id): void {
      global $DB;
      $env = $env_id > 0 ? $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $env_id, 'kind' => self::GROUP_KIND]])->current() : null;
      if (!$env || !self::isOpen($env)) {
         return;
      }
      $kids = self::groupKids($env_id);
      foreach ($kids as $k) {
         if (self::isOpen($k)) {
            return;
         }
      }
      $count  = array_count_values(array_map(static fn($k) => (string)$k['status'], $kids));
      $status = !empty($count['signed']) ? 'signed' : (!empty($count['refused']) ? 'refused' : 'cancelled');
      $DB->update(self::T_REQUEST, [
         'status'      => $status,
         'date_signed' => $status === 'signed' ? self::now() : null,
         // Annulée : le lien ne sert plus. Signée ou refusée : le client peut encore revoir ses documents.
         'token_hash'  => $status === 'cancelled' ? null : $env['token_hash'],
      ], ['id' => $env_id]);
      self::addEvent(0, $env_id, 'Envoi groupé terminé', (int)($count['signed'] ?? 0) . ' signé(s), ' . (int)($count['refused'] ?? 0) . ' refusé(s)');
      if ($status === 'cancelled') {
         return;
      }
      $rows = [];
      foreach ($kids as $k) {
         $ref    = implode(', ', array_filter(array_column((array)json_decode((string)$k['result'], true), 'reference')));
         $reason = (string)$k['status'] === 'refused' ? trim((string)$k['refuse_reason']) : '';
         $rows[] = [self::itemLabel($k), self::statusLabel((string)$k['status']) . ($ref !== '' ? ' (' . $ref . ')' : '') . ($reason !== '' ? ' : ' . $reason : '')];
      }
      self::notifyTech($env, 'Signature à distance terminée : ' . (int)($count['signed'] ?? 0) . ' document(s) signé(s) sur ' . count($kids),
         'Envoi groupé terminé', 'Le client a terminé :', array_merge([['Client', (string)$env['signer_email']]], $rows));
      $state = (array)json_decode((string)$env['result'], true);
      if (!empty($state['copy']) && !empty($count['signed'])) {
         self::sendGroupCopy($env, $kids);
      }
   }

   /** Copie demandée par le client : UN mail, tous ses documents signés en pièces jointes. */
   private static function sendGroupCopy(array $env, array $kids): void {
      $files = [];
      $names = [];
      foreach ($kids as $k) {
         if ((string)$k['status'] !== 'signed') {
            continue;
         }
         foreach ((array)json_decode((string)$k['result'], true) as $m) {
            $cls  = 'Plugin' . ucfirst((string)($m['plugin'] ?? '')) . 'Proof';
            $file = class_exists($cls) ? $cls::signedFile((int)($m['id'] ?? 0)) : '';
            if ($file !== '' && !in_array($file, $files, true)) {
               $files[] = $file;
               $names[] = (string)($m['name'] ?? basename($file));
            }
         }
      }
      if ($files === []) {
         return;
      }
      $list = '<ul style="margin:0;padding-left:20px">'
         . implode('', array_map(static fn($n) => '<li style="margin:0 0 4px">' . htmlspecialchars($n, ENT_QUOTES) . '</li>', $names)) . '</ul>';
      [$subject, $html, $text] = self::templateMail('tpl_copy', ['signature.documents' => implode(', ', $names)] + self::mailTags($env), ['signature.liste' => $list]);
      $ok = self::mail((string)$env['signer_email'], $subject, $html, $files, $text);
      self::addEvent(0, (int)$env['id'], $ok ? 'Copie envoyée' : 'Copie non envoyée', count($files) . ' document(s)');
      if ($ok) {
         $state = (array)json_decode((string)$env['result'], true);
         $state['copy_sent'] = 1;
         global $DB;
         $DB->update(self::T_REQUEST, ['result' => json_encode($state)], ['id' => (int)$env['id']]);
      }
   }

   /** Libellé d'un document d'un envoi groupé (ses documents, réunis). */
   private static function itemLabel(array $k): string {
      $labels = array_filter(array_map(static fn($d) => (string)($d['label'] ?? ''), (array)json_decode((string)$k['docs'], true)), static fn($l) => $l !== '');
      return $labels !== [] ? implode(' + ', $labels) : 'Document';
   }

   /** Retire une demande jamais envoyée (envoi en masse interrompu) : sa ligne, son journal, ses documents. */
   private static function dropRequest(int $id): void {
      global $DB;
      if ($id <= 0) {
         return;
      }
      $dir = self::requestDir($id);
      if (is_dir($dir)) {
         foreach ((array)glob($dir . '/*') as $f) {
            @unlink((string)$f);
         }
         @rmdir($dir);
      }
      $DB->delete(self::T_EVENT, ['signrequests_id' => $id, 'proofs_id' => 0]);
      $DB->delete(self::T_REQUEST, ['id' => $id]);
   }

   private static function requestDir(int $id, bool $create = false): string {
      $dir = GLPI_PLUGIN_DOC_DIR . '/rp/esign/' . $id;
      if ($create && !is_dir($dir)) {
         @mkdir($dir, 0770, true);
      }
      return $dir;
   }

   private static function publicUrl(string $token): string {
      global $CFG_GLPI;
      $base = rtrim((string)($CFG_GLPI['url_base'] ?? ''), '/');
      return $base . '/plugins/rp/sign.php?t=' . $token;
   }

   /** (Re)génère le lien — l'ancien cesse de fonctionner — et l'envoie avec le modèle « demande de signature ». */
   static function sendLink(int $id, bool $reminder): bool {
      global $DB;
      $r = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $id]])->current();
      // Document d'un envoi groupé : c'est l'enveloppe qui porte le lien, pour tous ses documents.
      if ($r && (int)($r['group_id'] ?? 0) > 0) {
         return self::sendLink((int)$r['group_id'], $reminder);
      }
      // Pas de relance vers un document qui ne se signe pas encore (Contrôle départ) : l'ancien lien resservira.
      if (!$r || !in_array($r['status'], ['pending', 'opened', 'verified'], true) || ($reminder && self::waiting($r))) {
         self::$last_url = '';
         return false;
      }
      $token = bin2hex(random_bytes(32));
      $DB->update(self::T_REQUEST, [
         'token_hash'    => hash('sha256', $token),
         'access_hash'   => null,
         'code_hash'     => null,
         'code_tries'    => 0,
         'status'        => 'pending',
         'date_reminder' => self::now(),
      ], ['id' => $id]);
      if ((string)$r['kind'] === self::GROUP_KIND) {
         self::groupStatus($id, 'pending');
      }

      $url = self::publicUrl($token);
      self::$last_url = $url;
      [$subject, $html, $text] = self::templateMail('tpl_request', self::mailTags($r) + [
         'signature.lien'     => $url,
         'signature.validite' => date('d/m/Y à H:i', strtotime((string)$r['date_expire'])),
         'signature.rappel'   => $reminder ? '1' : '',
      ]);
      $ok = self::mail((string)$r['signer_email'], $subject, $html, [], $text);
      self::groupEvent($r, $reminder ? 'Relance envoyée' : 'Lien envoyé', ($ok ? 'à ' : 'échec vers ') . (string)$r['signer_email']);
      return $ok;
   }

   /** Balises communes aux modèles de mail. */
   private static function mailTags(array $r): array {
      $docs    = (array)json_decode((string)$r['docs'], true);
      $tickets = [(int)$r['tickets_id']];
      // Envoi groupé : tous les documents encore à signer, et leurs tickets.
      if ((string)($r['kind'] ?? '') === self::GROUP_KIND) {
         [$docs, $tickets] = self::groupDocs((int)$r['id']);
         if ($docs === []) {
            [$docs, $tickets] = self::groupDocs((int)$r['id'], false);
         }
      }
      $ticket = new Ticket();
      return [
         'signature.documents'    => implode(', ', array_map(static fn($d) => (string)$d['label'], $docs)),
         'signature.technicien'   => (string)getUserName((int)$r['users_id']),
         'signature.destinataire' => trim((string)$r['signer_name']),
         'ticket.id'              => implode(', ', $tickets),
         'ticket.title'           => count($tickets) === 1 && $ticket->getFromDB((int)$tickets[0]) ? (string)$ticket->fields['name'] : '',
      ];
   }

   /**
    * Ce GLPI envoie-t-il des e-mails ? (Configuration > Notifications.)
    *
    * Sur une instance d'essai où ils sont coupés, la signature à distance reste essayable : le lien est montré
    * au technicien, et le code affiché sur la page du client. Jamais quand les e-mails sont actifs.
    */
   static function mailOn(): bool {
      global $CFG_GLPI;
      return !empty($CFG_GLPI['use_notifications']) && !empty($CFG_GLPI['notifications_mailing']);
   }

   static function lastUrl(): string {
      return self::$last_url;
   }

   /**
    * Envoi direct par la messagerie de GLPI.
    *
    * @param string $html corps complet, déjà habillé (modèle de notification)
    * @param string $text corps texte ; déduit du HTML s'il est vide
    */
   private static function mail(string $to, string $subject, string $html, array $attachments = [], string $text = ''): bool {
      global $CFG_GLPI;
      try {
         if (!self::mailOn()) {
            return false;
         }
         if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
         }
         $from      = trim((string)($CFG_GLPI['from_email'] ?? '')) ?: (string)($CFG_GLPI['admin_email'] ?? '');
         $from_name = trim((string)($CFG_GLPI['from_email_name'] ?? '')) ?: (string)($CFG_GLPI['admin_email_name'] ?? 'GLPI');
         if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return false;
         }
         $m = new GLPIMailer();
         $m->addCustomHeader('X-Auto-Response-Suppress: OOF, DR, NDR, RN, NRN');
         $e = $m->getEmail();
         $e->from(new \Symfony\Component\Mime\Address($from, $from_name));
         $e->to($to);
         foreach ($attachments as $path) {
            if (is_file($path)) {
               $e->attachFromPath($path);
            }
         }
         $m->Subject = $subject;
         $m->Body    = PluginRpMailtemplate::embedImages($e, $html);
         $m->AltBody = $text !== '' ? $text : PluginRpMailtemplate::text($html);
         return (bool)$m->send();
      } catch (\Throwable $ex) {
         self::log('mail : ' . $ex->getMessage());
         return false;
      }
   }

   static function cancelRequest(int $id): bool {
      global $DB;
      $r = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $id]])->current();
      if (!$r || !in_array($r['status'], ['pending', 'opened', 'verified'], true)) {
         return false;
      }
      $DB->update(self::T_REQUEST, ['status' => 'cancelled', 'token_hash' => null, 'access_hash' => null], ['id' => $id]);
      self::addEvent(0, $id, 'Demande annulée', getUserName((int)Session::getLoginUserID()));
      if ((string)$r['kind'] === self::GROUP_KIND) {
         // L'enveloppe entière : chacun de ses documents encore en attente.
         foreach ($DB->request(['SELECT' => ['id'], 'FROM' => self::T_REQUEST, 'WHERE' => ['group_id' => $id, 'status' => ['pending', 'opened', 'verified']]]) as $k) {
            self::cancelRequest((int)$k['id']);
         }
         return true;
      }
      self::history((int)$r['tickets_id'], 'Signature à distance : demande annulée (' . (string)$r['signer_email'] . ')');
      // Un document d'un envoi groupé : les autres restent à signer ; l'enveloppe se ferme avec le dernier.
      if ((int)($r['group_id'] ?? 0) > 0) {
         self::groupCheck((int)$r['group_id']);
      }
      return true;
   }

   static function statusLabel(string $s): string {
      $map = [
         'pending'   => 'Envoyée',
         'opened'    => 'Ouverte par le client',
         'verified'  => 'Code validé',
         'signed'    => 'Signée',
         'refused'   => 'Refusée',
         'cancelled' => 'Annulée',
         'expired'   => 'Expirée',
         'draft'     => 'En préparation',
      ];
      return $map[$s] ?? $s;
   }

   /**
    * Fin d'une demande à distance : retour au ticket.
    *
    * Le formulaire part le plus souvent par la file d'envoi (un `fetch`), qui recharge la page elle-même. Une
    * redirection y serait suivie en coulisse : le message de confirmation serait consommé par cette page que
    * personne ne voit. On ne redirige donc que pour une vraie navigation ; sinon la réponse reste vide et le
    * message attend le rechargement.
    */
   static function backToTicket(): void {
      if ((string)($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate') === 'navigate') {
         Html::back();
      }
   }

   /** Le technicien peut-il voir cette preuve ? Celui qui voit le ticket voit ses signatures. */
   static function canSee(array $p): bool {
      if ((int)($p['tickets_id'] ?? 0) > 0) {
         $t = new Ticket();
         return $t->getFromDB((int)$p['tickets_id']) && $t->canViewItem();
      }
      return true;
   }


   // ======================================================================
   //  Signature à distance : rejeu de l'envoi du technicien
   // ======================================================================

   /** Traitements que ce plugin sait rejouer. */
   private static function targets(): array {
      if (self::PLUGIN === 'rp') {
         return ['report' => PLUGIN_RP_DIR . '/front/cripdf.form.php'];
      }
      return [
         'bl'             => PLUGIN_GESTION_DIR . '/front/traitement.php',
         'combined'       => PLUGIN_GESTION_DIR . '/front/traitement_combined.php',
         'combined_multi' => PLUGIN_GESTION_DIR . '/front/traitement_combined_multi.php',
      ];
   }

   /**
    * Rejoue l'envoi enregistré, avec le nom du client pour signature.
    *
    * @return array preuves produites (toutes classes confondues), vide en cas d'échec
    */
   private static function replay(array $r, string $name, string $png_data_url, bool $copy): array {
      $targets = self::targets();
      $file    = $targets[(string)$r['target']] ?? '';
      $payload = json_decode((string)$r['payload'], true);
      if ($file === '' || !is_file($file) || !is_array($payload)) {
         return [];
      }

      $payload['name']         = $name;
      $payload['url']          = $png_data_url;
      $payload['url_rapport']  = $png_data_url;
      $payload['email']        = (string)$r['signer_email'];
      $payload['mailtoclient'] = $copy ? 1 : 0;

      global $DB;
      $journey = [];
      foreach ($DB->request(['FROM' => self::T_EVENT, 'WHERE' => ['signrequests_id' => (int)$r['id']], 'ORDER' => 'id ASC']) as $ev) {
         $journey[] = ['date' => (string)$ev['date_event'], 'step' => (string)$ev['step'], 'detail' => (string)$ev['detail']];
      }

      $GLOBALS['PLUGIN_ESIGN_CONTEXT'] = [
         'owner'      => self::PLUGIN,
         'request_id' => (int)$r['id'],
         'label'      => 'demande ' . self::REF_PREFIX . '-D' . (int)$r['id'],
         'ip'         => self::clientIp(),
         'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
         'journey'    => $journey,
         // Imprimé à côté de « Signature » sur le PDF, comme pour une signature recueillie par l'application.
         'signed_label' => date('d/m/Y H:i', strtotime(self::now())),
      ];
      $GLOBALS['PLUGIN_ESIGN_CREATED'] = [];

      $backup_post = $_POST;
      $backup_get  = $_GET;
      $cwd         = getcwd();
      $level       = ob_get_level();
      try {
         self::openSession((int)$r['users_id'], (int)$r['profiles_id'], (int)$r['entities_id']);
         $_POST = $payload;
         $_GET  = [];
         ob_start();
         @chdir(dirname($file));
         if (self::PLUGIN === 'rp') {
            $GLOBALS['PLUGIN_RP_PDF_EMBEDDED'] = true;
         }
         self::includeIsolated($file);
      } catch (\Throwable $e) {
         // Une redirection de fin de traitement arrive ici : ce n'est pas un échec, les preuves font foi.
         if (!($e instanceof \Glpi\Exception\RedirectException)) {
            self::log('rejeu demande ' . (int)$r['id'] . ' : ' . get_class($e) . ' ' . $e->getMessage());
         }
      } finally {
         // Le traitement a pu écrire (un PDF destiné à l'écran du technicien), fermer un tampon de trop ou poser
         // ses en-têtes : rien de tout cela ne doit atteindre le client.
         while (ob_get_level() > $level) {
            ob_end_clean();
         }
         while (ob_get_level() < $level) {
            ob_start();
         }
         unset($GLOBALS['PLUGIN_RP_PDF_EMBEDDED'], $GLOBALS['PLUGIN_ESIGN_CONTEXT']);
         $_POST = $backup_post;
         $_GET  = $backup_get;
         if ($cwd !== false) {
            @chdir($cwd);
         }
         // Reprise de fin de traitement tant que la session du technicien est ouverte : l'historique de la fiche
         // du document porte ainsi sa date et son auteur, comme la ligne du ticket.
         foreach (['Plugin' . 'RpProof', 'Plugin' . 'GestionProof'] as $cls) {
            try {
               if (class_exists($cls)) {
                  $cls::resync();
               }
            } catch (\Throwable $e) {
               self::log('rejeu, reprise : ' . $e->getMessage());
            }
         }
         self::closeSession();
         if (!headers_sent()) {
            header_remove();
            http_response_code(200);
            self::baseHeaders();
         }
      }

      $made = (array)($GLOBALS['PLUGIN_ESIGN_CREATED'] ?? []);
      foreach (['Plugin' . 'RpProof', 'Plugin' . 'GestionProof'] as $cls) {
         if (class_exists($cls)) {
            $cls::resync();
         }
      }
      return $made;
   }

   /** Le traitement rejoué garde ses variables pour lui. */
   private static function includeIsolated(string $file): void {
      include $file;
   }

   /** Session du technicien qui a fait la demande, le temps du rejeu : mêmes droits, même profil, même entité. */
   private static function openSession(int $users_id, int $profiles_id, int $entities_id): void {
      $auth = new Auth();
      $auth->auth_succeded = true;
      $auth->user = new User();
      if (!$auth->user->getFromDB($users_id)) {
         throw new \RuntimeException('technicien introuvable');
      }
      if ((new \ReflectionMethod('Session', 'init'))->getNumberOfParameters() > 1) {
         Session::init($auth, true);   // GLPI 12 : session temporaire, aucune connexion enregistrée
      } else {
         Session::init($auth);
      }
      if ($profiles_id > 0 && isset($_SESSION['glpiprofiles'][$profiles_id])) {
         Session::changeProfile($profiles_id);
      }
      if ($entities_id >= 0) {
         Session::changeActiveEntities($entities_id, true);
      }
   }

   /** Le client ne doit JAMAIS repartir avec la session du technicien. */
   private static function closeSession(): void {
      try {
         Session::destroy();
      } catch (\Throwable $e) {
         $_SESSION = [];
      }
      if (!headers_sent()) {
         header_remove('Set-Cookie');
      }
   }

   // ======================================================================
   //  Signature à distance : la page du client (sans compte GLPI)
   // ======================================================================

   static function publicPage(): void {
      global $DB;

      self::baseHeaders();

      if (!self::ready()) {
         self::render('Lien indisponible', '<p>Ce service n\'est pas disponible pour le moment.</p>');
         return;
      }
      $token = strtolower((string)($_POST['t'] ?? $_GET['t'] ?? ''));
      if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
         self::render('Lien invalide', '<p>Ce lien n\'est pas valide. Utilisez le dernier e-mail reçu.</p>');
         return;
      }
      $r = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['token_hash' => hash('sha256', $token)], 'LIMIT' => 1])->current();
      if (!$r) {
         self::render('Lien invalide', '<p>Ce lien n\'est plus valide. Utilisez le dernier e-mail reçu, ou demandez un nouvel envoi.</p>');
         return;
      }
      $id     = (int)$r['id'];
      $action = (string)($_POST['a'] ?? $_GET['a'] ?? '');
      $open   = in_array($r['status'], ['pending', 'opened', 'verified'], true);

      // Envoi groupé : un lien, un code, et un menu des documents (chacun se signe à part).
      if ((string)($r['kind'] ?? '') === self::GROUP_KIND) {
         self::publicGroup($r, $token, $action);
         return;
      }

      if ($open && (string)$r['date_expire'] < self::now()) {
         $DB->update(self::T_REQUEST, ['status' => 'expired'], ['id' => $id]);
         self::addEvent(0, $id, 'Lien expiré', 'non signé au ' . date('d/m/Y', strtotime(self::now())));
         self::history((int)$r['tickets_id'], 'Signature à distance : lien expiré sans signature (' . (string)$r['signer_email'] . ')');
         $r['status'] = 'expired';
         $open = false;
      }
      if ($r['status'] === 'expired') {
         self::render('Lien expiré', '<p>Ce lien n\'est plus valable. Demandez un nouvel envoi à votre interlocuteur.</p>');
         return;
      }
      if ($r['status'] === 'cancelled') {
         self::render('Demande annulée', '<p>Cette demande de signature a été annulée.</p>');
         return;
      }
      if ($r['status'] === 'refused') {
         self::render('Signature refusée', '<p>Vous avez refusé de signer. Votre interlocuteur est prévenu.</p>');
         return;
      }

      // PC pas encore validé : page d'attente, sans raison ni nom. Un client qui vient de signer est toujours entendu.
      $answers = $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['sign', 'refuse'], true) && self::hasAccess($r);
      if ($open && !$answers && self::waiting($r)) {
         self::render('Document pas encore prêt', '<p>Ce document n\'est pas encore prêt à être signé. Rouvrez ce lien un peu plus tard : il reste valable.</p>');
         return;
      }

      if ($open && empty($r['date_opened'])) {
         $DB->update(self::T_REQUEST, [
            'date_opened' => self::now(),
            'status'      => 'opened',
            'ip'          => self::clientIp(),
            'user_agent'  => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
         ], ['id' => $id]);
         self::addEvent(0, $id, 'Lien ouvert', self::clientIp() . ', ' . self::device());
         $r['status'] = 'opened';
      }

      // ---- Étape 1 : le code ------------------------------------------------
      if (!self::hasAccess($r)) {
         if ($r['status'] === 'signed') {
            self::render('Document déjà signé', '<p>Ce document a été signé le ' . date('d/m/Y à H:i', strtotime((string)$r['date_signed'])) . '.</p>');
            return;
         }
         $error = '';
         if ($action === 'code' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $error = self::checkCode($r, preg_replace('/\D/', '', (string)($_POST['code'] ?? '')), $token);
            if ($error === '') {
               header('Location: ' . self::selfUrl($token));
               return;
            }
            $r = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $id]])->current();
         }
         $need = empty($r['code_hash']) || (string)$r['code_expire'] < self::now() || (int)$r['code_tries'] >= self::CODE_TRIES
              || !self::mailOn();
         if (($action === 'resend' && $_SERVER['REQUEST_METHOD'] === 'POST') || ($need && $error === '')) {
            $error = self::sendCode($r, $token);
         }
         self::render('Confirmez que c\'est bien vous', self::viewCode($r, $token, $error), 1);
         return;
      }

      // ---- Après la signature : documents signés ------------------------------
      if ($r['status'] === 'signed') {
         if ($action === 'signed') {
            self::streamSigned($r, (int)($_GET['n'] ?? 0));
            return;
         }
         self::render(count((array)json_decode((string)$r['result'], true)) > 1 ? 'Signature des documents terminée' : 'Signature du document terminée',
            self::viewDone($r, $token), 0);
         return;
      }

      // ---- Étapes 2 et 3 : lecture, signature ---------------------------------
      $docs = (array)json_decode((string)$r['docs'], true);

      if ($action === 'doc') {
         $n = (int)($_GET['n'] ?? 0);
         if (!isset($docs[$n])) {
            http_response_code(404);
            return;
         }
         $path = self::requestDir($id) . '/' . basename((string)$docs[$n]['file']);
         if (!is_file($path)) {
            http_response_code(404);
            return;
         }
         // Le document est affiché dans la page : une seule ligne au journal, même s'il est rechargé.
         if (countElementsInTable(self::T_EVENT, ['signrequests_id' => $id, 'step' => 'Document affiché', 'detail' => (string)$docs[$n]['label']]) === 0) {
            self::addEvent(0, $id, 'Document affiché', (string)$docs[$n]['label']);
         }
         header('Content-Type: application/pdf');
         header('X-Frame-Options: SAMEORIGIN');
         header('Content-Disposition: inline; filename="' . self::fileSlug((string)$docs[$n]['label']) . '.pdf"');
         header('Content-Length: ' . filesize($path));
         readfile($path);
         return;
      }

      if ($action === 'refuse' && $_SERVER['REQUEST_METHOD'] === 'POST') {
         $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255);
         $DB->update(self::T_REQUEST, ['status' => 'refused', 'refuse_reason' => $reason, 'access_hash' => null], ['id' => $id]);
         self::addEvent(0, $id, 'Signature refusée', $reason !== '' ? $reason : 'sans motif');
         self::history((int)$r['tickets_id'], 'Signature à distance : refusée par ' . (string)$r['signer_email'] . ($reason !== '' ? ' (' . $reason . ')' : ''));
         self::notifyTech($r, 'Signature refusée, ticket ' . (int)$r['tickets_id'], 'Signature refusée', 'Le client a refusé de signer :', [
            ['Document', self::itemLabel($r)],
            ['Client', (string)$r['signer_email']],
            ['Motif', $reason],
         ]);
         self::render('Signature refusée', '<p>Votre refus est enregistré. Vous pouvez quitter cette page.</p>');
         return;
      }

      $error = '';
      if ($action === 'sign' && $_SERVER['REQUEST_METHOD'] === 'POST') {
         $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? '')));
         $png  = (string)($_POST['sig'] ?? '');
         if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $error = 'Indiquez votre nom et votre prénom.';
         } elseif (empty($_POST['approve'])) {
            $error = 'Cochez la case pour approuver le document.';
         } elseif (self::signatureBytes($png) === '' || strlen($png) > 400000) {
            $error = 'La signature n\'a pas pu être préparée. Rechargez la page et réessayez.';
         } else {
            self::addEvent(0, $id, 'Lecture confirmée', '« J\'ai lu le document et je l\'approuve », nom saisi : ' . $name);
            $made = self::replay($r, $name, $png, !empty($_POST['copy']));
            if ($made === []) {
               self::addEvent(0, $id, 'Signature non aboutie', 'le document n\'a pas pu être produit');
               $error = 'La signature n\'a pas pu être enregistrée. Réessayez dans un instant.';
            } else {
               $DB->update(self::T_REQUEST, [
                  'status'      => 'signed',
                  'date_signed' => self::now(),
                  'signer_name' => mb_substr($name, 0, 255),
                  'result'      => json_encode($made, JSON_UNESCAPED_UNICODE),
               ], ['id' => $id]);
               self::notifyTech($r, 'Document signé, ticket ' . (int)$r['tickets_id'], 'Document signé', 'Le client a signé à distance :', [
                  ['Document', self::itemLabel($r)],
                  ['Client', $name . ' (' . (string)$r['signer_email'] . ')'],
                  ['Preuves', implode(', ', array_column($made, 'reference'))],
               ]);
               header('Location: ' . self::selfUrl($token));
               return;
            }
         }
      }

      if (($_GET['s'] ?? '') === 'sign' || $error !== '') {
         self::render('Signature', self::viewSign($r, $token, $error), 3);
         return;
      }
      self::render('Lecture', self::viewRead($r, $token, $docs), 2);
   }

   // ---- Page du client : envoi groupé -------------------------------------------

   /**
    * Envoi groupé : un lien et un code pour tous les documents ; un menu à gauche dit ce qui est signé et ce qui
    * reste à signer, et chaque document se lit et se signe (ou se refuse) à part.
    */
   private static function publicGroup(array $r, string $token, string $action): void {
      global $DB;
      $id    = (int)$r['id'];
      $names = [1 => 'Vérification', 2 => 'Lecture et signature'];

      if ((string)$r['status'] === 'draft') {
         self::render('Lien invalide', '<p>Ce lien n\'est pas valide. Utilisez le dernier e-mail reçu.</p>');
         return;
      }
      if (self::isOpen($r) && (string)$r['date_expire'] < self::now()) {
         $when = date('d/m/Y', strtotime(self::now()));
         foreach (self::groupKids($id) as $k) {
            if (self::isOpen($k)) {
               $DB->update(self::T_REQUEST, ['status' => 'expired'], ['id' => (int)$k['id']]);
               self::addEvent(0, (int)$k['id'], 'Lien expiré', 'non signé au ' . $when);
               self::history((int)$k['tickets_id'], 'Signature à distance : lien expiré sans signature (' . (string)$k['signer_email'] . ')');
            }
         }
         $DB->update(self::T_REQUEST, ['status' => 'expired'], ['id' => $id]);
         self::addEvent(0, $id, 'Lien expiré', 'non signé au ' . $when);
         $r['status'] = 'expired';
      }
      if ($r['status'] === 'expired') {
         self::render('Lien expiré', '<p>Ce lien n\'est plus valable. Demandez un nouvel envoi à votre interlocuteur.</p>');
         return;
      }
      if ($r['status'] === 'cancelled') {
         self::render('Demande annulée', '<p>Cette demande de signature a été annulée.</p>');
         return;
      }
      if (self::isOpen($r) && empty($r['date_opened'])) {
         $DB->update(self::T_REQUEST, [
            'date_opened' => self::now(),
            'status'      => 'opened',
            'ip'          => self::clientIp(),
            'user_agent'  => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
         ], ['id' => $id]);
         self::groupStatus($id, 'opened');
         self::groupEvent($r, 'Lien ouvert', self::clientIp() . ', ' . self::device());
         $r['status'] = 'opened';
      }

      // ---- Étape 1 : le code, le même pour tous les documents ----------------
      if (!self::hasAccess($r)) {
         if (!self::isOpen($r)) {
            self::render('Documents déjà traités', '<p>Ces documents ont été traités le '
               . date('d/m/Y à H:i', strtotime((string)($r['date_signed'] ?: $r['date_opened']))) . '.</p>');
            return;
         }
         $error = '';
         if ($action === 'code' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $error = self::checkCode($r, preg_replace('/\D/', '', (string)($_POST['code'] ?? '')), $token);
            if ($error === '') {
               self::groupStatus($id, 'verified');
               self::kidsEvent($id, 'Code validé', 'envoi groupé');
               header('Location: ' . self::selfUrl($token));
               return;
            }
            $r = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $id]])->current();
         }
         $need = empty($r['code_hash']) || (string)$r['code_expire'] < self::now() || (int)$r['code_tries'] >= self::CODE_TRIES
              || !self::mailOn();
         if (($action === 'resend' && $_SERVER['REQUEST_METHOD'] === 'POST') || ($need && $error === '')) {
            $error = self::sendCode($r, $token);
            if ($error === '') {
               self::kidsEvent($id, self::$shown_code !== '' ? 'Code affiché' : 'Code envoyé', 'envoi groupé');
            }
         }
         self::render('Confirmez que c\'est bien vous', self::viewCode($r, $token, $error), 1, $names);
         return;
      }

      $kids = self::groupKids($id);
      $n    = (int)($_POST['n'] ?? $_GET['n'] ?? -1);
      $kid  = $kids[$n] ?? null;

      if ($action === 'doc') {
         $docs = $kid && !self::waiting($kid) ? (array)json_decode((string)$kid['docs'], true) : [];
         $d    = (int)($_GET['d'] ?? 0);
         $path = isset($docs[$d]) ? self::requestDir((int)$kid['id']) . '/' . basename((string)$docs[$d]['file']) : '';
         if ($path === '' || !is_file($path)) {
            http_response_code(404);
            return;
         }
         if (countElementsInTable(self::T_EVENT, ['signrequests_id' => (int)$kid['id'], 'step' => 'Document affiché', 'detail' => (string)$docs[$d]['label']]) === 0) {
            self::addEvent(0, (int)$kid['id'], 'Document affiché', (string)$docs[$d]['label']);
         }
         header('Content-Type: application/pdf');
         header('X-Frame-Options: SAMEORIGIN');
         header('Content-Disposition: inline; filename="' . self::fileSlug((string)$docs[$d]['label']) . '.pdf"');
         header('Content-Length: ' . filesize($path));
         readfile($path);
         return;
      }
      if ($action === 'signed') {
         if (!$kid || (string)$kid['status'] !== 'signed') {
            http_response_code(404);
            return;
         }
         self::streamSigned($kid, (int)($_GET['m'] ?? 0));
         return;
      }

      $error = '';
      if ($kid && self::isOpen($kid) && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'refuse') {
         $reason = mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255);
         $DB->update(self::T_REQUEST, ['status' => 'refused', 'refuse_reason' => $reason], ['id' => (int)$kid['id']]);
         self::addEvent(0, (int)$kid['id'], 'Signature refusée', $reason !== '' ? $reason : 'sans motif');
         self::history((int)$kid['tickets_id'], 'Signature à distance : refusée par ' . (string)$kid['signer_email'] . ($reason !== '' ? ' (' . $reason . ')' : ''));
         self::groupCheck($id);
         header('Location: ' . self::selfUrl($token, '&n=' . self::nextOpen(self::groupKids($id), $n)));
         return;
      }
      if ($kid && self::isOpen($kid) && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'sign') {
         $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? '')));
         $png  = (string)($_POST['sig'] ?? '');
         if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $error = 'Indiquez votre nom et votre prénom.';
         } elseif (empty($_POST['approve'])) {
            $error = 'Cochez la case pour approuver le document.';
         } elseif (self::signatureBytes($png) === '' || strlen($png) > 400000) {
            $error = 'La signature n\'a pas pu être préparée. Rechargez la page et réessayez.';
         } else {
            self::addEvent(0, (int)$kid['id'], 'Lecture confirmée', '« J\'ai lu le document et je l\'approuve », nom saisi : ' . $name);
            // Le client demande sa copie une fois, pour tous ses documents : elle part à la fin (groupCheck()).
            $made = self::replay($kid, $name, $png, false);
            if ($made === []) {
               self::addEvent(0, (int)$kid['id'], 'Signature non aboutie', 'le document n\'a pas pu être produit');
               $error = 'La signature n\'a pas pu être enregistrée. Réessayez dans un instant.';
            } else {
               $DB->update(self::T_REQUEST, [
                  'status'      => 'signed',
                  'date_signed' => self::now(),
                  'signer_name' => mb_substr($name, 0, 255),
                  'result'      => json_encode($made, JSON_UNESCAPED_UNICODE),
               ], ['id' => (int)$kid['id']]);
               $state = (array)json_decode((string)$r['result'], true);
               $state['copy'] = !empty($_POST['copy']) ? 1 : 0;
               $DB->update(self::T_REQUEST, ['signer_name' => mb_substr($name, 0, 255), 'result' => json_encode($state)], ['id' => $id]);
               self::groupCheck($id);
               header('Location: ' . self::selfUrl($token, '&n=' . self::nextOpen(self::groupKids($id), $n)));
               return;
            }
         }
      }

      $r    = $DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['id' => $id]])->current();
      $kids = self::groupKids($id);
      if (!isset($kids[$n])) {
         $n = self::nextOpen($kids, -1);
      }
      $done = true;
      foreach ($kids as $k) {
         $done = $done && !self::isOpen($k);
      }
      self::render($done ? 'Signature des documents terminée' : 'Vos documents à signer', self::viewGroup($r, $token, $kids, $n, $error), $done ? 0 : 2, $names);
   }

   /** Prochain document à signer après $from (ou le premier) ; à défaut, $from lui-même. */
   private static function nextOpen(array $kids, int $from): int {
      $count = count($kids);
      for ($i = 1; $i <= $count; $i++) {
         $j = (($from + $i) % $count + $count) % $count;
         if (self::isOpen($kids[$j]) && !self::waiting($kids[$j])) {
            return $j;
         }
      }
      return $count > 0 ? max(0, min($from, $count - 1)) : 0;
   }

   /** Menu des documents à gauche ; à droite, le document choisi et sa signature, ou la fin. */
   private static function viewGroup(array $r, string $token, array $kids, int $n, string $error): string {
      $total  = count($kids);
      $signed = 0;
      $open   = 0;
      foreach ($kids as $k) {
         $signed += (string)$k['status'] === 'signed' ? 1 : 0;
         $open   += self::isOpen($k) ? 1 : 0;
      }
      $menu = '<nav class="gmenu" aria-label="Documents"><div class="gmhead"><strong>Vos documents</strong>'
            . '<span class="muted small">' . $signed . ' signé' . ($signed > 1 ? 's' : '') . ' sur ' . $total . '</span></div>';
      foreach ($kids as $i => $k) {
         $s = (string)$k['status'];
         // Classes préfixées « g- » : « ok » est déjà le grand rond vert de la page de fin.
         [$cls, $ico, $tag] = self::waiting($k) ? ['g-off', '&#8230;', 'Pas encore prêt'] : (self::isOpen($k) ? ['g-todo', '&#8226;', 'À signer']
            : ($s === 'signed' ? ['g-ok', '&#10003;', 'Signé'] : ($s === 'refused' ? ['g-no', '&#10005;', 'Refusé'] : ['g-off', '&#8211;', self::statusLabel($s)])));
         $menu .= '<a class="gitem ' . $cls . ($i === $n ? ' cur' : '') . '" href="' . self::h(self::selfUrl($token, '&n=' . $i)) . '"'
                . ($i === $n ? ' aria-current="page"' : '') . '><span class="gico" aria-hidden="true">' . $ico . '</span>'
                // Noms de fichier longs (« BL208110_CABINETDEMO ») : coupés après le « _ », pas au milieu d'un mot.
                . '<span class="glabel">' . str_replace('_', '_<wbr>', self::h(self::itemLabel($k))) . '</span><span class="gtag">' . self::h($tag) . '</span></a>';
      }
      $menu .= '</nav>';
      $state = (array)json_decode((string)$r['result'], true);

      if ($open === 0) {
         $main = '<div class="ok" aria-hidden="true">&#10003;</div><p class="center">'
               . ($signed > 0
                  ? 'Votre signature électronique a bien été apposée sur ' . ($signed > 1 ? 'vos documents' : 'votre document') . '. Vous pouvez quitter cette page.'
                  : 'Il n\'y a plus de document à signer. Vous pouvez quitter cette page.')
               . '</p><p class="center small"><strong>Nous vous remercions.</strong></p>'
               . (!empty($state['copy_sent']) ? '<p class="center small muted">Une copie de vos documents signés vous a été envoyée par e-mail.</p>' : '');
         foreach ($kids as $i => $k) {
            if ((string)$k['status'] === 'signed') {
               $main .= '<div class="two"><a class="ghost" href="' . self::h(self::selfUrl($token, '&a=signed&n=' . $i)) . '">Télécharger : ' . self::h(self::itemLabel($k)) . '</a></div>';
            }
         }
      } else {
         $k    = $kids[$n];
         $next = self::nextOpen($kids, $n);
         $main = '<div class="gpos muted small">Document ' . ($n + 1) . ' sur ' . $total . '</div>';
         if (self::waiting($k)) {
            $main .= '<p>Ce document n\'est pas encore prêt à être signé. Rouvrez ce lien un peu plus tard : il reste valable.</p>';
            if ($next !== $n && isset($kids[$next]) && self::isOpen($kids[$next])) {
               $main .= '<a class="primary" href="' . self::h(self::selfUrl($token, '&n=' . $next)) . '">Document suivant à signer</a>';
            }
         } elseif (self::isOpen($k)) {
            foreach ((array)json_decode((string)$k['docs'], true) as $j => $d) {
               $main .= '<div class="pdfbox"><div class="pdfhead">' . self::h((string)$d['label']) . '</div>'
                      . '<div class="pdf" data-pdf="' . self::h(self::selfUrl($token, '&a=doc&n=' . $n . '&d=' . (int)$j)) . '"><p class="muted center">Chargement du document…</p></div></div>';
            }
            $main .= self::groupSignForm($r, $token, $n, $error);
         } else {
            if ((string)$k['status'] === 'signed') {
               $main .= '<div class="pdfbox"><div class="pdfhead">' . self::h(self::itemLabel($k)) . ' — signé le ' . date('d/m/Y à H:i', strtotime((string)$k['date_signed'])) . '</div>'
                      . '<div class="pdf" data-pdf="' . self::h(self::selfUrl($token, '&a=signed&v=1&n=' . $n)) . '"><p class="muted center">Chargement du document…</p></div></div>'
                      . '<div class="two"><a class="ghost" href="' . self::h(self::selfUrl($token, '&a=signed&n=' . $n)) . '">Télécharger le document signé</a></div>';
            } else {
               $main .= '<p>' . ((string)$k['status'] === 'refused' ? 'Vous avez refusé de signer ce document.' : 'Ce document n\'est plus à signer : votre interlocuteur a annulé la demande.') . '</p>';
            }
            if ($next !== $n && isset($kids[$next]) && self::isOpen($kids[$next])) {
               $main .= '<a class="primary" href="' . self::h(self::selfUrl($token, '&n=' . $next)) . '">Document suivant à signer</a>';
            }
         }
      }
      return '<div class="gwrap">' . $menu . '<section class="gmain">' . $main . '</section></div>' . self::pdfScript();
   }

   /** Signature d'un document de l'envoi groupé : mêmes champs que pour un document seul. */
   private static function groupSignForm(array $r, string $token, int $n, string $error): string {
      $name   = (string)($_POST['name'] ?? $r['signer_name']);
      $copy   = !empty(((array)json_decode((string)$r['result'], true))['copy']);
      $star   = ' <span class="req" title="Obligatoire">*</span>';
      $hidden = '<input type="hidden" name="t" value="' . $token . '"><input type="hidden" name="n" value="' . $n . '">';
      $action = self::h(self::selfUrl($token, '&n=' . $n));
      return ($error !== '' ? '<p class="err" role="alert">' . self::h($error) . '</p>' : '')
         . '<form method="post" id="f" action="' . $action . '">' . $hidden . '<input type="hidden" name="a" value="sign">'
         . '<input type="hidden" name="sig" id="sig">'
         . '<label for="name">Nom et prénom' . $star . '</label><input id="name" name="name" maxlength="120" required autocomplete="name" value="' . self::h($name) . '">'
         . '<div class="sigprev" id="sp"><span class="sigtag">Aperçu de votre signature</span>'
         . '<canvas id="cv" width="640" height="150" aria-label="Aperçu de la signature"></canvas>'
         . '<span class="sighint">Saisissez votre nom : votre signature s\'affiche ici.</span>'
         . '<span class="muted small">Apposée telle quelle sur le document, avec la date et l\'heure.</span></div>'
         . '<label class="check"><input type="checkbox" name="approve" id="ap" value="1" required><span>J\'ai lu ce document et je l\'approuve' . $star . '</span></label>'
         . '<label class="check"><input type="checkbox" name="copy" value="1"' . ($copy ? ' checked' : '') . '><span>Recevoir une copie de mes documents signés par e-mail</span></label>'
         . '<button class="primary" type="submit" id="go" disabled>Signer ce document</button></form>'
         . '<button class="link center" type="button" id="no">Refuser de signer ce document</button>'
         . '<form method="post" id="rf" hidden action="' . $action . '">' . $hidden . '<input type="hidden" name="a" value="refuse">'
         . '<label for="reason">Motif du refus (facultatif)</label><input id="reason" name="reason" maxlength="255">'
         . '<div class="two"><button class="ghost" type="button" id="bk">Annuler</button><button class="danger" type="submit">Confirmer le refus</button></div></form>'
         . '<script>(function(){var n=document.getElementById("name"),c=document.getElementById("cv"),s=document.getElementById("sig"),x=c.getContext("2d"),'
         . 'a=document.getElementById("ap"),g=document.getElementById("go"),p=document.getElementById("sp"),no=document.getElementById("no"),rf=document.getElementById("rf");'
         . 'function d(){var t=(n.value||"").trim();x.clearRect(0,0,c.width,c.height);p.className="sigprev"+(t?"":" empty");g.disabled=!(t.length>1&&a.checked);if(!t){s.value="";return;}var z=64;'
         . 'do{x.font="italic 600 "+z+"px \'Segoe Script\',\'Brush Script MT\',\'Snell Roundhand\',\'Apple Chancery\',cursive";z-=4;}while(x.measureText(t).width>c.width-40&&z>20);'
         . 'x.fillStyle="#14181f";x.textAlign="center";x.textBaseline="middle";x.fillText(t,c.width/2,56);'
         . 'x.font="600 24px Arial,Helvetica,sans-serif";x.fillStyle="#3d4656";x.fillText("Signature électronique",c.width/2,128);s.value=c.toDataURL("image/png");}'
         . 'n.addEventListener("input",d);a.addEventListener("change",d);document.getElementById("f").addEventListener("submit",d);'
         . 'no.addEventListener("click",function(){rf.hidden=false;no.hidden=true;document.getElementById("reason").focus();});'
         . 'document.getElementById("bk").addEventListener("click",function(){rf.hidden=true;no.hidden=false;});d();})();</script>';
   }

   private static function baseHeaders(): void {
      header('Cache-Control: no-store, max-age=0');
      header('X-Robots-Tag: noindex, nofollow');
      header('Referrer-Policy: no-referrer');
      header('X-Frame-Options: DENY');
   }

   private static function selfUrl(string $token, string $more = ''): string {
      $path = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?');
      return $path . '?t=' . $token . $more;
   }

   private static function device(): string {
      $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
      $os = 'appareil inconnu';
      foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux'] as $k => $v) {
         if (stripos($ua, $k) !== false) {
            $os = $v;
            break;
         }
      }
      $br = '';
      foreach (['Edg/' => 'Edge', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $k => $v) {
         if (stripos($ua, $k) !== false) {
            $br = ', ' . $v;
            break;
         }
      }
      return $os . $br;
   }

   private static function cookieName(int $id): string {
      return 'esign_rp_' . $id;
   }

   private static function hasAccess(array $r): bool {
      $key = (string)($_COOKIE[self::cookieName((int)$r['id'])] ?? '');
      return $key !== '' && !empty($r['access_hash']) && hash_equals((string)$r['access_hash'], hash('sha256', $key));
   }

   private static function codeHash(array $r, string $code, string $token): string {
      return hash('sha256', (int)$r['id'] . ':' . $code . ':' . hash('sha256', $token));
   }

   /** Envoie un nouveau code. Rend '' ou le message à montrer. */
   private static function sendCode(array $r, string $token): string {
      global $DB;
      $id = (int)$r['id'];
      if ((int)$r['code_sent'] >= self::CODE_SENDS) {
         return 'Trop de codes ont été demandés. Demandez un nouvel envoi à votre interlocuteur.';
      }
      $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
      $DB->update(self::T_REQUEST, [
         'code_hash'   => self::codeHash($r, $code, $token),
         'code_expire' => self::now(self::CODE_MINUTES * 60),
         'code_tries'  => 0,
         'code_sent'   => (int)$r['code_sent'] + 1,
      ], ['id' => $id]);
      [$subject, $html, $text] = self::templateMail('tpl_code', self::mailTags($r) + [
         'signature.code'  => $code,
         'signature.duree' => (string)self::CODE_MINUTES,
      ]);
      $ok = self::mail((string)$r['signer_email'], $subject, $html, [], $text);
      if (!$ok && !self::mailOn()) {
         self::$shown_code = $code;
         self::addEvent(0, $id, 'Code affiché', 'e-mails désactivés sur ce GLPI');
         return '';
      }
      self::addEvent(0, $id, 'Code envoyé', $ok ? 'par e-mail' : 'échec de l\'envoi');
      return $ok ? '' : 'Le code n\'a pas pu être envoyé. Réessayez dans un instant.';
   }

   private static function checkCode(array $r, string $code, string $token): string {
      global $DB;
      $id = (int)$r['id'];
      if (empty($r['code_hash']) || (string)$r['code_expire'] < self::now()) {
         return 'Ce code a expiré : un nouveau code vient de vous être envoyé.';
      }
      if ((int)$r['code_tries'] >= self::CODE_TRIES) {
         return 'Trop d\'essais : un nouveau code vient de vous être envoyé.';
      }
      if (strlen($code) !== 6 || !hash_equals((string)$r['code_hash'], self::codeHash($r, $code, $token))) {
         $DB->update(self::T_REQUEST, ['code_tries' => (int)$r['code_tries'] + 1], ['id' => $id]);
         self::addEvent(0, $id, 'Code refusé', 'essai ' . ((int)$r['code_tries'] + 1));
         return 'Code incorrect.';
      }
      $key = bin2hex(random_bytes(32));
      $DB->update(self::T_REQUEST, [
         'access_hash' => hash('sha256', $key),
         'code_hash'   => null,
         'status'      => $r['status'] === 'signed' ? 'signed' : 'verified',
      ], ['id' => $id]);
      $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
      setcookie(self::cookieName($id), $key, [
         'expires'  => 0,
         'path'     => (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?'),
         'secure'   => $https,
         'httponly' => true,
         'samesite' => 'Lax',
      ]);
      self::addEvent(0, $id, 'Code validé', 'essai ' . ((int)$r['code_tries'] + 1));
      return '';
   }

   /**
    * Avis au technicien qui a envoyé la demande.
    *
    * @param array<array{0:string,1:string}> $rows [libellé, valeur] ; une valeur vide n'est pas montrée
    */
   private static function notifyTech(array $r, string $subject, string $title, string $lead, array $rows): void {
      global $CFG_GLPI;
      try {
         $u  = new User();
         $to = $u->getFromDB((int)$r['users_id']) ? (string)$u->getDefaultEmail() : '';
         if ($to === '') {
            return;
         }
         $tags = self::mailTags($r);
         $id   = (string)$tags['ticket.id'];
         $base = rtrim((string)($CFG_GLPI['url_base'] ?? ''), '/');
         $rows[] = ['Ticket', $id === '0' ? '' : $id];
         $cells  = [];
         foreach ($rows as [$label, $value]) {
            if (trim($value) !== '') {
               $cells[] = [htmlspecialchars($label, ENT_QUOTES), htmlspecialchars($value, ENT_QUOTES)];
            }
         }
         [$mail_subject, $html, $text] = self::templateMail('tpl_notice', [
            'signature.sujet' => $subject,
            'signature.titre' => $title,
            'ticket.url'      => $base !== '' && (int)$id > 0 && ctype_digit($id) ? $base . '/front/ticket.form.php?id=' . $id : '',
         ] + $tags, ['signature.message' => PluginRpMailtemplate::p(htmlspecialchars($lead, ENT_QUOTES)) . PluginRpMailtemplate::rows($cells)]);
         self::mail($to, $mail_subject, $html, [], $text);
      } catch (\Throwable $e) {
         self::log('notifyTech : ' . $e->getMessage());
      }
   }

   /**
    * Document signé, pour le client.
    * Sans paramètre : téléchargement, sous un nom qui dit de quel document il s'agit. « v=1 » : affichage dans la page.
    */
   private static function streamSigned(array $r, int $n): void {
      $made = (array)json_decode((string)$r['result'], true);
      if (!isset($made[$n])) {
         http_response_code(404);
         return;
      }
      $cls = 'Plugin' . ucfirst((string)$made[$n]['plugin']) . 'Proof';
      if (!class_exists($cls)) {
         http_response_code(404);
         return;
      }
      $path = $cls::signedFile((int)$made[$n]['id']);
      if ($path === '') {
         http_response_code(404);
         return;
      }
      $inline = ($_GET['v'] ?? '') === '1';
      header('Content-Type: application/pdf');
      header('X-Frame-Options: SAMEORIGIN');
      header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . self::fileSlug((string)$made[$n]['name']) . '_signe.pdf"');
      header('Content-Length: ' . filesize($path));
      readfile($path);
   }

   /** Nom de fichier lisible : « Rapport hotline (ticket 55355) » devient « Rapport_hotline_ticket_55355 ». */
   static function fileSlug(string $s): string {
      if (function_exists('transliterator_transliterate')) {
         $s = (string)(transliterator_transliterate('Any-Latin; Latin-ASCII', $s) ?: $s);
      }
      $s = trim((string)preg_replace('/[^A-Za-z0-9-]+/', '_', $s), '_');
      return $s !== '' ? substr($s, 0, 90) : 'document';
   }

   /** Fichier signé d'une preuve, '' s'il n'est pas sur ce serveur. */
   static function signedFile(int $id): string {
      global $DB;
      $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $id]])->current();
      return $p ? self::documentPath(self::currentDocumentId($p)) : '';
   }

   // ---- Vues de la page du client ------------------------------------------------

   private static function h(string $s): string {
      return htmlspecialchars($s, ENT_QUOTES);
   }

   private static function viewCode(array $r, string $token, string $error): string {
      $mail = (string)$r['signer_email'];
      $at   = strpos($mail, '@');
      $mask = $at > 0 ? substr($mail, 0, 1) . str_repeat('•', max(3, $at - 1)) . substr($mail, $at) : $mail;
      return '<p class="muted">Code à 6 chiffres envoyé à <strong>' . self::h($mask) . '</strong></p>'
         . (self::$shown_code !== '' ? '<p class="test">E-mails désactivés sur ce GLPI (essai). Votre code : <strong>' . self::$shown_code . '</strong></p>' : '')
         . ($error !== '' ? '<p class="err" role="alert">' . self::h($error) . '</p>' : '')
         . '<form method="post" autocomplete="off"><input type="hidden" name="t" value="' . $token . '"><input type="hidden" name="a" value="code">'
         . '<label for="code">Code de vérification</label>'
         . '<input id="code" name="code" class="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autofocus>'
         . '<button class="primary" type="submit">Valider</button></form>'
         . '<form method="post" class="row"><input type="hidden" name="t" value="' . $token . '"><input type="hidden" name="a" value="resend">'
         . '<span class="muted">Valable ' . self::CODE_MINUTES . ' minutes</span><button class="link" type="submit">Renvoyer le code</button></form>';
   }

   /**
    * Lecture : chaque document est affiché DANS la page (pdf.js, comme la liste des bons de Gestion). Si le
    * navigateur ne peut pas le dessiner, un cadre natif et un lien d'ouverture le remplacent.
    */
   private static function viewRead(array $r, string $token, array $docs): string {
      $out = '';
      foreach ($docs as $n => $d) {
         $out .= '<div class="pdfbox"><div class="pdfhead">' . self::h((string)$d['label']) . '</div>'
               . '<div class="pdf" data-pdf="' . self::h(self::selfUrl($token, '&a=doc&n=' . (int)$n)) . '"><p class="muted center">Chargement du document…</p></div></div>';
      }
      return $out . '<a class="primary" href="' . self::h(self::selfUrl($token, '&s=sign')) . '">J\'ai lu ' . (count($docs) > 1 ? 'les documents' : 'le document') . '</a>'
           . self::pdfScript();
   }

   /** Dessine dans la page chaque PDF annoncé par un bloc « data-pdf ». */
   private static function pdfScript(): string {
      return '<script>(function(){var B=document.querySelectorAll("[data-pdf]");if(!B.length)return;'
         . 'var V="https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/";'
         . 'function alt(b){var u=b.getAttribute("data-pdf");b.innerHTML="";var f=document.createElement("iframe");f.className="pdfframe";f.title="Document";f.src=u;b.appendChild(f);'
         . 'var p=document.createElement("p");p.className="center small";var a=document.createElement("a");a.className="open";a.target="_blank";a.rel="noopener";a.href=u;a.textContent="Ouvrir le document";p.appendChild(a);b.appendChild(p);}'
         . 'function draw(b){fetch(b.getAttribute("data-pdf"),{credentials:"same-origin"}).then(function(r){if(!r.ok)throw 0;return r.arrayBuffer();})'
         . '.then(function(d){return pdfjsLib.getDocument({data:d}).promise;}).then(function(pdf){b.innerHTML="";'
         . 'var w=b.clientWidth||600,k=Math.min(window.devicePixelRatio||1,2),q=Promise.resolve();'
         . 'for(var i=1;i<=pdf.numPages;i++){(function(n){q=q.then(function(){return pdf.getPage(n);}).then(function(pg){'
         . 'var v=pg.getViewport({scale:w/pg.getViewport({scale:1}).width*k}),c=document.createElement("canvas");c.width=v.width;c.height=v.height;c.className="pdfpage";b.appendChild(c);'
         . 'return pg.render({canvasContext:c.getContext("2d"),viewport:v}).promise;});})(i);}return q;}).catch(function(){alt(b);});}'
         . 'function all(f){for(var i=0;i<B.length;i++)f(B[i]);}'
         . 'var s=document.createElement("script");s.src=V+"pdf.min.js";'
         . 's.onload=function(){if(!window.pdfjsLib){all(alt);return;}pdfjsLib.GlobalWorkerOptions.workerSrc=V+"pdf.worker.min.js";all(draw);};'
         . 's.onerror=function(){all(alt);};document.head.appendChild(s);})();</script>';
   }

   private static function viewSign(array $r, string $token, string $error): string {
      $name = (string)($_POST['name'] ?? $r['signer_name']);
      $many = count((array)json_decode((string)$r['docs'], true)) > 1;
      $star = ' <span class="req" title="Obligatoire">*</span>';
      return ($error !== '' ? '<p class="err" role="alert">' . self::h($error) . '</p>' : '')
         . '<form method="post" id="f"><input type="hidden" name="t" value="' . $token . '"><input type="hidden" name="a" value="sign">'
         . '<input type="hidden" name="sig" id="sig">'
         . '<label for="name">Nom et prénom' . $star . '</label><input id="name" name="name" maxlength="120" required autocomplete="name" value="' . self::h($name) . '">'
         . '<div class="sigprev" id="sp"><span class="sigtag">Aperçu de votre signature</span>'
         . '<canvas id="cv" width="640" height="150" aria-label="Aperçu de la signature"></canvas>'
         . '<span class="sighint">Saisissez votre nom : votre signature s\'affiche ici.</span>'
         . '<span class="muted small">Apposée telle quelle sur le document, avec la date et l\'heure.</span></div>'
         . '<label class="check"><input type="checkbox" name="approve" id="ap" value="1" required><span>'
         . ($many ? 'J\'ai lu les documents et je les approuve' : 'J\'ai lu le document et je l\'approuve') . $star . '</span></label>'
         . '<label class="check"><input type="checkbox" name="copy" value="1"><span>Recevoir une copie par e-mail</span></label>'
         . '<button class="primary" type="submit" id="go" disabled>Signer ' . ($many ? 'les documents' : 'le document') . '</button></form>'
         . '<button class="link center" type="button" id="no">Refuser de signer</button>'
         . '<form method="post" id="rf" hidden><input type="hidden" name="t" value="' . $token . '"><input type="hidden" name="a" value="refuse">'
         . '<label for="reason">Motif du refus (facultatif)</label><input id="reason" name="reason" maxlength="255">'
         . '<div class="two"><button class="ghost" type="button" id="bk">Annuler</button><button class="danger" type="submit">Confirmer le refus</button></div></form>'
         . '<script>(function(){var n=document.getElementById("name"),c=document.getElementById("cv"),s=document.getElementById("sig"),x=c.getContext("2d"),'
         . 'a=document.getElementById("ap"),g=document.getElementById("go"),p=document.getElementById("sp"),no=document.getElementById("no"),rf=document.getElementById("rf");'
         . 'function d(){var t=(n.value||"").trim();x.clearRect(0,0,c.width,c.height);p.className="sigprev"+(t?"":" empty");g.disabled=!(t.length>1&&a.checked);if(!t){s.value="";return;}var z=64;'
         . 'do{x.font="italic 600 "+z+"px \'Segoe Script\',\'Brush Script MT\',\'Snell Roundhand\',\'Apple Chancery\',cursive";z-=4;}while(x.measureText(t).width>c.width-40&&z>20);'
         . 'x.fillStyle="#14181f";x.textAlign="center";x.textBaseline="middle";x.fillText(t,c.width/2,56);'
         // Sous le nom, en petit : le document dit lui-même qu'il s'agit d'une signature électronique, à distance.
         . 'x.font="600 24px Arial,Helvetica,sans-serif";x.fillStyle="#3d4656";x.fillText("Signature électronique",c.width/2,128);s.value=c.toDataURL("image/png");}'
         . 'n.addEventListener("input",d);a.addEventListener("change",d);document.getElementById("f").addEventListener("submit",d);'
         . 'no.addEventListener("click",function(){rf.hidden=false;no.hidden=true;document.getElementById("reason").focus();});'
         . 'document.getElementById("bk").addEventListener("click",function(){rf.hidden=true;no.hidden=false;});d();})();</script>';
   }

   /**
    * Fin : chaque PDF signé est affiché dans la page, avec son téléchargement.
    *
    * Un rapport et des bons signés ensemble sont rangés dans UN seul PDF : il n'est affiché qu'une fois.
    * Ni la référence de la preuve ni le certificat ne sont montrés au client : ils servent au technicien, qui
    * les retrouve dans GLPI (onglet « Preuve » du document).
    */
   private static function viewDone(array $r, string $token): string {
      $made = (array)json_decode((string)$r['result'], true);
      $out  = '<div class="ok" aria-hidden="true">&#10003;</div>'
            . '<p class="center">Votre signature électronique a bien été réalisée et apposée sur '
            . (count($made) > 1 ? 'vos documents' : 'votre document') . ' le ' . date('d/m/Y à H:i', strtotime((string)$r['date_signed']))
            . '. Vous pouvez quitter cette page.</p><p class="center small"><strong>Nous vous remercions.</strong></p>';
      $groups = [];
      foreach ($made as $n => $m) {
         $cls  = 'Plugin' . ucfirst((string)$m['plugin']) . 'Proof';
         $file = class_exists($cls) ? $cls::signedFile((int)$m['id']) : '';
         $key  = $file !== '' ? $file : 'sans fichier ' . $n;
         $groups[$key]['file']          = $file;
         $groups[$key]['items'][(int)$n] = $m;
      }
      foreach ($groups as $g) {
         $first = (int)array_key_first($g['items']);
         $names = array_map(static fn($m) => self::h((string)$m['name']), $g['items']);
         $out  .= '<div class="pdfbox"><div class="pdfhead">' . implode('<br>', $names) . '</div>';
         if ($g['file'] !== '') {
            $out .= '<div class="pdf" data-pdf="' . self::h(self::selfUrl($token, '&a=signed&v=1&n=' . $first)) . '"><p class="muted center">Chargement du document…</p></div>'
                  . '<div class="two"><a class="ghost" href="' . self::h(self::selfUrl($token, '&a=signed&n=' . $first)) . '">Télécharger '
                  . (count($g['items']) > 1 ? 'les documents signés' : 'le document signé') . '</a></div>';
         }
         $out .= '</div>';
      }
      return $out . self::pdfScript();
   }

   private static function render(string $title, string $body, int $step = 0, array $names = []): void {
      $bar = '';
      if ($step > 0) {
         $names = $names !== [] ? $names : [1 => 'Vérification', 2 => 'Lecture', 3 => 'Signature'];
         $total = count($names);
         $dots  = '';
         for ($i = 1; $i <= $total; $i++) {
            $dots .= '<span class="' . ($i <= $step ? 'on' : '') . '"></span>';
         }
         $bar = '<div class="steps"><strong>Étape ' . $step . ' sur ' . $total . '</strong><span class="muted">' . $names[$step] . '</span><span class="dots" aria-hidden="true">' . $dots . '</span></div>';
      }
      // Une page qui affiche un document a besoin de largeur ; les autres restent étroites.
      $wide = strpos($body, 'data-pdf=') !== false;
      // Le menu des documents d'un envoi groupé, à gauche, demande davantage de largeur.
      $wide = strpos($body, 'class="gwrap"') !== false ? 'wider' : ($wide ? 'wide' : '');
      header('Content-Type: text/html; charset=UTF-8');
      echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
         . '<meta name="robots" content="noindex,nofollow"><title>' . self::h($title) . '</title><style>'
         . 'body{margin:0;background:#f5f7fb;color:#1d273b;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}'
         . 'header{background:#2f3f64;color:#fff;padding:16px 20px;font-weight:600}'
         . '.steps{display:flex;align-items:center;gap:10px;padding:10px 20px;background:#fff;border-bottom:1px solid #dadfe5;font-size:14px}'
         . '.dots{margin-left:auto;display:flex;gap:4px}.dots span{width:28px;height:6px;border-radius:3px;background:#d5dae4}.dots span.on{background:#2f3f64}'
         . 'main{max-width:520px;margin:0 auto;padding:20px}main.wide{max-width:920px}main.wider{max-width:1180px}.card{background:#fff;border:1px solid #dadfe5;border-radius:8px;padding:22px 20px}'
         . 'h1{font-size:22px;margin:0 0 12px}label{display:block;font-weight:600;font-size:14px;margin:14px 0 6px}'
         . 'input[type=text],input:not([type]),.code{width:100%;box-sizing:border-box;height:46px;border:1px solid #8a93a3;border-radius:6px;padding:0 12px;font:inherit;color:inherit;background:#fff}'
         . '.code{font-size:26px;font-weight:600;letter-spacing:8px;text-align:center}'
         . '.primary{display:flex;align-items:center;justify-content:center;width:100%;box-sizing:border-box;min-height:52px;margin-top:18px;border:0;border-radius:6px;background:#fec95c;color:#1d273b;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}'
         . '.primary:disabled{background:#e6e9ef;color:#8a93a3;cursor:not-allowed}'
         . '.link{min-height:44px;border:0;background:transparent;color:#2f3f64;font:inherit;font-weight:600;text-decoration:underline;cursor:pointer;padding:0}'
         . '.link.center{display:block;margin:8px auto 0;color:#5b6270}.row{display:flex;justify-content:space-between;align-items:center;margin-top:10px;font-size:14px}'
         . '.test{background:#fff1e0;color:#8f3f00;border-radius:6px;padding:10px 12px}.muted{color:#5b6270}.small{font-size:13px}.center{text-align:center}.err{background:#fdeaea;color:#a61e1e;border-radius:6px;padding:10px 12px;font-weight:600}'
         . '.req{color:#c92a2a;font-weight:700}[hidden]{display:none!important}'
         . '.check{display:flex;align-items:center;gap:10px;font-weight:400;font-size:15px;min-height:44px;margin:4px 0 0}.check input{width:22px;height:22px;margin:0;flex:none}'
         . '.sigprev{margin:14px 0 6px;padding:10px 14px 12px;border-radius:8px;background:#f5f7fb;text-align:center}.sigprev canvas{width:100%;max-width:420px;height:auto;display:block;margin:0 auto 6px;border-bottom:2px dashed #b9c0cc}'
         . '.sigtag{display:block;text-align:left;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#5b6270}'
         . '.sighint{display:none;color:#5b6270;font-size:14px;padding:22px 0}.sigprev.empty canvas,.sigprev.empty .small{display:none}.sigprev.empty .sighint{display:block}'
         . '.two{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}.two>*{flex:1 1 200px}'
         . '.ghost,.danger{display:flex;align-items:center;justify-content:center;box-sizing:border-box;min-height:46px;padding:0 14px;border-radius:6px;font:inherit;font-weight:600;text-decoration:none;cursor:pointer;text-align:center}'
         . '.ghost{border:1px solid #8a93a3;background:#fff;color:#1d273b}.danger{border:1px solid #c92a2a;background:#fff;color:#c92a2a}'
         . '.pdfbox{margin:14px 0}.pdfhead{font-weight:600;margin-bottom:8px}.pdf{border:1px solid #c9cfda;border-radius:6px;background:#eef1f6;max-height:72vh;overflow:auto;padding:8px}'
         . '.pdfpage{display:block;width:100%;height:auto;margin:0 auto 8px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.18)}.pdfpage:last-child{margin-bottom:0}'
         . '.pdfframe{display:block;width:100%;height:68vh;border:0;background:#fff}.open{color:#2f3f64;font-weight:700;text-decoration:underline}'
         . '.ok{width:72px;height:72px;border-radius:50%;background:#e3f3e7;color:#1e7e34;font-size:40px;line-height:72px;text-align:center;margin:8px auto 12px}'
         // Envoi groupé : menu des documents à gauche, document et signature à droite ; empilés sur un téléphone.
         . '.gwrap{display:flex;gap:18px;align-items:flex-start}.gmain{flex:1;min-width:0}.gpos{margin-bottom:4px}'
         . '.gmenu{flex:0 0 260px;position:sticky;top:12px;box-sizing:border-box;background:#f5f7fb;border:1px solid #dadfe5;border-radius:8px;padding:8px}'
         . '.gmhead{display:flex;flex-direction:column;padding:4px 8px 10px;border-bottom:1px solid #dadfe5;margin-bottom:6px}'
         . '.gitem{display:flex;align-items:center;gap:8px;padding:9px 8px;border-radius:6px;color:inherit;text-decoration:none;font-size:14px}'
         . '.gitem:hover{background:#eaeef5}.gitem.cur{background:#fff;box-shadow:inset 3px 0 0 #2f3f64}'
         . '.gico{flex:none;width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;background:#e6e9ef;color:#5b6270}'
         . '.gitem.g-ok .gico{background:#e3f3e7;color:#1e7e34}.gitem.g-todo .gico{background:#fff1d6;color:#8f5a00}.gitem.g-no .gico{background:#fdeaea;color:#a61e1e}'
         . '.glabel{flex:1;min-width:0;overflow-wrap:break-word}.gtag{flex:none;font-size:12px;color:#5b6270}'
         . '@media (max-width:760px){.gwrap{flex-direction:column}.gmenu{position:static;flex:none;width:100%}}'
         // Envoi groupé (étapes propres) : plusieurs documents.
         . '</style></head><body><header>' . ($names !== [] ? 'Signature de documents' : 'Signature de document') . '</header>' . $bar
         . '<main' . ($wide !== '' ? ' class="' . $wide . '"' : '') . '><div class="card"><h1>' . self::h($title) . '</h1>' . $body . '</div></main></body></html>';
   }

   // ======================================================================
   //  Tâche automatique : relances, expiration, conservation
   // ======================================================================

   static function cronInfo($name) {
      return ['description' => 'Signature à distance : relances, expiration des liens, purge des preuves échues'];
   }

   static function cronEsign($task = null) {
      global $DB;
      if (!self::ready() || !self::remoteSwitch()) {
         return 0;
      }
      $done = 0;
      $now  = self::now();
      // Relances réglables : leur nombre, et l'intervalle en jours entre deux (la première part après un intervalle).
      $max   = self::remindCount();
      $every = self::remindEvery();

      foreach ($DB->request(['FROM' => self::T_REQUEST, 'WHERE' => ['status' => ['pending', 'opened', 'verified']]]) as $r) {
         $id = (int)$r['id'];
         if ((string)$r['date_expire'] < $now) {
            $DB->update(self::T_REQUEST, ['status' => 'expired', 'token_hash' => null, 'access_hash' => null], ['id' => $id]);
            self::addEvent(0, $id, 'Lien expiré', 'non signé au ' . date('d/m/Y', strtotime($now)));
            self::history((int)$r['tickets_id'], 'Signature à distance : lien expiré sans signature (' . (string)$r['signer_email'] . ')');
            $done++;
            continue;
         }
         // Document d'un envoi groupé : c'est l'enveloppe qui est relancée, une fois pour tous ses documents.
         if ((int)($r['group_id'] ?? 0) > 0) {
            continue;
         }
         $days  = (int)floor((strtotime($now) - strtotime((string)$r['date_creation'])) / DAY_TIMESTAMP);
         $count = (int)$r['reminders'];
         // Pas de relance vers un document qui ne se signe pas encore (Contrôle départ) : elle partira ensuite.
         if ($count < $max && $days >= ($count + 1) * $every && !self::waiting($r)) {
            $DB->update(self::T_REQUEST, ['reminders' => $count + 1], ['id' => $id]);
            self::sendLink($id, true);
            $done++;
         }
      }

      // Envois en masse jamais partis (page fermée avant la fin) : retirés au bout d'un jour.
      if (self::groupsReady()) {
         foreach ($DB->request(['SELECT' => ['id'], 'FROM' => self::T_REQUEST, 'WHERE' => ['status' => 'draft', 'date_creation' => ['<', self::now(-DAY_TIMESTAMP)]]]) as $d) {
            self::dropRequest((int)$d['id']);
            $done++;
         }
      }

      // Conservation : preuves échues, et ébauches restées sans document (signature interrompue).
      foreach ($DB->request(['SELECT' => ['id'], 'FROM' => self::T_PROOF, 'WHERE' => [
         'OR' => [
            ['date_purge' => ['<', $now]],
            ['status' => 0, 'date_creation' => ['<', self::now(-DAY_TIMESTAMP)]],
         ],
      ]]) as $p) {
         $DB->delete(self::T_EVENT, ['proofs_id' => (int)$p['id']]);
         $DB->delete(self::T_PROOF, ['id' => (int)$p['id']]);
         $done++;
      }

      if ($task) {
         $task->addVolume($done);
      }
      return $done > 0 ? 1 : 0;
   }

   // ======================================================================
   //  Écrans GLPI : liste, fiche, onglets
   // ======================================================================

   function rawSearchOptions() {
      $t   = self::T_PROOF;
      $tab = [];
      $tab[] = ['id' => 'common', 'name' => self::getTypeName(2)];
      $tab[] = ['id' => '1', 'table' => $t, 'field' => 'reference', 'name' => 'Référence', 'datatype' => 'itemlink', 'massiveaction' => false];
      $tab[] = ['id' => '2', 'table' => $t, 'field' => 'id', 'name' => 'ID', 'datatype' => 'number', 'massiveaction' => false];
      $tab[] = ['id' => '3', 'table' => $t, 'field' => 'document_name', 'name' => 'Document', 'datatype' => 'string', 'massiveaction' => false];
      $tab[] = ['id' => '4', 'table' => $t, 'field' => 'tickets_id', 'name' => 'Ticket', 'datatype' => 'number', 'massiveaction' => false];
      $tab[] = ['id' => '5', 'table' => $t, 'field' => 'signer_name', 'name' => 'Signataire', 'datatype' => 'string', 'massiveaction' => false];
      $tab[] = ['id' => '6', 'table' => $t, 'field' => 'mode', 'name' => 'Mode', 'datatype' => 'specific', 'massiveaction' => false,
                'searchtype' => ['equals', 'notequals']];
      $tab[] = ['id' => '7', 'table' => $t, 'field' => 'signed_at', 'name' => 'Signé le', 'datatype' => 'datetime', 'massiveaction' => false];
      $tab[] = ['id' => '8', 'table' => $t, 'field' => 'signer_email', 'name' => 'E-mail', 'datatype' => 'string', 'massiveaction' => false];
      $tab[] = ['id' => '9', 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id', 'name' => 'Technicien', 'datatype' => 'dropdown', 'massiveaction' => false];
      $tab[] = ['id' => '80', 'table' => 'glpi_entities', 'field' => 'completename', 'name' => 'Entité', 'datatype' => 'dropdown', 'massiveaction' => false];
      return $tab;
   }

   static function getSpecificValueToDisplay($field, $values, array $options = []) {
      if (!is_array($values)) {
         $values = [$field => $values];
      }
      if ($field === 'mode') {
         return htmlspecialchars(self::modeLabel((string)$values[$field]));
      }
      return parent::getSpecificValueToDisplay($field, $values, $options);
   }

   static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = []) {
      if (!is_array($values)) {
         $values = [$field => $values];
      }
      if ($field === 'mode') {
         return Dropdown::showFromArray($name, [
            'onsite' => 'Sur place',
            'remote' => 'À distance',
            'app'    => 'Application ou tablette',
         ], ['value' => $values[$field], 'display' => false]);
      }
      return parent::getSpecificValueToSelect($field, $name, $values, $options);
   }

   /** Colonnes de la liste tant que personne n'en a choisi. */
   static function ensureDefaultDisplay(): void {
      global $DB;
      try {
         $n = $DB->request(['COUNT' => 'cpt', 'FROM' => DisplayPreference::getTable(), 'WHERE' => ['itemtype' => self::class, 'users_id' => 0]])->current();
         if ((int)($n['cpt'] ?? 0) > 0) {
            return;
         }
         $rank = 1;
         foreach ([3, 4, 5, 6, 7] as $num) {
            $DB->insert(DisplayPreference::getTable(), ['itemtype' => self::class, 'num' => $num, 'rank' => $rank++, 'users_id' => 0, 'interface' => 'central']);
         }
      } catch (\Throwable $e) {
         self::log('ensureDefaultDisplay : ' . $e->getMessage());
      }
   }

   function defineTabs($options = []) {
      $ong = [];
      $this->addDefaultFormTab($ong);
      return $ong;
   }

   function showForm($ID, array $options = []) {
      self::showProof((int)$ID);
      return true;
   }

   /** Onglet « Preuve » de la fiche du document. Le ticket, lui, ne sert qu'à signer. */
   function getTabNameForItem(CommonGLPI $item, $withtemplate = 0) {
      if ($item->getType() === self::ITEM_CLASS && self::ready() && Session::haveRight(static::$rightname, READ)) {
         return self::createTabEntry('Preuve', 0, null, 'ti ti-shield-check');
      }
      return '';
   }

   static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0) {
      if ($item->getType() === self::ITEM_CLASS) {
         $rows = self::proofsOfItem((int)$item->getID(), (int)($item->fields['id_documents'] ?? 0));
         if ($rows === []) {
            echo "<div class='alert alert-info m-3'>Aucune preuve : ce document n'a pas été signé par un client, ou l'a été avant la mise en place des preuves.</div>";
         } else {
            self::showProof((int)$rows[0]['id']);
            if (count($rows) > 1) {
               // Un document régénéré puis signé de nouveau garde ses signatures précédentes.
               echo "<div class='m-3 text-secondary'>Signatures précédentes de ce document : ";
               foreach (array_slice($rows, 1) as $old) {
                  echo "<a class='me-2' href='" . self::formUrl() . '?id=' . (int)$old['id'] . "'>" . htmlspecialchars((string)$old['reference'], ENT_QUOTES) . '</a>';
               }
               echo '</div>';
            }
         }
      }
      return true;
   }

   /** Preuves d'un document, la plus récente d'abord. */
   static function proofsOfItem(int $item_id, int $doc_id = 0): array {
      global $DB;
      if (!self::ready() || $item_id <= 0) {
         return [];
      }
      $rows = iterator_to_array($DB->request([
         'FROM'  => self::T_PROOF,
         'WHERE' => ['kind' => self::ITEM_KIND, 'status' => 1, 'items_id' => $item_id],
         'ORDER' => 'id DESC',
      ]), false);
      if ($rows === [] && $doc_id > 0) {
         // Preuve écrite avant que la fiche soit connue : retrouvée par son document.
         $rows = iterator_to_array($DB->request([
            'FROM'  => self::T_PROOF,
            'WHERE' => ['kind' => self::ITEM_KIND, 'status' => 1, 'items_id' => 0, 'documents_id' => $doc_id],
            'ORDER' => 'id DESC',
         ]), false);
      }
      return $rows;
   }

   /**
    * Cellule « Preuve » des listes : la référence, qui ouvre l'onglet « Preuve » du document.
    *
    * Les preuves sont lues par tranches de fiches (CELL_SLICE), par l'index (kind, items_id) : une page de la
    * liste demande une ou deux requêtes courtes, que la table compte cent preuves ou cent mille.
    */
   static function listCell(int $item_id): string {
      if ($item_id <= 0 || !self::ready()) {
         return '';
      }
      global $DB;
      if (self::$cells === null) {
         self::$cells = [];
         try {
            if (self::PLUGIN === 'rp') {
               // Preuves écrites avant que leur fiche soit connue : rattachées une fois pour toutes.
               $DB->doQuery("UPDATE `" . self::T_PROOF . "` p JOIN `glpi_plugin_rp_cridetails` c ON c.`id_documents` = p.`documents_id`"
                  . " SET p.`items_id` = c.`id` WHERE p.`items_id` = 0 AND p.`kind` = 'report' AND p.`documents_id` > 0");
            }
         } catch (\Throwable $e) {
            self::log('listCell : ' . $e->getMessage());
         }
      }
      $slice = intdiv($item_id, self::CELL_SLICE);
      if (!isset(self::$cell_slices[$slice])) {
         self::$cell_slices[$slice] = true;
         try {
            foreach ($DB->request([
               'SELECT' => ['id', 'reference', 'items_id'],
               'FROM'   => self::T_PROOF,
               'WHERE'  => [
                  'kind'   => self::ITEM_KIND,
                  'status' => 1,
                  ['items_id' => ['>=', max(1, $slice * self::CELL_SLICE)]],
                  ['items_id' => ['<', ($slice + 1) * self::CELL_SLICE]],
               ],
               'ORDER'  => 'id ASC',
            ]) as $p) {
               self::$cells[(int)$p['items_id']] = $p;
            }
         } catch (\Throwable $e) {
            self::log('listCell : ' . $e->getMessage());
         }
      }
      $p = self::$cells[$item_id] ?? null;
      if (!$p) {
         return '';
      }
      if (Search::$output_type != Search::HTML_OUTPUT) {
         return (string)$p['reference'];
      }
      return "<a class='text-nowrap' href='" . htmlspecialchars(self::proofUrl($p), ENT_QUOTES) . "' title='Ouvrir la preuve de signature'>"
           . "<i class='ti ti-shield-check me-1'></i>" . htmlspecialchars((string)$p['reference'], ENT_QUOTES) . '</a>';
   }

   /**
    * Ajoute la colonne « Preuve » (option 15) aux colonnes par défaut de la liste des documents, une fois.
    * Les colonnes choisies par chaque utilisateur ne bougent pas ; sans colonnes par défaut, rien n'est posé.
    */
   static function ensureListColumn(): void {
      try {
         global $DB;
         $t     = DisplayPreference::getTable();
         $where = ['itemtype' => self::ITEM_CLASS, 'users_id' => 0];
         if (!self::ready() || countElementsInTable($t, $where + ['num' => 15]) > 0) {
            return;
         }
         $max = $DB->request(['SELECT' => ['MAX' => 'rank AS r'], 'FROM' => $t, 'WHERE' => $where])->current();
         if (!$max || $max['r'] === null) {
            return;
         }
         $DB->insert($t, $where + ['num' => 15, 'rank' => (int)$max['r'] + 1, 'interface' => 'central']);
      } catch (\Throwable $e) {
         self::log('ensureListColumn : ' . $e->getMessage());
      }
   }

   private static function formUrl(): string {
      return PLUGIN_RP_WEBDIR . '/front/proof.form.php';
   }

   /**
    * Demandes de signature à distance en attente sur un ticket : posées en haut de l'onglet de signature.
    * Rien n'est affiché quand aucune demande n'attend.
    */
   static function showPendingForTicket(int $tickets_id): void {
      global $DB;
      if ($tickets_id <= 0 || !self::ready() || !self::remoteSwitch()) {
         return;
      }
      // Réservée à qui suit ou envoie les demandes, ou a l'onglet de signature : un client qui force l'onglet de son
      // ticket n'y lit ni l'adresse du destinataire ni les documents.
      if (!self::canFollow() && !self::canRemote() && !self::canTicketTab()) {
         return;
      }
      $reqs = iterator_to_array($DB->request([
         'FROM'  => self::T_REQUEST,
         'WHERE' => ['tickets_id' => $tickets_id, 'status' => ['pending', 'opened', 'verified']],
         'ORDER' => 'id DESC',
      ]), false);
      if ($reqs === []) {
         return;
      }
      $can_act = self::canRemote();

      echo "<div class='card mb-3'><div class='card-header'><h3 class='card-title'><i class='ti ti-send me-2'></i>Signature à distance en attente</h3>"
         . (self::canFollow() ? "<div class='card-actions'><a href='" . htmlspecialchars(self::requestsUrl(['pending', 'opened', 'verified']), ENT_QUOTES) . "'>Toutes les demandes</a></div>" : '')
         . "</div><div class='table-responsive'><table class='table table-vcenter card-table'><thead><tr><th>Destinataire</th><th>Documents</th><th>État</th><th>Envoyée</th><th>Valable jusqu'au</th><th></th></tr></thead><tbody>";
      foreach ($reqs as $r) {
         $docs = implode(', ', array_map(static fn($d) => (string)$d['label'], (array)json_decode((string)$r['docs'], true)));
         echo '<tr><td>' . htmlspecialchars((string)$r['signer_email']) . '</td><td>' . htmlspecialchars($docs) . self::groupBadge($r) . '</td>'
            . "<td><span class='badge bg-orange-lt'>" . htmlspecialchars(self::statusLabel((string)$r['status'])) . '</span></td>'
            . '<td class="text-nowrap">' . Html::convDateTime((string)$r['date_creation']) . '</td><td class="text-nowrap">' . Html::convDate(substr((string)$r['date_expire'], 0, 10)) . '</td><td class="text-end">';
         if ($can_act) {
            foreach (['esign_resend' => ['Relancer', 'btn-primary', 'ti-refresh'], 'esign_cancel' => ['Annuler la demande', 'btn-ghost-secondary', 'ti-x']] as $act => $b) {
               echo "<form method='post' action='" . self::formUrl() . "' class='d-inline'>"
                  . Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()])
                  . Html::hidden('request_id', ['value' => (int)$r['id']])
                  . "<button type='submit' name='{$act}' value='1' class='btn btn-sm {$b[1]} ms-1'><i class='ti {$b[2]} me-1'></i>{$b[0]}</button></form>";
            }
         }
         echo '</td></tr>';
      }
      echo '</tbody></table></div></div>';
   }

   /**
    * Droit de l'onglet de signature du ticket, qui porte la carte des demandes en attente. Relu ici : un onglet
    * forcé par son adresse (ajax/common.tabs.php) s'affiche sans repasser par getTabNameForItem.
    */
   private static function canTicketTab(): bool {
      if (self::PLUGIN === 'rp') {
         return class_exists('PluginRpCriDetail') && method_exists('PluginRpCriDetail', 'canSeeTab') && PluginRpCriDetail::canSeeTab();
      }
      return Session::haveRight('plugin_gestion_sign', READ);
   }

   /**
    * Fenêtre « Renvoyer par mail » de la fiche d'un rapport : la même que celle d'un bon de livraison.
    * L'adresse se saisit librement ; les adresses du client connues sont proposées (liste native du navigateur).
    * Des adresses peuvent être mises en copie, séparées par des virgules.
    */
   static function resendModal(int $id, string $email): string {
      global $DB;
      $mid   = 'rp-resend-mail-' . $id;
      $mails = [];
      try {
         $row   = $DB->request(['SELECT' => ['id_ticket'], 'FROM' => 'glpi_plugin_rp_cridetails', 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();
         $mails = self::clientEmails((int)($row['id_ticket'] ?? 0));
      } catch (\Throwable $e) {
         self::log('resendModal : ' . $e->getMessage());
      }
      $value   = trim($email) !== '' ? trim($email) : (string)($mails[0] ?? '');
      $options = implode('', array_map(static fn($m) => '<option value="' . htmlspecialchars($m, ENT_QUOTES) . '">', $mails));
      return "<div class='modal fade' id='{$mid}' tabindex='-1' aria-labelledby='{$mid}-label' aria-hidden='true'><div class='modal-dialog'>"
           . "<form method='post' action='" . PLUGIN_RP_WEBDIR . "/front/cridetail.form.php' class='modal-content'>"
           . Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) . Html::hidden('id', ['value' => $id])
           . "<div class='modal-header'><h5 class='modal-title' id='{$mid}-label'>Renvoyer le rapport</h5>"
           . "<button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='Fermer'></button></div>"
           . "<div class='modal-body'><label class='form-label' for='{$mid}-to'>Destinataire</label>"
           . "<input type='email' id='{$mid}-to' name='to' class='form-control' required list='{$mid}-mails' value='" . htmlspecialchars($value, ENT_QUOTES) . "' placeholder='client@exemple.fr'>"
           . "<datalist id='{$mid}-mails'>{$options}</datalist>"
           . "<label class='form-label mt-3' for='{$mid}-cc'>Copie (CC)</label>"
           . "<input type='text' id='{$mid}-cc' name='cc' class='form-control' placeholder='Adresses en copie, séparées par des virgules'></div>"
           . "<div class='modal-footer'><button type='button' class='btn btn-secondary' data-bs-dismiss='modal'>Fermer</button>"
           . "<button type='submit' name='rp_resend_mail' value='1' class='btn btn-primary'>Envoyer le mail</button></div>"
           . '</form></div></div>';
   }

   /**
    * Renvoie le PDF d'un rapport par e-mail, avec le gabarit de mail du plugin (celui de la génération).
    *
    * @param string $cc adresses en copie, séparées par des virgules (points-virgules et espaces acceptés)
    * @return array{0:bool,1:string} réussite, message pour le technicien
    */
   static function resendReport(int $id, string $to, string $cc = ''): array {
      global $DB, $CFG_GLPI;

      $to = trim($to);
      if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
         return [false, 'Adresse e-mail invalide.'];
      }
      // Copies : chaque adresse est vérifiée ; un doublon, ou le destinataire lui-même, n'est pas repris.
      $copies = [];
      $seen   = [strtolower($to) => true];
      foreach (preg_split('/[\s,;]+/', trim($cc), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
         if (!filter_var($c, FILTER_VALIDATE_EMAIL)) {
            return [false, 'Adresse en copie invalide : ' . $c];
         }
         if (!isset($seen[strtolower($c)])) {
            $seen[strtolower($c)] = true;
            $copies[]             = $c;
         }
      }
      $copy_note = $copies !== [] ? ' (copie : ' . implode(', ', $copies) . ')' : '';
      if (!self::mailOn()) {
         return [false, 'Les notifications par e-mail sont désactivées sur ce GLPI : rien n\'a été envoyé.'];
      }
      $r = $DB->request(['FROM' => 'glpi_plugin_rp_cridetails', 'WHERE' => ['id' => $id]])->current();
      if (!$r) {
         return [false, 'Rapport introuvable.'];
      }
      $doc_id = (int)$r['id_documents'];
      $path   = self::documentPath($doc_id);
      if ($path === '') {
         return [false, 'Le PDF de ce rapport est introuvable.'];
      }
      if (filesize($path) > 15 * 1024 * 1024) {
         return [false, 'Le PDF dépasse 15 Mo : il ne peut pas partir par e-mail.'];
      }

      $ticket = new Ticket();
      $tid    = (int)$r['id_ticket'];
      $tf     = $ticket->getFromDB($tid) ? $ticket->fields : [];
      $base   = rtrim((string)($CFG_GLPI['url_base'] ?? ''), '/');
      $types  = [
         0 => ['Fiche de prise en charge', 'la fiche de prise en charge'],
         1 => ["Rapport d'intervention", "le rapport d'intervention"],
         2 => ["Rapport d'intervention", 'le rapport'],
         3 => ["Rapport d'atelier", "le rapport d'atelier"],
      ];
      [$titel, $type] = $types[(int)$r['type']] ?? ['Rapport', 'le rapport'];
      $sec  = (int)($tf['actiontime'] ?? 0);
      $time = floor($sec / 3600) . 'h' . str_pad((string)floor(($sec % 3600) / 60), 2, '0', STR_PAD_LEFT);
      $cat  = '';
      if (!empty($tf['itilcategories_id'])) {
         $c   = $DB->request(['SELECT' => ['name'], 'FROM' => 'glpi_itilcategories', 'WHERE' => ['id' => (int)$tf['itilcategories_id']]])->current();
         $cat = (string)($c['name'] ?? '');
      }
      $client = $DB->tableExists('glpi_plugin_rp_dataclient')
         ? ($DB->request(['FROM' => 'glpi_plugin_rp_dataclient', 'WHERE' => ['id_ticket' => $tid], 'LIMIT' => 1])->current() ?: [])
         : [];
      $tags = [
         '##document.weblink##'      => '<a href="' . $base . '/front/document.send.php?docid=' . $doc_id . '">Adresse du document</a>',
         '##ticket.id##'             => sprintf('%07d', $tid),
         '##ticket.url##'            => '<a href="' . $base . '/front/ticket.form.php?id=' . $tid . '">Adresse du ticket</a>',
         '##ticket.creationdate##'   => (string)($tf['date_creation'] ?? ''),
         '##ticket.closedate##'      => (string)($tf['closedate'] ?? ''),
         '##task.time##'             => $time,
         '##ticket.description##'    => html_entity_decode((string)($tf['content'] ?? ''), ENT_QUOTES, 'UTF-8'),
         '##ticket.entity.address##' => (string)($client['address'] ?? ''),
         '##ticket.entity##'         => (string)($client['society'] ?? ''),
         '##ticket.category##'       => $cat,
         '##ticket.time##'           => $time,
         '##ticket.title##'          => html_entity_decode((string)($tf['name'] ?? ''), ENT_QUOTES, 'UTF-8'),
         '##rapport.type.titel##'    => $titel,
         '##rapport.type##'          => $type,
         '##rapport.date.creation##' => !empty($r['date']) ? date('d/m/Y', strtotime((string)$r['date'])) : '',
      ];
      // Comme à la génération : valeurs échappées dans le HTML, liens et description en texte dans le sujet et le texte.
      $plain = $tags;
      foreach ($tags as $tag => $value) {
         if (in_array($tag, ['##document.weblink##', '##ticket.url##', '##ticket.description##'], true)) {
            $plain[$tag] = PluginRpMailtemplate::text($value);
         } else {
            $tags[$tag] = htmlspecialchars($value, ENT_QUOTES);
         }
      }

      // Gabarit de mail réglé dans la configuration du plugin, dans la langue de la session si elle existe.
      $subject = $html = $text = '';
      $tpl_id  = (int)(PluginRpConfig::getInstance()->fields['gabarit'] ?? 0);
      if ($tpl_id > 0) {
         $lang = (string)($_SESSION['glpilanguage'] ?? ($CFG_GLPI['language'] ?? 'fr_FR'));
         $best = null;
         foreach ($DB->request(['FROM' => 'glpi_notificationtemplatetranslations', 'WHERE' => ['notificationtemplates_id' => $tpl_id]]) as $tr) {
            $rank = array_search((string)$tr['language'], [$lang, substr($lang, 0, 2), ''], true);
            $rank = $rank === false ? 9 : (int)$rank;
            if ($best === null || $rank < $best[0]) {
               $best = [$rank, $tr];
            }
         }
         if ($best !== null) {
            $subject = (string)($best[1]['subject'] ?? '');
            $text    = html_entity_decode((string)($best[1]['content_text'] ?? ''), ENT_QUOTES, 'UTF-8');
            $html    = html_entity_decode((string)($best[1]['content_html'] ?? ''), ENT_QUOTES, 'UTF-8');
         }
      }
      $footer = html_entity_decode((string)(Config::getConfigurationValues('core', ['mailing_signature'])['mailing_signature'] ?? ''), ENT_QUOTES, 'UTF-8');
      $eol    = static fn(string $s): string => (string)preg_replace("/\r\n|\r|\n/u", "\r\n", str_replace("\0", '', $s));
      // Modèle absent ou vide : texte du plugin. Une seule des deux versions : l'autre en est tirée.
      $def = PluginRpConfig::mailDefs()['report'];
      if (PluginRpMailtemplate::text($html) === '' && trim($text) === '') {
         [$html, $text] = [$def['html'], $def['text']];
      } elseif (trim($text) === '') {
         $text = PluginRpMailtemplate::text($html);
      } elseif (trim($html) === '') {
         $html = nl2br(htmlspecialchars($text, ENT_QUOTES));
      }
      $subject = strtr(trim($subject) !== '' ? $subject : $def['subject'], $plain);
      $html    = $eol(strtr($html, $tags));
      $text    = $eol(strtr($text, $plain));
      if ($footer !== '') {
         $html .= '<br>' . $footer;
         $text .= "\r\n" . strip_tags($footer);
      }

      try {
         $from      = trim((string)($CFG_GLPI['from_email'] ?? '')) ?: (string)($CFG_GLPI['admin_email'] ?? '');
         $from_name = trim((string)($CFG_GLPI['from_email_name'] ?? '')) ?: (string)($CFG_GLPI['admin_email_name'] ?? 'GLPI');
         if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return [false, "L'adresse d'expédition de GLPI n'est pas réglée."];
         }
         $m = new GLPIMailer();
         $m->addCustomHeader('X-Auto-Response-Suppress: OOF, DR, NDR, RN, NRN');
         $e = $m->getEmail();
         $e->from(new \Symfony\Component\Mime\Address($from, $from_name));
         $e->to($to);
         if ($copies !== []) {
            $e->cc(...$copies);
         }
         $e->attachFromPath($path);
         if ($subject !== '') {
            $m->Subject = $subject;
         }
         $m->Body    = PluginRpMailtemplate::embedImages($e, $html);
         $m->AltBody = $text;
         if (!$m->send()) {
            return [false, "Erreur lors de l'envoi du mail : " . (string)$m->ErrorInfo];
         }
      } catch (\Throwable $ex) {
         self::log('resendReport : ' . $ex->getMessage());
         return [false, "Erreur lors de l'envoi du mail : " . $ex->getMessage()];
      }

      $DB->update('glpi_plugin_rp_cridetails', ['send_mail' => 1, 'email' => mb_substr($to, 0, 255)], ['id' => $id]);
      self::history($tid, 'Rapport renvoyé par mail à ' . $to . $copy_note, $id);
      return [true, 'Mail envoyé à ' . $to . $copy_note];
   }

   /** État du fichier signé : intact | changed | unknown. */
   static function integrity(array $p): string {
      $path = self::documentPath(self::currentDocumentId($p));
      if ($path === '' || (string)$p['sha256_signed'] === '') {
         return 'unknown';
      }
      return hash_equals((string)$p['sha256_signed'], hash_file('sha256', $path)) ? 'intact' : 'changed';
   }

   /** Fiche d'une preuve : l'état, trois cartes courtes, le journal. */
   static function showProof(int $id): void {
      global $DB;
      $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $id]])->current();
      if (!$p) {
         echo "<div class='alert alert-warning m-3'>Preuve introuvable.</div>";
         return;
      }
      [$events, $chain_ok] = self::eventsOf($p);
      $state = self::integrity($p);
      $e     = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);

      $states = [
         'intact'  => ['text-green', 'ti-shield-check', 'Document intact depuis la signature'],
         'changed' => ['text-red', 'ti-alert-triangle', 'Le fichier rangé dans GLPI ne correspond plus au document signé'],
         'unknown' => ['text-secondary', 'ti-shield', "Fichier non présent sur ce serveur : vérifiez un PDF pour le comparer"],
      ];
      [$color, $icon, $label] = $states[$state];
      $url = self::formUrl();

      echo "<div class='m-3'>";
      echo "<div class='d-flex flex-wrap align-items-center gap-3 mb-3'>"
         . "<i class='ti {$icon} {$color}' style='font-size:2.2rem'></i>"
         . "<div class='flex-fill'><div class='h3 mb-0'>Signé le " . Html::convDateTime((string)$p['signed_at']) . "</div><div class='{$color} fw-bold'>{$label}</div></div>"
         . "<a class='btn btn-primary' href='{$url}?id={$id}&amp;certificate=1'><i class='ti ti-download me-1'></i>Télécharger le certificat</a>"
         . "<form method='post' action='{$url}' enctype='multipart/form-data' class='d-flex gap-2 align-items-center'>"
         . Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) . Html::hidden('id', ['value' => $id])
         . "<input type='file' name='pdf' accept='application/pdf' class='form-control form-control-sm' style='max-width:220px' required aria-label='PDF à vérifier'>"
         . "<button type='submit' name='esign_verify' value='1' class='btn btn-outline-secondary'>Vérifier un PDF</button></form>"
         . '</div>';

      $row  = static fn($k, $v) => "<div class='datagrid-item'><div class='datagrid-title'>{$k}</div><div class='datagrid-content'>{$v}</div></div>";
      $card = static fn($title, $rows) => "<div class='col-md-4'><div class='card h-100'><div class='card-header'><h3 class='card-title'>{$title}</h3></div>"
            . "<div class='card-body'><div class='datagrid' style='--tblr-datagrid-item-width:100%'>" . implode('', $rows) . '</div></div></div></div>';

      $sig = (string)$p['signature_png'] !== ''
         ? "<img alt='Signature' style='max-height:60px;max-width:100%' src='data:image/png;base64," . $e($p['signature_png']) . "'>" : '';
      echo "<div class='row g-3 mb-3'>";
      echo $card('Signataire', [
         $row('Nom', '<strong>' . $e($p['signer_name']) . '</strong>'),
         $row('E-mail', (string)$p['signer_email'] !== '' ? $e($p['signer_email']) : 'non communiqué'),
         $row('Identité', (string)$p['mode'] === 'remote' ? 'code reçu par e-mail, validé' : 'déclarée sur place'),
         $row('Signature', $sig),
      ]);
      echo $card('Signature', [
         $row('Mode', '<strong>' . $e(self::modeLabel((string)$p['mode'])) . '</strong>'),
         $row((string)$p['mode'] === 'remote' ? 'Demandée par' : 'Recueillie par', $e(getUserName((int)$p['users_id']))),
         $row('Adresse IP', $e($p['ip']) . ((string)$p['mode'] === 'remote' ? ' (signataire)' : ' (appareil du technicien)')),
         $row('Appareil', "<span class='text-secondary small'>" . $e($p['user_agent']) . '</span>'),
      ]);
      echo $card('Document', [
         $row('Référence', '<strong>' . $e($p['reference']) . '</strong>'),
         $row('Document', $e($p['document_name']) . ((int)$p['tickets_id'] > 0 ? " · <a href='" . Ticket::getFormURLWithID((int)$p['tickets_id']) . "'>ticket " . (int)$p['tickets_id'] . '</a>' : '')),
         $row('Empreinte SHA-256', "<code class='small' style='word-break:break-all'>" . $e($p['sha256_signed']) . '</code>'),
         $row('Imprimé sur le PDF', '<code>' . $e(substr((string)$p['seal'], 0, 12)) . '</code>'),
      ]);
      echo '</div>';

      echo "<div class='card'><div class='card-header'><h3 class='card-title'>Journal de la signature</h3><div class='card-actions "
         . ($chain_ok ? 'text-secondary' : 'text-red fw-bold') . "'><i class='ti " . ($chain_ok ? 'ti-lock' : 'ti-alert-triangle') . " me-1'></i>"
         . ($chain_ok ? 'Journal intact' : 'Journal modifié après coup') . '</div></div>'
         . "<div class='table-responsive'><table class='table table-vcenter card-table'><thead><tr><th style='width:170px'>Date</th><th style='width:230px'>Étape</th><th>Détail</th></tr></thead><tbody>";
      foreach ($events as $ev) {
         echo '<tr><td>' . Html::convDateTime((string)$ev['date_event']) . '</td><td class="fw-bold">' . $e($ev['step']) . '</td><td>' . $e(self::shownDetail((string)$ev['detail'])) . '</td></tr>';
      }
      echo '</tbody></table></div></div></div>';
   }

   /** Détail d'une étape tel qu'il s'affiche : la durée de conservation, écrite par les premières preuves, n'est plus montrée. */
   private static function shownDetail(string $detail): string {
      return (string)preg_replace('/, conservée \d+ ans$/u', '', $detail);
   }

   /** Compare un PDF fourni à l'empreinte du document signé. */
   static function verifyUpload(int $id, string $tmp): ?bool {
      global $DB;
      $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $id]])->current();
      if (!$p || !is_file($tmp) || (string)$p['sha256_signed'] === '') {
         return null;
      }
      return hash_equals((string)$p['sha256_signed'], hash_file('sha256', $tmp));
   }

   // ======================================================================
   //  Certificat de signature (PDF d'une page)
   // ======================================================================

   /** Envoie le certificat au navigateur, sous un nom qui dit de quel document il s'agit. */
   static function certificate(int $id): void {
      global $DB;
      $pdf = self::certificateData($id);
      if ($pdf === '') {
         http_response_code(404);
         return;
      }
      $p    = $DB->request(['SELECT' => ['reference', 'document_name'], 'FROM' => self::T_PROOF, 'WHERE' => ['id' => $id]])->current();
      $name = 'Certificat_' . self::fileSlug((string)($p['document_name'] ?? '')) . '_' . self::fileSlug((string)($p['reference'] ?? (string)$id));
      // GLPI tient un tampon de sortie autour de la page : on écrit dedans, sans le fermer.
      header('Content-Type: application/pdf');
      header('Content-Disposition: attachment; filename="' . $name . '.pdf"');
      header('Content-Length: ' . strlen($pdf));
      echo $pdf;
   }

   /** Contenu du certificat (PDF), '' si la preuve n'existe pas. */
   static function certificateData(int $id): string {
      global $DB;
      $p = $DB->request(['FROM' => self::T_PROOF, 'WHERE' => ['id' => $id, 'status' => 1]])->current();
      if (!$p) {
         return '';
      }
      if (!class_exists('FPDF')) {
         if (self::PLUGIN === 'rp') {
            require_once PLUGIN_RP_DIR . '/fpdf/fpdf.php';
         } else {
            require_once PLUGIN_GESTION_DIR . '/vendor/autoload.php';
         }
      }
      [$events] = self::eventsOf($p);
      $t = static fn($s) => (string)mb_convert_encoding((string)$s, 'Windows-1252', 'UTF-8');

      $pdf = new \FPDF('P', 'mm', 'A4');
      $pdf->SetAutoPageBreak(true, 18);
      $pdf->SetMargins(18, 18, 18);
      $pdf->AddPage();
      $pdf->SetTextColor(47, 63, 100);
      $pdf->SetFont('Helvetica', 'B', 20);
      $pdf->Cell(0, 10, $t('Certificat de signature'), 0, 1, 'R');
      $pdf->SetFont('Courier', '', 11);
      $pdf->SetTextColor(20, 24, 31);
      $pdf->Cell(0, 6, $t($p['reference']), 0, 1, 'R');
      $pdf->SetDrawColor(47, 63, 100);
      $pdf->SetLineWidth(0.6);
      $pdf->Line(18, $pdf->GetY() + 2, 192, $pdf->GetY() + 2);
      $pdf->Ln(7);

      $section = static function (string $title) use ($pdf, $t) {
         $pdf->Ln(2);
         $pdf->SetFont('Helvetica', 'B', 12);
         $pdf->SetTextColor(47, 63, 100);
         $pdf->Cell(0, 7, $t($title), 0, 1);
         $pdf->SetTextColor(20, 24, 31);
      };
      $line = static function (string $k, string $v, bool $mono = false) use ($pdf, $t) {
         $pdf->SetFont('Helvetica', '', 10);
         $pdf->SetTextColor(91, 98, 112);
         $pdf->Cell(42, 6, $t($k), 0, 0);
         $pdf->SetTextColor(20, 24, 31);
         $pdf->SetFont($mono ? 'Courier' : 'Helvetica', '', $mono ? 9 : 10);
         $pdf->MultiCell(0, 6, $t($v), 0, 'L');
      };

      $section('Document');
      $line('Nom', (string)$p['document_name']);
      if ((int)$p['tickets_id'] > 0) {
         $line('Ticket', (string)(int)$p['tickets_id']);
      }
      $line('Empreinte SHA-256', (string)$p['sha256_signed'], true);
      $line('Imprimé sur le PDF', substr((string)$p['seal'], 0, 12), true);

      $section('Signataire');
      $line('Nom', (string)$p['signer_name']);
      $line('E-mail', (string)$p['signer_email'] !== '' ? (string)$p['signer_email'] : 'non communiqué');
      $line('Identité', (string)$p['mode'] === 'remote' ? 'code à 6 chiffres reçu par e-mail, validé' : 'déclarée sur place');

      $section('Signature');
      $line('Date', date('d/m/Y à H:i:s', strtotime((string)$p['signed_at'])));
      $line('Mode', self::modeLabel((string)$p['mode']));
      $line((string)$p['mode'] === 'remote' ? 'Demandée par' : 'Recueillie par', getUserName((int)$p['users_id']));
      $line('Adresse IP', (string)$p['ip'] . ((string)$p['mode'] === 'remote' ? ' (signataire)' : ' (appareil du technicien)'));
      $line('Appareil', mb_substr((string)$p['user_agent'], 0, 110));
      $png = base64_decode((string)$p['signature_png'], true);
      if ($png !== false && strlen($png) > 60) {
         $tmp = tempnam(sys_get_temp_dir(), 'esg');
         if ($tmp !== false) {
            file_put_contents($tmp, $png);
            try {
               $y = $pdf->GetY() + 1;
               $pdf->SetLineWidth(0.2);
               $pdf->SetDrawColor(118, 118, 118);
               $pdf->Rect(60, $y, 70, 20);
               $size  = @getimagesize($tmp);
               $ratio = ($size && $size[1] > 0) ? $size[0] / $size[1] : 3.2;
               $w     = min(66, 18 * $ratio);
               $pdf->Image($tmp, 60 + (70 - $w) / 2, $y + 1 + (18 - $w / $ratio) / 2, $w, 0, 'PNG');
               $pdf->SetY($y + 22);
            } catch (\Throwable $e) {
               // image illisible : le certificat part sans elle
            }
            @unlink($tmp);
         }
      }

      $section('Journal');
      $pdf->SetFont('Helvetica', 'B', 9);
      $pdf->Cell(36, 6, 'Date', 'B', 0);
      $pdf->Cell(46, 6, $t('Étape'), 'B', 0);
      $pdf->Cell(0, 6, $t('Détail'), 'B', 1);
      $pdf->SetFont('Helvetica', '', 9);
      foreach ($events as $ev) {
         $pdf->Cell(36, 6, date('d/m/Y H:i:s', strtotime((string)$ev['date_event'])), 'B', 0);
         $pdf->Cell(46, 6, $t(mb_substr((string)$ev['step'], 0, 28)), 'B', 0);
         $pdf->Cell(0, 6, $t(mb_substr(self::shownDetail((string)$ev['detail']), 0, 62)), 'B', 1);
      }

      $pdf->Ln(6);
      $pdf->SetFont('Helvetica', '', 9);
      $pdf->SetTextColor(91, 98, 112);
      $pdf->MultiCell(0, 5, $t("Vérification : dans GLPI, fiche du document, onglet « Preuve », bouton « Vérifier un PDF »."), 0, 'L');

      return (string)$pdf->Output('S');
   }
}
