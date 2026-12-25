<?php
/**
 * Listes « Rapports à générer » : les tickets terminés qui n'ont pas encore leur rapport.
 *
 * Deux listes, même écran et mêmes gestes (deux sous-onglets de front/hotlinetogenerate.php et
 * front/reporttogenerate.php) :
 *  - « Rapports hotline » (PluginRpHotlinetogenerate) : tickets résolus ou clos qui ont consommé du crédit
 *    (plugin Credit) et n'ont pas de rapport hotline — la liste qui était dans le plugin Statistiques ;
 *  - « Rapports d'intervention » (PluginRpReporttogenerate) : tickets résolus ou clos avec au moins une tâche,
 *    sans rapport d'intervention ni rapport hotline, et sans crédit consommé.
 *
 * Chaque liste est une liste NATIVE de GLPI branchée sur une vue SQL (une ligne = un ticket, même numéro) :
 * critères, tri, colonnes, exports, recherches sauvegardées et actions de masse sont ceux du moteur de recherche.
 * Un objet par liste : GLPI mémorise la recherche par type d'objet, chaque sous-onglet garde donc la sienne.
 *
 * Deux actions de masse, une chacune :
 *  - « Générer les rapports » : un rapport par ticket, produit par la fenêtre et le générateur du plugin comme
 *    depuis le ticket, rattaché au ticket, sans mail au client ;
 *  - « Faire signer à distance » : un mail et un code par client (adresse du demandeur du ticket, hors domaines
 *    exclus dans les réglages), tous ses documents dans la même demande (PluginRpProof, envoi groupé).
 * Une page de suivi traite les tickets un par un, à la vue de l'utilisateur (front/togenerate.job.php).
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

abstract class PluginRpTogenerate extends CommonDBTM implements \Glpi\Search\DefaultSearchRequestInterface {

   /** Droit « Rapports à générer » : Lecture = consulter les listes, Créer = y générer (3.3.6). */
   public static string $rightname = 'plugin_rp_togenerate';

   const RP_TABLE            = 'glpi_plugin_rp_cridetails';
   const CREDIT_TABLE        = 'glpi_plugin_credit_tickets';
   const CREDIT_ENTITY_TABLE = 'glpi_plugin_credit_entities';

   /** Générations lancées par l'action de masse, en session. */
   const SESSION_JOBS = 'plugin_rp_togenerate_jobs';

   /** Options de recherche (les mêmes numéros que l'ancienne liste du plugin Statistiques). */
   const SO_TICKET      = 1;
   const SO_ID          = 2;
   const SO_TITLE       = 3;
   const SO_CATEGORY    = 7;
   const SO_STATUS      = 12;
   const SO_OPENED      = 15;
   const SO_CLOSED      = 16;
   const SO_SOLVED      = 17;
   const SO_ENTITY      = 80;
   const SO_CREDIT      = 101;
   const SO_TECH        = 102;
   const SO_ACTION      = 103;
   const SO_CREDIT_NAME = 104;
   const SO_MAIL        = 105;
   const SO_REMOTE      = 106;
   const SO_TASKS       = 107;

   /** Valeurs du critère « Catégorie » : tout un groupe, ou une catégorie. */
   private const SCOPE_GROUP    = 'e';
   private const SCOPE_CATEGORY = 'c';

   /** Groupe de catégories reconnu au nom de son entité (critère d'ouverture des rapports hotline). */
   private const DEFAULT_ENTITY_KEYS = ['easisupport', 'easysupport'];

   // ------------------------------------------------------------------
   // Ce qui distingue les deux listes
   // ------------------------------------------------------------------

   /** Type du rapport produit (glpi_plugin_rp_cridetails.type : 1 intervention, 2 hotline). */
   abstract static function reportType(): int;

   /** Types de rapport qui sortent un ticket de la liste. */
   abstract static function blockingTypes(): array;

   /** Fenêtre du plugin qui produit ce rapport (rp_loadCriForm). */
   abstract static function formName(): string;

   /** Fonction de PluginRpAccess qui ouvre la production de ce rapport. */
   abstract static function accessKey(): string;

   /** Libellé du sous-onglet. */
   abstract static function tabLabel(): string;

   /** Libellé d'un rapport, au singulier (colonne, bouton). */
   abstract static function reportLabel(): string;

   /** Les plugins et tables dont la liste a besoin sont-ils là ? */
   abstract static function isAvailable(): bool;

   abstract protected static function viewSql(): string;

   /** Colonnes par défaut (la colonne 1, le ticket, l'est toujours). */
   abstract protected static function defaultColumns(): array;

   /** Options de recherche propres à la liste. */
   protected static function extraSearchOptions(): array {
      return [];
   }

   /** Les listes, dans l'ordre des sous-onglets. */
   static function lists(): array {
      return ['PluginRpHotlinetogenerate', 'PluginRpReporttogenerate'];
   }

   /** Listes que ce profil peut ouvrir. */
   static function visibleLists(): array {
      return array_values(array_filter(self::lists(), static fn($c) => class_exists($c) && $c::canView()));
   }

   /** Interrupteur du module « Rapports à générer » (configuration du plugin, glpi_configs « plugin:rp »). */
   const CFG_MODULE = 'module_togenerate';

   /** Le module est-il allumé ? (Oui tant qu'il n'a pas été mis sur Non.) */
   static function moduleOn(): bool {
      static $on = null;
      if ($on === null) {
         try {
            $on = (string)(Config::getConfigurationValues('plugin:rp', [self::CFG_MODULE])[self::CFG_MODULE] ?? '1') !== '0';
         } catch (\Throwable $e) {
            $on = true;
         }
      }
      return $on;
   }

   /** Entrée du menu commune aux deux listes (fil d'Ariane « … / À générer », « Chercher dans le menu »). */
   const MENU_OPTION = 'rp_togen';

   /** Clé de la liste dans la barre du module (sous-onglet). */
   static function tabKey(): string {
      return 'rp_togen_' . static::reportType();
   }

   /** Adresse de la page dans le dossier du plugin : /front/hotlinetogenerate.php, /front/reporttogenerate.php. */
   static function pagePath(): string {
      return '/front/' . strtolower(substr(static::class, strlen('PluginRp'))) . '.php';
   }

   /**
    * Compteur de l'accueil : le nombre de lignes de la liste telle qu'elle s'ouvre (sa recherche par défaut, passée
    * par le moteur de recherche de GLPI : mêmes critères, mêmes entités, même nombre). 0 si la liste est fermée ou
    * en échec (journalisé).
    */
   static function pendingCount(): int {
      if (!static::canView() || !static::ensureView()) {
         return 0;
      }
      try {
         $data = Search::prepareDatasForSearch(static::class, static::getDefaultSearchRequest());
         Search::constructSQL($data);
         Search::constructData($data, true);
         return (int)($data['data']['totalcount'] ?? 0);
      } catch (\Throwable $e) {
         Toolbox::logInFile('plugin-rp', static::tabLabel() . ' à générer (compteur) : ' . $e->getMessage() . "\n");
         return 0;
      }
   }

   // ------------------------------------------------------------------
   // Droits : lecture seule, gestes réservés
   // ------------------------------------------------------------------

   /** Module allumé, droit « Rapports à générer » en lecture, ET plugins sources présents (sans eux, pas de vue). */
   static function canView(): bool {
      return self::moduleOn() && Session::haveRight(self::$rightname, READ) && static::isAvailable();
   }

   static function canCreate(): bool {
      return false;
   }

   static function canUpdate(): bool {
      return false;
   }

   static function canDelete(): bool {
      return false;
   }

   static function canPurge(): bool {
      return false;
   }

   /**
    * Générer : droit « Rapports à générer » en création, ET mêmes règles que le bouton de l'onglet du ticket pour
    * ce rapport (droit du profil et accès individuels) : la liste n'ouvre jamais plus que le ticket.
    */
   static function canGenerate(): bool {
      return static::canView() && Session::haveRight(self::$rightname, CREATE)
         && PluginRpAccess::canUse(static::accessKey(), CREATE);
   }

   /** Pourquoi la génération est fermée à ce profil (vide quand elle est ouverte). */
   static function generateRefusal(): string {
      if (static::canGenerate()) {
         return '';
      }
      if (!Session::haveRight(self::$rightname, CREATE)) {
         return __("Consultation seule : la génération demande le droit « Rapports à générer › Créer » du profil.", 'rp');
      }
      $label = (string)(PluginRpAccess::getFeatures()[static::accessKey()]['label'] ?? static::tabLabel());
      return sprintf(__("Consultation seule : la génération demande aussi le droit « %s › Créer » du profil (ou une règle d'accès individuelle vous en exclut).", 'rp'), $label);
   }

   /** Faire signer à distance en masse : droit « Envoyer » de la signature à distance, et production du rapport. */
   static function canSendRemote(): bool {
      return class_exists('PluginRpProof') && PluginRpProof::canMassRemote() && static::canGenerate();
   }

   /** Une ligne EST un ticket : ses liens ouvrent le ticket. */
   public static function getFormURL($full = true) {
      return Ticket::getFormURL($full);
   }

   /** Page de la liste : front/hotlinetogenerate.php, front/reporttogenerate.php. */
   public static function getSearchURL($full = true) {
      global $CFG_GLPI;
      $path = '/plugins/rp/front/' . strtolower(substr(static::class, strlen('PluginRp'))) . '.php';
      return ($full ? $CFG_GLPI['root_doc'] : '') . $path;
   }

   // ------------------------------------------------------------------
   // Vue SQL
   // ------------------------------------------------------------------

   /**
    * Crée ou recrée la vue quand sa définition a changé (un plugin source installé depuis, une version du
    * plugin) : l'empreinte de la définition est retenue dans la configuration. Appelée à l'installation et à
    * l'affichage. Un échec est journalisé : la liste annonce alors qu'elle n'a pas pu être préparée.
    */
   static function ensureView(): bool {
      global $DB;
      if (!static::isAvailable()) {
         return false;
      }
      try {
         $table = static::getTable();
         $sql   = static::viewSql();
         $key   = 'togen_view_' . static::reportType();
         $sig   = substr(md5($sql), 0, 16);
         $have  = (string)(Config::getConfigurationValues('plugin:rp', [$key])[$key] ?? '');
         if ($have !== $sig || !self::viewExists($table)) {
            $DB->doQuery('CREATE OR REPLACE VIEW ' . $DB->quoteName($table) . ' AS ' . $sql);
            Config::setConfigurationValues('plugin:rp', [$key => $sig]);
         }
         static::ensureDisplayPreferences();
         return true;
      } catch (\Throwable $e) {
         Toolbox::logInFile('plugin-rp', static::tabLabel() . ' à générer (vue SQL) : ' . $e->getMessage() . "\n");
         return false;
      }
   }

   /** Une vue n'est pas une « table » pour GLPI (tableExists() ne voit que les tables) : lue dans le schéma. */
   private static function viewExists(string $table): bool {
      global $DB;
      $row = $DB->request([
         'COUNT' => 'cpt',
         'FROM'  => 'information_schema.tables',
         'WHERE' => ['table_schema' => $DB->dbdefault, 'table_name' => $table],
      ])->current();
      return (int)($row['cpt'] ?? 0) > 0;
   }

   /** À l'installation et à la mise à jour : les vues des deux listes. */
   static function installViews(): void {
      foreach (self::lists() as $class) {
         if (class_exists($class)) {
            $class::ensureView();
         }
      }
   }

   /** À la désinstallation : vues, colonnes, recherches sauvegardées et empreintes retirées. */
   static function dropViews(): void {
      global $DB;
      foreach (self::lists() as $class) {
         if (!class_exists($class)) {
            continue;
         }
         try {
            $DB->doQuery('DROP VIEW IF EXISTS ' . $DB->quoteName($class::getTable()));
            $DB->delete(DisplayPreference::getTable(), ['itemtype' => $class]);
            $DB->delete(SavedSearch::getTable(), ['itemtype' => $class]);
            Config::deleteConfigurationValues('plugin:rp', ['togen_view_' . $class::reportType()]);
         } catch (\Throwable $e) {
            Toolbox::logInFile('plugin-rp', 'Rapports à générer (désinstallation) : ' . $e->getMessage() . "\n");
         }
      }
      try {
         // Interrupteurs des modules et marque de la reprise des droits (3.3.6) : partent avec le plugin.
         Config::deleteConfigurationValues('plugin:rp', [self::CFG_MODULE, 'module_reports', 'togenerate_rights']);
      } catch (\Throwable $e) {
         Toolbox::logInFile('plugin-rp', 'Rapports à générer (désinstallation) : ' . $e->getMessage() . "\n");
      }
   }

   /** Technicien d'un ticket : auteur de la dernière solution non refusée, sinon premier technicien attribué. */
   protected static function techSql(): string {
      $solution = ITILSolution::getTable();
      $actors   = Ticket_User::getTable();
      return "COALESCE(
                    (SELECT `s`.`users_id` FROM `{$solution}` `s`
                      WHERE `s`.`itemtype` = 'Ticket' AND `s`.`items_id` = `t`.`id`
                        AND `s`.`users_id` > 0 AND `s`.`status` <> " . (int)CommonITILValidation::REFUSED . "
                      ORDER BY `s`.`date_creation` DESC, `s`.`id` DESC LIMIT 1),
                    (SELECT `tu`.`users_id` FROM `{$actors}` `tu`
                      WHERE `tu`.`tickets_id` = `t`.`id` AND `tu`.`type` = " . (int)CommonITILActor::ASSIGN . "
                        AND `tu`.`users_id` > 0
                      ORDER BY `tu`.`id` ASC LIMIT 1),
                    0
                )";
   }

   /**
    * Colonnes communes de la vue. `client_mail` et `remote_state` répètent le numéro du ticket : ce sont les
    * colonnes « Adresse du client » et « Signature à distance », calculées à l'affichage.
    */
   protected static function commonColumns(): string {
      return "`t`.`id`                AS `id`,
                `t`.`id`                AS `tickets_id`,
                `t`.`name`              AS `title`,
                `t`.`entities_id`       AS `entities_id`,
                `t`.`status`            AS `status`,
                `t`.`date`              AS `date`,
                `t`.`solvedate`         AS `solvedate`,
                `t`.`closedate`         AS `closedate`,
                `t`.`itilcategories_id` AS `itilcategories_id`,
                `cat`.`completename`    AS `itilcategory_name`,
                " . static::techSql() . " AS `users_id_tech`,
                `t`.`id`                AS `client_mail`,
                `t`.`id`                AS `remote_state`";
   }

   /**
    * Colonnes par défaut (préférences générales, users_id = 0) : posées à la première ouverture, puis complétées
    * par une colonne par défaut apparue depuis, à sa place. Les colonnes ôtées ou déplacées ensuite ne sont pas
    * touchées, et chacun peut choisir les siennes.
    */
   protected static function ensureDisplayPreferences(): void {
      global $DB;
      $table = DisplayPreference::getTable();
      $ranks = [];
      foreach ($DB->request(['SELECT' => ['num', 'rank'], 'FROM' => $table, 'WHERE' => ['itemtype' => static::class, 'users_id' => 0]]) as $row) {
         $ranks[(int)$row['num']] = (int)$row['rank'];
      }
      $hasInterface = $DB->fieldExists($table, 'interface');
      $previous     = 0;
      foreach (static::defaultColumns() as $num) {
         if (!isset($ranks[$num])) {
            $rank = ($ranks[$previous] ?? (count($ranks) > 0 ? max($ranks) : 0)) + 1;
            $DB->update($table, ['rank' => new \Glpi\DBAL\QueryExpression($DB->quoteName('rank') . ' + 1')],
               ['itemtype' => static::class, 'users_id' => 0, 'rank' => ['>=', $rank]]);
            foreach ($ranks as $other => $otherRank) {
               if ($otherRank >= $rank) {
                  $ranks[$other] = $otherRank + 1;
               }
            }
            $row = ['itemtype' => static::class, 'num' => $num, 'rank' => $rank, 'users_id' => 0];
            if ($hasInterface) {
               $row['interface'] = 'central';
            }
            $DB->insert($table, $row);
            $ranks[$num] = $rank;
         }
         $previous = $num;
      }
   }

   // ------------------------------------------------------------------
   // Catégories : groupes et catégories de premier niveau (comme la liste déroulante native)
   // ------------------------------------------------------------------

   /**
    * @return array{cats: array<int, array{name:string, parent:int, entity:int}>, children: array<int, int[]>,
    *               groups: array<int, array{label:string, name:string, ids:int[], roots:int[]}>}
    */
   private static function categoryTree(): array {
      global $DB;
      static $tree = null;
      if ($tree !== null) {
         return $tree;
      }
      $table    = ITILCategory::getTable();
      $entities = Entity::getTable();
      $where    = [];
      $restrict = getEntitiesRestrictCriteria($table, '', '', true);
      if (count($restrict) > 0) {
         $where[] = $restrict;
      }
      $tree = ['cats' => [], 'children' => [], 'groups' => []];
      foreach ($DB->request([
         'SELECT'    => [
            $table . '.id', $table . '.name', $table . '.itilcategories_id', $table . '.entities_id',
            $entities . '.name AS entity_name', $entities . '.completename AS entity_completename',
         ],
         'FROM'      => $table,
         'LEFT JOIN' => [$entities => ['ON' => [$entities => 'id', $table => 'entities_id']]],
         'WHERE'     => $where,
         'ORDER'     => [$entities . '.completename ASC', $table . '.completename ASC'],
      ]) as $row) {
         $id     = (int)$row['id'];
         $parent = (int)$row['itilcategories_id'];
         $entity = (int)$row['entities_id'];
         $tree['cats'][$id]           = ['name' => (string)$row['name'], 'parent' => $parent, 'entity' => $entity];
         $tree['children'][$parent][] = $id;
         if (!isset($tree['groups'][$entity])) {
            $tree['groups'][$entity] = [
               'label' => (string)($row['entity_completename'] ?? ''),
               'name'  => (string)($row['entity_name'] ?? ''),
               'ids'   => [],
               'roots' => [],
            ];
         }
         $tree['groups'][$entity]['ids'][] = $id;
      }
      foreach ($tree['groups'] as $entity => $group) {
         foreach ($group['ids'] as $id) {
            $parent = $tree['cats'][$id]['parent'];
            if (!isset($tree['cats'][$parent]) || $tree['cats'][$parent]['entity'] !== $entity) {
               $tree['groups'][$entity]['roots'][] = $id;
            }
         }
      }
      return $tree;
   }

   /** @return int[] catégories données et toute leur descendance */
   private static function descendants(array $ids, array $children): array {
      $seen  = [];
      $queue = $ids;
      while (count($queue) > 0) {
         $id = (int)array_pop($queue);
         if ($id <= 0 || isset($seen[$id])) {
            continue;
         }
         $seen[$id] = true;
         foreach ($children[$id] ?? [] as $child) {
            $queue[] = $child;
         }
      }
      return array_keys($seen);
   }

   /**
    * Catégories couvertes par une valeur du critère « Catégorie » : « e:<entité> » tout le groupe, « c:<id> » ou
    * un simple numéro la catégorie ; sous-catégories toujours comprises. null si la valeur n'est pas reconnue.
    */
   static function resolveCategoryValue(string $value): ?array {
      $tree = self::categoryTree();
      if (preg_match('/^(' . self::SCOPE_GROUP . '|' . self::SCOPE_CATEGORY . '):(\d+)$/', $value, $m)) {
         $id   = (int)$m[2];
         $base = $m[1] === self::SCOPE_GROUP ? ($tree['groups'][$id]['ids'] ?? []) : [$id];
         return self::descendants($base, $tree['children']);
      }
      if (ctype_digit($value) && (int)$value > 0) {
         return self::descendants([(int)$value], $tree['children']);
      }
      return null;
   }

   /** Choix du critère « Catégorie » : chaque groupe entier, puis ses catégories de premier niveau. */
   private static function categoryChoices(): array {
      $tree    = self::categoryTree();
      $choices = [];
      foreach ($tree['groups'] as $entity => $group) {
         $count = count(self::descendants($group['ids'], $tree['children']));
         $choices[self::SCOPE_GROUP . ':' . $entity] = sprintf(
            _n('%1$s : toute la catégorie (%2$d)', '%1$s : toutes les catégories (%2$d)', $count, 'rp'),
            $group['label'] !== '' ? $group['label'] : __('Sans entité', 'rp'),
            $count
         );
         foreach ($group['roots'] as $id) {
            $subs  = count(self::descendants([$id], $tree['children'])) - 1;
            $label = "\u{00A0}\u{00A0}\u{00A0}\u{00A0}» " . $tree['cats'][$id]['name'];
            if ($subs > 0) {
               $label .= ' ' . sprintf(_n('(+%d sous-catégorie)', '(+%d sous-catégories)', $subs, 'rp'), $subs);
            }
            $choices[self::SCOPE_CATEGORY . ':' . $id] = $label;
         }
      }
      return $choices;
   }

   /** Groupe « EASI SUPPORT » : entité dont le nom le contient ; 0 si aucun. */
   static function findEasiSupportGroup(): int {
      foreach (self::categoryTree()['groups'] as $entity => $group) {
         $key = (string)preg_replace('/[^a-z]/', '', mb_strtolower($group['name']));
         foreach (self::DEFAULT_ENTITY_KEYS as $wanted) {
            if (str_contains($key, $wanted)) {
               return (int)$entity;
            }
         }
      }
      return 0;
   }

   /** Valeur du critère « Catégorie » pour tout un groupe. */
   protected static function groupScope(int $entity): string {
      return self::SCOPE_GROUP . ':' . $entity;
   }

   // ------------------------------------------------------------------
   // Recherche
   // ------------------------------------------------------------------

   function rawSearchOptions() {
      $table = static::getTable();
      $off   = ['massiveaction' => false];
      $tab   = [];
      $tab[] = ['id' => 'common', 'name' => static::getTypeName(2)];
      // Colonne 1, toujours affichée en tête par GLPI : le numéro du ticket, cliquable.
      $tab[] = ['id' => self::SO_TICKET, 'table' => $table, 'field' => 'id', 'name' => Ticket::getTypeName(1), 'datatype' => 'itemlink'] + $off;
      $tab[] = ['id' => self::SO_ID, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'] + $off;
      // Titre : colonne `title` de la vue, et non `name` (GLPI mettrait d'office le nom en tête de la liste).
      $tab[] = ['id' => self::SO_TITLE, 'table' => $table, 'field' => 'title', 'name' => __('Title'), 'datatype' => 'itemlink'] + $off;
      // Catégorie : la colonne montre le nom complet ; le critère propose aussi les groupes (cf. addWhere()).
      $tab[] = ['id' => self::SO_CATEGORY, 'table' => $table, 'field' => 'itilcategory_name', 'name' => _n('Category', 'Categories', 1),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals']] + $off;
      $tab[] = ['id' => self::SO_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'), 'datatype' => 'specific',
                'searchtype' => ['equals', 'notequals']] + $off;
      $tab[] = ['id' => self::SO_OPENED, 'table' => $table, 'field' => 'date', 'name' => __('Opening date'), 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => self::SO_CLOSED, 'table' => $table, 'field' => 'closedate', 'name' => __('Closing date'), 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => self::SO_SOLVED, 'table' => $table, 'field' => 'solvedate', 'name' => __('Resolution date'), 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => self::SO_ENTITY, 'table' => Entity::getTable(), 'field' => 'completename', 'name' => Entity::getTypeName(1), 'datatype' => 'dropdown'] + $off;
      $tab[] = ['id' => self::SO_TECH, 'table' => User::getTable(), 'field' => 'name', 'linkfield' => 'users_id_tech', 'name' => __('Technicien (solution)', 'rp'),
                'datatype' => 'dropdown', 'right' => 'all'] + $off;
      foreach (static::extraSearchOptions() as $opt) {
         $tab[] = $opt + $off;
      }
      $tab[] = ['id' => self::SO_MAIL, 'table' => $table, 'field' => 'client_mail', 'name' => __('Adresse du client', 'rp'), 'datatype' => 'specific',
                'nosearch' => true, 'nosort' => true] + $off;
      $tab[] = ['id' => self::SO_REMOTE, 'table' => $table, 'field' => 'remote_state', 'name' => __('Signature à distance', 'rp'), 'datatype' => 'specific',
                'nosearch' => true, 'nosort' => true] + $off;
      $tab[] = ['id' => self::SO_ACTION, 'table' => $table, 'field' => 'tickets_id', 'name' => static::reportLabel(), 'datatype' => 'specific',
                'nosearch' => true, 'nosort' => true] + $off;
      return $tab;
   }

   /**
    * SQL du critère « Catégorie » (groupe ou catégorie, sous-catégories comprises) : point d'extension du moteur
    * de recherche de GLPI pour un type d'objet. Chaîne vide : traitement standard.
    */
   static function addWhere($link, $nott, $itemtype, $ID, $searchtype, $val) {
      global $DB;
      if ((int)$ID !== self::SO_CATEGORY || !in_array($searchtype, ['equals', 'notequals'], true)) {
         return '';
      }
      $ids = self::resolveCategoryValue((string)$val);
      if ($ids === null) {
         return '';
      }
      $negate = (bool)$nott xor ($searchtype === 'notequals');
      $column = $DB->quoteName(static::getTable() . '.itilcategories_id');
      $list   = count($ids) > 0 ? implode(',', array_map('intval', $ids)) : '0';
      return $link . ' ' . $column . ($negate ? ' NOT IN (' : ' IN (') . $list . ')';
   }

   /** Adresse du client et état à distance d'un ticket : lus une fois par ticket et par page. */
   private static function rowInfo(int $tid): array {
      static $cache = [];
      if (!isset($cache[$tid])) {
         $proof = class_exists('PluginRpProof') && PluginRpProof::ready();
         $cache[$tid] = [
            'mail'    => $proof ? PluginRpProof::requesterEmail($tid) : '',
            'pending' => $proof && PluginRpProof::pendingOnTicket($tid),
         ];
      }
      return $cache[$tid];
   }

   static function getSpecificValueToDisplay($field, $values, array $options = []) {
      if (!is_array($values)) {
         $values = [$field => $values];
      }
      $html = Search::$output_type == Search::HTML_OUTPUT;
      switch ($field) {
         case 'status':
            $status = (int)($values[$field] ?? 0);
            return Ticket::getStatusIcon($status) . htmlescape(Ticket::getStatus($status));
         case 'itilcategory_name':
            return htmlescape((string)($values[$field] ?? ''));
         case 'tickets_id':
            return static::generateButton((int)($values[$field] ?? 0));
         case 'client_mail':
            $mail = self::rowInfo((int)($values[$field] ?? 0))['mail'];
            if ($mail !== '') {
               return htmlescape($mail);
            }
            return $html ? "<span class='text-muted' title=\"" . __s("Aucun demandeur du ticket n'a d'adresse de client (les domaines exclus dans les réglages ne comptent pas) : pas d'envoi à distance.", 'rp') . "\">"
                   . __s('sans adresse', 'rp') . '</span>' : '';
         case 'remote_state':
            if (!self::rowInfo((int)($values[$field] ?? 0))['pending']) {
               return ' ';
            }
            return $html ? "<span class='badge bg-orange-lt'><i class='ti ti-hourglass me-1'></i>" . __s('En attente', 'rp') . '</span>' : __('En attente', 'rp');
      }
      return parent::getSpecificValueToDisplay($field, $values, $options);
   }

   static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = []) {
      if (!is_array($values)) {
         $values = [$field => $values];
      }
      switch ($field) {
         // Statut : seuls « Résolu » et « Clos » existent dans ces listes.
         case 'status':
            return Dropdown::showFromArray($name, [
               CommonITILObject::SOLVED => Ticket::getStatus(CommonITILObject::SOLVED),
               CommonITILObject::CLOSED => Ticket::getStatus(CommonITILObject::CLOSED),
            ], ['value' => $values[$field] ?? '', 'display' => false]);
         // Catégorie : groupes entiers et catégories de premier niveau.
         case 'itilcategory_name':
            return Dropdown::showFromArray($name, self::categoryChoices(), ['value' => $values[$field] ?? '', 'display' => false, 'width' => '100%']);
      }
      return parent::getSpecificValueToSelect($field, $name, $values, $options);
   }

   // ------------------------------------------------------------------
   // Actions de masse : générer, faire signer à distance (une chacune)
   // ------------------------------------------------------------------

   function getSpecificMassiveActions($checkitem = null) {
      $actions = parent::getSpecificMassiveActions($checkitem);
      $sep     = MassiveAction::CLASS_ACTION_SEPARATOR;
      if (static::canGenerate()) {
         $actions[static::class . $sep . 'generate'] = "<i class='ti ti-file-plus'></i>" . __s('Générer les rapports', 'rp');
      }
      if (static::canSendRemote()) {
         $actions[static::class . $sep . 'remote'] = "<i class='ti ti-send'></i>" . __s('Faire signer à distance', 'rp');
      }
      return $actions;
   }

   /** Liste en lecture seule : aucune action standard de modification. */
   function getForbiddenStandardMassiveAction() {
      return array_merge(parent::getForbiddenStandardMassiveAction(), [
         'update', 'clone', 'create_template', 'delete', 'purge', 'restore', 'add_transfer_list', 'amend_comment',
         'add_note', 'associate_group', 'dissociate_group', 'add_contract_item', 'remove_contract_item',
         'add_document_item', 'remove_document_item', 'add_infocom', 'activate_infocoms', 'export_to_pdf',
      ]);
   }

   static function showMassiveActionsSubForm(MassiveAction $ma) {
      $ids = array_map('intval', array_keys($ma->getItems()[static::class] ?? []));
      if ($ma->getAction() === 'generate') {
         echo "<div class='mb-2'>" . sprintf(__s('%d rapport(s) à produire, un par ticket.', 'rp'), count($ids))
            . " <i class='ti ti-info-circle text-muted' title=\"" . __s("Chaque rapport est produit comme depuis le ticket, puis rattaché au ticket. Aucun mail n'est envoyé au client. Un ticket qui a déjà son rapport est passé.", 'rp') . "\"></i></div>";
         echo Html::submit(__('Lancer la génération', 'rp'), ['name' => 'massiveaction', 'class' => 'btn btn-primary']);
         return true;
      }
      if ($ma->getAction() === 'remote') {
         $plan   = PluginRpProof::ticketsPlan($ids, static::reportType() === 1);
         $labels = [];
         foreach ($plan['groups'] as $mail => $tickets) {
            $labels[$mail] = array_map(static fn($t) => 'ticket ' . $t, $tickets);
         }
         echo PluginRpProof::planSummary($labels, $plan['skipped'], 'rapport');
         $opts = ['name' => 'massiveaction', 'class' => 'btn btn-primary'];
         if ($labels === []) {
            $opts['disabled'] = 'disabled';
         }
         echo Html::submit(__('Préparer et envoyer les demandes', 'rp'), $opts);
         return true;
      }
      return parent::showMassiveActionsSubForm($ma);
   }

   /**
    * Le travail lui-même ne se fait PAS ici : un PDF prend plusieurs secondes, cent d'affilée dépasseraient le
    * délai d'une requête, et rien ne s'afficherait avant la fin. Les tickets sont confiés à une page de suivi
    * qui les traite un par un, à la vue de l'utilisateur.
    */
   static function processMassiveActionsForOneItemtype(MassiveAction $ma, CommonDBTM $item, array $ids) {
      global $CFG_GLPI;
      $action = $ma->getAction();
      if (!in_array($action, ['generate', 'remote'], true)) {
         parent::processMassiveActionsForOneItemtype($ma, $item, $ids);
         return;
      }
      $tickets = array_values(array_filter(array_map('intval', array_keys($ids)), static fn($t) => $t > 0));
      $allowed = $action === 'generate' ? static::canGenerate() : static::canSendRemote();
      if (!$allowed) {
         foreach ($tickets as $id) {
            $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_NORIGHT);
         }
         $ma->addMessage(__s("Votre profil n'a pas le droit de faire ce geste.", 'rp'));
         return;
      }
      if ($action === 'generate') {
         $key  = bin2hex(random_bytes(8));
         $jobs = (array)($_SESSION[self::SESSION_JOBS] ?? []);
         $jobs[$key] = ['ids' => $tickets, 'list' => static::class, 'created' => time()];
         $_SESSION[self::SESSION_JOBS] = array_slice($jobs, -10, null, true);
      } else {
         $plan  = PluginRpProof::ticketsPlan($tickets, static::reportType() === 1);
         $items = [];
         foreach ($plan['groups'] as $mail => $group) {
            foreach ($group as $t) {
               $items[$t] = $mail;
            }
         }
         $key = PluginRpProof::jobOpen($items, ['list' => static::class, 'tickets' => $tickets, 'skipped' => $plan['skipped']]);
      }
      foreach ($tickets as $id) {
         $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_OK);
      }
      $ma->setRedirect(PLUGIN_RP_WEBDIR . '/front/togenerate.job.php?mode=' . $action . '&job=' . $key);
   }

   // ------------------------------------------------------------------
   // Rapport et document
   // ------------------------------------------------------------------

   /** Le ticket a-t-il déjà un rapport qui le sort de la liste ? */
   static function hasReport(int $ticketId): bool {
      return countElementsInTable(self::RP_TABLE, ['id_ticket' => $ticketId, 'type' => static::blockingTypes()]) > 0;
   }

   /**
    * Après une génération : retrouve le dernier rapport du ticket et rattache son PDF au ticket.
    *
    * @return array{status:string, documents_id?:int, document_name?:string, document_url?:string, link?:string}
    */
   static function finalize(int $ticketId): array {
      global $DB, $CFG_GLPI;
      $row = $DB->request([
         'SELECT' => ['id', 'id_documents'],
         'FROM'   => self::RP_TABLE,
         'WHERE'  => ['id_ticket' => $ticketId, 'type' => static::reportType()],
         'ORDER'  => ['date DESC', 'id DESC'],
         'LIMIT'  => 1,
      ])->current();
      if (!$row) {
         return ['status' => 'missing'];
      }
      $docId    = (int)$row['id_documents'];
      $document = new Document();
      if ($docId <= 0 || !$document->getFromDB($docId)) {
         return ['status' => 'done', 'documents_id' => 0, 'link' => 'nodoc'];
      }
      return [
         'status'        => 'done',
         'documents_id'  => $docId,
         'document_name' => (string)($document->fields['filename'] ?: $document->fields['name']),
         'document_url'  => $CFG_GLPI['root_doc'] . '/front/document.send.php?docid=' . $docId,
         'link'          => self::linkDocument($docId, $ticketId),
      ];
   }

   /**
    * Rattache le document au ticket (documents et fil du ticket), SANS notification : rattacher cent rapports
    * d'un coup ne doit pas envoyer cent mails « ticket mis à jour » aux clients.
    *
    * @return string already|linked|failed
    */
   private static function linkDocument(int $docId, int $ticketId): string {
      $criteria = ['documents_id' => $docId, 'itemtype' => Ticket::class, 'items_id' => $ticketId];
      if (countElementsInTable(Document_Item::getTable(), $criteria) > 0) {
         return 'already';
      }
      $ok = (new Document_Item())->add($criteria + ['_do_notif' => false, '_disablenotif' => true]);
      return $ok ? 'linked' : 'failed';
   }

   /**
    * Messages laissés en session par le générateur pendant un traitement de masse : rendus à la ligne du ticket,
    * et retirés de la session (sinon cent messages s'afficheraient d'un bloc à la page suivante).
    *
    * @return array<int, array{type:string, text:string}>
    */
   static function takeSessionMessages(): array {
      $types = [INFO => 'info', WARNING => 'warning', ERROR => 'error'];
      $out   = [];
      foreach ($types as $code => $label) {
         foreach ($_SESSION['MESSAGE_AFTER_REDIRECT'][$code] ?? [] as $message) {
            $text = trim(html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', (string)$message))));
            if ($text !== '') {
               $out[] = ['type' => $label, 'text' => $text];
            }
         }
         unset($_SESSION['MESSAGE_AFTER_REDIRECT'][$code]);
      }
      return $out;
   }

   // ------------------------------------------------------------------
   // Écran
   // ------------------------------------------------------------------

   /**
    * Lignes par page à l'ouverture : la valeur par défaut de l'utilisateur, et non le dernier choix fait dans une
    * autre liste (GLPI le garde pour la session : après « 2000 lignes » ailleurs, cette liste s'ouvrait sur 2000
    * lignes, actions de masse désactivées). À appeler avant Html::header().
    */
   static function resetListLimit(): void {
      global $CFG_GLPI;
      if (isset($_REQUEST['glpilist_limit'])) {
         return;
      }
      $user = new User();
      if (!$user->getFromDB(Session::getLoginUserID())) {
         return;
      }
      $user->computePreferences();
      $limit = (int)($user->fields['list_limit'] ?? $CFG_GLPI['list_limit']);
      $max   = (int)($CFG_GLPI['list_limit_max'] ?? 0);
      if ($max > 0 && $limit > $max) {
         $limit = $max;
      }
      if ($limit > 0) {
         $_SESSION['glpilist_limit'] = $limit;
      }
   }

   /** Page d'une liste : en-tête, sous-onglets, liste native. Appelée par la page de chaque liste. */
   static function page(): void {
      Session::checkLoginUser();
      if (!static::canView()) {
         throw new \Glpi\Exception\Http\AccessDeniedHttpException();
      }
      // Éditeur riche demandé AVANT l'en-tête : la fenêtre du rapport arrive plus tard et ses zones l'appellent.
      Html::requireJs('tinymce');
      self::resetListLimit();
      PluginRpHub::refreshMenu();
      Html::header(__('Rapports à générer', 'rp'), $_SERVER['PHP_SELF'], 'management', 'PluginRpCriDetail', self::MENU_OPTION);
      /*
       * Sur grand écran, GLPI donne à la liste la hauteur de l'écran et fait défiler les lignes à l'intérieur ;
       * les sous-onglets, au-dessus, la décalaient d'autant : la pagination sortait de l'écran. Onglets et liste
       * partagent donc cette hauteur (mêmes variables que GLPI, 50 px de plus en mode débogage).
       */
      echo "<style>
@media (min-width: 992px) {
   .plugin-rp-togen { display: flex; flex-direction: column; height: calc(100vh - var(--glpi-contextbar-height) - var(--glpi-content-margin)); }
   body.debug-active:not(.debug-folded) .plugin-rp-togen { height: calc(100vh - var(--glpi-contextbar-height) - var(--glpi-content-margin) - 50px); }
   .plugin-rp-togen > .search_page { flex: 1 1 auto; min-height: 0; }
   body .plugin-rp-togen > .search_page > .search-container,
   body.debug-active:not(.debug-folded) .plugin-rp-togen > .search_page > .search-container { height: 100%; }
}
</style>";
      echo "<div class='plugin-rp-togen'>";
      // Barre du module : « Accueil », puis un sous-onglet par liste que ce profil peut ouvrir.
      PluginRpHub::showTabBar(static::tabKey());
      static::showList();
      echo '</div>';
      Html::footer();
   }

   /** La liste native, et le bouton « Générer » de chaque ligne. */
   static function showList(): void {
      if (!static::ensureView()) {
         echo "<div class='alert alert-warning'><i class='ti ti-alert-triangle me-2'></i>"
            . __s("La liste n'a pas pu être préparée (vue SQL). Le détail a été journalisé (plugin-rp.log).", 'rp') . '</div>';
         return;
      }
      // Zone d'erreur de la fenêtre du plugin : rp_loadCriForm y écrit quand le formulaire est refusé.
      echo "<div id='rp_cri_error' class='alert alert-danger' style='display:none'></div>";
      if (($refusal = static::generateRefusal()) !== '') {
         echo "<div class='alert alert-info'><i class='ti ti-lock me-2'></i>" . htmlescape($refusal) . '</div>';
      }
      Search::show(static::class);
      static::listScript();
   }

   /** Cellule « Générer » d'une ligne : ouvre la fenêtre du rapport, avec « Faire signer à distance ». */
   static function generateButton(int $ticketId): string {
      if ($ticketId <= 0) {
         return '';
      }
      if (Search::$output_type != Search::HTML_OUTPUT) {
         return '';
      }
      if (!static::canGenerate()) {
         return "<button type='button' class='btn btn-sm btn-outline-secondary' disabled title='" . __s('Droit de produire ce rapport requis', 'rp') . "'>"
            . "<i class='ti ti-lock me-1'></i>" . __s('Générer', 'rp') . '</button>';
      }
      return "<button type='button' class='btn btn-sm btn-primary' data-rp-togen-generate data-ticket='" . $ticketId . "' data-form='"
         . htmlescape(static::formName()) . "' title='" . __s('Ouvrir la fenêtre du rapport (générer, ou faire signer à distance)', 'rp') . "'>"
         . "<i class='ti ti-file-plus me-1'></i>" . __s('Générer', 'rp') . '</button>';
   }

   /** Réglages communs aux scripts de la liste et de la page de suivi. */
   protected static function jsConfig(array $extra = []): string {
      global $CFG_GLPI;
      return (string)json_encode($extra + [
         'rpWebdir'  => PLUGIN_RP_WEBDIR,
         'ticketUrl' => Ticket::getFormURL() . '?id=',
         // Repli si le script du plugin manquait : l'onglet du ticket porte le même bouton.
         'rpTabUrl'  => Ticket::getFormURL() . '?forcetab=' . rawurlencode('PluginRpCriDetail$1') . '&id=',
         'ajax'      => PLUGIN_RP_WEBDIR . '/ajax/togenerate.php',
         'list'      => static::class,
      ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
   }

   /**
    * Bouton « Générer » d'une ligne : ouvre la fenêtre du plugin, comme depuis le ticket.
    *
    * Le lien « TICKET : N » imprimé dans le PDF est l'adresse de la page d'où part le formulaire (en-tête
    * Referer) : envoyé d'ici, il aurait pointé vers cette liste. Le temps de l'envoi, l'adresse affichée devient
    * celle du ticket (history.replaceState), puis elle est rétablie. Le ticket envoyé est noté dans l'onglet : au
    * rechargement qui suit, son PDF est rattaché au ticket.
    */
   protected static function listScript(): void {
      $cfg = static::jsConfig();
      $js  = <<<JS
(function () {
  'use strict';
  var cfg = {$cfg};
  if (window.__rpTogenBound) { return; }
  window.__rpTogenBound = true;
  var opened = 0, pending = null, STORE = 'rpTogenPending';
  var token = function () {
    if (typeof window.getAjaxCsrfToken === 'function') { return window.getAjaxCsrfToken(); }
    var meta = document.querySelector('meta[property="glpi:csrf_token"]');
    return meta ? meta.getAttribute('content') : '';
  };
  var headers = function (extra) {
    var h = { 'X-Requested-With': 'XMLHttpRequest' }, t = token();
    if (t) { h['X-Glpi-Csrf-Token'] = t; }
    Object.keys(extra || {}).forEach(function (k) { h[k] = extra[k]; });
    return h;
  };
  var readPending = function () { try { return JSON.parse(window.sessionStorage.getItem(STORE) || '{}') || {}; } catch (e) { return {}; } };
  var writePending = function (map) { try { window.sessionStorage.setItem(STORE, JSON.stringify(map)); } catch (e) { /* stockage indisponible */ } };
  document.addEventListener('click', function (event) {
    var btn = event.target && event.target.closest ? event.target.closest('[data-rp-togen-generate]') : null;
    if (!btn) { return; }
    event.preventDefault();
    var id = parseInt(btn.getAttribute('data-ticket'), 10) || 0;
    if (id <= 0) { return; }
    if (typeof window.rp_loadCriForm !== 'function') { window.location.href = cfg.rpTabUrl + id; return; }
    opened = id;
    window.rp_loadCriForm('showCriForm', btn.getAttribute('data-form'), { job: id, root_doc: cfg.rpWebdir });
  });
  // Capture sur window : avant les écouteurs du plugin, posés sur document, donc avant l'envoi.
  window.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || form.nodeName !== 'FORM' || form.getAttribute('name') !== 'formReport') { return; }
    var field = form.querySelector('input[name="REPORT_ID"]');
    var id = field ? (parseInt(field.value, 10) || 0) : 0;
    if (id <= 0 || id !== opened) { return; }
    var map = readPending();
    map[id] = { at: Date.now(), list: cfg.list };
    writePending(map);
    var back = window.location.href;
    try { window.history.replaceState(window.history.state, '', cfg.ticketUrl + id); } catch (e) { return; }
    var done = false;
    var restore = function () {
      if (done) { return; }
      done = true;
      try { window.history.replaceState(window.history.state, '', back); } catch (e) { /* rien */ }
    };
    pending = { event: event, restore: restore };
    window.addEventListener('focus', restore, { once: true });
    window.setTimeout(restore, 1500);
  }, true);
  // Bulle sur window : envoi intercepté par la file du plugin (preventDefault) = requête partie, adresse rétablie.
  window.addEventListener('submit', function (event) {
    if (pending && pending.event === event && event.defaultPrevented) { pending.restore(); }
    pending = null;
  });
  // Au chargement : rattacher au ticket le PDF des rapports produits depuis cet onglet (un quart d'heure au plus).
  var map = readPending();
  Object.keys(map).forEach(function (id) {
    var item = map[id] || {};
    if (Date.now() - (item.at || 0) > 15 * 60 * 1000) { delete map[id]; writePending(map); return; }
    var body = new URLSearchParams({ action: 'finalize', tickets_id: id, list: item.list || cfg.list });
    fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', headers: headers({ 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }), body: body.toString() })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && (res.status === 'done' || res.status === 'forbidden')) {
          var current = readPending();
          delete current[id];
          writePending(current);
        }
      }).catch(function () { /* nouvel essai au prochain chargement */ });
  });
})();
JS;
      echo Html::scriptBlock($js);
   }

   // ------------------------------------------------------------------
   // Page de suivi d'une action de masse
   // ------------------------------------------------------------------

   /**
    * @param string $mode generate | remote
    * @param int[]  $ids  tickets confiés par l'action de masse
    * @param array  $mails ticket => adresse du client (envoi à distance)
    * @param array  $skipped « Ticket N » => raison, tickets laissés de côté avant même l'envoi
    */
   static function showJobPage(string $mode, string $key, array $ids, array $mails = [], array $skipped = []): void {
      global $DB;
      $tickets = [];
      if (count($ids) > 0) {
         $where    = ['glpi_tickets.id' => $ids];
         $restrict = getEntitiesRestrictCriteria('glpi_tickets');
         if (count($restrict) > 0) {
            $where[] = $restrict;
         }
         foreach ($DB->request([
            'SELECT'    => ['glpi_tickets.id', 'glpi_tickets.name', 'glpi_entities.name AS entity'],
            'FROM'      => 'glpi_tickets',
            'LEFT JOIN' => ['glpi_entities' => ['ON' => ['glpi_entities' => 'id', 'glpi_tickets' => 'entities_id']]],
            'WHERE'     => $where,
         ]) as $row) {
            $tickets[(int)$row['id']] = $row;
         }
      }
      $remote  = $mode === 'remote';
      $listUrl = static::getSearchURL();
      $title   = $remote ? __s('Signature à distance : préparation des demandes', 'rp') : sprintf(__s('Génération : %s', 'rp'), htmlescape(static::tabLabel()));
      $hint    = $remote
         ? __s("Chaque rapport est préparé comme depuis le ticket, sans être rangé. À la fin, un seul mail part par client, avec tous ses documents.", 'rp')
         : __s("Chaque rapport est produit comme depuis le ticket, puis rattaché au ticket. Aucun mail n'est envoyé au client.", 'rp');

      echo "<div class='card mb-3' data-rp-togen-job>";
      echo "<div class='card-header d-flex flex-wrap align-items-center justify-content-between gap-2'>";
      echo "<h3 class='card-title mb-0'><i class='ti " . ($remote ? 'ti-send' : 'ti-file-plus') . " me-2'></i>" . $title
         . " <i class='ti ti-info-circle text-muted ms-1' title=\"" . $hint . "\"></i></h3>";
      echo "<div class='d-flex gap-2'>";
      echo "<button type='button' class='btn btn-outline-warning' data-job-stop><i class='ti ti-player-pause me-1'></i>" . __s('Arrêter après ce ticket', 'rp') . '</button>';
      echo "<button type='button' class='btn btn-outline-primary d-none' data-job-resume><i class='ti ti-player-play me-1'></i>" . __s('Reprendre', 'rp') . '</button>';
      if ($remote) {
         echo "<button type='button' class='btn btn-primary d-none' data-job-send><i class='ti ti-send me-1'></i>" . __s('Envoyer les demandes préparées', 'rp') . '</button>';
      }
      echo "<a class='btn btn-outline-secondary' href='" . htmlescape($listUrl) . "'><i class='ti ti-list me-1'></i>" . __s('Retour à la liste', 'rp') . '</a>';
      echo '</div></div>';

      echo "<div class='card-body'>";
      echo "<div class='progress mb-2' style='height:1.25rem'><div class='progress-bar bg-blue progress-bar-striped progress-bar-animated fw-bold' style='width:0%;font-size:.8rem' data-job-bar></div></div>";
      echo "<div class='d-flex flex-wrap gap-3 small' data-job-counters>";
      echo "<span><span class='badge bg-green-lt' data-count='done'>0</span> " . ($remote ? __s('préparés', 'rp') : __s('générés', 'rp')) . '</span>';
      echo "<span><span class='badge bg-azure-lt' data-count='exists'>0</span> " . ($remote ? __s('laissés de côté', 'rp') : __s('déjà présents', 'rp')) . '</span>';
      echo "<span><span class='badge bg-red-lt' data-count='error'>0</span> " . __s('échecs', 'rp') . '</span>';
      echo "<span><span class='badge bg-secondary-lt' data-count='todo'>0</span> " . __s('restants', 'rp') . '</span>';
      echo "<span class='ms-auto text-muted' data-job-status></span>";
      echo '</div>';
      if ($remote) {
         echo "<div class='mt-3 d-none' data-job-sent></div>";
      }
      echo '</div>';

      echo "<div class='table-responsive'><table class='table table-sm table-vcenter card-table'><thead><tr>";
      echo '<th>' . __s('Ticket', 'rp') . '</th><th>' . __s('Titre', 'rp') . '</th><th>' . __s('Entité', 'rp') . '</th>';
      if ($remote) {
         echo '<th>' . __s('Adresse du client', 'rp') . '</th>';
      }
      echo '<th>' . __s('État', 'rp') . '</th><th>' . __s('Document / détail', 'rp') . '</th></tr></thead><tbody>';
      foreach ($ids as $id) {
         $id = (int)$id;
         if (!isset($tickets[$id])) {
            echo "<tr data-ticket='" . $id . "' data-state='skipped'><td>" . $id . "</td><td colspan='" . ($remote ? 3 : 2) . "' class='text-muted'>—</td>"
               . "<td><span class='badge bg-secondary-lt'>" . __s('Inaccessible', 'rp') . "</span></td><td class='text-muted small'>"
               . __s('Ticket hors de votre périmètre ou supprimé : passé.', 'rp') . '</td></tr>';
            continue;
         }
         $reason = (string)($skipped['Ticket ' . $id] ?? '');
         $state  = $reason !== '' ? 'exists' : ($remote ? 'todo' : (static::hasReport($id) ? 'exists' : 'todo'));
         echo "<tr data-ticket='" . $id . "' data-state='" . $state . "' data-mail='" . htmlescape((string)($mails[$id] ?? '')) . "'>";
         echo "<td><a href='" . htmlescape(Ticket::getFormURLWithID($id)) . "' target='_blank' class='fw-bold'>" . $id . '</a></td>';
         echo '<td>' . htmlescape((string)$tickets[$id]['name']) . '</td><td>' . htmlescape((string)($tickets[$id]['entity'] ?? '')) . '</td>';
         if ($remote) {
            echo '<td>' . htmlescape((string)($mails[$id] ?? '')) . '</td>';
         }
         echo "<td data-cell='state'>" . ($state === 'exists'
            ? "<span class='badge bg-azure-lt'>" . ($remote ? __s('Laissé de côté', 'rp') : __s('Déjà présent', 'rp')) . '</span>'
            : "<span class='badge bg-secondary-lt'>" . __s('En attente', 'rp') . '</span>') . '</td>';
         echo "<td data-cell='detail' class='small'>" . ($state === 'exists'
            ? "<span class='text-muted'>" . htmlescape($reason !== '' ? $reason : __('Le ticket avait déjà son rapport : passé.', 'rp')) . '</span>' : '') . '</td>';
         echo '</tr>';
      }
      echo '</tbody></table></div></div>';
      static::jobScript($mode, $key, $listUrl);
   }

   /**
    * Traitement ticket par ticket, exactement ce que ferait un technicien, sans rien recopier du générateur :
    *  1. demander la fenêtre du rapport (ajax/cri.php), avec ses réglages : tâches et suivis cochés par défaut ;
    *  2. l'envoyer telle quelle au générateur, sans le mail au client (Referer : le ticket, pour le lien du PDF) ;
    *     pour la signature à distance, avec la demande et l'envoi de masse auquel elle appartient ;
    *  3. vérifier côté serveur : rapport enregistré et PDF rattaché, ou document ajouté à l'envoi du client.
    * Signature à distance : à la fin, un seul mail par client (ajax « send »).
    */
   protected static function jobScript(string $mode, string $key, string $listUrl): void {
      $cfg = static::jsConfig([
         'mode'    => $mode,
         'job'     => $key,
         'form'    => static::formName(),
         'listUrl' => $listUrl,
         'i18n'    => [
            'waiting'   => __('En attente', 'rp'),
            'running'   => __('En cours…', 'rp'),
            'done'      => $mode === 'remote' ? __('Préparé', 'rp') : __('Généré', 'rp'),
            'exists'    => $mode === 'remote' ? __('Laissé de côté', 'rp') : __('Déjà présent', 'rp'),
            'error'     => __('Échec', 'rp'),
            'linked'    => __('PDF rattaché au ticket', 'rp'),
            'already'   => __('PDF déjà rattaché au ticket', 'rp'),
            'nolink'    => __('PDF non rattaché au ticket', 'rp'),
            'nodoc'     => __('Rapport enregistré, sans document PDF', 'rp'),
            'missing'   => __("Aucun rapport n'a été enregistré pour ce ticket.", 'rp'),
            'noform'    => __('Fenêtre du rapport introuvable.', 'rp'),
            'existsMsg' => __('Le ticket a déjà son rapport : passé.', 'rp'),
            'prepared'  => __("Ajouté à l'envoi du client", 'rp'),
            'finished'  => $mode === 'remote' ? __('Préparation terminée.', 'rp') : __('Terminé.', 'rp'),
            'sending'   => __('Envoi des demandes…', 'rp'),
            'sentAll'   => __('Demandes envoyées.', 'rp'),
            'nothing'   => __("Aucune demande n'a été préparée : rien n'est envoyé.", 'rp'),
            'stopped'   => __('Arrêté.', 'rp'),
            'working'   => __('Traitement en cours, ne fermez pas cette page.', 'rp'),
            'leave'     => __("Le traitement est en cours. Quitter la page l'interrompt.", 'rp'),
            'client'    => __('Client', 'rp'),
            'docs'      => __('Documents', 'rp'),
            'status'    => __('État', 'rp'),
            'sentOk'    => __('Envoyé', 'rp'),
            'sentLink'  => __('E-mails désactivés sur ce GLPI : transmettez ce lien', 'rp'),
            'sentFail'  => __("Enregistré, mais l'e-mail n'a pas pu partir : relancez depuis le suivi", 'rp'),
            'follow'    => __('Suivre les demandes', 'rp'),
         ],
         'followUrl' => class_exists('PluginRpProof') ? PluginRpProof::requestsUrl(['pending', 'opened', 'verified']) : '',
      ]);
      $js = <<<JS
(function () {
  'use strict';
  var cfg = {$cfg};
  var root = document.querySelector('[data-rp-togen-job]');
  if (!root) { return; }
  var remote = cfg.mode === 'remote';
  var running = false, stopAsked = false, sent = false;
  var token = function () {
    if (typeof window.getAjaxCsrfToken === 'function') { return window.getAjaxCsrfToken(); }
    var meta = document.querySelector('meta[property="glpi:csrf_token"]');
    return meta ? meta.getAttribute('content') : '';
  };
  var headers = function (extra) {
    var h = { 'X-Requested-With': 'XMLHttpRequest' }, t = token();
    if (t) { h['X-Glpi-Csrf-Token'] = t; }
    Object.keys(extra || {}).forEach(function (k) { h[k] = extra[k]; });
    return h;
  };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; };
  var rows = function () { return Array.prototype.slice.call(root.querySelectorAll('tr[data-ticket]')); };
  var badge = { todo: 'bg-secondary-lt', running: 'bg-blue-lt', done: 'bg-green-lt', exists: 'bg-azure-lt', error: 'bg-red-lt' };
  var label = { todo: cfg.i18n.waiting, running: cfg.i18n.running, done: cfg.i18n.done, exists: cfg.i18n.exists, error: cfg.i18n.error };
  var setState = function (row, state, detailHtml) {
    row.setAttribute('data-state', state);
    var cell = row.querySelector('[data-cell="state"]');
    if (cell) {
      cell.innerHTML = '<span class="badge ' + badge[state] + '">' + (state === 'running' ? '<span class="spinner-border spinner-border-sm me-1"></span>' : '') + esc(label[state]) + '</span>';
    }
    if (detailHtml !== undefined) { var d = row.querySelector('[data-cell="detail"]'); if (d) { d.innerHTML = detailHtml; } }
    refresh();
  };
  var refresh = function () {
    var counts = { done: 0, exists: 0, error: 0, todo: 0 }, total = 0;
    rows().forEach(function (r) {
      var s = r.getAttribute('data-state');
      if (s === 'skipped') { return; }
      total++;
      if (s === 'running') { counts.todo++; } else if (counts[s] !== undefined) { counts[s]++; }
    });
    Object.keys(counts).forEach(function (k) { var el = root.querySelector('[data-count="' + k + '"]'); if (el) { el.textContent = counts[k]; } });
    var bar = root.querySelector('[data-job-bar]');
    if (bar) {
      var pct = total > 0 ? Math.round(((total - counts.todo) / total) * 100) : 100, finished = pct >= 100;
      bar.style.width = pct + '%';
      bar.textContent = pct + ' %';
      bar.classList.toggle('bg-green', finished);
      bar.classList.toggle('bg-blue', !finished);
      bar.classList.toggle('progress-bar-striped', !finished);
      bar.classList.toggle('progress-bar-animated', !finished);
    }
    return counts;
  };
  var status = function (text) { var el = root.querySelector('[data-job-status]'); if (el) { el.textContent = text || ''; } };
  var post = function (params) {
    return fetch(cfg.ajax, {
      method: 'POST', credentials: 'same-origin',
      headers: headers({ 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }),
      body: new URLSearchParams(params).toString()
    }).then(function (r) { return r.json().catch(function () { return { status: 'error', message: 'HTTP ' + r.status }; }); });
  };
  // Champs d'un formulaire, comme le navigateur les enverrait.
  var collect = function (form) {
    var data = new FormData();
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.disabled) { return; }
      var type = (el.type || '').toLowerCase();
      if (type === 'file' || type === 'submit' || type === 'button' || type === 'reset' || type === 'image') { return; }
      if ((type === 'checkbox' || type === 'radio') && !el.checked) { return; }
      if (el.nodeName === 'SELECT') {
        Array.prototype.forEach.call(el.options, function (o) { if (o.selected) { data.append(el.name, o.value); } });
        return;
      }
      data.append(el.name, el.value);
    });
    return data;
  };
  var describe = function (messages) {
    return (messages || []).map(function (m) {
      var cls = m.type === 'error' ? 'text-danger' : (m.type === 'warning' ? 'text-warning' : 'text-muted');
      return '<div class="' + cls + '">' + esc(m.text) + '</div>';
    }).join('');
  };
  var errorText = function (r) {
    return r.text().then(function (t) {
      // Refus de Contrôle départ : une phrase déjà rédigée.
      try { t = JSON.parse(t).message || t; } catch (e) { /* page ordinaire */ }
      throw new Error((t || '').replace(/<[^>]*>/g, ' ').trim().slice(0, 300) || ('HTTP ' + r.status));
    });
  };
  // Fenêtre du rapport, puis envoi au générateur.
  var submitForm = function (id, extra) {
    var body = new URLSearchParams();
    body.append('action', 'showCriForm');
    body.append('modal', cfg.form);
    body.append('params[job]', String(id));
    body.append('params[root_doc]', cfg.rpWebdir);
    return fetch(cfg.rpWebdir + '/ajax/cri.php', {
      method: 'POST', credentials: 'same-origin',
      headers: headers({ 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }), body: body.toString()
    }).then(function (r) {
      return r.text().then(function (html) {
        if (!r.ok) { throw new Error((html || '').replace(/<[^>]*>/g, ' ').trim().slice(0, 200) || ('HTTP ' + r.status)); }
        return html;
      });
    }).then(function (html) {
      var form = new DOMParser().parseFromString(html, 'text/html').querySelector('form[name="formReport"]');
      if (!form) { throw new Error(cfg.i18n.noform); }
      var data = collect(form);
      data.delete('mailtoclient');
      // Personne n'a relu cette fenêtre : ses numéros de série ne valent pas une confirmation.
      data.set('rp_materiels_auto', '1');
      Object.keys(extra).forEach(function (k) { data.set(k, extra[k]); });
      return fetch(new URL(form.getAttribute('action') || '', window.location.href).href, {
        method: 'POST', credentials: 'same-origin', redirect: 'manual',
        referrer: new URL(cfg.ticketUrl + id, window.location.href).href, body: data
      });
    }).then(function (gen) {
      if (gen.type !== 'opaqueredirect' && !gen.ok) { return errorText(gen); }
      return gen;
    });
  };
  var processGenerate = function (row, id) {
    return post({ action: 'check', tickets_id: id, list: cfg.list }).then(function (chk) {
      if (chk.status === 'exists') { setState(row, 'exists', '<span class="text-muted">' + esc(cfg.i18n.existsMsg) + '</span>'); return; }
      if (chk.status !== 'todo') { throw new Error(chk.message || chk.status || 'check'); }
      return submitForm(id, {}).then(function () {
        return post({ action: 'finalize', tickets_id: id, list: cfg.list, collect_messages: 1 });
      }).then(function (fin) {
        var msgs = describe(fin.messages);
        if (fin.status !== 'done') { setState(row, 'error', '<div class="text-danger">' + esc(fin.message || cfg.i18n.missing) + '</div>' + msgs); return; }
        var html = '';
        if (fin.documents_id > 0) {
          html += '<a href="' + esc(fin.document_url) + '" target="_blank"><i class="ti ti-file-type-pdf me-1"></i>' + esc(fin.document_name) + '</a>';
          var linkText = fin.link === 'linked' ? cfg.i18n.linked : (fin.link === 'already' ? cfg.i18n.already : cfg.i18n.nolink);
          html += ' <span class="' + (fin.link === 'failed' ? 'text-danger' : 'text-muted') + '">· ' + esc(linkText) + '</span>';
        } else {
          html += '<span class="text-warning">' + esc(cfg.i18n.nodoc) + '</span>';
        }
        setState(row, 'done', html + msgs);
      });
    });
  };
  var processRemote = function (row, id) {
    return submitForm(id, { esign_remote: '1', esign_group: cfg.job, email: row.getAttribute('data-mail') || '' }).then(function () {
      return post({ action: 'item', job: cfg.job, tickets_id: id, list: cfg.list });
    }).then(function (res) {
      var msgs = describe(res.messages);
      if (res.status === 'ok') { setState(row, 'done', '<span class="text-muted">' + esc(cfg.i18n.prepared) + '</span>' + msgs); return; }
      setState(row, 'error', '<span class="text-danger">' + esc(res.message || cfg.i18n.error) + '</span>' + msgs);
    });
  };
  var processOne = function (row) {
    var id = parseInt(row.getAttribute('data-ticket'), 10) || 0;
    setState(row, 'running', '');
    return (remote ? processRemote(row, id) : processGenerate(row, id)).catch(function (err) {
      setState(row, 'error', '<span class="text-danger">' + esc(err && err.message ? err.message : err) + '</span>');
    });
  };
  // Signature à distance : un mail par client, avec tous ses documents préparés.
  var send = function () {
    if (sent || !remote) { return; }
    var prepared = rows().some(function (r) { return r.getAttribute('data-state') === 'done'; });
    var box = root.querySelector('[data-job-sent]');
    if (!prepared) { status(cfg.i18n.nothing); return; }
    sent = true;
    setButtons();
    status(cfg.i18n.sending);
    post({ action: 'send', job: cfg.job, list: cfg.list }).then(function (res) {
      var list = (res && res.sent) || [];
      var html = '<table class="table table-sm table-vcenter mb-0"><thead><tr><th>' + esc(cfg.i18n.client) + '</th><th>' + esc(cfg.i18n.docs) + '</th><th>' + esc(cfg.i18n.status) + '</th></tr></thead><tbody>';
      list.forEach(function (s) {
        var st = s.ok ? '<span class="badge bg-green-lt">' + esc(cfg.i18n.sentOk) + '</span>'
          : (s.url ? '<div class="small text-muted mb-1">' + esc(cfg.i18n.sentLink) + '</div><input type="text" readonly class="form-control form-control-sm" onclick="this.select()" value="' + esc(s.url) + '">'
            : '<span class="text-warning">' + esc(cfg.i18n.sentFail) + '</span>');
        html += '<tr><td>' + esc(s.email) + '</td><td>' + esc(s.documents) + ' (' + esc((s.tickets || []).join(', ')) + ')</td><td>' + st + '</td></tr>';
      });
      html += '</tbody></table>';
      if (cfg.followUrl) { html += '<a class="btn btn-sm btn-outline-primary mt-2" href="' + esc(cfg.followUrl) + '"><i class="ti ti-send me-1"></i>' + esc(cfg.i18n.follow) + '</a>'; }
      if (box) { box.innerHTML = html; box.classList.remove('d-none'); }
      status(list.length > 0 ? cfg.i18n.sentAll : (res.message || cfg.i18n.nothing));
    }).catch(function (err) {
      sent = false;
      setButtons();
      status(err && err.message ? err.message : String(err));
    });
  };
  var setButtons = function () {
    var stop = root.querySelector('[data-job-stop]'), resume = root.querySelector('[data-job-resume]'), sendBtn = root.querySelector('[data-job-send]');
    var left = rows().some(function (r) { return r.getAttribute('data-state') === 'todo'; });
    var prepared = rows().some(function (r) { return r.getAttribute('data-state') === 'done'; });
    if (stop) { stop.classList.toggle('d-none', !running); }
    if (resume) { resume.classList.toggle('d-none', running || !left || sent); }
    if (sendBtn) { sendBtn.classList.toggle('d-none', running || sent || !prepared || !left); }
  };
  var run = function () {
    if (running || sent) { return; }
    running = true;
    stopAsked = false;
    status(cfg.i18n.working);
    setButtons();
    var next = function () {
      var row = rows().find(function (r) { return r.getAttribute('data-state') === 'todo'; });
      if (!row || stopAsked) {
        running = false;
        status(stopAsked && row ? cfg.i18n.stopped : cfg.i18n.finished);
        setButtons();
        if (!row && remote) { send(); }
        return;
      }
      processOne(row).then(next);
    };
    next();
  };
  window.addEventListener('beforeunload', function (e) {
    if (running) { e.preventDefault(); e.returnValue = cfg.i18n.leave; return cfg.i18n.leave; }
  });
  var stopBtn = root.querySelector('[data-job-stop]');
  if (stopBtn) { stopBtn.addEventListener('click', function () { stopAsked = true; }); }
  var resumeBtn = root.querySelector('[data-job-resume]');
  if (resumeBtn) { resumeBtn.addEventListener('click', run); }
  var sendBtn = root.querySelector('[data-job-send]');
  if (sendBtn) { sendBtn.addEventListener('click', send); }
  refresh();
  run();
})();
JS;
      echo Html::scriptBlock($js);
   }
}
