<?php
/**
 * Migration 3.3.11 -> 3.3.12 : lien avec le plugin Contrôle départ.
 *
 * Deux colonnes de `glpi_plugin_rp_preparations` : le choix « Il part en livraison » et le technicien qui l'a fait. La tâche
 * de livraison peut ainsi être créée plus tard, à la validation des PC. Les rapports déjà faits ne changent pas : leur
 * tâche existe déjà, ou n'était pas demandée.
 */
function update_3311_3312(): void
{
   global $DB;

   if (!$DB->tableExists('glpi_plugin_rp_preparations')) {
      return;
   }
   if (!$DB->fieldExists('glpi_plugin_rp_preparations', 'livraison', false)) {
      $DB->doQuery("ALTER TABLE `glpi_plugin_rp_preparations` ADD `livraison` TINYINT NOT NULL DEFAULT 0");
   }
   if (!$DB->fieldExists('glpi_plugin_rp_preparations', 'livraison_users_id', false)) {
      $DB->doQuery("ALTER TABLE `glpi_plugin_rp_preparations` ADD `livraison_users_id` INT UNSIGNED NOT NULL DEFAULT 0");
   }
}
