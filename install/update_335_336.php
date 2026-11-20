<?php
/**
 * Migration 3.3.5 -> 3.3.6 : modules et droits.
 *
 *  - interrupteur du module « Rapports » (Tous les rapports) posé, allumé ;
 *  - droit « Rapports à générer » (plugin_rp_togenerate) : Lecture aux profils qui lisaient la liste des rapports
 *    (ils voyaient ces listes jusqu'ici), Créer à ceux qui produisent aussi des rapports hotline ou d'intervention
 *    (ils y généraient) : rien ne change pour personne le jour de la mise à jour ;
 *  - signature à distance : son interrupteur propre à RP et le droit « Mettre à jour » sont posés par le moteur
 *    (PluginRpProof::ensureSetup, appelé par l'installation).
 *
 * Idempotente : la reprise des droits n'est faite qu'une fois (marque « togenerate_rights » de plugin:rp), et
 * seulement sur des droits encore vides.
 */
function update_335_336() {
   global $DB;

   try {
      $cfg = Config::getConfigurationValues('plugin:rp', ['module_reports', 'togenerate_rights']);
      if (!array_key_exists('module_reports', $cfg)) {
         Config::setConfigurationValues('plugin:rp', ['module_reports' => 1]);
      }
      if (!empty($cfg['togenerate_rights'])) {
         return;
      }
      $by = [];
      foreach ($DB->request([
         'SELECT' => ['profiles_id', 'name', 'rights'],
         'FROM'   => 'glpi_profilerights',
         'WHERE'  => ['name' => ['plugin_rp_liste', 'plugin_rp_rapport_hotline', 'plugin_rp_rapport_tech', 'plugin_rp_togenerate']],
      ]) as $row) {
         $by[(int)$row['profiles_id']][(string)$row['name']] = (int)$row['rights'];
      }
      /*
       * Une ligne par profil : l'installation a déjà pu poser ce droit pour le profil qui installe (premiers
       * accès), et la création des droits de GLPI s'arrête dès qu'une ligne existe ; les autres profils n'en
       * auraient pas. Seuls les droits absents ou vides sont écrits.
       */
      foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_profiles']) as $profile) {
         $profiles_id = (int)$profile['id'];
         $r = $by[$profiles_id] ?? [];
         $value = 0;
         if ((($r['plugin_rp_liste'] ?? 0) & READ) === READ) {
            $value = READ;
            if (((($r['plugin_rp_rapport_hotline'] ?? 0) | ($r['plugin_rp_rapport_tech'] ?? 0)) & CREATE) === CREATE) {
               $value |= CREATE;
            }
         }
         if (!array_key_exists('plugin_rp_togenerate', $r)) {
            $DB->insert('glpi_profilerights', ['profiles_id' => $profiles_id, 'name' => 'plugin_rp_togenerate', 'rights' => $value]);
         } elseif ($r['plugin_rp_togenerate'] === 0 && $value !== 0) {
            $DB->update('glpi_profilerights', ['rights' => $value],
               ['profiles_id' => $profiles_id, 'name' => 'plugin_rp_togenerate']);
         }
      }
      Config::setConfigurationValues('plugin:rp', ['togenerate_rights' => 1]);

      // Le nouveau droit vaut tout de suite pour celui qui fait la mise à jour (les autres : à leur connexion).
      $pid = (int)($_SESSION['glpiactiveprofile']['id'] ?? 0);
      if ($pid > 0) {
         $row = $DB->request(['SELECT' => ['rights'], 'FROM' => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $pid, 'name' => 'plugin_rp_togenerate'], 'LIMIT' => 1])->current();
         $_SESSION['glpiactiveprofile']['plugin_rp_togenerate'] = (int)($row['rights'] ?? 0);
      }
   } catch (\Throwable $e) {
      Toolbox::logInFile('plugin-rp', '3.3.6 : reprise des droits et des modules en échec : ' . $e->getMessage() . "\n");
   }
}
