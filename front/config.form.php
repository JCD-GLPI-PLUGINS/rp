<?php
include('../../../inc/includes.php');

global $CFG_GLPI;

$plugin = new Plugin();
if (!$plugin->isInstalled('rp') || !$plugin->isActivated('rp')) {
   throw new \Glpi\Exception\Http\NotFoundHttpException();
}

Session::checkRight('config', UPDATE);

$config = new PluginRpConfig();

function pluginRpCheckCSRF(array $data): void {
   if (!empty($data['plugin_rp_csrf_token'])) {
      Session::checkCSRF([
         '_glpi_csrf_token' => (string)$data['plugin_rp_csrf_token']
      ], true);
      return;
   }

   Session::checkCSRF($data, true);
}

// Carte « Modèles de mails » : reprendre le texte du plugin.
if (PluginRpMailtemplate::handlePost(PluginRpConfig::allMailDefs())) {
   Html::back();
}

if (isset($_POST['update'])) {
   pluginRpCheckCSRF($_POST);
   PluginRpAccess::saveFromPost($_POST);
   // Réglages de la signature à distance : rangés dans glpi_configs, communs avec le plugin Gestion.
   if (class_exists('PluginRpProof')) {
      PluginRpProof::saveConfig($_POST);
   }
   // Interrupteur du module « Rapports à générer ».
   if (class_exists('PluginRpHub')) {
      PluginRpHub::saveConfig($_POST);
   }
   if (!$config->update($_POST)) {
      Session::addMessageAfterRedirect(
         __('Error during update', 'rp'),
         true,
         ERROR
      );
   }
   Html::back();
}

Html::redirect($CFG_GLPI['root_doc'] . "/front/config.form.php?forcetab=" . urlencode('PluginRpConfig$1'));
