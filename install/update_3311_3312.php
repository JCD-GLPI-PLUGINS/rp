<?php
/**
 * Migration 3.3.11 -> 3.3.12 : lien avec le plugin Contrôle départ, critères des rapports hotline réglables.
 *
 * Deux colonnes de `glpi_plugin_rp_preparations` : le choix « Il part en livraison » et le technicien qui l'a fait. La tâche
 * de livraison peut ainsi être créée plus tard, à la validation des PC. Les rapports déjà faits ne changent pas : leur
 * tâche existe déjà, ou n'était pas demandée.
 *
 * Deux colonnes de `glpi_plugin_rp_configs` : le crédit et l'entité proposés à l'ouverture de la liste « Rapports
 * hotline ». Ils étaient écrits dans le code. Une installation existante garde ses valeurs, une nouvelle part sans.
 *
 * @param bool $neuf première installation du plugin
 */
function update_3311_3312(bool $neuf = false): void
{
   global $DB;

   if ($DB->tableExists('glpi_plugin_rp_configs')) {
      if (!$DB->fieldExists('glpi_plugin_rp_configs', 'hotline_credit', false)) {
         $DB->doQuery("ALTER TABLE `glpi_plugin_rp_configs` ADD `hotline_credit` VARCHAR(255) NOT NULL DEFAULT ''");
         if (!$neuf) {
            $DB->update('glpi_plugin_rp_configs', ['hotline_credit' => 'à Mettre en facturation'], ['id' => ['>', 0]]);
         }
      }
      if (!$DB->fieldExists('glpi_plugin_rp_configs', 'hotline_entite', false)) {
         $DB->doQuery("ALTER TABLE `glpi_plugin_rp_configs` ADD `hotline_entite` INT NOT NULL DEFAULT -1");
         if (!$neuf) {
            // L'ancienne règle : première entité avec des catégories dont le nom, sans espace, contient l'un de ces mots.
            foreach ($DB->request([
               'SELECT'     => ['e.id', 'e.name'],
               'DISTINCT'   => true,
               'FROM'       => 'glpi_entities AS e',
               'INNER JOIN' => ['glpi_itilcategories AS c' => ['ON' => ['c' => 'entities_id', 'e' => 'id']]],
               'WHERE'      => ['e.id' => ['>', 0]],
               'ORDER'      => 'e.completename ASC',
            ]) as $row) {
               if (preg_match('/eas[iy]support/', (string)preg_replace('/[^a-z]/', '', mb_strtolower((string)$row['name'])))) {
                  $DB->update('glpi_plugin_rp_configs', ['hotline_entite' => (int)$row['id']], ['id' => ['>', 0]]);
                  break;
               }
            }
         }
      }
   }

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
