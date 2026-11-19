<?php
/**
 * Suivi d'une action de masse des listes « Rapports à générer » : générer les rapports, ou les faire signer à
 * distance. L'action de masse ne fait que confier les tickets à cette page, qui les traite un par un, à la vue de
 * l'utilisateur (cf. PluginRpTogenerate::processMassiveActionsForOneItemtype).
 */
include('../../../inc/includes.php');
Session::checkLoginUser();

$rp_mode = ($_GET['mode'] ?? '') === 'remote' ? 'remote' : 'generate';
$rp_key  = (string)($_GET['job'] ?? '');
$rp_job  = $rp_mode === 'remote'
   ? (class_exists('PluginRpProof') ? PluginRpProof::job($rp_key) : null)
   : ($_SESSION[PluginRpTogenerate::SESSION_JOBS][$rp_key] ?? null);
$rp_list = (string)($rp_mode === 'remote' ? ($rp_job['meta']['list'] ?? '') : ($rp_job['list'] ?? ''));

if (!is_array($rp_job) || !in_array($rp_list, PluginRpTogenerate::lists(), true) || !class_exists($rp_list) || !$rp_list::canView()) {
   Session::addMessageAfterRedirect(__s("Ce traitement n'existe plus (session expirée). Relancez-le depuis la liste.", 'rp'), false, WARNING);
   $rp_lists = PluginRpTogenerate::visibleLists();
   Html::redirect($rp_lists !== [] ? $rp_lists[0]::getSearchURL() : PLUGIN_RP_WEBDIR . '/front/cridetail.php');
}
if (($rp_mode === 'remote' && !$rp_list::canSendRemote()) || ($rp_mode === 'generate' && !$rp_list::canGenerate())) {
   throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

/*
 * L'action de masse de GLPI annonce « Opération réussie » dès qu'elle a confié les tickets à cette page, avant le
 * moindre rapport : le message est retiré, c'est cette page qui dit ce qui a réussi, ligne par ligne.
 */
$rp_success = __('Operation successful');
foreach ($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO] ?? [] as $rp_i => $rp_message) {
   if (str_starts_with(strip_tags((string)$rp_message), $rp_success)) {
      unset($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO][$rp_i]);
   }
}
if (empty($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO])) {
   unset($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO]);
}

Html::header(__('Rapports à générer', 'rp'), $_SERVER['PHP_SELF'], 'management', 'PluginRpCriDetail', PluginRpTogenerate::MENU_OPTION);
if ($rp_mode === 'remote') {
   $rp_list::showJobPage('remote', $rp_key, array_map('intval', (array)($rp_job['meta']['tickets'] ?? [])),
      (array)($rp_job['items'] ?? []), (array)($rp_job['meta']['skipped'] ?? []));
} else {
   $rp_list::showJobPage('generate', $rp_key, array_map('intval', (array)$rp_job['ids']));
}
Html::footer();
