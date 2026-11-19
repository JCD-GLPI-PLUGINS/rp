<?php
/**
 * « Rapports hotline à générer » : tickets résolus ou clos qui ont consommé du crédit (plugin Credit) et n'ont
 * aucun rapport hotline, quelle qu'en soit l'origine (ticket, cette liste, export de masse).
 *
 * Liste reprise du plugin Statistiques, mêmes critères d'ouverture : plus d'un crédit consommé sur un crédit « à
 * Mettre en facturation », catégories du groupe EASI SUPPORT, dernières clôtures d'abord. Sans le plugin Credit,
 * la liste n'existe pas. Le reste : PluginRpTogenerate.
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginRpHotlinetogenerate extends PluginRpTogenerate {

   /** Nom des crédits à mettre en facturation, critère proposé à l'ouverture. */
   const BILLING_CREDIT = 'à Mettre en facturation';

   static function getTypeName($nb = 0) {
      return _n('Rapport hotline à générer', 'Rapports hotline à générer', $nb, 'rp');
   }

   static function getIcon() {
      return 'ti ti-headset';
   }

   static function reportType(): int {
      return 2;
   }

   static function blockingTypes(): array {
      return [2];
   }

   static function formName(): string {
      return 'form_rapport_hotline';
   }

   static function accessKey(): string {
      return 'rapport_hotline';
   }

   static function tabLabel(): string {
      return __('Rapports hotline', 'rp');
   }

   static function reportLabel(): string {
      return __('Rapport hotline', 'rp');
   }

   /** Le crédit consommé vient du plugin Credit : installé, actif, et sa table présente. */
   static function isAvailable(): bool {
      global $DB;
      static $ok = null;
      if ($ok === null) {
         $plugin = new Plugin();
         $ok = $plugin->isInstalled('credit') && $plugin->isActivated('credit')
            && $DB->tableExists(self::CREDIT_TABLE) && $DB->tableExists(self::RP_TABLE);
      }
      return $ok;
   }

   /**
    * Crédit : SOMME des consommations du ticket, agrégée une fois. Rapport hotline : toute ligne de type 2.
    * `NOT EXISTS` et non `NOT IN` : la colonne `id_ticket` accepte NULL, et un seul NULL viderait la liste.
    */
   protected static function viewSql(): string {
      return "
            SELECT
                " . self::commonColumns() . ",
                `c`.`consumed`          AS `consumed`
            FROM `glpi_tickets` `t`
            INNER JOIN (
                SELECT `tickets_id`, SUM(`consumed`) AS `consumed`
                FROM `" . self::CREDIT_TABLE . "`
                GROUP BY `tickets_id`
            ) `c` ON `c`.`tickets_id` = `t`.`id`
            LEFT JOIN `glpi_itilcategories` `cat` ON `cat`.`id` = `t`.`itilcategories_id`
            WHERE `t`.`is_deleted` = 0
              AND `t`.`status` IN (" . (int)CommonITILObject::SOLVED . ", " . (int)CommonITILObject::CLOSED . ")
              AND NOT EXISTS (
                  SELECT 1 FROM `" . self::RP_TABLE . "` `r`
                  WHERE `r`.`id_ticket` = `t`.`id` AND `r`.`type` = 2
              )";
   }

   protected static function defaultColumns(): array {
      return [
         self::SO_TITLE, self::SO_ENTITY, self::SO_STATUS, self::SO_CREDIT, self::SO_CREDIT_NAME, self::SO_OPENED,
         self::SO_CLOSED, self::SO_TECH, self::SO_CATEGORY, self::SO_MAIL, self::SO_REMOTE, self::SO_ACTION,
      ];
   }

   /**
    * Crédit consommé et Crédit : chaque consommation du plugin Credit, jointe au ticket. Les deux options
    * déclarent la MÊME jointure : deux critères portent alors sur la même consommation (« plus d'un crédit
    * consommé sur un crédit à facturer »).
    */
   protected static function extraSearchOptions(): array {
      $consumption = ['jointype' => 'child', 'linkfield' => 'tickets_id'];
      return [
         ['id' => self::SO_CREDIT, 'table' => self::CREDIT_TABLE, 'field' => 'consumed', 'name' => __('Crédit consommé', 'rp'),
          'datatype' => 'number', 'forcegroupby' => true, 'joinparams' => $consumption],
         ['id' => self::SO_CREDIT_NAME, 'table' => self::CREDIT_ENTITY_TABLE, 'field' => 'name', 'name' => __('Crédit', 'rp'),
          'datatype' => 'string', 'forcegroupby' => true,
          'joinparams' => ['beforejoin' => ['table' => self::CREDIT_TABLE, 'joinparams' => $consumption]]],
      ];
   }

   /** À l'ouverture : plus d'un crédit consommé sur un crédit à facturer, groupe EASI SUPPORT, dernières clôtures. */
   public static function getDefaultSearchRequest(): array {
      $criteria = [
         ['field' => self::SO_CREDIT, 'searchtype' => 'contains', 'value' => '>1'],
         ['link' => 'AND', 'field' => self::SO_CREDIT_NAME, 'searchtype' => 'contains', 'value' => self::BILLING_CREDIT],
      ];
      $group = self::findEasiSupportGroup();
      if ($group > 0) {
         $criteria[] = ['link' => 'AND', 'field' => self::SO_CATEGORY, 'searchtype' => 'equals', 'value' => self::groupScope($group)];
      }
      return ['criteria' => $criteria, 'sort' => self::SO_CLOSED, 'order' => 'DESC'];
   }
}
