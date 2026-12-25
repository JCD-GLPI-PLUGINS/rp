<?php
/**
 * Fiche d'une preuve de signature, certificat, vérification d'un PDF, et gestes sur une demande à distance
 * (relancer, annuler).
 */
include('../../../inc/includes.php');
global $DB;

Session::checkLoginUser();

$id = (int)($_REQUEST['id'] ?? 0);

// ---- Demande à distance : relancer ou annuler (un bouton, un geste) ----------------
if (isset($_POST['esign_resend']) || isset($_POST['esign_cancel'])) {
   $req_id = (int)($_POST['request_id'] ?? 0);
   $req    = $DB->request(['FROM' => PluginRpProof::T_REQUEST, 'WHERE' => ['id' => $req_id]])->current();
   if (!PluginRpProof::canRemote()) {
      Session::addMessageAfterRedirect("Signature à distance : votre profil ne permet pas de relancer ni d'annuler une demande.", true, ERROR);
   } elseif (!$req || !PluginRpProof::canSee($req)) {
      Session::addMessageAfterRedirect('Demande de signature introuvable.', true, ERROR);
   } elseif (isset($_POST['esign_resend'])) {
      $ok = PluginRpProof::sendLink($req_id, true);
      if ($ok) {
         $msg = 'Nouveau lien envoyé à ' . htmlspecialchars((string)$req['signer_email']) . ". L'ancien lien ne fonctionne plus.";
      } elseif (!PluginRpProof::mailOn() && PluginRpProof::lastUrl() !== '') {
         $msg = "Les e-mails sont désactivés sur ce GLPI : transmettez vous-même ce nouveau lien au client.<br>"
              . "<input type='text' readonly class='form-control mt-1' onclick='this.select()' value='" . htmlspecialchars(PluginRpProof::lastUrl(), ENT_QUOTES) . "'>";
         $ok  = true;
      } else {
         $msg = PluginRpProof::reminderRefusal($req_id) ?: "Le lien n'a pas pu être envoyé (demande close, ou envoi de mail en échec).";
      }
      Session::addMessageAfterRedirect($msg, true, $ok ? INFO : ERROR);
   } else {
      $ok = PluginRpProof::cancelRequest($req_id);
      Session::addMessageAfterRedirect($ok ? 'Demande de signature annulée.' : 'Cette demande est déjà close.', true, $ok ? INFO : WARNING);
   }
   Html::back();
}

// La suite concerne une preuve : droit de lecture de la liste des documents, module « Rapports » allumé.
Session::checkRight('plugin_rp_liste', READ);
PluginRpHub::checkModule('reports');

$proof = $DB->request(['FROM' => PluginRpProof::T_PROOF, 'WHERE' => ['id' => $id]])->current();
if (!$proof || !PluginRpProof::canSee($proof)) {
   Session::addMessageAfterRedirect('Preuve introuvable.', true, ERROR);
   Html::redirect(PLUGIN_RP_WEBDIR . '/front/proof.php');
}

// ---- Vérifier un PDF : son empreinte est comparée à celle du document signé --------
if (isset($_POST['esign_verify'])) {
   $tmp = (string)($_FILES['pdf']['tmp_name'] ?? '');
   $res = ($tmp !== '' && is_uploaded_file($tmp)) ? PluginRpProof::verifyUpload($id, $tmp) : null;
   if ($res === true) {
      Session::addMessageAfterRedirect('Ce PDF est bien le document signé : empreinte identique.', true, INFO);
   } elseif ($res === false) {
      Session::addMessageAfterRedirect("Ce PDF n'est PAS le document signé : son empreinte est différente.", true, ERROR);
   } else {
      Session::addMessageAfterRedirect("Vérification impossible : fichier non reçu.", true, WARNING);
   }
   Html::back();
}

if (!empty($_GET['certificate'])) {
   PluginRpProof::certificate($id);
   return;
}

// Une preuve appartient à un document de la liste : même entrée du menu que la liste.
Html::header(PluginRpProof::getTypeName(1), $_SERVER['PHP_SELF'], 'management', 'PluginRpCriDetail', PluginRpHub::headerOption(PluginRpHub::OPT_LIST));
$item = new PluginRpProof();
$item->display(['id' => $id]);
Html::footer();
