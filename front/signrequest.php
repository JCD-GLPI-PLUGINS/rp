<?php
/**
 * Suivi des demandes de signature à distance : compteurs, puis liste native de GLPI (moteur de recherche).
 */
include('../../../inc/includes.php');
Session::checkLoginUser();
if (!PluginRpProof::ready() || !PluginRpProof::canFollow()) {
   throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

PluginRpSignrequest::ensureDefaultDisplay();

Html::header(PluginRpSignrequest::getTypeName(2), $_SERVER['PHP_SELF'], 'management', 'PluginRpCriDetail');
PluginRpProof::showRequestStats();
Search::show('PluginRpSignrequest');
Html::footer();
