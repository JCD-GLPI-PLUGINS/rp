<?php
/**
 * Listes « Rapports à générer » : appels de la liste et de la page de suivi (POST, réponses JSON).
 *
 *   - check    : le ticket a-t-il déjà son rapport ? (lecture seule)
 *   - finalize : après une génération, retrouve le rapport et rattache son PDF au ticket ;
 *                `collect_messages=1` rend aussi les messages laissés en session par le générateur ;
 *   - item     : signature à distance en masse, le ticket a-t-il rejoint l'envoi de son client ?
 *   - send     : signature à distance en masse, un mail par client, avec tous ses documents.
 */
include('../../../inc/includes.php');
header('Content-Type: application/json; charset=utf-8');
Html::header_nocache();
Session::checkLoginUser();

$respond = static function (int $code, array $payload): void {
   http_response_code($code);
   echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
   exit;
};

$list = (string)($_POST['list'] ?? '');
if (!in_array($list, PluginRpTogenerate::lists(), true) || !class_exists($list) || !$list::canView()) {
   $respond(403, ['status' => 'forbidden', 'message' => __('Accès refusé à cette liste.', 'rp')]);
}
$action = (string)($_POST['action'] ?? '');

if ($action === 'send') {
   if (!$list::canSendRemote()) {
      $respond(403, ['status' => 'forbidden', 'message' => __('Droit « Signature à distance » requis.', 'rp')]);
   }
   $key = (string)($_POST['job'] ?? '');
   if (PluginRpProof::job($key) === null) {
      $respond(200, ['status' => 'error', 'sent' => [], 'message' => __("Cet envoi n'existe plus (session expirée, ou déjà envoyé).", 'rp')]);
   }
   $respond(200, ['status' => 'done', 'sent' => PluginRpProof::jobSend($key)]);
}

$ticketId = (int)($_POST['tickets_id'] ?? 0);
$ticket   = new Ticket();
if ($ticketId <= 0 || !$ticket->getFromDB($ticketId) || !$ticket->canViewItem()) {
   $respond(403, ['status' => 'forbidden', 'message' => __("Vous n'avez pas accès à ce ticket.", 'rp')]);
}

switch ($action) {
   case 'check':
      $respond(200, ['status' => $list::hasReport($ticketId) ? 'exists' : 'todo']);
      break;

   case 'finalize':
      // Rattacher un document au ticket est une écriture : même droit que la génération.
      if (!$list::canGenerate()) {
         $respond(403, ['status' => 'forbidden', 'message' => __('Droit de produire ce rapport requis.', 'rp')]);
      }
      $result = $list::finalize($ticketId);
      if (!empty($_POST['collect_messages'])) {
         $result['messages'] = PluginRpTogenerate::takeSessionMessages();
      }
      $respond(200, $result);
      break;

   case 'item':
      if (!$list::canSendRemote()) {
         $respond(403, ['status' => 'forbidden', 'message' => __('Droit « Signature à distance » requis.', 'rp')]);
      }
      $item     = PluginRpProof::jobItem((string)($_POST['job'] ?? ''), $ticketId);
      $messages = PluginRpTogenerate::takeSessionMessages();
      if ($item === null) {
         $respond(200, ['status' => 'error', 'message' => __("Le rapport n'a pas pu être préparé (voir les messages).", 'rp'), 'messages' => $messages]);
      }
      $respond(200, ['status' => $item['ok'] ? 'ok' : 'error', 'message' => (string)$item['message'], 'messages' => $messages]);
      break;

   default:
      $respond(400, ['status' => 'error', 'message' => 'unknown_action']);
}
