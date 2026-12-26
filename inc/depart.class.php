<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

/**
 * Lien avec le plugin Contrôle départ : un PC ne part pas avec le client tant qu'il n'est pas validé.
 *
 * Facultatif. Contrôle départ absent, désactivé ou trop ancien : tout marche comme avant. Actif mais en panne : la
 * signature est refusée et l'erreur est au journal ; désactiver Contrôle départ débloque.
 *
 * RP n'appelle que PluginControledepartPasserelle, et ne lit jamais les tables de l'autre plugin.
 */
class PluginRpDepart {

   /** Version minimale de la classe publique de Contrôle départ. */
   private const MINI = 1;

   /** Le plugin Contrôle départ est-il là, actif et compatible ? */
   static function actif(): bool {
      return Plugin::isPluginActive('controledepart')
         && is_callable(['PluginControledepartPasserelle', 'version'])
         && PluginControledepartPasserelle::version() >= self::MINI;
   }

   private static function panne(\Throwable $e): string {
      \Glpi\Error\ErrorHandler::logCaughtException($e);
      return __('Contrôle départ ne répond pas, prévenir un administrateur.', 'rp');
   }

   /** Message d'une règle non respectée : écrit pour la personne à l'écran. Autre erreur : au journal. */
   private static function message(\Throwable $e): string {
      return is_a($e, 'PluginControledepartRefus') ? $e->getMessage() : self::panne($e);
   }

   // ---- Fenêtres ---------------------------------------------------------------------------------------------------

   /**
    * Carte à poser avant le bouton d'envoi. Vide quand il n'y a rien à montrer.
    *
    * @param string $contexte  `atelier` (rapport d'atelier) ou `rapport` (rapport d'intervention)
    * @param bool   $atelier   le PC est à l'atelier (« Le client repart avec »)
    * @param bool   $signature le client signe dans cette fenêtre ; sinon la carte informe, sans rien fermer
    */
   static function carte(int $tickets_id, string $contexte, bool $atelier, bool $signature = true): string {
      if (!self::actif()) {
         return '';
      }
      try {
         return PluginControledepartPasserelle::carte($tickets_id, $contexte, [
            'codes'     => array_column(PluginRpMateriel::forForm($tickets_id)['rows'], 'serial'),
            'atelier'   => $atelier,
            // Rapport signé avec des bons : la fenêtre de Gestion les annonce.
            'bons'      => $GLOBALS['PLUGIN_CONTROLEDEPART_BONS'] ?? [],
            'signature' => $signature || !empty($GLOBALS['PLUGIN_CONTROLEDEPART_BONS']),
         ]);
      } catch (\Throwable $e) {
         return self::carteEnPanne(self::message($e));
      }
   }

   static function carteOnglet(int $tickets_id): string {
      if (!self::actif()) {
         return '';
      }
      try {
         return PluginControledepartPasserelle::carteOnglet($tickets_id);
      } catch (\Throwable $e) {
         return self::carteEnPanne(self::message($e));
      }
   }

   private static function carteEnPanne(string $message): string {
      return '<div class="form-card"><div class="form-label">' . __s('Contrôle départ', 'rp') . '</div><div class="form-content" role="alert">'
         . '<i class="ti ti-alert-circle" aria-hidden="true"></i> ' . htmlescape($message) . '</div></div>';
   }

   /**
    * État d'un ticket, pour les étapes proposées et la page mobile. Null sans Contrôle départ.
    *
    * `rapports` : ce que ses réglages font contrôler. « intervention » à faux : ce rapport se signe sans attendre, seuls les
    * bons signés avec lui attendent.
    *
    * @return array{autorise:bool,avertissement:bool,message:string,a_faire:bool,actifs:int,partis:int,constructeur?:bool,rapports?:array{atelier:bool,intervention:bool}}|null
    */
   static function etat(int $tickets_id): ?array {
      if (!self::actif()) {
         return null;
      }
      try {
         return PluginControledepartPasserelle::etat($tickets_id);
      } catch (\Throwable $e) {
         return ['autorise' => false, 'avertissement' => false, 'message' => self::message($e), 'a_faire' => false, 'actifs' => 0, 'partis' => 0];
      }
   }

   // ---- Rapport d'atelier --------------------------------------------------------------------------------------------

   /**
    * Lignes d'un envoi, avec les numéros corrigés depuis sur la fiche du PC : fenêtre restée ouverte, ou demande de
    * signature faite avant la correction. Un numéro que la personne vient de taper n'est jamais changé.
    */
   static function numerosAJour(int $tickets_id, ?array $rows): ?array {
      if (!$rows || !self::actif() || !is_callable(['PluginControledepartPasserelle', 'numeros'])) {
         return $rows;
      }
      try {
         $numbers = PluginControledepartPasserelle::numeros($tickets_id);
      } catch (\Throwable $e) {
         self::panne($e);
         return $rows;
      }
      foreach ($numbers === [] ? [] : $rows as $i => $row) {
         $key = PluginRpMateriel::key($row['serial']);
         if ($key !== '' && $key === PluginRpMateriel::key($row['avant'] ?? '') && isset($numbers[$key])) {
            $rows[$i]['serial'] = $numbers[$key];
         }
      }
      return $rows;
   }

   /** Matériels lus dans le ticket : un numéro corrigé depuis sur la fiche du PC est proposé corrigé, une seule fois. */
   static function numerosDetectes(int $tickets_id, array $rows): array {
      if (!$rows || !self::actif() || !is_callable(['PluginControledepartPasserelle', 'numeros'])) {
         return $rows;
      }
      try {
         $numbers = PluginControledepartPasserelle::numeros($tickets_id);
      } catch (\Throwable $e) {
         self::panne($e);
         return $rows;
      }
      if ($numbers === []) {
         return $rows;
      }
      $keys = array_map(static fn(array $row): string => PluginRpMateriel::key($row['serial']), $rows);
      foreach ($rows as $i => $row) {
         $new = $numbers[$keys[$i]] ?? null;
         if ($new === null) {
            continue;
         }
         if (in_array(PluginRpMateriel::key($new), $keys, true)) {
            unset($rows[$i]);
            continue;
         }
         $rows[$i]['serial'] = $new;
         if ($row['source'] !== PluginRpMateriel::SOURCE_INVENTAIRE) {
            // Le matériel du parc porte l'ancien numéro : ce n'est plus lui.
            $rows[$i]['itemtype'] = '';
            $rows[$i]['items_id'] = 0;
         }
      }
      return array_values($rows);
   }

   /**
    * Enregistre le contrôle de chaque PC et demande la validation, avant de produire le PDF.
    *
    * @return string message de refus, ou chaîne vide
    */
   static function enregistrerControle(int $tickets_id, array $materiels, array $post): string {
      if (!self::actif()) {
         return '';
      }
      try {
         PluginControledepartPasserelle::enregistrerDepuisRapport($tickets_id, $materiels, $post);
         return '';
      } catch (\Throwable $e) {
         return self::message($e);
      }
   }

   /** Résultat des contrôles, pour le PDF. @return array<int,array{titre:string,resultat:string,points:array}> */
   static function pourRapport(int $tickets_id): array {
      if (!self::actif()) {
         return [];
      }
      try {
         return PluginControledepartPasserelle::pourRapport($tickets_id);
      } catch (\Throwable $e) {
         self::panne($e);
         return [];
      }
   }

   // ---- Signature du client ------------------------------------------------------------------------------------------

   /**
    * Ce rapport vaut-il remise du PC ? Seulement le rapport d'intervention signé par le client. La fiche de prise en
    * charge se signe au dépôt, la hotline ne touche aucun PC, et un rapport sans signature n'est qu'un document. À
    * distance, le client signe toujours, même quand la signature sur place est désactivée dans les réglages.
    */
   static function vautRemise(array $post, $config): bool {
      return (string)($post['Form'] ?? '') === 'FormRapport'
         && ((int)($config->fields['sign_rp_tech'] ?? 0) === 1 || isset($GLOBALS['PLUGIN_ESIGN_CONTEXT']))
         && !self::signatureVide((string)($post['url'] ?? ''));
   }

   /** Le bouton envoie toujours une image, même quand personne n'a signé : une seule couleur partout. */
   static function signatureVide(string $url): bool {
      $data = base64_decode((string)preg_replace('#^data:image/[a-z+.-]+;base64,#i', '', trim($url)), true);
      if ($data === false || $data === '') {
         return true;
      }
      $image = @imagecreatefromstring($data);
      if ($image === false) {
         // Image illisible ici : dans le doute, elle compte comme une signature.
         return false;
      }
      $width  = imagesx($image);
      $height = imagesy($image);
      $first  = imagecolorsforindex($image, imagecolorat($image, 0, 0));
      for ($y = 0; $y < $height; $y++) {
         for ($x = 0; $x < $width; $x++) {
            $color = imagecolorat($image, $x, $y);
            if ($color !== ($last ?? null)) {
               $last  = $color;
               $value = imagecolorsforindex($image, $color);
               // Deux points transparents se valent, quelle que soit leur couleur.
               if ($value !== $first && !($value['alpha'] === 127 && $first['alpha'] === 127)) {
                  return false;
               }
            }
         }
      }
      return true;
   }

   /**
    * Contrôle d'un envoi du rapport, avant tout enregistrement : arrête la page si un PC n'est pas validé.
    *
    * Une signature déjà recueillie n'est jamais refusée, elle serait perdue : prise hors ligne puis renvoyée, donnée à
    * distance, ou sur la tablette. Le départ est alors enregistré comme « non contrôlé », avec une alerte. Une demande de
    * signature à distance n'a encore rien recueilli : elle est contrôlée, même renvoyée par la file d'attente.
    */
   static function controlerEnvoi(int $tickets_id, array $post, $config): void {
      if (!self::actif() || !empty($GLOBALS['PLUGIN_RP_PDF_EMBEDDED']) || isset($GLOBALS['PLUGIN_ESIGN_CONTEXT']) || !empty($GLOBALS['PLUGIN_ESIGN_PREVIEW_REPORT'])) {
         return;
      }
      $remote = PluginRpProof::remoteAsked() && (string)($post['Form'] ?? '') === 'FormRapport';
      if (!$remote && (!empty($post['sign_replayed']) || !self::vautRemise($post, $config) || self::signeeSurTablette($tickets_id))) {
         return;
      }
      $decision = self::avantSignature($tickets_id, !empty($post['cd_atelier']));
      if (!$decision['autorise']) {
         self::refuser($decision['message']);
      }
      if ($remote && $decision['avertissement']) {
         Session::addMessageAfterRedirect(htmlescape($decision['message']), false, WARNING);
      }
   }

   /** Le client vient-il de signer ce rapport sur la tablette, à la demande de cette session ? */
   private static function signeeSurTablette(int $tickets_id): bool {
      return Plugin::isPluginActive('gestion')
         && is_callable(['PluginGestionDepart', 'signeeSurTablette'])
         && PluginGestionDepart::signeeSurTablette($tickets_id, [], true);
   }

   /**
    * À appeler avant d'enregistrer une signature, ou de créer une demande de signature à distance.
    *
    * @return array{autorise:bool,avertissement:bool,message:string}
    */
   static function avantSignature(int $tickets_id, bool $atelier): array {
      if (!self::actif()) {
         return ['autorise' => true, 'avertissement' => false, 'message' => ''];
      }
      try {
         return PluginControledepartPasserelle::avantSignature(
            ['tickets_id' => $tickets_id, 'atelier' => $atelier],
            sprintf(__('Signature du rapport d\'intervention, ticket %d', 'rp'), $tickets_id)
         );
      } catch (\Throwable $e) {
         return ['autorise' => false, 'avertissement' => false, 'message' => self::message($e)];
      }
   }

   /**
    * Ce qui empêche de remettre les PC d'un ticket, sans rien enregistrer. Vide : rien.
    *
    * @param ?bool $demande demande de signature lue plus tard : venait-elle d'un compte de l'atelier ? null : la personne connectée
    */
   static function blocage(int $tickets_id, bool $atelier, ?bool $demande = null): string {
      if (!self::actif()) {
         return '';
      }
      try {
         $decision = PluginControledepartPasserelle::peutPartir(['tickets_id' => $tickets_id, 'atelier' => $atelier, 'par_atelier' => $demande]);
         return $decision['autorise'] ? '' : $decision['message'];
      } catch (\Throwable $e) {
         return self::message($e);
      }
   }

   /** Demande de signature : le serveur y note si elle vient d'un compte de l'atelier, quoi que dise le navigateur. */
   static function marquer(array $demande): array {
      unset($demande['cd_par_atelier']);
      return self::actif() && is_callable(['PluginControledepartPasserelle', 'compteAtelier']) && PluginControledepartPasserelle::compteAtelier()
         ? $demande + ['cd_par_atelier' => 1] : $demande;
   }

   /** Demande de signature à distance dont un PC n'est pas encore validé : la page du client attend. */
   static function demandeBloquee(array $request): bool {
      $payload = (array)json_decode((string)($request['payload'] ?? ''), true);
      return ($payload['Form'] ?? '') === 'FormRapport' 
         && self::blocage((int)$request['tickets_id'], !empty($payload['cd_atelier']), !empty($payload['cd_par_atelier'])) !== '';
   }

   /**
    * Le rapport signé est enregistré : les PC sont partis. Ne lève jamais d'erreur, la signature existe déjà.
    *
    * Rapport et bon signés dans la même page : c'est Gestion qui enregistre le départ, avec le numéro du bon.
    */
   static function enregistrerSortie(int $tickets_id, array $post): void {
      if (!self::actif() || !empty($GLOBALS['PLUGIN_CONTROLEDEPART_PORTE_PAR_GESTION'])) {
         return;
      }
      try {
         $gestion = Plugin::isPluginActive('gestion');
         $remote  = isset($GLOBALS['PLUGIN_ESIGN_CONTEXT']);
         $replay  = !$remote && !empty($post['sign_replayed']);
         $signer  = trim((string)($post['name'] ?? ''));
         $result  = PluginControledepartPasserelle::enregistrerSortie([
            'tickets_id' => $tickets_id,
            'atelier'    => !empty($post['cd_atelier']),
            // Le PC d'un bon pas encore signé part avec ce bon, pas avec le rapport.
            'autres'     => $gestion && is_callable(['PluginGestionDepart', 'autres'])
               ? static fn(): array => PluginGestionDepart::autres([$tickets_id]) : [],
         ], [
            'source'       => 'rp',
            'mode'         => $remote ? 'distance' : ($replay ? 'hors_ligne' : 'signature'),
            'instant'      => (int)strtotime((string)($post['sign_captured_at'] ?? '')),
            'evenement_id' => (string)($post['sign_uid'] ?? ''),
            'detail'       => ($remote
                  ? __("Rapport d'intervention signé à distance", 'rp')
                  : ($replay ? __("Rapport d'intervention signé hors ligne, reçu plus tard", 'rp') : __("Rapport d'intervention signé", 'rp')))
               . ($signer !== '' ? sprintf(__(', par %s', 'rp'), $signer) : ''),
         ]);
         if ($gestion && is_callable(['PluginGestionRemoteSign', 'useRequest'])) {
            PluginGestionRemoteSign::useRequest($tickets_id);
         }
         if ($result['non_autorises'] !== []) {
            Session::addMessageAfterRedirect(htmlescape(__('Contrôle départ : ce PC est parti sans être validé. Les responsables sont prévenus.', 'rp')), false, WARNING);
         } elseif (!empty($result['plus_tard'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Contrôle départ est occupé : le départ du PC sera enregistré dans quelques minutes. Rien à refaire.', 'rp')), false, INFO);
         }
      } catch (\Throwable $e) {
         self::panne($e);
         Session::addMessageAfterRedirect(htmlescape(__('Départ non enregistré dans Contrôle départ. Prévenir un responsable : il le notera sur la fiche du PC.', 'rp')), false, WARNING);
      }
   }

   /**
    * Refuse un envoi. Rien n'a été enregistré.
    *
    * La file d'attente du navigateur rejoue tout ce qui n'est pas un 401 ou un 403 : le refus est donc un 403, avec le
    * message. Un envoi ordinaire du navigateur revient au ticket avec le message.
    */
   static function refuser(string $message): never {
      $fetch = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== ''
         || trim((string)($_POST['sign_uid'] ?? '')) !== ''
         || !in_array($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate', ['navigate', ''], true);
      if ($fetch) {
         http_response_code(403);
         header('Content-Type: application/json; charset=UTF-8');
         echo json_encode(['ok' => false, 'error' => 'controle_depart', 'message' => $message], JSON_UNESCAPED_UNICODE);
         exit;
      }
      Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
      Html::back();
      exit;
   }

   // ---- Livraison ------------------------------------------------------------------------------------------------------

   /**
    * « Il part en livraison » : la tâche est créée tout de suite, ou dès que tous les PC du ticket sont validés.
    *
    * @param int $users_id technicien du rapport ; il reste l'auteur de la tâche, même créée par la validation
    */
   static function demanderLivraison(int $tickets_id, int $users_id): void {
      $state = self::etat($tickets_id);
      // Envoyé chez le constructeur, un PC n'est pas à livrer au client : la tâche attend son retour.
      if ($state === null || ($state['autorise'] && empty($state['constructeur']))) {
         PluginRpPreparation::saveForTicket($tickets_id, ['livraison' => PluginRpPreparation::LIVRAISON_FAITE, 'livraison_users_id' => $users_id]);
         if (!PluginRpTicketActions::creerLivraison($tickets_id, $users_id) && ($state['actifs'] ?? 0) > 0 && PluginRpTicketActions::livraisonFaite($tickets_id)) {
            Session::addMessageAfterRedirect(__s('Aucune tâche créée : ce ticket a déjà eu sa livraison. Pour un autre PC, ajouter une tâche au groupe de livraison.', 'rp'), true, WARNING);
         }
         return;
      }
      PluginRpPreparation::saveForTicket($tickets_id, ['livraison' => PluginRpPreparation::LIVRAISON_ATTENDUE, 'livraison_users_id' => $users_id]);
      if (PluginRpTicketActions::groupeLivraison() > 0) {
         Session::addMessageAfterRedirect($state['autorise']
            ? __s('Livraison notée. Un PC est noté chez le constructeur : refaire son contrôle, la tâche sera créée ensuite.', 'rp')
            : __s('Livraison notée : la tâche sera créée dès que tous les PC du ticket seront validés.', 'rp'), true, INFO);
      }
   }

   /**
    * « Le client repart avec », alors qu'une livraison attendait la validation des PC : elle n'aura pas lieu.
    *
    * @return bool vrai si une livraison attendait
    */
   static function annulerLivraison(int $tickets_id): bool {
      return (int)(PluginRpPreparation::getForTicket($tickets_id)['livraison'] ?? 0) === PluginRpPreparation::LIVRAISON_ATTENDUE
         && PluginRpPreparation::saveForTicket($tickets_id, ['livraison' => PluginRpPreparation::LIVRAISON_AUCUNE]);
   }

   /** Contrôle départ signale qu'un PC de ce ticket a changé d'état, ou de numéro. */
   static function ticketChange($data): void {
      $tickets_id = (int)(is_array($data) ? ($data['tickets_id'] ?? 0) : 0);
      foreach ((array)($data['numeros'] ?? []) as $old => $new) {
         PluginRpMateriel::renommer($tickets_id, (string)$old, (string)$new);
      }
      $prep       = PluginRpPreparation::getForTicket($tickets_id);
      if ($prep === null || (int)($prep['livraison'] ?? 0) !== PluginRpPreparation::LIVRAISON_ATTENDUE) {
         return;
      }
      $garde = (int)($data['vers'] ?? 0);
      if ($garde > 0) {
         // Ticket fusionné : ses PC sont sur le ticket gardé, la livraison qui les attend aussi. Rien n'est créé ici.
         PluginRpPreparation::saveForTicket($tickets_id, ['livraison' => PluginRpPreparation::LIVRAISON_AUCUNE]);
         PluginRpPreparation::saveForTicket($garde, ['livraison' => PluginRpPreparation::LIVRAISON_ATTENDUE, 'livraison_users_id' => (int)$prep['livraison_users_id']]);
         self::ticketChange(['tickets_id' => $garde]);
         return;
      }
      $state = self::etat($tickets_id);
      if ($state === null || !$state['autorise'] || !empty($state['constructeur'])) {
         return;
      }
      if ($state['actifs'] === 0 && $state['partis'] > 0) {
         // Le client est reparti avec : plus rien à livrer.
         PluginRpPreparation::saveForTicket($tickets_id, ['livraison' => PluginRpPreparation::LIVRAISON_AUCUNE]);
         return;
      }
      PluginRpPreparation::saveForTicket($tickets_id, ['livraison' => PluginRpPreparation::LIVRAISON_FAITE]);
      self::livrer($tickets_id, (int)$prep['livraison_users_id']);
   }

   /** Livraison créée par une validation, un réglage ou un arrêt du plugin : une seule phrase, avec tous les tickets. */
   private static function livrer(int $tickets_id, int $users_id): void {
      static $tickets = [], $text = '';

      // Une livraison attendue concerne un PC pas encore parti : l'ancienne tâche, déjà faite, n'est pas la sienne.
      if (!PluginRpTicketActions::creerLivraison($tickets_id, $users_id, false, true)) {
         return;
      }
      $tickets[] = $tickets_id;
      if ($text !== '' && isset($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO])) {
         $_SESSION['MESSAGE_AFTER_REDIRECT'][INFO] = array_values(array_diff($_SESSION['MESSAGE_AFTER_REDIRECT'][INFO], [$text]));
      }
      $more = count($tickets) - 10;
      $list = implode(', ', array_slice($tickets, 0, 10));
      $text = htmlescape(sprintf(_n('Livraison créée pour le ticket %s.', 'Livraisons créées pour les tickets %s.', count($tickets), 'rp'),
         $more > 0 ? sprintf(_n('%1$s et %2$d autre', '%1$s et %2$d autres', $more, 'rp'), $list, $more) : $list));
      Session::addMessageAfterRedirect($text, true, INFO);
   }

   /** Livraisons qui attendent la validation des PC ; `ouvert` : le ticket n'est ni résolu, ni clos, ni à la corbeille. */
   private static function livraisonsAttendues(): array {
      global $DB;
      if (!$DB->fieldExists('glpi_plugin_rp_preparations', 'livraison')) {
         return [];
      }
      $rows = iterator_to_array($DB->request([
         'SELECT' => ['id_ticket', 'livraison_users_id'],
         'FROM'   => 'glpi_plugin_rp_preparations',
         'WHERE'  => ['livraison' => PluginRpPreparation::LIVRAISON_ATTENDUE],
      ]), false);
      foreach ($rows as $i => $row) {
         $rows[$i]['ouvert'] = countElementsInTable('glpi_tickets', ['id' => $row['id_ticket'], 'is_deleted' => 0, 'NOT' => ['status' => array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray())]]) > 0;
      }
      return $rows;
   }

   /** RP remis en service : une validation faite pendant son arrêt ne lui a pas été signalée. */
   static function reprendreLivraisons(): void {
      foreach (self::actif() ? self::livraisonsAttendues() : [] as $row) {
         try {
            if ($row['ouvert']) {
               self::ticketChange(['tickets_id' => (int)$row['id_ticket']]);
            }
         } catch (\Throwable $e) {
            \Glpi\Error\ErrorHandler::logCaughtException($e);
         }
      }
   }

   /** Contrôle départ vient d'être désactivé ou retiré : les livraisons qui attendaient une validation partent. */
   static function pluginRetire($name): void {
      if ($name !== 'controledepart') {
         return;
      }
      foreach (self::livraisonsAttendues() as $row) {
         try {
            if ($row['ouvert']) {
               self::livrer((int)$row['id_ticket'], (int)$row['livraison_users_id']);
            }
            PluginRpPreparation::saveForTicket((int)$row['id_ticket'], ['livraison' => PluginRpPreparation::LIVRAISON_FAITE]);
         } catch (\Throwable $e) {
            // Un ticket en erreur ne retient pas les autres.
            \Glpi\Error\ErrorHandler::logCaughtException($e);
         }
      }
   }
}
