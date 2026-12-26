<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access directly to this file");
}

/**
 * Matériels d'un ticket : un numéro de série par ligne, chacun avec SA marque et SON modèle.
 *
 * Un ticket ne portait qu'un numéro de série, alors qu'un client dépose souvent plusieurs PC à la fois. Cette table
 * (`glpi_plugin_rp_materiels`) garde la liste que le technicien a confirmée ; `glpi_plugin_rp_preparations.serial`
 * continue de porter le premier numéro, pour tout ce qui le lisait déjà.
 *
 * RP propose (PluginRpTicketInfo::detectAll), le technicien confirme : un ticket peut citer le numéro d'un écran ou
 * d'une pièce remplacée. Une liste confirmée n'est donc jamais complétée toute seule.
 *
 * Pas un CommonDBTM, volontairement : l'API de GLPI ouvrirait alors la table en lecture et en écriture, sans regarder
 * l'entité du ticket. Tout passe par les méthodes ci-dessous, appelées après le contrôle du ticket.
 */
class PluginRpMateriel {

   /** Nombre de lignes au plus par ticket : au-delà, l'écran le dit, jamais de coupe en silence. */
   public const MAX_ROWS = 100;

   /** Longueurs des colonnes ; les champs du formulaire portent les mêmes. */
   public const LENGTHS = ['serial' => 255, 'marque' => 255, 'modele' => 255, 'type' => 255];

   /*
    * Origine d'un numéro. Elle suit le numéro partout : un numéro d'inventaire proposé faute de mieux ne doit jamais
    * passer pour un numéro de série auprès d'un autre plugin.
    */
   public const SOURCE_SAISIE     = 'saisie';
   public const SOURCE_FICHE      = 'prise_en_charge';
   public const SOURCE_ASSOCIE    = 'associe';
   public const SOURCE_INVENTAIRE = 'inventaire';
   public const SOURCE_FORMULAIRE = 'formulaire';
   public const SOURCE_TEXTE      = 'texte';
   public const SOURCE_API        = 'api';
   public const SOURCE_REPRISE    = 'reprise';

   /**
    * Une ligne complète, avec toutes ses clés.
    */
   static function row(array $values = []): array {
      return array_merge([
         'serial'   => '',
         'marque'   => '',
         'modele'   => '',
         'type'     => '',
         'itemtype' => '',
         'items_id' => 0,
         'source'   => self::SOURCE_SAISIE,
      ], $values);
   }

   /**
    * Un numéro tel qu'on le range : sans espace autour ni caractère invisible (les douchettes en ajoutent).
    */
   static function clean($value, string $field = 'serial'): string {
      if (!is_scalar($value)) {
         return '';
      }
      $value = preg_replace(['/\p{Cf}+/u', '/\p{Cc}+/u'], ['', ' '], (string)$value) ?? '';
      $value = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $value) ?? '');
      return mb_substr($value, 0, self::LENGTHS[$field] ?? 255);
   }

   /**
    * Clé de comparaison : deux écritures du même numéro donnent la même clé (majuscules, sans espace).
    */
   static function key($serial): string {
      return mb_strtoupper(preg_replace('/[\s\p{Z}\p{C}]+/u', '', (string)$serial) ?? '', 'UTF-8');
   }

   /**
    * La table existe-t-elle ? Non entre la copie des fichiers et le clic sur « Mettre à jour » : le plugin continue
    * alors avec un seul numéro, comme avant.
    */
   private static function ready(): bool {
      global $DB;
      static $ready = null;
      return $ready ??= $DB->tableExists('glpi_plugin_rp_materiels');
   }

   /**
    * Matériels enregistrés d'un ticket, dans l'ordre. Repli sur l'unique numéro du rapport d'atelier.
    */
   static function getForTicket(int $ticket_id): array {
      global $DB;

      if ($ticket_id <= 0) {
         return [];
      }
      $rows = [];
      if (self::ready()) {
         foreach ($DB->request([
            'FROM'  => 'glpi_plugin_rp_materiels',
            'WHERE' => ['tickets_id' => $ticket_id],
            'ORDER' => ['rang ASC', 'id ASC'],
         ]) as $data) {
            $rows[] = self::row([
               'id'       => (int)$data['id'],
               'serial'   => (string)$data['serial'],
               'marque'   => (string)$data['marque'],
               'modele'   => (string)$data['modele'],
               'type'     => (string)$data['type'],
               'itemtype' => (string)$data['itemtype'],
               'items_id' => (int)$data['items_id'],
               'source'   => (string)$data['source'],
            ]);
         }
      }
      if ($rows === [] && class_exists('PluginRpPreparation')) {
         $prep = PluginRpPreparation::getForTicket($ticket_id) ?? [];
         $rows = self::splitLegacy((string)($prep['serial'] ?? ''), (string)($prep['marque'] ?? ''), self::SOURCE_REPRISE);
      }
      return $rows;
   }

   /**
    * Tickets dont un rapport porte ce numéro. Lu par le plugin Contrôle départ.
    *
    * @return int[]
    */
   static function ticketsDuNumero(string $serial): array {
      global $DB;

      $serial = self::key($serial);
      if ($serial === '' || !self::ready()) {
         return [];
      }
      // Tapé avec une espace dans le rapport, ou sans : le même numéro.
      $rows = $DB->request([
         'SELECT'   => 'tickets_id',
         'DISTINCT' => true,
         'FROM'     => 'glpi_plugin_rp_materiels',
         'WHERE'    => [new \Glpi\DBAL\QueryExpression("REPLACE(`serial`, ' ', '') = " . $DB->quote($serial))],
         'ORDER'    => 'tickets_id DESC',
         'LIMIT'    => 50,
      ]);
      return array_map('intval', array_column(iterator_to_array($rows, false), 'tickets_id'));
   }

   /**
    * Un seul champ servait à tous les PC d'un ticket : « 5CG0000EX1 / 5CG0000EX2 ». Une ligne par numéro.
    *
    * Découpé seulement quand le champ ne contient QUE des numéros : un commentaire écrit à côté ne doit pas se perdre.
    */
   static function splitLegacy(string $serial, string $marque, string $source = self::SOURCE_SAISIE): array {
      $serial = self::clean($serial);
      $marque = self::clean($marque, 'marque');
      if ($serial === '' && $marque === '') {
         return [];
      }
      $parts = PluginRpTicketInfo::serialsFromAnswer($serial);
      $rest  = str_replace($parts, ' ', $serial);
      if (count($parts) < 2 || preg_match('/[\p{L}\p{N}]/u', preg_replace('/\bet\b/iu', ' ', $rest) ?? $rest)) {
         return [self::row(['serial' => $serial, 'marque' => $marque, 'source' => $source])];
      }
      // Une marque par numéro, dans le même ordre, ou la même pour tous.
      $brands = preg_split('~\s*[/,;]\s*~u', $marque) ?: [];
      $rows   = [];
      foreach ($parts as $i => $part) {
         $rows[] = self::row([
            'serial' => $part,
            'marque' => count($brands) === count($parts) ? $brands[$i] : $marque,
            'source' => $source,
         ]);
      }
      return $rows;
   }

   /**
    * Lignes d'un envoi, sans doublon ni ligne vide.
    *
    * Accepte `<préfixe>_materiels[n][serial|marque|modele]` et les champs d'avant (`prep_serial`, `prep_marque`,
    * `rp_serial`, `rp_marque`) : une signature prise hors ligne avant la mise à jour, ou un formulaire gardé ouvert,
    * les envoie encore.
    *
    * @return array|null null quand l'envoi ne parle pas du matériel (API, régénération) : rien ne doit alors changer
    */
   static function fromPost(array $post, string $prefix): ?array {
      if (array_key_exists($prefix . '_materiels', $post)) {
         $raw = is_array($post[$prefix . '_materiels']) ? $post[$prefix . '_materiels'] : [];
      } elseif (array_key_exists($prefix . '_serial', $post) || array_key_exists($prefix . '_marque', $post)) {
         $raw = self::splitLegacy(
            is_scalar($post[$prefix . '_serial'] ?? '') ? (string)($post[$prefix . '_serial'] ?? '') : '',
            is_scalar($post[$prefix . '_marque'] ?? '') ? (string)($post[$prefix . '_marque'] ?? '') : ''
         );
      } else {
         return null;
      }
      return self::cleanList($raw);
   }

   /**
    * Nettoie une liste : lignes vides retirées, même numéro réuni en une seule ligne.
    *
    * `avant` est le numéro que la ligne affichait à l'ouverture : il dit qu'un numéro a été CORRIGÉ, et non ajouté.
    */
   static function cleanList(array $raw): array {
      $rows = [];
      $seen = [];
      foreach ($raw as $line) {
         if (!is_array($line)) {
            $line = ['serial' => $line];
         }
         $row = self::row([
            'serial' => self::clean($line['serial'] ?? ''),
            'marque' => self::clean($line['marque'] ?? '', 'marque'),
            'modele' => self::clean($line['modele'] ?? '', 'modele'),
            'type'   => self::clean($line['type'] ?? '', 'type'),
            'avant'  => self::clean($line['avant'] ?? ''),
         ]);
         if ($row['serial'] === '' && $row['marque'] === '' && $row['modele'] === '') {
            continue;
         }
         $key = self::key($row['serial']);
         if ($key !== '' && isset($seen[$key])) {
            foreach (['marque', 'modele', 'type'] as $field) {
               if ($rows[$seen[$key]][$field] === '') {
                  $rows[$seen[$key]][$field] = $row[$field];
               }
            }
            continue;
         }
         if ($key !== '') {
            $seen[$key] = count($rows);
         }
         $rows[] = $row;
      }
      return $rows;
   }

   /**
    * Lignes demandées par l'API (`materiels`), contrôlées avant tout.
    *
    * @param mixed $input liste de numéros, ou d'objets {numero_serie, marque, modele, type}
    * @return array{0:array,1:string} [lignes, message d'erreur ou chaîne vide]
    */
   static function fromApi($input): array {
      if (!is_array($input) || ($input !== [] && !array_is_list($input))) {
         return [[], '« materiels » doit être une liste.'];
      }
      if ($input === []) {
         return [[], '« materiels » : au moins un numéro de série est attendu. Ne pas envoyer le champ pour garder la liste du ticket.'];
      }
      if (count($input) > self::MAX_ROWS) {
         return [[], '« materiels » : ' . self::MAX_ROWS . ' lignes au plus.'];
      }
      $lines = [];
      foreach ($input as $i => $line) {
         $where = '« materiels », ligne ' . ($i + 1) . ' : ';
         if (is_string($line) || is_int($line)) {
            $line = ['numero_serie' => $line];
         }
         if (!is_array($line)) {
            return [[], $where . 'un numéro de série ou un objet est attendu.'];
         }
         $clean = ['serial' => $line['numero_serie'] ?? $line['serial'] ?? '', 'marque' => $line['marque'] ?? '',
                   'modele' => $line['modele'] ?? '', 'type' => $line['type'] ?? ''];
         foreach ($clean as $field => $value) {
            if ($value !== null && !is_scalar($value)) {
               return [[], $where . 'valeur illisible.'];
            }
            if (mb_strlen(trim((string)$value)) > self::LENGTHS[$field]) {
               return [[], $where . 'texte trop long (' . self::LENGTHS[$field] . ' caractères au plus).'];
            }
         }
         if (self::clean($clean['serial']) === '') {
            return [[], $where . 'numéro de série manquant.'];
         }
         $lines[] = $clean;
      }
      return [self::cleanList($lines), ''];
   }

   /**
    * Complète chaque ligne avec ce que GLPI sait de ce numéro : matériel lié, type, origine.
    *
    * L'origine n'est jamais lue dans l'envoi : elle est retrouvée ici, à partir du numéro.
    */
   private static function describe(int $ticket_id, array $rows, string $source): array {
      $known = [];
      // Le repli sur le rapport d'atelier (sans `id`) ne dit rien de l'origine : ce rapport vient peut-être d'être écrit.
      $saved = array_filter(self::getForTicket($ticket_id), static fn(array $row): bool => isset($row['id']));
      foreach (array_merge($saved, PluginRpTicketInfo::detectAll($ticket_id)) as $row) {
         $key = self::key($row['serial']);
         if ($key === '') {
            continue;
         }
         $known[$key] ??= $row;
         if ($known[$key]['itemtype'] === '' && $row['itemtype'] !== '') {
            $known[$key]['itemtype'] = $row['itemtype'];
            $known[$key]['items_id'] = $row['items_id'];
         }
         if ($known[$key]['type'] === '') {
            $known[$key]['type'] = $row['type'];
         }
         if ($known[$key]['source'] === self::SOURCE_REPRISE) {
            $known[$key]['source'] = $row['source'];
         }
      }
      foreach ($rows as &$row) {
         $match = $known[self::key($row['serial'])] ?? null;
         $row['source'] = $match['source'] ?? $source;
         if ($match === null) {
            // Numéro d'inventaire remplacé par le numéro lu sur l'étiquette : c'est toujours le même PC du parc.
            $before = $known[self::key($row['avant'] ?? '')] ?? null;
            if ($before !== null && $before['source'] === self::SOURCE_INVENTAIRE) {
               $match = $before;
            }
         }
         if ($match !== null) {
            $row['itemtype'] = $match['itemtype'];
            $row['items_id'] = $match['items_id'];
            if ($row['type'] === '') {
               $row['type'] = $match['type'];
            }
         }
      }
      unset($row);
      return $rows;
   }

   /**
    * Enregistre la liste confirmée par le technicien : elle remplace la précédente, d'un seul bloc.
    */
   static function saveForTicket(int $ticket_id, array $rows, string $source = self::SOURCE_SAISIE): bool {
      global $DB;

      if ($ticket_id <= 0 || !self::ready()) {
         return false;
      }
      $rows = self::describe($ticket_id, $rows, $source);
      $now  = date('Y-m-d H:i:s');

      // Une liste à moitié écrite serait pire que l'ancienne : tout passe, ou rien.
      $DB->beginTransaction();
      try {
         $DB->delete('glpi_plugin_rp_materiels', ['tickets_id' => $ticket_id]);
         foreach (array_values($rows) as $rang => $row) {
            $DB->insert('glpi_plugin_rp_materiels', [
               'tickets_id'    => $ticket_id,
               'rang'          => $rang,
               'serial'        => $row['serial'],
               'marque'        => $row['marque'],
               'modele'        => $row['modele'],
               'type'          => $row['type'],
               'itemtype'      => $row['itemtype'],
               'items_id'      => (int)$row['items_id'],
               'source'        => $row['source'],
               'date_creation' => $now,
               'date_mod'      => $now,
            ]);
         }
         $DB->commit();
         return true;
      } catch (Throwable $e) {
         try {
            $DB->rollBack();
         } catch (Throwable $rollback) {
            // La base a déjà tout annulé elle-même. Le rapport, lui, doit continuer : une signature ne se perd pas.
         }
         Toolbox::logInFile('plugin-rp', "Matériels du ticket $ticket_id non enregistrés : " . $e->getMessage() . "\n");
         return false;
      }
   }

   /**
    * Enregistre les matériels d'un rapport qui vient d'être produit.
    *
    * Un rapport d'atelier envoyé par l'écran REMPLACE la liste : le technicien vient de la confirmer. Dans les cas
    * suivants, elle est seulement COMPLÉTÉE, et rien n'en est retiré :
    *  - envoi différé (signature prise hors ligne, ou à distance) : la liste a pu changer depuis ;
    *  - formulaire d'avant la 3.3.11, qui ne connaît qu'un numéro, sur un ticket qui en a déjà plusieurs ;
    *  - rapport d'intervention après un rapport d'atelier : il ne porte parfois que sur deux des trois PC.
    *
    * @param array $post   envoi reçu, qui dit lequel de ces cas s'applique
    * @param array $rows   lignes tirées de cet envoi par fromPost()
    * @param bool  $later  envoi différé
    * @return string message pour le technicien, vide quand tout est enregistré
    */
   static function store(int $ticket_id, array $post, string $prefix, array $rows, bool $later): string {
      $workshop = PluginRpPreparation::getForTicket($ticket_id) !== null;
      $legacy   = !array_key_exists($prefix . '_materiels', $post);
      $source   = !empty($post['rp_materiels_api']) ? self::SOURCE_API : self::SOURCE_SAISIE;
      $current  = self::getForTicket($ticket_id);
      $complete = $later || ($prefix !== 'prep' && $workshop) || ($legacy && count($current) > 1);
      $dropped  = 0;

      if ($legacy && $rows === []) {
         return '';
      }
      if ($complete) {
         $rows = self::merge($current, $rows, $later || $legacy);
         // La liste ne dépasse jamais ce que l'écran sait montrer : une ligne cachée se perdrait à l'envoi suivant.
         $dropped = max(0, count($rows) - self::MAX_ROWS);
         $rows    = array_slice($rows, 0, self::MAX_ROWS);
      }
      if (!self::saveForTicket($ticket_id, $rows, $source)) {
         return __("La liste des matériels n'a pas été enregistrée. Le rapport, lui, est bien créé.", 'rp');
      }
      if ($workshop) {
         self::syncPreparation($ticket_id);
      }
      return $dropped === 0 ? '' : sprintf(
         __('%1$d matériels au plus par ticket : %2$d numéros n\'ont pas été ajoutés à la liste.', 'rp'),
         self::MAX_ROWS,
         $dropped
      );
   }

   /**
    * Ajoute des lignes à une liste, sans rien en retirer.
    *
    * @param bool $only_blanks ne remplir que les cases vides des lignes déjà connues (envoi qui peut dater)
    */
   private static function merge(array $current, array $rows, bool $only_blanks): array {
      $current = array_values($current);
      $keys    = [];
      foreach ($current as $i => $row) {
         if (self::key($row['serial']) !== '') {
            $keys[self::key($row['serial'])] = $i;
         }
      }
      foreach ($rows as $row) {
         $key    = self::key($row['serial']);
         $before = self::key($row['avant'] ?? '');

         if ($key === '') {
            // Matériel sans numéro (écran, imprimante…) : sa marque suffit à dire s'il est déjà dans la liste.
            $label = mb_strtoupper(self::brandLabel($row), 'UTF-8');
            $same  = array_filter($current, static fn(array $known): bool => mb_strtoupper(self::brandLabel($known), 'UTF-8') === $label);
            if ($label !== '' && $same === []) {
               $current[] = $row;
            }
            continue;
         }
         // Numéro corrigé : la ligne change de numéro, elle ne se double pas.
         if ($before !== '' && $before !== $key && isset($keys[$before])) {
            $at = $keys[$before];
            unset($keys[$before]);
            if (isset($keys[$key])) {
               unset($current[$at]);
            } else {
               $current[$at]['serial'] = $row['serial'];
               $current[$at]['avant']  = $row['avant'];
               if ($current[$at]['source'] !== self::SOURCE_INVENTAIRE) {
                  // Le matériel du parc porte un autre numéro : ce n'est plus lui.
                  $current[$at]['itemtype'] = '';
                  $current[$at]['items_id'] = 0;
               }
               $keys[$key] = $at;
            }
         }
         if (!isset($keys[$key])) {
            $current[]  = $row;
            $keys[$key] = array_key_last($current);
            continue;
         }
         $known = &$current[$keys[$key]];
         // « Dell Latitude 5440 » dans la seule case d'avant : la marque et le modèle connus disent déjà la même chose.
         if ($row['modele'] === '' && $known['modele'] !== '' && mb_stripos($row['marque'], $known['modele']) !== false) {
            $row['marque'] = '';
         }
         foreach (['marque', 'modele', 'type'] as $field) {
            if ($row[$field] !== '' && (!$only_blanks || $known[$field] === '')) {
               $known[$field] = $row[$field];
            }
         }
         unset($known);
      }
      return array_values($current);
   }

   /**
    * Numéro corrigé ailleurs (fiche du PC dans Contrôle départ) : la ligne confirmée du ticket suit. Une ligne seulement proposée
    * suit d'elle-même, à la lecture (PluginRpTicketInfo::detectAll) : rien n'est confirmé à la place du technicien.
    */
   static function renommer(int $ticket_id, string $before, string $serial): void {
      $rows = self::getForTicket($ticket_id);
      if (!in_array(self::key($before), array_map(static fn(array $row): string => self::key($row['serial']), $rows), true)) {
         return;
      }
      $rows = self::merge($rows, [self::row(['serial' => self::clean($serial), 'avant' => $before])], true);
      if (self::saveForTicket($ticket_id, $rows) && PluginRpPreparation::getForTicket($ticket_id) !== null) {
         self::syncPreparation($ticket_id);
      }
   }

   /**
    * Le premier matériel reste dans les colonnes d'avant du rapport d'atelier (listes, recherches, autres plugins).
    */
   private static function syncPreparation(int $ticket_id): void {
      $first = self::getForTicket($ticket_id)[0] ?? null;
      if ($first !== null) {
         PluginRpPreparation::saveForTicket($ticket_id, ['serial' => $first['serial'], 'marque' => $first['marque']]);
      }
   }

   /**
    * Matériels imprimés quand personne n'a relu le formulaire (« Rapports à générer », en masse) : la liste confirmée
    * du ticket ou, à défaut, le premier numéro trouvé. Rien n'est enregistré comme confirmé.
    */
   static function unread(int $ticket_id): array {
      return self::getForTicket($ticket_id) ?: array_slice(PluginRpTicketInfo::detectAll($ticket_id), 0, 1);
   }

   /**
    * Lignes proposées à l'ouverture d'un formulaire.
    *
    * @return array{rows:array,detected:bool,others:array,total:int} lignes affichées ; viennent-elles de la
    *         détection ? ; numéros trouvés dans le ticket mais absents de la liste déjà confirmée ; nombre de lignes
    *         trouvées, plus grand que le nombre affiché au-delà de MAX_ROWS
    */
   static function forForm(int $ticket_id): array {
      $saved    = self::getForTicket($ticket_id);
      $detected = PluginRpTicketInfo::detectAll($ticket_id);
      if ($saved === []) {
         return ['rows' => array_slice($detected, 0, self::MAX_ROWS), 'detected' => $detected !== [], 'others' => [],
                 'total' => count($detected)];
      }
      $keys = array_map(static fn(array $row): string => self::key($row['serial']), $saved);
      return [
         'rows'     => array_slice($saved, 0, self::MAX_ROWS),
         'detected' => false,
         'total'    => count($saved),
         'others'   => array_values(array_filter(
            $detected,
            static fn(array $row): bool => $row['serial'] !== '' && !in_array(self::key($row['serial']), $keys, true)
         )),
      ];
   }

   /**
    * Lignes « numéro de série, marque, modèle » des formulaires de rapport.
    *
    * @param string $prefix   `prep` (rapport d'atelier) ou `rp` (rapport d'intervention)
    * @param bool   $required numéro obligatoire (matériel d'atelier), sinon facultatif
    */
   static function showFields(int $ticket_id, string $prefix, bool $required): void {
      $form = self::forForm($ticket_id);
      $rows = $form['rows'] !== [] ? $form['rows'] : [self::row()];
      $e    = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
      $uniq = $prefix . '_mat_' . $ticket_id . '_' . mt_rand(10000, 99999);
      $rev  = defined('PLUGIN_RP_ASSETS_REV') ? PLUGIN_RP_ASSETS_REV : '1';

      echo '<div class="rp-materiels" data-prefix="' . $e($prefix) . '" data-required="' . ($required ? '1' : '0') . '"'
         . ' data-max="' . self::MAX_ROWS . '" data-ticket="' . $ticket_id . '">';
         echo '<div class="rp-materiels-list">';
         foreach (array_values($rows) as $i => $row) {
            self::showRow($prefix, $uniq, (string)$i, $i + 1, $row, $required, count($rows) > 1);
         }
         echo '</div>';
         // Modèle d'une ligne vide, recopié par « Ajouter un PC ».
         echo '<template>';
            self::showRow($prefix, $uniq, '__N__', 0, self::row(), $required);
         echo '</template>';

         echo '<button type="button" class="btn btn-outline-secondary rp-materiel-add">'
            . '<i class="ti ti-plus" aria-hidden="true"></i> ' . __s('Ajouter un PC', 'rp') . '</button>';

         if ($form['others'] !== []) {
            echo ' <span class="rp-materiels-others text-muted" style="font-size:13px;">' . __s('Aussi dans le ticket :', 'rp') . '</span>';
         }
         foreach ($form['others'] as $row) {
            $label = trim($row['serial'] . ' ' . trim($row['marque'] . ' ' . $row['modele']));
            echo ' <button type="button" class="btn btn-outline-secondary rp-materiel-suggest"'
               . ' data-serial="' . $e($row['serial']) . '" data-marque="' . $e($row['marque']) . '" data-modele="' . $e($row['modele']) . '"'
               . ' title="' . __s('Ajouter ce numéro à la liste', 'rp') . '">'
               . '<i class="ti ti-plus" aria-hidden="true"></i> ' . $e($label) . '</button>';
         }

         if ($form['detected']) {
            $count = count(array_filter($rows, static fn(array $row): bool => $row['serial'] !== ''));
            echo '<div class="text-muted" style="font-size:13px;margin-top:6px;">'
               . '<i class="ti ti-wand" aria-hidden="true"></i> '
               . ($count > 1
                  ? sprintf(__s('%d numéros de série trouvés dans le ticket. Retirer ceux d\'un écran ou d\'une pièce remplacée.', 'rp'), $count)
                  : __s('Informations détectées automatiquement depuis le ticket, modifiables.', 'rp'))
               . '</div>';
         }
         echo '<div class="rp-materiels-limit text-muted"' . ($form['total'] > self::MAX_ROWS ? '' : ' hidden') . '>'
            . '<i class="ti ti-alert-triangle" aria-hidden="true"></i> <span>'
            . ($form['total'] > self::MAX_ROWS ? sprintf(__s('%1$d numéros trouvés, %2$d affichés. Faire un second ticket pour les autres PC.', 'rp'), $form['total'], self::MAX_ROWS) : '')
            . '</span></div>';
         echo '<div class="rp-materiels-status visually-hidden" role="status" aria-live="polite"></div>';
      echo '</div>';

      // La fenêtre est chargée à la volée. Le script se relance à chaque ouverture et ne pose ses écouteurs qu'une fois.
      echo '<script src="' . PLUGIN_RP_WEBDIR . '/public/js/materiels_rp.js?r=' . $rev . '"></script>';
   }

   private static function showRow(string $prefix, string $uniq, string $index, int $number, array $row, bool $required, bool $ranked = false): void {
      $e     = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
      $name  = $prefix . '_materiels[' . $index . ']';
      $id    = $uniq . '_' . $index;
      $star  = $required ? ' <span style="color:#d63939">*</span>' : '';
      $rank  = $ranked ? ' ' . $number : '';
      // Une ligne qui porte déjà une marque attend son numéro : le navigateur le dit, au lieu d'un refus du serveur.
      $must  = $required && ($number === 1 || $row['marque'] !== '' || $row['modele'] !== '');

      echo '<div class="rp-materiel">';
         echo '<div class="form-row">';
            echo '<div class="form-col">';
               echo '<label for="' . $e($id) . '_serial">' . __s('Numéro de série', 'rp')
                  . '<span class="rp-materiel-rank">' . $rank . '</span>' . $star . '</label>';
               echo '<input type="text" id="' . $e($id) . '_serial" name="' . $e($name) . '[serial]" class="rp-materiel-serial"'
                  . ' maxlength="' . self::LENGTHS['serial'] . '" autocomplete="off" spellcheck="false"'
                  . ' aria-describedby="' . $e($id) . '_error ' . $e($id) . '_note"'
                  . ' placeholder="' . __s('Numéro de série', 'rp') . '"' . ($must ? ' required' : '')
                  . ' value="' . $e($row['serial']) . '">';
               echo '<input type="hidden" name="' . $e($name) . '[avant]" class="rp-materiel-avant" value="' . $e($row['serial']) . '">';
               echo '<div class="rp-materiel-error" id="' . $e($id) . '_error" role="alert" hidden></div>';
               if ($row['source'] === self::SOURCE_INVENTAIRE && $row['serial'] !== '') {
                  echo '<div class="rp-materiel-note text-muted" id="' . $e($id) . '_note"><i class="ti ti-alert-triangle" aria-hidden="true"></i> '
                     . __s("C'est le numéro d'inventaire. Scanner le numéro de série du PC.", 'rp') . '</div>';
               }
            echo '</div>';
            foreach (['marque' => __s('Marque', 'rp'), 'modele' => __s('Modèle', 'rp')] as $field => $label) {
               echo '<div class="form-col rp-materiel-small">';
                  echo '<label for="' . $e($id) . '_' . $field . '">' . $label . '</label>';
                  echo '<input type="text" id="' . $e($id) . '_' . $field . '" name="' . $e($name) . '[' . $field . ']" class="rp-materiel-' . $field . '"'
                     . ' maxlength="' . self::LENGTHS[$field] . '" placeholder="' . $label . '" value="' . $e($row[$field]) . '">';
               echo '</div>';
            }
            echo '<div class="rp-materiel-tools">';
               echo '<button type="button" class="btn btn-outline-secondary rp-materiel-remove"' . '>'
                  . '<i class="ti ti-x" aria-hidden="true"></i> ' . __s('Retirer', 'rp') . '</button>';
            echo '</div>';
         echo '</div>';
      echo '</div>';
   }

   /**
    * Texte « Marque » d'une ligne du PDF : la marque, suivie du modèle quand il est connu.
    */
   static function brandLabel(array $row): string {
      // Les fiches d'avant la 3.3.11 rangeaient « Dell Latitude 5440 » dans la marque.
      if ($row['modele'] !== '' && mb_stripos($row['marque'], $row['modele']) !== false) {
         return $row['marque'];
      }
      return trim($row['marque'] . ' ' . $row['modele']);
   }
}
