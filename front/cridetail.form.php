<?php
/**
 * Fiche d'une ligne du tableau des rapports (front/report.php).
 * Lecture : droit `plugin_rp_liste` READ ; renvoi par mail : UPDATE ; purge : PURGE.
 * La fiche se lit : signataire, e-mail, « envoyé par e-mail », date, type et entité ne se modifient que par
 * l'action de masse « Modifier » de la liste (droit UPDATE), jamais d'ici.
 */
include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('plugin_rp_liste', READ);
PluginRpHub::checkModule('reports');

$detail = new PluginRpCriDetail();

// Aucune modification depuis la fiche : les corrections passent par l'action de masse « Modifier » de la liste.
if (isset($_POST['purge'])) {
   $detail->check((int)($_POST['id'] ?? 0), PURGE);
   $detail->delete(['id' => (int)$_POST['id']], 1);
   $detail->redirectToList();
}

// Bouton « Renvoyer par mail » de la fiche : le PDF repart avec le gabarit de mail du plugin.
if (isset($_POST['rp_resend_mail']) && class_exists('PluginRpProof')) {
   $rp_resend_id = (int)($_POST['id'] ?? 0);
   $detail->check($rp_resend_id, UPDATE);
   [$rp_resend_ok, $rp_resend_msg] = PluginRpProof::resendReport($rp_resend_id, (string)($_POST['to'] ?? ''), (string)($_POST['cc'] ?? ''));
   Session::addMessageAfterRedirect(htmlspecialchars($rp_resend_msg, ENT_QUOTES), true, $rp_resend_ok ? INFO : ERROR);
   Html::back();
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
   Html::redirect(PLUGIN_RP_WEBDIR . '/front/report.php');
}

Html::header(
   __("Rapports d'intervention", 'rp'),
   $_SERVER['PHP_SELF'],
   'management',
   'PluginRpCriDetail',
   PluginRpHub::OPT_LIST
);

$detail->display(['id' => $id]);

Html::footer();
