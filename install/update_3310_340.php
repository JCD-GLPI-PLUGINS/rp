<?php
/**
 * Migration 3.3.10 -> 3.4.0 : plusieurs numéros de série par ticket, lien avec le plugin Contrôle départ, critères des
 * rapports hotline réglables. Rejouable sans effet.
 *
 * @param bool $neuf première installation du plugin
 */
function update_3310_340(bool $neuf = false): void
{
   update_3310_340_materiels();
   update_3310_340_reglages($neuf);
}

/**
 * Plusieurs numéros de série par ticket.
 *
 * Table `glpi_plugin_rp_materiels`, une ligne par matériel. Les numéros déjà saisis dans un rapport d'atelier y sont
 * repris ; `glpi_plugin_rp_preparations` n'est pas touchée et garde le premier numéro.
 *
 * Idempotente : rejouée, elle ne reprend que les tickets qui n'ont encore aucune ligne. Un champ qui portait plusieurs
 * numéros (« A / B ») donne une ligne par numéro.
 */
function update_3310_340_materiels(): void
{
   global $DB;

   if (!$DB->tableExists('glpi_plugin_rp_materiels')) {
      $DB->doQuery("CREATE TABLE `glpi_plugin_rp_materiels` (
         `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
         `tickets_id` INT UNSIGNED NOT NULL DEFAULT 0,
         `rang` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
         `serial` VARCHAR(255) NOT NULL DEFAULT '',
         `marque` VARCHAR(255) NOT NULL DEFAULT '',
         `modele` VARCHAR(255) NOT NULL DEFAULT '',
         `type` VARCHAR(255) NOT NULL DEFAULT '',
         `itemtype` VARCHAR(100) NOT NULL DEFAULT '',
         `items_id` INT UNSIGNED NOT NULL DEFAULT 0,
         `source` VARCHAR(32) NOT NULL DEFAULT '',
         `date_creation` TIMESTAMP NULL DEFAULT NULL,
         `date_mod` TIMESTAMP NULL DEFAULT NULL,
         PRIMARY KEY (`id`),
         KEY `tickets_id` (`tickets_id`, `rang`),
         KEY `serial` (`serial`),
         KEY `item` (`itemtype`, `items_id`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC");
   }

   if (!$DB->tableExists('glpi_plugin_rp_preparations')) {
      return;
   }
   $DB->doQuery("INSERT INTO `glpi_plugin_rp_materiels`
         (`tickets_id`, `rang`, `serial`, `marque`, `modele`, `source`, `date_creation`, `date_mod`)
      SELECT p.`id_ticket`, 0, TRIM(p.`serial`), TRIM(COALESCE(p.`marque`, '')), TRIM(COALESCE(p.`modele`, '')), 'reprise', p.`date_prep`, p.`date_prep`
      FROM `glpi_plugin_rp_preparations` p
      LEFT JOIN `glpi_plugin_rp_materiels` m ON m.`tickets_id` = p.`id_ticket`
      WHERE m.`id` IS NULL AND p.`id_ticket` > 0 AND TRIM(COALESCE(p.`serial`, '')) <> ''");

   foreach ($DB->request([
      'FROM'  => 'glpi_plugin_rp_materiels',
      'WHERE' => ['source' => 'reprise', new \Glpi\DBAL\QueryExpression("`serial` REGEXP '[,;/|+ -]'")],
   ]) as $row) {
      $lines = PluginRpMateriel::splitLegacy((string)$row['serial'], (string)$row['marque'], 'reprise');
      if (count($lines) < 2 || countElementsInTable('glpi_plugin_rp_materiels', ['tickets_id' => $row['tickets_id']]) !== 1) {
         continue;
      }
      foreach ($lines as $rang => $line) {
         $values = ['rang' => $rang, 'serial' => $line['serial'], 'marque' => $line['marque']];
         if ($rang === 0) {
            $DB->update('glpi_plugin_rp_materiels', $values, ['id' => $row['id']]);
            continue;
         }
         $DB->insert('glpi_plugin_rp_materiels', $values + [
            'tickets_id'    => $row['tickets_id'],
            'modele'        => $row['modele'],
            'source'        => 'reprise',
            'date_creation' => $row['date_creation'],
            'date_mod'      => $row['date_mod'],
         ]);
      }
   }
}

/**
 * Lien avec le plugin Contrôle départ, critères des rapports hotline réglables.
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
function update_3310_340_reglages(bool $neuf): void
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
