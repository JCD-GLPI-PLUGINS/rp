<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access directly to this file");
}

/**
 * Détection automatique des informations d'un ticket pour préremplir les
 * formulaires du plugin (rapport de préparation, fiche de prise en charge).
 *
 * L'objectif est d'éviter les doubles saisies : le numéro de série, la marque,
 * le modèle et les coordonnées sont très souvent déjà présents quelque part
 * (matériel associé au ticket, réponses d'un formulaire GLPI, texte du ticket,
 * données client déjà enregistrées par le plugin).
 *
 * Ordre de priorité : données déjà saisies dans RP > matériel associé au ticket
 * > réponses de formulaire GLPI > texte libre (titre, description, suivis, tâches).
 */
class PluginRpTicketInfo {

   /** @var array<int,array> cache par ticket */
   private static $cache = [];

   /** @var array<int,array> matériels trouvés, par ticket */
   private static $items_cache = [];

   /** @var array<int,string[]> texte du ticket, un morceau par titre, description, suivi ou tâche */
   private static $text_cache = [];

   /**
    * Libellés qui annoncent un numéro de série.
    *
    * `n[°ºo]` et non `n[°º]` : « No de Serie » s'écrit très souvent avec un O, pas un symbole degré. Le point après
    * l'abréviation est admis (« N. de série », « Num. »). Rien ne doit précéder le libellé : « les notes 2024 »
    * contient « s n », ce n'est pas un numéro de série ; « SNMPv3 » non plus.
    */
   private const SERIAL_LABEL = '(?<![\p{L}\p{N}])(?:s\s*[\/\.]\s*n\.?|s\s*n\.?(?:s(?=\s*:))?(?!\p{L})|serials?(?:\s*(?:numbers?|no|n[°ºo]))?|'
      . 'n[°ºo]?\.?\s*(?:de\s*)?s[ée]ries?|num[ée]ros?\s*(?:de\s*)?s[ée]ries?|'
      . 'num\.?\s*(?:de\s*)?s[ée]ries?|nr\.?\s*(?:de\s*)?s[ée]ries?|service\s*tags?)';

   /** Matériels qui peuvent suivre le libellé : « SN PC 1 : », « n° de série du portable : ». */
   private const SERIAL_OF = '(?:pcs?|portables?|postes?|ordinateurs?|laptops?|notebooks?|fixes?|tours?|tablettes?|[ée]crans?|moniteurs?|'
      . 'serveurs?|imprimantes?|stations?|machines?|appareils?|mat[ée]riels?|unit[ée]s?\s+centrales?|uc|nas|onduleurs?|docks?)';

   /** Ce qui n'est jamais un numéro de série : date, téléphone à points ou à tirets, adresse IP. */
   private const NEVER_SERIAL = '\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}|\d{4}-\d{2}-\d{2}|(?:(?:00)?33[.\-]?|0)[1-9](?:[.\-]\d{2}){4}|\d{1,3}(?:\.\d{1,3}){3}';

   /** Ce qui n'en est pas un quand aucun libellé ne le dit : téléphone, taille, processeur, logiciel, gamme. */
   private const DOUBTFUL_SERIAL = 'i[3579]-?\d.*|\d+(?:[.,]\d+)?(?:go|gb|to|tb|mo|mb|mhz|ghz|w|v|mm|cm)|(?:windows|win|office).*|0[1-9]\d{8}|(?:00)?33\d{9}|'
      . '(?:probook|elitebook|elitedesk|prodesk|zbook|pavilion|latitude|precision|optiplex|vostro|inspiron|thinkpad|thinkcentre|thinkbook|ideapad|vivobook|zenbook|expertbook|surface|macbook)\w*|'
      . '[a-z]{2,8}\d{3}g\d{1,2}';

   /**
    * Toutes les informations détectables d'un ticket.
    *
    * @return array{serial:string,marque:string,modele:string,materiel:string,
    *               contact_name:string,contact_coord:string,email:string,phone:string}
    */
   static function detect(int $ticket_id): array {
      if (isset(self::$cache[$ticket_id])) {
         return self::$cache[$ticket_id];
      }

      $info = [
         'serial'        => '',
         'marque'        => '',
         'modele'        => '',
         'materiel'      => '',
         'contact_name'  => '',
         'contact_coord' => '',
         'email'         => '',
         'phone'         => '',
      ];

      if ($ticket_id <= 0) {
         return self::$cache[$ticket_id] = $info;
      }

      // 1) Déjà enregistré par le plugin (fiche de prise en charge) : tel qu'il a été saisi, même à plusieurs numéros
      self::fillFromDataclient($ticket_id, $info);

      // 2) Matériel : le premier numéro trouvé, avec SA marque et SON modèle (voir detectAll())
      self::fillFromItems($ticket_id, $info);

      // 3) Texte libre du ticket (titre, description, suivis, tâches) : contact du client
      self::fillFromText($ticket_id, $info);

      // 4) Demandeur du ticket : nom / e-mail / téléphone
      self::fillFromRequester($ticket_id, $info);

      /*
       * « Téléphone / Mail » de la fiche de prise en charge, assemblé ICI et
       * non dans la recherche du demandeur : celle-ci peut ne rien retenir
       * (elle écarte l'utilisateur connecté), et le téléphone ou l'e-mail
       * trouvés dans le texte du ticket n'auraient alors jamais été reportés.
       */
      if (trim((string)$info['contact_coord']) === '') {
         $coord = array_filter([trim((string)$info['email']), trim((string)$info['phone'])]);
         $info['contact_coord'] = implode(' / ', $coord);
      }

      return self::$cache[$ticket_id] = $info;
   }

   /**
    * Le ticket a-t-il été créé par un formulaire GLPI ?
    *
    * GLPI 11 ne marque pas le ticket lui-même : la source (`requesttypes_id`)
    * reste celle du canal et ne dit rien du formulaire. Le lien est porté par
    * une table de relation du moteur de formulaires,
    * `glpi_forms_destinations_answerssets_formdestinationitems`, qui rattache
    * un jeu de réponses (`glpi_forms_answerssets`) à chaque élément produit —
    * ticket, changement, problème... C'est donc la présence d'une ligne
    * (itemtype = Ticket, items_id = ce ticket) qui fait foi.
    */
   static function isFromForm(int $ticket_id): bool {
      global $DB;

      if ($ticket_id <= 0
          || !$DB->tableExists('glpi_forms_destinations_answerssets_formdestinationitems')) {
         return false;
      }

      return countElementsInTable(
         'glpi_forms_destinations_answerssets_formdestinationitems',
         ['itemtype' => 'Ticket', 'items_id' => $ticket_id]
      ) > 0;
   }

   private static function setIfEmpty(array &$info, string $key, $value): void {
      $value = trim((string)$value);
      if ($value !== '' && trim((string)($info[$key] ?? '')) === '') {
         $info[$key] = $value;
      }
   }

   private static function fillFromDataclient(int $ticket_id, array &$info): void {
      global $DB;

      $row = $DB->request([
         'SELECT' => ['serial_number', 'email', 'phone'],
         'FROM'   => 'glpi_plugin_rp_dataclient',
         'WHERE'  => ['id_ticket' => $ticket_id],
         'LIMIT'  => 1,
      ])->current();
      if ($row) {
         // « 0 » : valeur posée par le générateur quand le champ était vide.
         if (trim((string)($row['serial_number'] ?? '')) !== '0') {
            self::setIfEmpty($info, 'serial', $row['serial_number'] ?? '');
         }
         self::setIfEmpty($info, 'email', $row['email'] ?? '');
         self::setIfEmpty($info, 'phone', $row['phone'] ?? '');
      }
   }

   /**
    * Matériel du ticket pour detect() : le premier numéro trouvé, avec la marque et le modèle de CE matériel.
    *
    * Chaque champ se remplissait auparavant de son côté, avec la première valeur venue : sur un ticket à plusieurs PC,
    * le numéro de l'un recevait la marque d'un autre.
    */
   private static function fillFromItems(int $ticket_id, array &$info): void {
      $found = self::collectItems($ticket_id);
      $first = null;
      foreach ($found['items'] as $item) {
         if ($item['serial'] !== '') {
            $first = $item;
            break;
         }
      }
      $first ??= $found['items'][0] ?? null;

      if ($first !== null) {
         self::setIfEmpty($info, 'serial', $first['serial']);
         self::setIfEmpty($info, 'marque', $first['marque']);
         self::setIfEmpty($info, 'modele', $first['modele']);
      }
      self::setIfEmpty($info, 'serial', $found['raw_serial']);
      // Marque ou modèle cités sans numéro : ils ne valent que s'il n'y a qu'un matériel à qui les donner.
      if (count($found['items']) <= 1) {
         self::setIfEmpty($info, 'marque', $found['marque']);
         self::setIfEmpty($info, 'modele', $found['modele']);
      }
      self::setIfEmpty($info, 'materiel', $found['materiel']);
   }

   /**
    * TOUS les matériels cités par le ticket, sans doublon, chacun avec sa marque et son modèle.
    *
    * Même ordre de confiance que detect() : fiche de prise en charge, matériel associé, réponses d'un formulaire,
    * texte libre. Le même numéro vu dans deux sources ne fait qu'une ligne, complétée par la seconde.
    *
    * C'est une PROPOSITION : le numéro d'un écran ou d'une pièce remplacée peut y figurer. Le technicien confirme.
    *
    * @return array<int,array{serial:string,marque:string,modele:string,type:string,itemtype:string,items_id:int,source:string}>
    */
   static function detectAll(int $ticket_id): array {
      return $ticket_id > 0 ? PluginRpDepart::numerosDetectes($ticket_id, self::collectItems($ticket_id)['items']) : [];
   }

   /**
    * @return array{items:array,marque:string,modele:string,materiel:string,raw_serial:string}
    */
   private static function collectItems(int $ticket_id): array {
      if (isset(self::$items_cache[$ticket_id])) {
         return self::$items_cache[$ticket_id];
      }
      $found = ['items' => [], 'marque' => '', 'modele' => '', 'materiel' => '', 'raw_serial' => '', 'alias' => []];

      self::itemsFromDataclient($ticket_id, $found);
      self::itemsFromLinks($ticket_id, $found);
      self::itemsFromForm($ticket_id, $found);
      self::itemsFromText($ticket_id, $found);

      /*
       * Un matériel associé sans numéro de série (ou avec son seul numéro d'inventaire), et un numéro lu ailleurs sans
       * matériel : s'il n'y en a qu'un de chaque, c'est le même PC. À partir de deux, on ne devine pas.
       */
      $without = array_keys(array_filter($found['items'], static fn(array $i): bool => $i['serial'] === ''
         || $i['source'] === PluginRpMateriel::SOURCE_INVENTAIRE));
      $orphans = array_keys(array_filter($found['items'], static fn(array $i): bool => $i['serial'] !== '' && $i['itemtype'] === ''));
      if (count($without) === 1 && count($found['items']) === 2 && count($orphans) === 1) {
         $target = $orphans[0];
         self::complete($found['items'][$target], $found['items'][$without[0]]);
         unset($found['items'][$without[0]]);
      }
      $found['items'] = array_values($found['items']);
      if (count($found['items']) === 1) {
         foreach (['marque', 'modele'] as $field) {
            if ($found['items'][0][$field] === '') {
               $found['items'][0][$field] = $found[$field];
            }
         }
      }
      unset($found['alias']);
      return self::$items_cache[$ticket_id] = $found;
   }

   /**
    * Ajoute un matériel, ou complète celui qui porte déjà ce numéro.
    */
   private static function addItem(array &$found, array $item): void {
      $item = PluginRpMateriel::row($item);
      foreach (['serial', 'marque', 'modele', 'type'] as $field) {
         $item[$field] = PluginRpMateriel::clean($item[$field], $field);
      }
      $key = PluginRpMateriel::key($item['serial']);
      if ($key === '') {
         $found['items'][] = $item;
         return;
      }
      $at = $found['alias'][$key] ?? null;
      if ($at === null) {
         $found['items'][]     = $item;
         $found['alias'][$key] = array_key_last($found['items']);
         return;
      }
      self::complete($found['items'][$at], $item);
   }

   /** Remplit les blancs d'un matériel avec ce qu'une autre source sait du même. */
   private static function complete(array &$item, array $other): void {
      foreach (['marque', 'modele', 'type'] as $field) {
         if ($item[$field] === '') {
            $item[$field] = $other[$field];
         }
      }
      if ($item['itemtype'] === '' && $other['itemtype'] !== '') {
         $item['itemtype'] = $other['itemtype'];
         $item['items_id'] = $other['items_id'];
      }
   }

   private static function itemsFromDataclient(int $ticket_id, array &$found): void {
      global $DB;

      $row = $DB->request([
         'SELECT' => ['serial_number'],
         'FROM'   => 'glpi_plugin_rp_dataclient',
         'WHERE'  => ['id_ticket' => $ticket_id],
         'LIMIT'  => 1,
      ])->current();
      $serial = trim((string)($row['serial_number'] ?? ''));
      if ($serial === '' || $serial === '0') {
         return;
      }
      // Un seul champ sur la fiche : deux PC s'y notaient « A / B ».
      foreach (self::serialsFromAnswer($serial) ?: [$serial] as $one) {
         self::addItem($found, ['serial' => $one, 'source' => PluginRpMateriel::SOURCE_FICHE]);
      }
   }

   /**
    * Matériel associé au ticket : numéro de série (ou numéro d'inventaire), fabricant, modèle et type.
    */
   private static function itemsFromLinks(int $ticket_id, array &$found): void {
      global $DB;

      $links = $DB->request([
         'SELECT' => ['itemtype', 'items_id'],
         'FROM'   => 'glpi_items_tickets',
         'WHERE'  => ['tickets_id' => $ticket_id],
         'ORDER'  => ['id ASC'],
      ]);

      foreach ($links as $link) {
         $itemtype = (string)($link['itemtype'] ?? '');
         $items_id = (int)($link['items_id'] ?? 0);
         if ($itemtype === '' || $items_id <= 0 || !class_exists($itemtype)) {
            continue;
         }
         $item = new $itemtype();
         if (!($item instanceof CommonDBTM) || !$item->getFromDB($items_id)) {
            continue;
         }

         // désignation du matériel : nom de l'objet + son type
         if ($found['materiel'] === '') {
            $found['materiel'] = trim($itemtype::getTypeName(1) . ' ' . (string)($item->fields['name'] ?? ''));
         }

         // fabricant
         $marque = '';
         if ($item->isField('manufacturers_id') && (int)$item->fields['manufacturers_id'] > 0) {
            $marque = (string)Dropdown::getDropdownName('glpi_manufacturers', (int)$item->fields['manufacturers_id']);
         }

         // modèle (table dépendante de l'itemtype : computermodels_id, monitormodels_id...)
         $modele   = '';
         $model_fk = method_exists($item, 'getModelForeignKeyField') ? $item->getModelForeignKeyField() : null;
         if ($model_fk !== null && $item->isField($model_fk) && (int)$item->fields[$model_fk] > 0) {
            $modele = (string)Dropdown::getDropdownName(getTableNameForForeignKeyField($model_fk), (int)$item->fields[$model_fk]);
         }

         if (!$item->isField('serial') && !$item->isField('otherserial')) {
            // Un logiciel, un contrat… : pas un matériel qui part. Sa marque reste un indice, comme avant.
            $found['marque'] = $found['marque'] !== '' ? $found['marque'] : $marque;
            $found['modele'] = $found['modele'] !== '' ? $found['modele'] : $modele;
            continue;
         }

         // type : « Portable », « Moniteur »… et, à défaut, la nature de l'objet dans GLPI
         $type    = '';
         $type_fk = strtolower($itemtype) . 'types_id';
         if ($item->isField($type_fk) && (int)$item->fields[$type_fk] > 0) {
            $type = (string)Dropdown::getDropdownName(getTableNameForForeignKeyField($type_fk), (int)$item->fields[$type_fk]);
         }

         // numéro de série, sinon numéro d'inventaire : l'origine dit lequel des deux
         $serial    = trim((string)($item->fields['serial'] ?? ''));
         $inventory = trim((string)($item->fields['otherserial'] ?? ''));
         self::addItem($found, [
            'serial'   => $serial !== '' ? $serial : $inventory,
            'marque'   => $marque,
            'modele'   => $modele,
            'type'     => $type !== '' ? $type : (string)$itemtype::getTypeName(1),
            'itemtype' => $itemtype,
            'items_id' => $items_id,
            'source'   => $serial === '' && $inventory !== '' ? PluginRpMateriel::SOURCE_INVENTAIRE : PluginRpMateriel::SOURCE_ASSOCIE,
         ]);
         // Son numéro d'inventaire cité ailleurs dans le ticket désigne le même matériel, pas un autre.
         if ($serial !== '' && $inventory !== '') {
            $found['alias'][PluginRpMateriel::key($inventory)] ??= $found['alias'][PluginRpMateriel::key($serial)];
         }
      }
   }

   /**
    * Réponses d'un formulaire GLPI 11 ayant généré le ticket : on lit le libellé
    * de chaque question pour repérer numéros de série, marques et modèles.
    */
   private static function itemsFromForm(int $ticket_id, array &$found): void {
      global $DB;

      if (!$DB->tableExists('glpi_forms_answerssets')
          || !$DB->tableExists('glpi_forms_destinations_answerssets_formdestinationitems')) {
         return;
      }

      $rows = $DB->request([
         'SELECT'     => ['a.answers'],
         'FROM'       => 'glpi_forms_destinations_answerssets_formdestinationitems AS d',
         'INNER JOIN' => [
            'glpi_forms_answerssets AS a' => [
               'ON' => ['d' => 'forms_answerssets_id', 'a' => 'id'],
            ],
         ],
         'WHERE'      => ['d.itemtype' => 'Ticket', 'd.items_id' => $ticket_id],
      ]);

      foreach ($rows as $row) {
         $answers = json_decode((string)($row['answers'] ?? ''), true);
         if (!is_array($answers)) {
            continue;
         }
         $events = [];
         foreach (array_values($answers) as $rank => $answer) {
            if (!is_array($answer)) {
               continue;
            }
            $label = self::normalize((string)($answer['question_label'] ?? ''));
            $value = $answer['raw_answer'] ?? '';
            if (is_array($value)) {
               /*
                * Une réponse peut être imbriquée : question « élément » (couple
                * itemtype / items_id), choix multiples de listes... `strval` sur
                * un sous-tableau levait « Array to string conversion » à chaque
                * ouverture d'un formulaire de rapport. Seuls les scalaires sont
                * retenus, à tous les niveaux.
                */
               $flat = [];
               array_walk_recursive($value, static function ($v) use (&$flat) {
                  if (is_scalar($v)) {
                     $flat[] = (string)$v;
                  }
               });
               $value = implode(', ', array_filter($flat));
            }
            $value = trim((string)$value);
            if ($label === '' || $value === '') {
               continue;
            }

            if (self::labelMatches($label, ['sn', 's n', 'serial', 'serial number', 'serial numbers', 'serialnumber',
                                            'numero de serie', 'numeros de serie', 'num serie', 'n serie', 'no serie',
                                            'numero serie', 'numeros serie', 'service tag', 'service tags', 'servicetag'])) {
               $list = self::serialsFromAnswer($value);
               if ($list !== []) {
                  $events[] = ['at' => $rank, 'kind' => 'serial', 'value' => $list, 'sure' => true];
               } elseif ($found['raw_serial'] === '') {
                  $found['raw_serial'] = $value; // réponse qui n'a pas la forme d'un numéro : detect() la rend comme avant
               }
            } elseif (self::labelMatches($label, ['marque', 'fabricant', 'manufacturer', 'constructeur'])) {
               $events[] = ['at' => $rank, 'kind' => 'marque', 'value' => $value, 'sure' => true];
            } elseif (self::labelMatches($label, ['modele', 'model', 'reference', 'ref'])) {
               $events[] = ['at' => $rank, 'kind' => 'modele', 'value' => $value, 'sure' => true];
            } elseif (self::labelMatches($label, ['materiel', 'equipement', 'appareil', 'machine', 'produit'])) {
               $found['materiel'] = $found['materiel'] !== '' ? $found['materiel'] : $value;
            }
         }
         self::pair($found, $events, PluginRpMateriel::SOURCE_FORMULAIRE);
      }
   }

   /**
    * Numéros, marques et modèles cités en toutes lettres dans le ticket.
    *
    * Chaque texte (description, suivi, tâche…) est lu à part : la marque citée dans un suivi ne va pas au numéro cité
    * dans un autre.
    */
   private static function itemsFromText(int $ticket_id, array &$found): void {
      foreach (self::ticketTexts($ticket_id) as $text) {
         $text   = self::squeeze($text);
         $events = [];
         foreach (self::serialGroups($text) as $group) {
            // Une réponse de formulaire écrite par blocs (« 1234 5678 9012 ») est recopiée dans la demande : son début
            // n'est pas un autre numéro.
            $serials = array_filter($group['serials'], static function (string $serial) use ($found): bool {
               foreach ($found['items'] as $item) {
                  if (str_contains($item['serial'], ' ') && $item['serial'] !== $serial
                      && str_starts_with(PluginRpMateriel::key($item['serial']), PluginRpMateriel::key($serial))) {
                     return false;
                  }
               }
               return true;
            });
            if ($serials !== []) {
               $events[] = ['at' => $group['at'], 'kind' => 'serial', 'value' => array_values($serials), 'sure' => true];
            }
         }
         array_push($events, ...self::labelled($text, 'marque', 'marque|fabricant|constructeur', 'A-Za-zÀ-ÿ0-9\- '));
         array_push($events, ...self::labelled($text, 'modele', 'mod[èe]le|model', 'A-Za-zÀ-ÿ0-9\-\.\/ '));
         self::pair($found, $events, PluginRpMateriel::SOURCE_TEXTE);
      }
   }

   /**
    * Valeurs annoncées par un libellé (« Marque : HP »). La valeur s'arrête au libellé suivant : « Marque : HP N° de
    * série : … » donne « HP ».
    */
   private static function labelled(string $text, string $kind, string $label, string $chars): array {
      $next = '(?! ?[-–]? ?(?:marque|fabricant|constructeur|mod[èe]le|model|' . self::SERIAL_LABEL . ')(?![\p{L}]))';
      if (!preg_match_all('/(?<![\p{L}\p{N}])(?:' . $label . ') ?([:=\-–]?) ?\n?([A-Za-zÀ-ÿ0-9](?:' . $next . '[' . $chars . ']){1,40})/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
         return [];
      }
      $events = [];
      foreach ($m[2] as $i => [$value, $at]) {
         $value = trim($value, " \t-–.");
         if ($value !== '') {
            $events[] = ['at' => $at, 'kind' => $kind, 'value' => $value, 'sure' => $m[1][$i][0] !== ''];
         }
      }
      return $events;
   }

   /**
    * Rend à chaque numéro sa marque et son modèle, d'après l'ordre dans lequel ils sont cités.
    *
    *  - le numéro d'abord : la marque qui suit est la sienne ; la marque d'abord : elle vaut pour le numéro qui suit ;
    *  - tous les numéros puis toutes les marques, en même nombre : ils se suivent dans le même ordre ;
    *  - une seule marque pour une liste de numéros : elle vaut pour toute la liste ;
    *  - sinon, on ne devine pas : la marque reste vide, le technicien la complète.
    *
    * @param array<int,array{at:int,kind:string,value:mixed,sure:bool}> $events
    */
   private static function pair(array &$found, array $events, string $source): void {
      usort($events, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);
      $groups = array_values(array_filter($events, static fn(array $e): bool => $e['kind'] === 'serial'));
      $given  = [];
      foreach (['marque', 'modele'] as $kind) {
         $values = array_values(array_filter($events, static fn(array $e): bool => $e['kind'] === $kind));
         if ($values !== [] && $found[$kind] === '') {
            $found[$kind] = $values[0]['value'];
         }
         $given[$kind] = self::spread($events, $groups, $values, $kind, $source);
      }
      foreach ($groups as $g => $group) {
         foreach ($group['value'] as $i => $serial) {
            self::addItem($found, [
               'serial' => $serial,
               'marque' => $given['marque'][$g][$i] ?? '',
               'modele' => $given['modele'][$g][$i] ?? '',
               'source' => $source,
            ]);
         }
      }
   }

   /**
    * Pour chaque liste de numéros, la valeur (marque ou modèle) de chacun.
    *
    * @return array<int,array<int,string>>
    */
   private static function spread(array $events, array $groups, array $values, string $kind, string $source): array {
      if ($groups === [] || $values === []) {
         return [];
      }
      if (count($groups) > 1) {
         // « … imprimante de marque Canon » : sans deux-points, et avec plusieurs numéros, on ne sait pas de qui il s'agit.
         $values = array_values(array_filter($values, static fn(array $e): bool => $e['sure']));
      }
      $order = '';
      foreach ($events as $event) {
         if ($event['kind'] === 'serial') {
            $order .= 'S';
         } elseif ($event['kind'] === $kind && in_array($event, $values, true)) {
            $order .= 'V';
         }
      }
      $lists = array_fill(0, count($groups), []);
      $same  = count($values) === count($groups);
      if ($same && ($source === PluginRpMateriel::SOURCE_FORMULAIRE || preg_match('/^(?:S+V+|V+S+)$/', $order))) {
         foreach ($values as $i => $event) {
            $lists[$i][] = $event['value'];
         }
      } else {
         $before  = str_starts_with($order, 'V');
         $g       = -1;
         $v       = -1;
         $waiting = [];
         foreach (str_split($order) as $step) {
            if ($step === 'S') {
               $g++;
               $lists[$g] = array_reverse($waiting);
               $waiting   = [];
            } elseif ($before) {
               $waiting[] = $values[++$v]['value'];
            } else {
               $lists[$g][] = $values[++$v]['value'];
            }
         }
         if ($waiting !== [] && $g >= 0 && $lists[$g] === []) {
            $lists[$g] = $waiting;
         }
         if ($before) {
            foreach ($lists as $i => $list) {
               // La plus proche du numéro vient en tête ; dans une liste, l'ordre de lecture compte.
               $lists[$i] = count($groups[$i]['value']) > 1 ? array_reverse($list) : $list;
            }
         }
      }

      $given = [];
      foreach ($groups as $i => $group) {
         $count = count($group['value']);
         $list  = $lists[$i];
         if ($list === []) {
            continue;
         }
         if ($count === 1) {
            $given[$i] = [$list[0]];
         } elseif (count($list) === $count) {
            $given[$i] = $list;
         } elseif (count(array_unique($list)) === 1) {
            $given[$i] = array_fill(0, $count, $list[0]);
         }
      }
      return $given;
   }

   /**
    * Un vrai numéro de série contient au moins un chiffre et 4 caractères.
    */
   private static function looksLikeSerial(string $value): bool {
      return strlen($value) >= 4 && preg_match('/\d/', $value) === 1;
   }

   /**
    * « A/B » : deux numéros, ou un numéro qui contient une barre ? Deux numéros seulement si chaque morceau en est un
    * à lui seul (6 caractères au moins, avec un chiffre). « 1234567/89 » reste entier.
    *
    * @return string[]
    */
   private static function splitSlash(string $token): array {
      $parts = explode('/', $token);
      foreach ($parts as $part) {
         if (strlen($part) < 6 || !self::looksLikeSerial($part)) {
            return [$token];
         }
      }
      return $parts;
   }

   /**
    * Le deuxième numéro d'une liste n'a pas de libellé devant lui : on écarte ce qui n'en est visiblement pas un
    * (« SN : ABC1234, 16Go, i5-8250U », un téléphone, une date).
    */
   private static function continuesList(string $token, string $first): bool {
      if (!self::looksLikeSerial($token) || preg_match('/^(?:' . self::NEVER_SERIAL . ')$/i', $token)) {
         return false;
      }
      if (preg_match('/^(?:' . self::DOUBTFUL_SERIAL . ')$/i', $token) && !preg_match('/^(?:' . self::DOUBTFUL_SERIAL . ')$/i', $first)) {
         return false;
      }
      return strlen($token) === strlen($first) || strlen($token) >= 6;
   }

   /**
    * Un seul espace, une seule fin de ligne : l'éditeur de GLPI et les mails collés laissent des lignes vides et des
    * retraits entre deux lignes d'une même liste.
    */
   private static function squeeze(string $text): string {
      $text = preg_replace('/[\h\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', $text) ?? $text;
      return trim(preg_replace('/ ?(?:\R ?)+/u', "\n", $text) ?? $text);
   }

   /**
    * Numéros annoncés par un libellé dans un texte : un groupe par libellé.
    *
    * @return array<int,string[]>
    */
   static function serialsFromText(string $text): array {
      return array_column(self::serialGroups(self::squeeze($text)), 'serials');
   }

   /**
    * Lit « SN », « S/N », « n° de série », « serial number », « service tag »… et les listes qui suivent : virgules,
    * points-virgules, « / », « et », retours à la ligne, puces.
    *
    * @param string $text texte passé par squeeze()
    * @return array<int,array{at:int,serials:string[]}>
    */
   private static function serialGroups(string $text): array {
      $of = '(?: (?:(?:du|de la|de l[\'’]|des|de) ?)?(?:(?:nouveau|nouvel|nouvelle|ancien|ancienne|premier|second|deuxi[èe]me) )?'
         . self::SERIAL_OF . '\d{0,2}(?: [\p{L}\d\-]{1,15}){0,2}(?= ?[:=]))';
      $value = '([A-Za-z0-9][A-Za-z0-9\-\/\._]{3,63})';
      $starts = [];
      $ok = preg_match_all(
         '/' . self::SERIAL_LABEL . '(?: ?(?:n[°º] ?)?\d{1,2}(?= ?[:=]))?(' . $of . ')? ?[:=\-–]? ?(\n?)(?:(?:[-*•·–]|\d{1,2}[\)\.]) )?' . $value . '/iu',
         $text, $m, PREG_OFFSET_CAPTURE
      );
      if ($ok === false) {
         Toolbox::logInFile('plugin-rp', 'Lecture des numéros de série interrompue : ' . preg_last_error_msg() . "\n");
         return [];
      }
      foreach ($m[3] as $i => [$token, $at]) {
         // À la ligne, ou après « SN du portable », le libellé est plus loin : ce qui suit doit vraiment y ressembler.
         $starts[] = [$token, $at, ($m[1][$i][0] ?? '') !== '' || $m[2][$i][0] !== ''];
      }
      // « SNPF2ABCDE » : le libellé collé au numéro, tel que certaines étiquettes l'écrivent.
      if (preg_match_all('/(?<![A-Za-z0-9])SN([A-Z][A-Z0-9]{6,19})(?![A-Za-z0-9])/', $text, $m, PREG_OFFSET_CAPTURE)) {
         foreach ($m[1] as [$token, $at]) {
            $starts[] = [$token, $at, true];
         }
      }
      usort($starts, static fn(array $a, array $b): int => $a[1] <=> $b[1]);

      $groups = [];
      $end    = 0;
      $note   = '(?: ?\([^()\n]{0,40}\))?'; // « 5CG0000EX1 (portable), 5CG0000EX2 (fixe) »
      foreach ($starts as [$token, $at, $loose]) {
         if ($at < $end) {
            continue; // déjà lu dans la liste précédente
         }
         $first = trim($token, " \t\n\r\0\x0B-./_");
         if (!self::looksLikeSerial($first) || preg_match('/^(?:' . self::NEVER_SERIAL . ')$/i', $first)
             || ($loose && preg_match('/^(?:' . self::DOUBTFUL_SERIAL . ')$/i', $first))) {
            continue;
         }
         $group = self::splitSlash($first);
         $end   = $at + strlen($token);

         /*
          * Suite de la liste. Après une virgule, « et », « / »… : le mot suivant. À la ligne : seulement une ligne qui
          * porte une puce ou qui ne contient rien d'autre, sinon la phrase d'après y passerait.
          */
         while (true) {
            $next_value = $value . '(?![A-Za-z0-9])';
            if (!preg_match('/' . $note . ' ?(?:[,;|+&]|\/(?= )|(?<= )\/|(?<= )et(?= )) ?\n?(?:et )?' . $next_value . '/iuA', $text, $m, PREG_OFFSET_CAPTURE, $end)
                && !preg_match('/' . $note . ' ?[,;]?\n(?:[-*•·–] ?|\d{1,2}[\)\.] )' . $next_value . '/iuA', $text, $m, PREG_OFFSET_CAPTURE, $end)
                && !preg_match('/' . $note . ' ?[,;]?\n' . $next_value . '(?=' . $note . ' ?[,;.]?(?:\n|$))/iuA', $text, $m, PREG_OFFSET_CAPTURE, $end)) {
               break;
            }
            $next = trim($m[1][0], " \t\n\r\0\x0B-./_");
            if (!self::continuesList($next, $group[0])) {
               break;
            }
            array_push($group, ...self::splitSlash($next));
            $end = $m[1][1] + strlen($m[1][0]);
         }
         $groups[] = ['at' => $at, 'serials' => array_values(array_unique($group))];
      }
      return $groups;
   }

   /**
    * Numéros d'une réponse de formulaire : la question a déjà dit de quoi il s'agit, aucun libellé n'est attendu.
    *
    * @return string[]
    */
   static function serialsFromAnswer(string $value): array {
      $serials = [];
      foreach (preg_split('/\s*(?:[,;|+\r\n]+|\s\/\s|\s[-–]\s|\set\s)\s*/iu', self::toPlainText($value)) ?: [] as $piece) {
         $piece = trim($piece, " \t-*•·–./");
         if ($piece === '') {
            continue;
         }
         if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\-\/\._]*$/', $piece)) {
            if (self::looksLikeSerial($piece) && !preg_match('/^(?:' . self::NEVER_SERIAL . ')$/i', $piece)) {
               array_push($serials, ...self::splitSlash($piece));
            }
            continue;
         }
         $words = array_values(array_filter(
            preg_split('/[\s()\[\]:]+/u', $piece) ?: [],
            static fn(string $word): bool => preg_match('/^[A-Za-z0-9][A-Za-z0-9\-\/\._]*$/', $word) && self::looksLikeSerial($word)
               && !preg_match('/^(?:' . self::NEVER_SERIAL . '|' . self::DOUBTFUL_SERIAL . '|(?:19|20)\d{2})$/i', $word)
         ));
         $whole = array_values(array_filter($words, static fn(string $word): bool => strlen($word) >= 6));
         // « 5CG 0000 EX1 » : un numéro écrit par blocs, si aucun bloc n'en est un à lui seul.
         if ($whole === [] && preg_match('/^(?:[A-Za-z0-9\-]{2,8} ){1,5}[A-Za-z0-9\-]{1,8}$/', $piece) && preg_match('/\d/', $piece)
             && !preg_match('/\b[a-z]{4,}\b/i', $piece)) {
            $serials[] = $piece;
            continue;
         }
         // « 5CG0000EX1 (portable) 5CG0000EX2 (fixe) » : tous les numéros, sans les commentaires.
         array_push($serials, ...($whole !== [] ? $whole : array_slice($words, 0, 1)));
      }
      return array_values(array_unique($serials));
   }

   /**
    * Texte libre du ticket : titre, description, suivis et tâches, en texte brut, un morceau par élément.
    *
    * @return string[]
    */
   private static function ticketTexts(int $ticket_id): array {
      global $DB;

      if (isset(self::$text_cache[$ticket_id])) {
         return self::$text_cache[$ticket_id];
      }
      $texts = [];
      $ticket = $DB->request([
         'SELECT' => ['name', 'content'],
         'FROM'   => 'glpi_tickets',
         'WHERE'  => ['id' => $ticket_id],
         'LIMIT'  => 1,
      ])->current();
      if ($ticket) {
         $texts[] = (string)($ticket['name'] ?? '');
         $texts[] = (string)($ticket['content'] ?? '');
      }
      foreach ($DB->request(['SELECT' => ['content'], 'FROM' => 'glpi_itilfollowups',
                             'WHERE' => ['itemtype' => 'Ticket', 'items_id' => $ticket_id]]) as $row) {
         $texts[] = (string)($row['content'] ?? '');
      }
      foreach ($DB->request(['SELECT' => ['content'], 'FROM' => 'glpi_tickettasks',
                             'WHERE' => ['tickets_id' => $ticket_id]]) as $row) {
         $texts[] = (string)($row['content'] ?? '');
      }

      return self::$text_cache[$ticket_id] = array_map([self::class, 'toPlainText'], $texts);
   }

   /**
    * Contact du client écrit dans le ticket. Le matériel, lui, est lu par detectAll().
    */
   private static function fillFromText(int $ticket_id, array &$info): void {
      if ($info['contact_name'] !== '' && $info['phone'] !== '' && $info['email'] !== '') {
         return;
      }
      $blob = trim(implode("\n", self::ticketTexts($ticket_id)));
      if (trim($blob) === '') {
         return;
      }

      /*
       * Contact CLIENT écrit dans le ticket.
       *
       * Cherché ici, donc AVANT le demandeur : sur un ticket créé par le
       * technicien lui-même, le demandeur est le compte GLPI du technicien, et
       * la fiche de prise en charge se retrouvait à son nom au lieu de celui du
       * client. Ce qui est écrit dans la demande fait foi.
       */
      /*
       * Une fiche de prise en charge a déjà été faite sur ce ticket : sa tâche porte, en toutes lettres, la
       * personne qui a confié le matériel et ses coordonnées (lignes 5 et 6 de la fiche). Ce que le technicien
       * avait saisi fait foi, et se lit AVANT les motifs généraux : ceux-ci prenaient la ligne « 7) L'utilisateur
       * du matériel est différent de la personne… » pour un nom, et une fiche régénérée s'ouvrait avec « du
       * matériel est différent de la personne » comme personne en charge. La dernière fiche l'emporte.
       */
      if ($info['contact_name'] === ''
          && preg_match_all('/^[ \t]*(?:\d+\)[ \t]*)?nom de la personne en charge du mat[ée]riel[ \t]*:[ \t]*(\S[^\r\n]*)$/imu', $blob, $fiche)) {
         self::setIfEmpty($info, 'contact_name', (string)end($fiche[1]));
      }
      if ($info['contact_coord'] === ''
          && preg_match_all('/^[ \t]*(?:\d+\)[ \t]*)?t[ée]l[ée]phone[ \t]*\/[ \t]*mail de la personne en charge du mat[ée]riel[ \t]*:[ \t]*(\S[^\r\n]*)$/imu', $blob, $fiche)) {
         self::setIfEmpty($info, 'contact_coord', (string)end($fiche[1]));
      }

      /*
       * Lignes « Nom: … » et « Prénom: … » (les deux), comme les écrit l'app
       * Technicien sous « Contact: ». Lues en premier : le motif général
       * ci-dessous prenait le libellé « Nom » de la ligne suivante, ou
       * l'identifiant de session du PC (« Utilisateur: »).
       */
      if ($info['contact_name'] === '') {
         $last  = preg_match('/^[ \t]*nom[ \t]*:[ \t]*(\S[^\r\n]*)$/imu', $blob, $m) ? trim($m[1]) : '';
         $first = preg_match('/^[ \t]*pr[ée]nom[ \t]*:[ \t]*(\S[^\r\n]*)$/imu', $blob, $m) ? trim($m[1]) : '';
         $full  = trim($first . ' ' . $last);
         if ($last !== '' && $first !== '' && mb_strlen($full) >= 3) {
            self::setIfEmpty($info, 'contact_name', $full);
         }
      }

      if ($info['contact_name'] === '') {
         $name_pattern = '/(?:contact|responsable(?:\s*mat[ée]riel)?|interlocuteur|'
                       . 'utilisateur|a\s*l.attention\s*de|pour\s*le\s*compte\s*de)'
                       . '\s*[:=\-–]?\s*([A-Za-zÀ-ÿ][A-Za-zÀ-ÿ\'\- ]{2,40})/iu';
         if (preg_match_all($name_pattern, $blob, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($all as $m) {
               // La capture s'arrête au premier retour à la ligne ou à la ponctuation
               $piece     = preg_split('/[\r\n,;\/|]/u', $m[1][0])[0] ?? '';
               $candidate = trim($piece);
               // Libellé seul, puis un autre libellé à la ligne (« Contact:\nNom: ») : pas un nom
               $between = substr($blob, $m[0][1], $m[1][1] - $m[0][1]);
               $after   = substr($blob, $m[1][1] + strlen($piece));
               if (strpbrk($between, "\r\n") !== false && preg_match('/^[ \t]*:/', $after)) {
                  continue;
               }
               // Le mot-clé fait partie d'un libellé ou d'une phrase (« 7) L'utilisateur du matériel est différent
               // de la personne… : Non », « 8) Nom de l'utilisateur du matériel : … ») : aucun séparateur ne le
               // suit, et la ligne continue jusqu'à un deux-points. Ce n'est pas un nom.
               if (!preg_match('/[:=\-–]/u', $between)
                   && str_contains(substr($after, 0, strcspn($after, "\r\n")), ':')) {
                  continue;
               }
               if (mb_strlen($candidate) >= 3) {
                  self::setIfEmpty($info, 'contact_name', $candidate);
               }
               break;
            }
         }
      }

      if ($info['email'] === '') {
         if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $blob, $m)) {
            self::setIfEmpty($info, 'email', $m[0]);
         }
      }

      if ($info['phone'] === '') {
         // Numéro annoncé par un libellé, puis, à défaut, tout numéro français
         $labelled = '/(?:t[ée]l(?:[ée]phone)?|portable|mobile|gsm|num[ée]ro)'
                   . '\s*[:=\-–]?\s*((?:\+33|0)[\d\s.\-]{8,14}\d)/iu';
         if (preg_match($labelled, $blob, $m)) {
            self::setIfEmpty($info, 'phone', trim($m[1]));
         } elseif (preg_match('/\b(?:\+33|0)[\s.\-]?[1-9](?:[\s.\-]?\d{2}){4}\b/u', $blob, $m)) {
            self::setIfEmpty($info, 'phone', trim($m[0]));
         }
      }
   }

   /**
    * Demandeur du ticket : nom complet, e-mail, téléphone.
    *
    * Dernier recours seulement, et JAMAIS l'utilisateur connecté : quand le
    * technicien saisit lui-même le ticket, il en devient le demandeur, et la
    * fiche de prise en charge se remplissait alors à son nom au lieu de celui
    * du client. Mieux vaut un champ vide, que le technicien complète, qu'un
    * nom faux qu'il risque de laisser passer.
    */
   private static function fillFromRequester(int $ticket_id, array &$info): void {
      global $DB;

      $where = ['tu.tickets_id' => $ticket_id, 'tu.type' => CommonITILActor::REQUESTER];
      $self  = (int)Session::getLoginUserID();
      if ($self > 0) {
         $where[] = ['NOT' => ['tu.users_id' => $self]];
      }

      $row = $DB->request([
         'SELECT'     => ['u.id', 'u.name', 'u.realname', 'u.firstname', 'u.phone', 'u.phone2', 'u.mobile'],
         'FROM'       => 'glpi_tickets_users AS tu',
         'INNER JOIN' => [
            'glpi_users AS u' => ['ON' => ['tu' => 'users_id', 'u' => 'id']],
         ],
         'WHERE'      => $where,
         'ORDER'      => ['tu.id ASC'],
         'LIMIT'      => 1,
      ])->current();

      if (!$row) {
         return;
      }

      $fullname = trim(trim((string)($row['firstname'] ?? '')) . ' ' . trim((string)($row['realname'] ?? '')));
      if ($fullname === '') {
         $fullname = (string)($row['name'] ?? '');
      }
      self::setIfEmpty($info, 'contact_name', $fullname);
      self::setIfEmpty($info, 'phone', $row['phone'] ?? '');
      self::setIfEmpty($info, 'phone', $row['mobile'] ?? '');
      self::setIfEmpty($info, 'phone', $row['phone2'] ?? '');

      $mail = $DB->request([
         'SELECT' => ['email'],
         'FROM'   => 'glpi_useremails',
         'WHERE'  => ['users_id' => (int)$row['id']],
         'ORDER'  => ['is_default DESC', 'id ASC'],
         'LIMIT'  => 1,
      ])->current();
      if ($mail) {
         self::setIfEmpty($info, 'email', $mail['email'] ?? '');
      }

      // `contact_coord` est assemblé dans detect(), une fois toutes les sources
      // explorées : voir le commentaire là-bas.
   }

   /**
    * Normalisation d'un libellé : minuscules, sans accents ni ponctuation.
    */
   private static function normalize(string $text): string {
      $text = self::toPlainText($text);
      $text = mb_strtolower($text, 'UTF-8');
      $translit = @iconv('UTF-8', 'ASCII//TRANSLIT', $text);
      if ($translit !== false) {
         $text = $translit;
      }
      $text = preg_replace('/[^a-z0-9]+/', ' ', $text) ?? $text;
      return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
   }

   private static function labelMatches(string $normalized_label, array $keywords): bool {
      foreach ($keywords as $keyword) {
         if ($normalized_label === $keyword
             || str_starts_with($normalized_label, $keyword . ' ')
             || str_contains($normalized_label, ' ' . $keyword . ' ')
             || str_ends_with($normalized_label, ' ' . $keyword)) {
            return true;
         }
      }
      return false;
   }

   /**
    * HTML riche GLPI -> texte brut exploitable par les expressions régulières.
    */
   private static function toPlainText(string $html): string {
      $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
      // Toute fin de bloc est une fin de ligne, y compris un titre ou un « <br class=""> » de mail collé.
      $text = preg_replace('~<br\b[^>]*>|</(?:p|div|li|tr|h[1-6]|blockquote|pre|dt|dd|table|ul|ol)\s*>~i', "\n", $text) ?? $text;
      // Deux cellules d'un tableau restent séparées : « SN » et « ABC123 » ne se collent pas.
      $text = str_ireplace(['</td>', '</th>'], ' ', $text);
      $text = strip_tags($text);
      $text = str_replace("\xC2\xA0", ' ', $text); // espace insécable
      return trim($text);
   }
}
