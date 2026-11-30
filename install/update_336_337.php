<?php
/**
 * Migration 3.3.6 -> 3.3.7 : documents liés.
 *
 *  - `name` des rapports : colonne calculée, jamais écrite (ticket, type, signataire). La liste « Éléments rattachés » d'un
 *    document GLPI cherche et trie ses éléments par `name` ; sans elle, choisir un rapport y donnait une erreur SQL ;
 *  - le PDF joint au mail d'un rapport est rattaché à PluginRpMailDocument, plus au rapport : les liens posés jusqu'ici
 *    (tous créés pour un mail) le suivent, et les mails encore en file gardent leur pièce jointe.
 *
 * Idempotente.
 */
function update_336_337(): void
{
   global $DB;

   $table = 'glpi_plugin_rp_cridetails';
   if (!$DB->tableExists($table)) {
      return;
   }
   $log = static function (string $message): void {
      Toolbox::logInFile('plugin-rp', '3.3.7 : ' . $message . "\n");
   };
   if (!$DB->fieldExists($table, 'name', false)) {
      // Première pose : les liens existants ne peuvent venir que des mails. Rejouée, la migration n'y touche plus.
      try {
         $DB->update('glpi_documents_items', ['itemtype' => 'PluginRpMailDocument'], ['itemtype' => 'PluginRpCriDetail']);
         $DB->update('glpi_queuednotifications', [
            'attach_documents' => NotificationSetting::ATTACH_FROM_TRIGGER_ONLY,
            'itemtype_trigger' => 'PluginRpMailDocument',
            'items_id_trigger' => new \Glpi\DBAL\QueryExpression($DB::quoteName('items_id')),
         ], ['itemtype' => 'PluginRpCriDetail', 'is_deleted' => 0, 'attach_documents' => NotificationSetting::ATTACH_ALL_DOCUMENTS]);
      } catch (Throwable $e) {
         $log('pièces jointes des mails non déplacées : ' . $e->getMessage());
      }
      try {
         $DB->doQuery("ALTER TABLE `$table` ADD COLUMN `name` varchar(255) GENERATED ALWAYS AS (left(concat('Ticket ', coalesce(`id_ticket`, 0), ' - ',"
            . " coalesce(elt(coalesce(`type`, 0) + 1, 'Fiche de prise en charge', 'Rapport d''intervention', 'Rapport hotline', 'Rapport d''atelier'), 'Rapport'),"
            . " if(coalesce(`nameclient`, '') = '', '', concat(' - ', `nameclient`))), 255)) VIRTUAL");
      } catch (Throwable $e) {
         $log('colonne name des rapports non posée : ' . $e->getMessage());
      }
   }
}
