<?php
/**
 * Suivi des demandes de signature à distance du plugin rp : une liste NATIVE de GLPI.
 *
 * Tout vient du moteur de recherche de GLPI : filtres, tri, colonnes au choix, recherches sauvegardées, export,
 * les actions de masse « Relancer » et « Annuler la demande » (droit « Mettre à jour »), et la suppression
 * définitive native (droit « Purger »). La table est celle du moteur de signature (PluginRpProof), qui
 * garde seul la logique : cette classe ne fait que la présenter.
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginRpSignrequest extends CommonDBTM implements \Glpi\Search\DefaultSearchRequestInterface {

   static string $rightname = 'plugin_rp_esign';

   /** États clos sans signature : la demande se supprime telle quelle. */
   const PURGEABLE = ['refused', 'expired', 'cancelled'];

   /** États en attente du client : la demande est annulée (lien coupé), puis supprimée. */
   const PENDING = ['pending', 'opened', 'verified'];

   /** Raison du dernier refus de suppression, reprise dans le message de l'action de masse. */
   private $purge_refusal = '';

   static function getTypeName($nb = 0) {
      return _n('Signature à distance', 'Signatures à distance', $nb, 'rp');
   }

   public static function getNameField() {
      return 'signer_email';
   }

   static function getIcon() {
      return 'ti ti-send';
   }

   /*
    * Le droit « Signature à distance » est lu dans la base par le moteur : il vaut dès qu'il est coché dans le
    * profil, sans se reconnecter. Lecture : voir la liste ; Mettre à jour : relancer et annuler en masse ;
    * Purger : supprimer. Une demande ne se crée pas depuis cette liste (case « Créer » : depuis le ticket).
    * Module coupé dans les réglages : rien de tout cela.
    */
   static function canView(): bool {
      return PluginRpProof::canFollow();
   }

   static function canCreate(): bool {
      return false;
   }

   static function canUpdate(): bool {
      return PluginRpProof::canMassUpdate();
   }

   static function canDelete(): bool {
      return false;
   }

   static function canPurge(): bool {
      return PluginRpProof::canPurgeRequests();
   }

   /** Les plus récentes d'abord (option 6 : date d'envoi). */
   public static function getDefaultSearchRequest(): array {
      return ['sort' => 6, 'order' => 'DESC'];
   }

   function rawSearchOptions() {
      $t   = self::getTable();
      $off = ['massiveaction' => false];
      $tab = [];
      $tab[] = ['id' => 'common', 'name' => self::getTypeName(2)];
      $tab[] = ['id' => '1', 'table' => $t, 'field' => 'signer_email', 'name' => 'Destinataire', 'datatype' => 'string'] + $off;
      $tab[] = ['id' => '2', 'table' => $t, 'field' => 'id', 'name' => 'ID', 'datatype' => 'number'] + $off;
      $tab[] = ['id' => '3', 'table' => 'glpi_tickets', 'field' => 'name', 'linkfield' => 'tickets_id', 'name' => 'Ticket', 'datatype' => 'itemlink'] + $off;
      $tab[] = ['id' => '4', 'table' => $t, 'field' => 'status', 'name' => 'État', 'datatype' => 'specific', 'searchtype' => ['equals', 'notequals']] + $off;
      $tab[] = ['id' => '5', 'table' => $t, 'field' => 'docs', 'name' => 'Documents', 'datatype' => 'specific', 'nosearch' => true, 'nosort' => true] + $off;
      $tab[] = ['id' => '6', 'table' => $t, 'field' => 'date_creation', 'name' => 'Envoyée le', 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => '7', 'table' => $t, 'field' => 'date_expire', 'name' => "Valable jusqu'au", 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => '8', 'table' => $t, 'field' => 'date_opened', 'name' => 'Ouverte le', 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => '9', 'table' => $t, 'field' => 'date_signed', 'name' => 'Signée le', 'datatype' => 'datetime'] + $off;
      $tab[] = ['id' => '10', 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id', 'name' => 'Technicien', 'datatype' => 'dropdown'] + $off;
      $tab[] = ['id' => '11', 'table' => $t, 'field' => 'reminders', 'name' => 'Relances', 'datatype' => 'number'] + $off;
      $tab[] = ['id' => '12', 'table' => $t, 'field' => 'refuse_reason', 'name' => 'Motif du refus', 'datatype' => 'string'] + $off;
      $tab[] = ['id' => '13', 'table' => $t, 'field' => 'signer_name', 'name' => 'Signataire', 'datatype' => 'string'] + $off;
      $tab[] = ['id' => '14', 'table' => $t, 'field' => 'result', 'name' => 'Preuve', 'datatype' => 'specific', 'nosearch' => true, 'nosort' => true] + $off;
      // Envoi groupé : combien de documents partagent le mail et le code de celui-ci.
      $tab[] = ['id' => '15', 'table' => $t, 'field' => 'group_id', 'name' => 'Envoi groupé', 'datatype' => 'specific', 'nosearch' => true, 'nosort' => true] + $off;
      // L'entité montrée est celle du TICKET (la demande, elle, garde l'entité active du technicien, pour le rejeu).
      $tab[] = ['id' => '80', 'table' => 'glpi_entities', 'field' => 'completename', 'name' => 'Entité', 'datatype' => 'dropdown',
                'joinparams' => ['beforejoin' => ['table' => 'glpi_tickets']]] + $off;
      return $tab;
   }

   /** Les états d'une demande, tels que le moteur les nomme. */
   static function statuses(): array {
      $out = [];
      foreach (['pending', 'opened', 'verified', 'signed', 'refused', 'expired', 'cancelled'] as $s) {
         $out[$s] = PluginRpProof::statusLabel($s);
      }
      return $out;
   }

   static function getSpecificValueToDisplay($field, $values, array $options = []) {
      if (!is_array($values)) {
         $values = [$field => $values];
      }
      if ($field === 'status') {
         $s     = (string)$values[$field];
         $label = htmlspecialchars(PluginRpProof::statusLabel($s));
         $color = ['signed' => 'green', 'refused' => 'red', 'expired' => 'secondary', 'cancelled' => 'secondary'][$s] ?? 'orange';
         return "<span class='badge bg-{$color}-lt'>{$label}</span>";
      }
      if ($field === 'group_id') {
         $n = (int)$values[$field] > 0 ? PluginRpProof::groupSize((int)$values[$field]) : 0;
         return $n > 1 ? $n . ' documents' : ' ';
      }
      if ($field === 'docs' || $field === 'result') {
         $raw = (array)($options['raw_data'] ?? []);
         return self::documentsCell($field, (string)$values[$field], (int)($raw['raw']['id'] ?? $raw['id'] ?? 0));
      }
      return parent::getSpecificValueToDisplay($field, $values, $options);
   }

   static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = []) {
      if (!is_array($values)) {
         $values = [$field => $values];
      }
      if ($field === 'status') {
         return Dropdown::showFromArray($name, self::statuses(), ['value' => $values[$field], 'display' => false]);
      }
      return parent::getSpecificValueToSelect($field, $name, $values, $options);
   }

   /**
    * Cellules « Documents » et « Preuve ».
    *
    * Chaque document mène à sa fiche (rapport ou bon de livraison), chaque preuve à l'onglet « Preuve » de cette
    * fiche : l'historique et la preuve se lisent là. Hors écran (export), le texte seul.
    */
   private static function documentsCell(string $field, string $value, int $id): string {
      global $DB;
      $r = $id > 0
         ? $DB->request(['SELECT' => ['tickets_id', 'status', 'docs', 'result'], 'FROM' => self::getTable(), 'WHERE' => ['id' => $id]])->current()
         : null;
      if (!$r) {
         $r = $field === 'result' ? ['status' => 'signed', 'docs' => '', 'result' => $value] : ['status' => '', 'docs' => $value, 'result' => ''];
      }
      $html = Search::$output_type == Search::HTML_OUTPUT;
      $out  = [];
      foreach (PluginRpProof::requestDocs($r) as $d) {
         $text = $field === 'result' ? $d['reference'] : $d['label'];
         $url  = $field === 'result' ? $d['proof'] : $d['url'];
         if ($text === '') {
            continue;
         }
         if (!$html) {
            $out[] = $text;
         } elseif ($url === '') {
            $out[] = htmlspecialchars($text);
         } elseif ($field === 'result') {
            $out[] = "<a class='text-nowrap' href='" . htmlspecialchars($url, ENT_QUOTES) . "' title='Ouvrir la preuve de signature'>"
                   . "<i class='ti ti-shield-check me-1'></i>" . htmlspecialchars($text) . '</a>';
         } else {
            $out[] = "<a href='" . htmlspecialchars($url, ENT_QUOTES) . "' title='Ouvrir le document et son historique'>" . htmlspecialchars($text) . '</a>';
         }
      }
      // Une cellule vide ferait afficher la valeur brute par GLPI : un espace la garde vide.
      return $out === [] ? ' ' : implode($html ? '<br>' : ', ', $out);
   }

   /**
    * Colonnes de la liste tant que personne n'en a choisi (préférences globales de GLPI, utilisateur 0).
    * La colonne « Preuve », arrivée après coup, est posée UNE fois à droite de « Documents » sur les colonnes
    * déjà en place : retirée ensuite par un administrateur, elle ne revient pas.
    */
   static function ensureDefaultDisplay(): void {
      global $DB;
      try {
         $t     = DisplayPreference::getTable();
         $where = ['itemtype' => self::class, 'users_id' => 0];
         $key   = 'col_proof_rp';
         if (countElementsInTable($t, $where) === 0) {
            $rank = 1;
            foreach ([3, 5, 14, 4, 6, 7, 9, 10] as $num) {
               $DB->insert($t, $where + ['num' => $num, 'rank' => $rank++, 'interface' => 'central']);
            }
            Config::setConfigurationValues(PluginRpProof::CFG, [$key => 1]);
            return;
         }
         $cfg = Config::getConfigurationValues(PluginRpProof::CFG);
         if (!empty($cfg[$key])) {
            return;
         }
         if (countElementsInTable($t, $where + ['num' => 14]) === 0) {
            $rows = iterator_to_array($DB->request(['FROM' => $t, 'WHERE' => $where, 'ORDER' => 'rank ASC']), false);
            $at   = 0;
            foreach ($rows as $row) {
               $at = max($at, (int)$row['rank']);
            }
            foreach ($rows as $row) {
               if ((int)$row['num'] === 5) {
                  $at = (int)$row['rank'];
               }
            }
            foreach ($rows as $row) {
               if ((int)$row['rank'] > $at) {
                  $DB->update($t, ['rank' => (int)$row['rank'] + 1], ['id' => (int)$row['id']]);
               }
            }
            $DB->insert($t, $where + ['num' => 14, 'rank' => $at + 1, 'interface' => 'central']);
         }
         Config::setConfigurationValues(PluginRpProof::CFG, [$key => 1]);
      } catch (\Throwable $e) {
         // La liste s'affiche quand même, avec les colonnes minimales de GLPI.
      }
   }

   // ---- Actions de masse : relancer, annuler (un geste chacune), supprimer définitivement (natif) --------

   function getForbiddenStandardMassiveAction() {
      return array_merge(parent::getForbiddenStandardMassiveAction(),
         ['update', 'delete', 'restore', 'clone', 'add_transfer_list', 'amend_comment', 'add_note']);
   }

   // ---- Suppression définitive : l'action de masse native de GLPI ----------------------------------------

   /**
    * Toute demande non signée se supprime : close (annulée, expirée, refusée) telle quelle ; en attente, elle est
    * d'abord annulée, le lien du client ne fonctionne plus. Une demande signée fait partie de la preuve du
    * document et se garde avec elle.
    */
   function pre_deleteItem() {
      $status = (string)($this->fields['status'] ?? '');
      if (in_array($status, self::PENDING, true)) {
         PluginRpProof::cancelRequest((int)$this->fields['id']);
         $this->fields['status'] = 'cancelled';
         $status = 'cancelled';
      }
      if (in_array($status, self::PURGEABLE, true)) {
         $this->purge_refusal = '';
         return true;
      }
      $this->purge_refusal = $status === 'signed'
         ? 'demande signée, elle se garde avec la preuve du document'
         : 'demande dans un état inattendu, gardée';
      return false;
   }

   /** Le journal des étapes part avec la demande : aucune preuve n'en dépend, elle n'a pas été signée. */
   function cleanDBonPurge() {
      global $DB;
      $DB->delete(PluginRpProof::T_EVENT, ['signrequests_id' => (int)$this->fields['id'], 'proofs_id' => 0]);
   }

   /** La suppression laisse une ligne dans l'historique du ticket. */
   function post_purgeItem() {
      PluginRpProof::history(
         (int)$this->fields['tickets_id'],
         'Signature à distance : demande supprimée (' . (string)$this->fields['signer_email'] . ', '
         . mb_strtolower(PluginRpProof::statusLabel((string)$this->fields['status'])) . ')'
      );
      // Dernier document d'un envoi groupé supprimé : son enveloppe (lien, code) part avec lui.
      $env = (int)($this->fields['group_id'] ?? 0);
      if ($env > 0 && countElementsInTable(self::getTable(), ['group_id' => $env]) === 0) {
         global $DB;
         $DB->delete(PluginRpProof::T_EVENT, ['signrequests_id' => $env, 'proofs_id' => 0]);
         $DB->delete(self::getTable(), ['id' => $env, 'kind' => PluginRpProof::GROUP_KIND]);
      }
   }

   /** Message d'une suppression refusée : le destinataire et la raison (une demande n'a pas de fiche à ouvrir). */
   function getErrorMessage($error, $object = '') {
      $who = htmlspecialchars((string)($this->fields['signer_email'] ?? ''));
      if ($error === ERROR_ON_ACTION && $this->purge_refusal !== '') {
         return $who . ' : ' . $this->purge_refusal;
      }
      return parent::getErrorMessage($error, $object !== '' ? $object : $who);
   }

   function getSpecificMassiveActions($checkitem = null) {
      $actions = [];
      if (PluginRpProof::canMassUpdate()) {
         $sep = MassiveAction::CLASS_ACTION_SEPARATOR;
         $actions[self::class . $sep . 'resend'] = "<i class='ti ti-refresh'></i>Relancer";
         $actions[self::class . $sep . 'cancel'] = "<i class='ti ti-x'></i>Annuler la demande";
      }
      return $actions;
   }

   static function showMassiveActionsSubForm(MassiveAction $ma) {
      $labels = ['resend' => 'Relancer', 'cancel' => 'Annuler la demande'];
      if (!isset($labels[$ma->getAction()])) {
         return parent::showMassiveActionsSubForm($ma);
      }
      echo Html::submit($labels[$ma->getAction()], ['name' => 'massiveaction', 'class' => 'btn btn-primary']);
      return true;
   }

   static function processMassiveActionsForOneItemtype(MassiveAction $ma, CommonDBTM $item, array $ids) {
      $action = $ma->getAction();
      if (!in_array($action, ['resend', 'cancel'], true)) {
         parent::processMassiveActionsForOneItemtype($ma, $item, $ids);
         return;
      }
      foreach ($ids as $id) {
         if (!PluginRpProof::canMassUpdate() || !$item->getFromDB((int)$id)) {
            $ma->itemDone($item->getType(), $id, MassiveAction::ACTION_NORIGHT);
            continue;
         }
         if ($action === 'cancel') {
            $ok = PluginRpProof::cancelRequest((int)$id);
         } else {
            $ok = PluginRpProof::sendLink((int)$id, true);
            // GLPI qui n'envoie pas d'e-mails (instance d'essai) : le lien est montré, à transmettre soi-même.
            if (!$ok && !PluginRpProof::mailOn() && PluginRpProof::lastUrl() !== '') {
               $ok = true;
               Session::addMessageAfterRedirect(
                  htmlspecialchars((string)$item->fields['signer_email']) . " : e-mails désactivés sur ce GLPI, transmettez vous-même ce lien.<br>"
                  . "<input type='text' readonly class='form-control mt-1' onclick='this.select()' value='" . htmlspecialchars(PluginRpProof::lastUrl(), ENT_QUOTES) . "'>",
                  true, INFO
               );
            }
         }
         $ma->itemDone($item->getType(), $id, $ok ? MassiveAction::ACTION_OK : MassiveAction::ACTION_KO);
         if (!$ok) {
            $wait = $action === 'resend' ? PluginRpProof::reminderRefusal((int)$id) : '';
            $ma->addMessage(htmlspecialchars((string)$item->fields['signer_email']) . ' : ' . ($wait ?: 'demande déjà close, ou envoi en échec.'));
         }
      }
   }
}
