<?php
/**
 * Accueil du plugin : compteurs de ce qui attend, puis une carte par module (cf. PluginRpHub).
 * C'est la page de l'entrée du menu « Gestion ».
 */
include('../../../inc/includes.php');
Session::checkLoginUser();
if (!PluginRpHub::canView()) {
   throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

PluginRpHub::refreshMenu();
Html::header(PluginRpHub::title(), $_SERVER['PHP_SELF'], 'management', 'PluginRpCriDetail');
PluginRpHub::showHub();
Html::footer();
