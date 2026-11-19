<?php
/**
 * Suivi des demandes de signature à distance : compteurs, puis liste native de GLPI (moteur de recherche).
 * Page du module « Signature à distance » de l'accueil du plugin.
 */
include('../../../inc/includes.php');
Session::checkLoginUser();
if (!PluginRpProof::ready() || !PluginRpProof::canFollow()) {
   throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

PluginRpSignrequest::ensureDefaultDisplay();

PluginRpHub::refreshMenu();
Html::header(PluginRpSignrequest::getTypeName(2), $_SERVER['PHP_SELF'], 'management', 'PluginRpCriDetail', PluginRpHub::headerOption(PluginRpHub::OPT_REMOTE));
PluginRpHub::showTabBar(PluginRpHub::OPT_REMOTE);
PluginRpProof::showRequestStats();
Search::show('PluginRpSignrequest');
Html::footer();
