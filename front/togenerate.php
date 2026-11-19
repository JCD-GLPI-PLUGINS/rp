<?php
/**
 * « Rapports à générer » (lien du menu) : ouvre le premier sous-onglet que ce profil peut voir.
 */
include('../../../inc/includes.php');
Session::checkLoginUser();
$rp_lists = PluginRpTogenerate::visibleLists();
if ($rp_lists === []) {
   throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
Html::redirect($rp_lists[0]::getSearchURL());
