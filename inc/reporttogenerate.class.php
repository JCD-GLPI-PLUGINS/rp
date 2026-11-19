<?php
/**
 * « Rapports d'intervention à générer » : tickets résolus ou clos qui ont au moins une tâche, aucun rapport
 * d'intervention ni rapport hotline (une fiche de prise en charge ou un rapport d'atelier ne compte pas), et — le
 * plugin Credit présent — aucun crédit consommé (ceux-là relèvent du rapport hotline).
 *
 * À l'ouverture : tickets résolus depuis trois mois, dernières clôtures d'abord. Le reste : PluginRpTogenerate.
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginRpReporttogenerate extends PluginRpTogenerate {

   static function getTypeName($nb = 0) {
      return _n("Rapport d'intervention à générer", "Rapports d'intervention à générer", $nb, 'rp');
   }

   static function getIcon() {
      return 'ti ti-file-check';
   }

   static function reportType(): int {
      return 1;
   }

   static function blockingTypes(): array {
      return [1, 2];
   }

   static function formName(): string {
      return 'form_rapport';
   }

   static function accessKey(): string {
      return 'rapport_tech';
   }

   static function tabLabel(): string {
      return __("Rapports d'intervention", 'rp');
   }

   static function reportLabel(): string {
      return __("Rapport d'intervention", 'rp');
   }

   static function isAvailable(): bool {
      global $DB;
      static $ok = null;
      if ($ok === null) {
         $ok = $DB->tableExists(self::RP_TABLE);
      }
      return $ok;
   }

   /** Le crédit n'est écarté que si le plugin Credit est là : la définition de la vue change avec lui. */
   private static function withCredit(): bool {
      global $DB;
      $plugin = new Plugin();
      return $plugin->isInstalled('credit') && $plugin->isActivated('credit') && $DB->tableExists(self::CREDIT_TABLE);
   }

   protected static function viewSql(): string {
      $credit = self::withCredit()
         ? "AND NOT EXISTS (
                  SELECT 1 FROM `" . self::CREDIT_TABLE . "` `c`
                  WHERE `c`.`tickets_id` = `t`.`id` AND `c`.`consumed` > 0
              )"
         : '';
      return "
            SELECT
                " . self::commonColumns() . ",
                (SELECT COUNT(*) FROM `glpi_tickettasks` `tc` WHERE `tc`.`tickets_id` = `t`.`id`) AS `tasks`
            FROM `glpi_tickets` `t`
            LEFT JOIN `glpi_itilcategories` `cat` ON `cat`.`id` = `t`.`itilcategories_id`
            WHERE `t`.`is_deleted` = 0
              AND `t`.`status` IN (" . (int)CommonITILObject::SOLVED . ", " . (int)CommonITILObject::CLOSED . ")
              AND EXISTS (SELECT 1 FROM `glpi_tickettasks` `tt` WHERE `tt`.`tickets_id` = `t`.`id`)
              AND NOT EXISTS (
                  SELECT 1 FROM `" . self::RP_TABLE . "` `r`
                  WHERE `r`.`id_ticket` = `t`.`id` AND `r`.`type` IN (1, 2)
              )
              " . $credit;
   }

   protected static function defaultColumns(): array {
      return [
         self::SO_TITLE, self::SO_ENTITY, self::SO_STATUS, self::SO_TASKS, self::SO_OPENED, self::SO_SOLVED, self::SO_CLOSED,
         self::SO_TECH, self::SO_CATEGORY, self::SO_MAIL, self::SO_REMOTE, self::SO_ACTION,
      ];
   }

   protected static function extraSearchOptions(): array {
      return [
         ['id' => self::SO_TASKS, 'table' => self::getTable(), 'field' => 'tasks', 'name' => __('Tâches', 'rp'), 'datatype' => 'number'],
      ];
   }

   /** À l'ouverture : tickets résolus depuis trois mois, dernières clôtures d'abord. */
   public static function getDefaultSearchRequest(): array {
      return [
         'criteria' => [['field' => self::SO_SOLVED, 'searchtype' => 'morethan', 'value' => '-3MONTH']],
         // Tickets résolus (pas encore clos) compris : le tri suit la date de résolution, la plus récente d'abord.
         'sort'     => self::SO_SOLVED,
         'order'    => 'DESC',
      ];
   }
}
