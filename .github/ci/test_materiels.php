<?php
/**
 * Plusieurs numéros de série par ticket (3.4.0), sur un vrai GLPI (base jetable, plugin installé et activé).
 *
 *  - détection : aucun numéro, un seul, trois PC de marques différentes, listes dans le texte, même numéro dans deux
 *    sources, numéro d'inventaire signalé comme tel, faux numéros écartés ;
 *  - liste confirmée : elle remplace la précédente, un numéro retiré ne revient pas, une régénération sans champ n'y
 *    touche pas ;
 *  - champs d'avant (`prep_serial`, `rp_serial`) toujours compris : une signature hors ligne les envoie encore ;
 *  - rapport d'intervention après un rapport d'atelier : il ajoute, il ne retire pas ;
 *  - tickets d'un numéro, pour Contrôle départ : avec ou sans espace, jamais une partie du numéro ;
 *  - API : liste contrôlée avant tout ;
 *  - mise à jour : numéros déjà saisis repris une seule fois.
 *
 * Usage : php test_materiels.php <dossier GLPI>
 */

$glpi = rtrim($argv[1], '/');
chdir($glpi);
require "$glpi/vendor/autoload.php";
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

/** @var DBmysql $DB */
global $DB;

$failures = 0;
$check = static function (string $label, bool $ok, $detail = '') use (&$failures): void {
    $detail = is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE);
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " — $detail") . "\n";
    if (!$ok) {
        $failures++;
    }
};
$plugin = "$glpi/plugins/rp";
foreach (['PluginRpMateriel' => 'materiel', 'PluginRpTicketInfo' => 'ticketinfo', 'PluginRpPreparation' => 'preparation'] as $class => $file) {
    if (!class_exists($class)) {
        include_once "$plugin/inc/$file.class.php";
    }
}

// Tout se passe dans une transaction, annulée à la fin : la base de la CI ne garde rien.
$DB->beginTransaction();

$now    = date('Y-m-d H:i:s');
$ticket = static function (string $content, string $name = 'Test CI') use ($DB, $now): int {
    $DB->insert('glpi_tickets', ['name' => $name, 'content' => $content, 'entities_id' => 0, 'date' => $now,
                                 'date_creation' => $now, 'date_mod' => $now, 'status' => 1]);
    return (int) $DB->insertId();
};
$dropdown = static function (string $table, string $name) use ($DB): int {
    $row = $DB->request(['FROM' => $table, 'WHERE' => ['name' => $name], 'LIMIT' => 1])->current();
    if ($row) {
        return (int) $row['id'];
    }
    $DB->insert($table, ['name' => $name]);
    return (int) $DB->insertId();
};
$computer = static function (array $fields) use ($DB, $now, $dropdown): int {
    $DB->insert('glpi_computers', [
        'name'              => $fields['name'] ?? 'PC-CI',
        'entities_id'       => 0,
        'serial'            => $fields['serial'] ?? '',
        'otherserial'       => $fields['otherserial'] ?? '',
        'manufacturers_id'  => $dropdown('glpi_manufacturers', $fields['marque'] ?? 'Marque CI'),
        'computermodels_id' => $dropdown('glpi_computermodels', $fields['modele'] ?? 'Modèle CI'),
        'computertypes_id'  => isset($fields['type']) ? $dropdown('glpi_computertypes', $fields['type']) : 0,
        'date_creation'     => $now,
        'date_mod'          => $now,
    ]);
    return (int) $DB->insertId();
};
$link = static function (int $tid, int $items_id, string $itemtype = 'Computer') use ($DB): void {
    $DB->insert('glpi_items_tickets', ['itemtype' => $itemtype, 'items_id' => $items_id, 'tickets_id' => $tid]);
};
$serials = static fn(array $rows): array => array_column($rows, 'serial');
// Le plugin garde ses lectures en mémoire pour la durée d'une page : chaque « page » du test repart de zéro.
$fresh = static function (): void {
    foreach (['cache', 'items_cache', 'text_cache'] as $name) {
        (new ReflectionProperty('PluginRpTicketInfo', $name))->setValue(null, []);
    }
};

// --- Détection --------------------------------------------------------------------------------------------------
$check('aucun numéro : liste vide', PluginRpTicketInfo::detectAll($ticket('<p>Le PC ne démarre plus depuis lundi.</p>')) === []);

$t1 = $ticket('<p>Écran noir</p>');
$link($t1, $computer(['serial' => 'CIAAA0001', 'marque' => 'Dell', 'modele' => 'Latitude 5440', 'type' => 'Portable']));
$rows = PluginRpTicketInfo::detectAll($t1);
$check('un PC associé : une ligne complète', count($rows) === 1 && $rows[0]['serial'] === 'CIAAA0001' && $rows[0]['marque'] === 'Dell'
    && $rows[0]['modele'] === 'Latitude 5440' && $rows[0]['type'] === 'Portable' && $rows[0]['source'] === 'associe', $rows);
$info = PluginRpTicketInfo::detect($t1);
$check('un PC associé : detect() rend le même résultat qu\'avant', $info['serial'] === 'CIAAA0001' && $info['marque'] === 'Dell'
    && $info['modele'] === 'Latitude 5440', $info);

$t3 = $ticket('<p>Trois postes à préparer</p>');
foreach ([['CIDELL001', 'Dell', 'Latitude'], ['CIHP00002', 'HP', 'ProBook'], ['CILEN0003', 'Lenovo', 'ThinkPad']] as [$s, $m, $mo]) {
    $link($t3, $computer(['serial' => $s, 'marque' => $m, 'modele' => $mo]));
}
$rows = PluginRpTicketInfo::detectAll($t3);
$check('trois PC associés : chacun sa marque', array_map(static fn($r) => $r['serial'] . '/' . $r['marque'] . '/' . $r['modele'], $rows)
    === ['CIDELL001/Dell/Latitude', 'CIHP00002/HP/ProBook', 'CILEN0003/Lenovo/ThinkPad'], $rows);
$info = PluginRpTicketInfo::detect($t3);
$check('trois PC associés : detect() rend le premier, avec SA marque', $info['serial'] === 'CIDELL001' && $info['marque'] === 'Dell', $info);

$texts = [
    'virgules'                => ["SN : 5CG0000EX1, 5CG0000EX2, 5CG0000EX3", ['5CG0000EX1', '5CG0000EX2', '5CG0000EX3']],
    'virgule et « et »'       => ["Numéros de série : 5CG0000EX1, 5CG0000EX2 et 5CG0000EX3.", ['5CG0000EX1', '5CG0000EX2', '5CG0000EX3']],
    'à la ligne avec puces'   => ["<p>N° de série :</p><ul><li>PF0EXEM1</li><li>PF0EXEM2</li></ul>", ['PF0EXEM1', 'PF0EXEM2']],
    'un libellé par numéro'   => ["S/N : ABC1234 (portable)\nS/N : DEF5678 (fixe)", ['ABC1234', 'DEF5678']],
    'barre entre deux numéros' => ["SN: 5CG0000EX1/5CG0000EX2", ['5CG0000EX1', '5CG0000EX2']],
    'barre dans le numéro'    => ["SN: 1234567/89", ['1234567/89']],
    'même numéro deux fois'   => ["SN : ABC1234\nRappel : le s/n abc1234 est sous garantie", ['ABC1234']],
    'configuration du PC'     => ["SN : ABC1234, 16Go, i5-8250U, 512Go", ['ABC1234']],
    'phrase après le numéro'  => ["SN : ABC1234\nMerci de rappeler avant 17h", ['ABC1234']],
    'téléphone après'         => ["SN : ABC1234, 0387112233", ['ABC1234']],
    'libellé sans numéro'     => ["Le numéro de série est illisible", []],
    'mot qui contient « sn »' => ["Protocole SNMPv3 activé, notes 2024 à relire", []],
    'éditeur de GLPI (retraits)' => ["<p>Numéros de série :</p>\r\n<ul>\r\n  <li>5CG0000EX1</li>\r\n  <li>5CG0000EX2</li>\r\n  <li>5CG0000EX3</li>\r\n</ul>",
                                    ['5CG0000EX1', '5CG0000EX2', '5CG0000EX3']],
    'paragraphes séparés'     => ["<p>SN :</p>\n<p>5CG0000EX1</p>\n\n<p>5CG0000EX2</p>", ['5CG0000EX1', '5CG0000EX2']],
    'commentaire entre parenthèses' => ["SN : 5CG0000EX1 (portable), 5CG0000EX2 (fixe)", ['5CG0000EX1', '5CG0000EX2']],
    'titre puis libellé'      => ["<h3>Matériel</h3><p>N° de série : 5CG1234ABC</p>", ['5CG1234ABC']],
    'retour à la ligne de mail' => ['HP ProBook<br class="">SN : 5CG1234ABC', ['5CG1234ABC']],
    'SN du portable'          => ["SN PC 1 : 5CG0000EX1\nN° de série du second portable : 5CG0000EX2", ['5CG0000EX1', '5CG0000EX2']],
    'SN collé'                => ["Étiquette SNPF2ABCDE sous le capot", ['PF2ABCDE']],
    'téléphone à la ligne'    => ["<p>Relever le numéro de série</p><p>Téléphone : 0387123456</p>", []],
    'date à la ligne'         => ["Pas de numéro de série\nDate : 12/10/2025", []],
    'commande à la ligne'     => ["Pas de SN\nBon de commande : 45012345", []],
    'contrat à la ligne'      => ["sans numéro de série\nContrat : CTR-2024-118", []],
    'modèle à la ligne'       => ["Numéro de série\nModèle : X515EA", []],
    'téléphone sur la ligne'  => ["Numéro de série illisible Tel : 0387123456", []],
    'téléphone à points'      => ["SN : 5CG1234ABC, 03.87.12.34.56", ['5CG1234ABC']],
    'téléphone à la suite'    => ["SN : 5CG1234ABC\n03.87.12.34.56\n03-87-12-34-56", ['5CG1234ABC']],
    'date et adresse IP'      => ["SN : 5CG1234ABC\n2025-12-16\n192.168.1.25", ['5CG1234ABC']],
    'modèle dans la liste'    => ["SN : 5CG1234ABC, ProBook450, HP250G8", ['5CG1234ABC']],
    'beaucoup d\'espaces'     => ['PC1 SN : ABC12345' . "\n" . 'Écran SN' . str_repeat(' ', 2000) . '(illisible)' . "\n" . 'PC2 SN : DEF67890', ['ABC12345', 'DEF67890']],
    'tableau vide collé'      => ['SN : 5CG1234ABC<table>' . str_repeat("<tr>\n   <td> </td>\n</tr>\n", 400) . '</table>', ['5CG1234ABC']],
];
foreach ($texts as $label => [$content, $expected]) {
    $got = $serials(PluginRpTicketInfo::detectAll($ticket($content)));
    $check("texte ($label)", $got === $expected, $got);
}

$suivi = static function (int $tid, string $content) use ($DB, $now): void {
    $DB->insert('glpi_itilfollowups', ['itemtype' => 'Ticket', 'items_id' => $tid, 'content' => $content, 'date' => $now, 'date_creation' => $now, 'date_mod' => $now]);
};
$pairs = static fn(int $tid): array => array_map(static fn($r) => trim($r['serial'] . '/' . $r['marque'] . '/' . $r['modele'], '/'), PluginRpTicketInfo::detectAll($tid));
$brands = [
    'numéro puis marque'         => [["SN : 5CG1234ABC\nMarque : HP\nSN : PF2ABCDE\nMarque : Lenovo"], ['5CG1234ABC/HP', 'PF2ABCDE/Lenovo']],
    'marque puis numéro'         => [["Marque : HP Modèle : ProBook 450 SN : 5CG1234ABC\nMarque : Lenovo SN : PF2ABCDE"], ['5CG1234ABC/HP/ProBook 450', 'PF2ABCDE/Lenovo']],
    'une marque pour la liste'   => [["Marque : HP\nSN : 5CG0000EX1, 5CG0000EX2"], ['5CG0000EX1/HP', '5CG0000EX2/HP']],
    'numéro répété dans un suivi' => [["SN : 5CG1234ABC\nMarque : HP", "SN : 5CG1234ABC\nMarque : HP", 'Second poste SN : PF2ABCDE'], ['5CG1234ABC/HP', 'PF2ABCDE']],
    'répété, puis un autre'      => [["SN : 5CG1234ABC\nMarque : HP", "SN : 5CG1234ABC\nMarque : HP", "SN : PF2ABCDE\nMarque : Lenovo"], ['5CG1234ABC/HP', 'PF2ABCDE/Lenovo']],
    'marque d\'un autre appareil' => [['SN: 7XK2P13, Marque : Dell, SN écran : CN0ABC123, imprimante de marque Canon'], ['7XK2P13/Dell', 'CN0ABC123']],
    'libellé suivant'            => [['Marque : HP N° de série : 5CG1234ABC'], ['5CG1234ABC/HP']],
    'libellé suivant (S/N)'      => [['Marque : HP - S/N : 5CG1234ABC'], ['5CG1234ABC/HP']],
];
foreach ($brands as $label => [$contents, $expected]) {
    $t = $ticket(array_shift($contents));
    foreach ($contents as $content) {
        $suivi($t, $content);
    }
    $check("marque ($label)", $pairs($t) === $expected, $pairs($t));
}

$answers = [
    'une espace'       => ['5CG1234ABC 5CG1234ABD', ['5CG1234ABC', '5CG1234ABD']],
    'numéros courts'   => ['7XK2P13 8XK2P14', ['7XK2P13', '8XK2P14']],
    'un tiret'         => ['7XK2P13 - 8XK2P14', ['7XK2P13', '8XK2P14']],
    'des commentaires' => ['5CG1234ABC (portable) 5CG1234ABD (fixe)', ['5CG1234ABC', '5CG1234ABD']],
    'des repères'      => ['PC1:5CG1234ABC PC2:PF2ABCDE', ['5CG1234ABC', 'PF2ABCDE']],
    'par blocs'        => ['1234 5678 9012', ['1234 5678 9012']],
    'sans numéro'      => ['Voir étiquette (2024)', []],
    'barre et espaces' => ['5CG1234ABC / PF2ABCDE', ['5CG1234ABC', 'PF2ABCDE']],
];
foreach ($answers as $label => [$value, $expected]) {
    $check("réponse de formulaire ($label)", PluginRpTicketInfo::serialsFromAnswer($value) === $expected, PluginRpTicketInfo::serialsFromAnswer($value));
}

// Fiche de prise en charge à un seul champ : deux PC s'y notaient « A / B », et sa tâche le redit dans le ticket.
$t = $ticket('<p>Dépôt de deux PC</p>');
$DB->insert('glpi_plugin_rp_dataclient', ['id_ticket' => $t, 'serial_number' => '5CG1234ABC / PF2ABCDE']);
$suivi($t, '<div><strong>1) Numéro de série : </strong>5CG1234ABC / PF2ABCDE</div><div><strong>2) Marque / Modèle : </strong>HP ProBook</div>');
$check('fiche à deux numéros : deux matériels, pas trois', $serials(PluginRpTicketInfo::detectAll($t)) === ['5CG1234ABC', 'PF2ABCDE'], $pairs($t));
$check('fiche à deux numéros : detect() la rend telle quelle', PluginRpTicketInfo::detect($t)['serial'] === '5CG1234ABC / PF2ABCDE', PluginRpTicketInfo::detect($t));

$t = $ticket('SN : 5CG1234ABC');
$link($t, $computer(['serial' => '', 'otherserial' => 'INV-00078', 'marque' => 'Dell', 'modele' => 'Latitude 5440']));
$rows = PluginRpTicketInfo::detectAll($t);
$check('numéro d\'inventaire et numéro de série du même PC : une ligne', $pairs($t) === ['5CG1234ABC/Dell/Latitude 5440'] && $rows[0]['itemtype'] === 'Computer', $rows);

$t = $ticket("SN : ciaaa 0009\nSN : CIAAA0010");
$link($t, $computer(['serial' => 'CIAAA0010', 'marque' => 'HP', 'modele' => 'EliteBook']));
$rows = PluginRpTicketInfo::detectAll($t);
$check('même numéro dans deux sources : une seule ligne, avec sa marque', count(array_filter($rows, static fn($r) => $r['serial'] === 'CIAAA0010')) === 1
    && $rows[0]['marque'] === 'HP', $rows);

$t = $ticket('<p>PC sans étiquette, inventaire INV-00077</p>');
$link($t, $computer(['serial' => '', 'otherserial' => 'INV-00077']));
$rows = PluginRpTicketInfo::detectAll($t);
$check('numéro d\'inventaire : proposé, mais signalé comme tel', count($rows) === 1 && $rows[0]['serial'] === 'INV-00077'
    && $rows[0]['source'] === PluginRpMateriel::SOURCE_INVENTAIRE, $rows);

// --- Envoi du formulaire ----------------------------------------------------------------------------------------
$check('envoi sans champ matériel : null', PluginRpMateriel::fromPost(['prep_travaux' => 'x'], 'prep') === null);
$check('envoi vide : liste vide, pas null', PluginRpMateriel::fromPost(['prep_materiels' => [['serial' => ' ', 'marque' => '']]], 'prep') === []);
$rows = PluginRpMateriel::fromPost(['prep_serial' => ' ABC1234 ', 'prep_marque' => 'Dell'], 'prep');
$check('champs d\'avant (hors ligne) : compris', count($rows) === 1 && $rows[0]['serial'] === 'ABC1234' && $rows[0]['marque'] === 'Dell', $rows);
$rows = PluginRpMateriel::fromPost(['rp_materiels' => ['5' => ['serial' => 'ABC1234'], '1001' => ['serial' => 'abc 1234', 'marque' => 'HP'],
                                                       '1002' => ['serial' => "DEF\u{200B}5678\r"]]], 'rp');
$check('doublon réuni, caractères invisibles retirés', $serials($rows) === ['ABC1234', 'DEF5678'] && $rows[0]['marque'] === 'HP', $rows);

// --- Liste confirmée --------------------------------------------------------------------------------------------
$t = $ticket("SN : ABC1234\nSN écran : ECR99999");
$form = PluginRpMateriel::forForm($t);
$check('premier affichage : numéros proposés', $form['detected'] && $serials($form['rows']) === ['ABC1234', 'ECR99999'], $form);
PluginRpMateriel::saveForTicket($t, PluginRpMateriel::cleanList([['serial' => 'ABC1234', 'marque' => 'Dell', 'modele' => 'Latitude']]));
$fresh();
$form = PluginRpMateriel::forForm($t);
$check('numéro d\'écran retiré : il ne revient pas dans la liste', $serials($form['rows']) === ['ABC1234'] && !$form['detected'], $form);
$check('numéro d\'écran retiré : seulement proposé à côté', $serials($form['others']) === ['ECR99999'], $form);
$check('origine retrouvée par le serveur', PluginRpMateriel::getForTicket($t)[0]['source'] === PluginRpMateriel::SOURCE_TEXTE);

// Rapport d'intervention sur deux des trois PC de l'atelier : le troisième reste.
$t = $ticket('<p>Trois PC</p>');
PluginRpPreparation::saveForTicket($t, ['serial' => 'PC000001', 'marque' => 'Dell']);
PluginRpMateriel::saveForTicket($t, PluginRpMateriel::cleanList(['PC000001', 'PC000002', 'PC000003']));
// Un envoi, tel que le générateur le reçoit : la liste est rendue après enregistrement.
$send = static function (int $tid, array $post, string $prefix = 'rp', bool $later = false) use ($fresh): array {
    $fresh();
    $message = PluginRpMateriel::store($tid, $post, $prefix, PluginRpMateriel::fromPost($post, $prefix) ?? [], $later);
    return $message === '' ? PluginRpMateriel::getForTicket($tid) : [['serial' => $message, 'marque' => '', 'modele' => '', 'itemtype' => '', 'source' => '']];
};
$rows = $send($t, ['rp_materiels' => [['serial' => 'pc000002', 'marque' => 'HP'], ['serial' => 'PC000004']]]);
$check('intervention après atelier : ajoute sans retirer', $serials($rows) === ['PC000001', 'PC000002', 'PC000003', 'PC000004'] && $rows[1]['marque'] === 'HP', $rows);

$rows = $send($t, ['rp_materiels' => [['serial' => 'PC000001'], ['serial' => 'PC000009', 'avant' => 'PC000003']]]);
$check('intervention après atelier : un numéro corrigé remplace le sien', $serials($rows) === ['PC000001', 'PC000002', 'PC000009', 'PC000004'], $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => 'PC000099', 'avant' => 'PC000001']]]);
$check('premier numéro corrigé : le rapport d\'atelier le suit', $serials($rows)[0] === 'PC000099' && PluginRpPreparation::getForTicket($t)['serial'] === 'PC000099', $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => 'PC000002', 'avant' => 'PC000099']]]);
$check('numéro corrigé vers un numéro déjà là : pas de doublon', $serials($rows) === ['PC000002', 'PC000009', 'PC000004'], $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => '', 'marque' => 'Écran Iiyama'], ['serial' => '', 'marque' => 'écran', 'modele' => 'iiyama']]]);
$check('ligne sans numéro : ajoutée une seule fois', $serials($rows) === ['PC000002', 'PC000009', 'PC000004', ''] && $rows[3]['marque'] === 'Écran Iiyama', $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => '']]]);
$check('intervention vide après atelier : rien n\'est retiré', count($rows) === 4, $rows);

// Champs d'avant sur un PC dont la marque et le modèle sont connus.
$t = $ticket('<p>Un PC</p>');
PluginRpPreparation::saveForTicket($t, ['serial' => 'EXDELL001', 'marque' => 'Dell']);
$send($t, ['prep_materiels' => [['serial' => 'EXDELL001', 'marque' => 'Dell', 'modele' => 'Latitude 5440']]], 'prep');
$rows = $send($t, ['rp_materiels' => [['serial' => 'EXDELL001', 'marque' => 'Dell Latitude 5440']]]);
$check('marque et modèle dans une seule case : pas de modèle en double', $rows[0]['marque'] === 'Dell' && PluginRpMateriel::brandLabel($rows[0]) === 'Dell Latitude 5440', $rows);
$check('ancienne fiche « Dell Latitude 5440 » : pas de modèle en double',
    PluginRpMateriel::brandLabel(PluginRpMateriel::row(['marque' => 'Dell Latitude 5440', 'modele' => 'Latitude 5440'])) === 'Dell Latitude 5440');

// Intervention sans atelier : la liste envoyée est la bonne, même vide. Un envoi différé, lui, ne retire rien.
$t = $ticket('<p>Chez le client</p>');
$rows = $send($t, ['rp_materiels' => [['serial' => 'FAUX12345'], ['serial' => 'VRAI12345']]]);
$check('intervention seule : enregistrée', $serials($rows) === ['FAUX12345', 'VRAI12345'], $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => 'VRAI12345']]]);
$check('intervention seule : un numéro retiré ne reste pas', $serials($rows) === ['VRAI12345'], $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => 'AUTRE1234', 'marque' => 'HP']], 'sign_replayed' => '1'], 'rp', true);
$check('signature hors ligne envoyée plus tard : elle ajoute seulement', $serials($rows) === ['VRAI12345', 'AUTRE1234'], $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => 'AUTRE1234', 'marque' => 'Dell', 'modele' => 'X']]], 'rp', true);
$check('signature hors ligne : elle ne change pas une marque déjà saisie', $rows[1]['marque'] === 'HP' && $rows[1]['modele'] === 'X', $rows);
$rows = $send($t, ['rp_serial' => 'AUTRE1234', 'rp_marque' => '']);
$check('formulaire d\'avant, un seul champ : les autres PC restent', $serials($rows) === ['VRAI12345', 'AUTRE1234'], $rows);
$rows = $send($t, ['rp_serial' => '', 'rp_marque' => '']);
$check('formulaire d\'avant laissé vide : rien ne change', count($rows) === 2, $rows);
$rows = $send($t, ['rp_materiels' => [['serial' => '', 'marque' => '']]]);
$check('intervention seule : liste vidée', $rows === [], $rows);
$rows = $send($t, ['rp_serial' => 'PF2ABCDE / 5CG1234ABC', 'rp_marque' => 'Lenovo / HP'], 'rp', true);
$check('« A / B » dans le champ d\'avant : deux PC, chacun sa marque', $serials($rows) === ['PF2ABCDE', '5CG1234ABC'] && array_column($rows, 'marque') === ['Lenovo', 'HP'], $rows);
$check('« A / B » avec un commentaire : gardé entier', count(PluginRpMateriel::splitLegacy('PF2ABCDE / 5CG1234ABC portable de prêt', '')) === 1);

// Atelier : l'envoi direct remplace, l'envoi différé complète.
$t = $ticket('<p>Atelier</p>');
PluginRpPreparation::saveForTicket($t, ['serial' => 'ATEL00001', 'marque' => '']);
$send($t, ['prep_materiels' => [['serial' => 'ATEL00001'], ['serial' => 'ATEL00002']]], 'prep');
$rows = $send($t, ['prep_materiels' => [['serial' => 'ATEL00002']]], 'prep');
$check('atelier : la liste envoyée remplace', $serials($rows) === ['ATEL00002'] && PluginRpPreparation::getForTicket($t)['serial'] === 'ATEL00002', $rows);
$rows = $send($t, ['prep_materiels' => [['serial' => 'ATEL00001']]], 'prep', true);
$check('atelier, envoi différé : rien n\'est retiré', $serials($rows) === ['ATEL00002', 'ATEL00001'], $rows);

// Numéro d'inventaire remplacé par celui de l'étiquette : c'est toujours le même PC du parc.
$t = $ticket('<p>PC sans numéro de série dans le parc</p>');
$pc = $computer(['serial' => '', 'otherserial' => 'INV-00099', 'marque' => 'HP']);
$link($t, $pc);
$rows = $send($t, ['prep_materiels' => [['serial' => '5CG9999XYZ', 'marque' => 'HP', 'avant' => 'INV-00099']]], 'prep');
$check('étiquette scannée à la place de l\'inventaire : même PC du parc', (int) ($rows[0]['items_id'] ?? 0) === $pc && $rows[0]['source'] === PluginRpMateriel::SOURCE_SAISIE, $rows);

// Limite.
$t = $ticket('<p>Très gros lot</p>');
PluginRpPreparation::saveForTicket($t, ['serial' => 'GROS00001', 'marque' => '']);
$numbers = static fn(int $from, int $to): array => array_map(static fn(int $i): array => ['serial' => sprintf('GROS%05d', $i)], range($from, $to));
$send($t, ['prep_materiels' => $numbers(1, 99)], 'prep');
$rows = $send($t, ['rp_materiels' => $numbers(98, 103)]);
$check('au-delà de 100 : le reste est refusé, et le message le dit', str_contains($rows[0]['serial'], '100') && str_contains($rows[0]['serial'], '3')
    && count(PluginRpMateriel::getForTicket($t)) === 100, $rows[0]);
$t = $ticket('<p>SN : ' . implode(', ', array_column($numbers(1, 130), 'serial')) . '</p>');
$form = PluginRpMateriel::forForm($t);
$check('130 numéros trouvés : 100 affichés, et l\'écran le sait', count($form['rows']) === 100 && $form['total'] === 130, [count($form['rows']), $form['total']]);

// « Rapports à générer » : personne n'a relu la fenêtre.
$t = $ticket('SN : NONLU0001, NONLU0002');
$check('rapport en masse : un seul numéro imprimé', $serials(PluginRpMateriel::unread($t)) === ['NONLU0001']);
$send($t, ['rp_materiels' => [['serial' => 'NONLU0001'], ['serial' => 'NONLU0002']]]);
$check('rapport en masse : la liste confirmée quand il y en a une', $serials(PluginRpMateriel::unread($t)) === ['NONLU0001', 'NONLU0002']);

$check('l\'API de GLPI ne connaît pas cette table', !is_subclass_of('PluginRpMateriel', 'CommonDBTM'));

// Trente numéros gardés dans l'ordre.
$t = $ticket('<p>Lot</p>');
$many = array_map(static fn(int $i): string => sprintf('LOT%05d', $i), range(1, 30));
PluginRpMateriel::saveForTicket($t, PluginRpMateriel::cleanList($many));
$check('trente numéros : tous, dans l\'ordre', $serials(PluginRpMateriel::getForTicket($t)) === $many);

// Numéro corrigé sur la fiche du PC, dans Contrôle départ : la liste suit.
$t = $ticket('<p>Deux PC</p>');
PluginRpPreparation::saveForTicket($t, ['serial' => 'FAUTE0001', 'marque' => 'HP']);
$send($t, ['prep_materiels' => [['serial' => 'FAUTE0001', 'marque' => 'HP'], ['serial' => 'BON000002']]], 'prep');
PluginRpDepart::ticketChange(['tickets_id' => $t, 'numeros' => ['FAUTE0001' => 'JUSTE0001']]);
$rows = PluginRpMateriel::getForTicket($t);
$check('numéro corrigé ailleurs : la ligne change, avec sa marque', $serials($rows) === ['JUSTE0001', 'BON000002'] && $rows[0]['marque'] === 'HP'
    && PluginRpPreparation::getForTicket($t)['serial'] === 'JUSTE0001', $rows);

// Ticket fusionné : la livraison qui attend une validation suit les PC, et rien n'est créé sur le ticket qui part.
$garde = $t + 1000000;
PluginRpPreparation::saveForTicket($t, ['livraison' => PluginRpPreparation::LIVRAISON_ATTENDUE, 'livraison_users_id' => 2]);
PluginRpDepart::ticketChange(['tickets_id' => $t, 'vers' => $garde]);
$prep = PluginRpPreparation::getForTicket($garde) ?? [];
$check('ticket fusionné : la livraison en attente passe sur le ticket gardé',
    [(int) PluginRpPreparation::getForTicket($t)['livraison'], (int) ($prep['livraison_users_id'] ?? 0)] === [PluginRpPreparation::LIVRAISON_AUCUNE, 2]
    && (int) ($prep['livraison'] ?? 0) !== PluginRpPreparation::LIVRAISON_AUCUNE
    && countElementsInTable('glpi_tickettasks', ['tickets_id' => $t]) === 0, $prep);
$DB->delete('glpi_plugin_rp_preparations', ['id_ticket' => $garde]);
PluginRpPreparation::saveForTicket($t, ['livraison' => PluginRpPreparation::LIVRAISON_AUCUNE]);
PluginRpDepart::ticketChange(['tickets_id' => $t, 'numeros' => ['INCONNU01' => 'JUSTE0003']]);
$check('numéro absent de la liste : rien n\'est ajouté', $serials(PluginRpMateriel::getForTicket($t)) === ['JUSTE0001', 'BON000002']);
$t = $ticket('<p>PC du parc au mauvais numéro</p>');
$link($t, $computer(['serial' => 'FAUTE0003', 'marque' => 'Dell']));
PluginRpDepart::ticketChange(['tickets_id' => $t, 'numeros' => ['FAUTE0003' => 'JUSTE0003']]);
$check('numéro seulement proposé par le parc : rien n\'est confirmé à la place du technicien', PluginRpMateriel::getForTicket($t) === []
    && $serials(PluginRpMateriel::forForm($t)['rows']) === ['FAUTE0003'], PluginRpMateriel::forForm($t)['rows']);

// Livraison : une seule tâche par ticket. Un PC revenu, ou ajouté après une livraison déjà faite, a la sienne.
$group = $dropdown('glpi_groups', 'Livreurs exemple');
PluginRpConfig::getInstance()->fields['groups_id_livraison'] = $group;
$t     = $ticket('<p>PC à livrer</p>');
$tasks = static fn(array $where = []): int => countElementsInTable('glpi_tickettasks', ['tickets_id' => $t, 'groups_id_tech' => $group] + $where);
$check('livraison : la tâche est créée une seule fois', PluginRpTicketActions::creerLivraison($t, 2, false) && !PluginRpTicketActions::creerLivraison($t, 2, false)
    && !PluginRpTicketActions::creerLivraison($t, 2, false, true) && $tasks() === 1 && !PluginRpTicketActions::livraisonFaite($t), $tasks());
$DB->update('glpi_tickettasks', ['state' => Planning::DONE], ['tickets_id' => $t]);
$check('livraison faite : un rapport régénéré n\'en recrée pas', PluginRpTicketActions::livraisonFaite($t) && !PluginRpTicketActions::creerLivraison($t, 2, false) && $tasks() === 1);
$check('… un PC qui attendait sa validation, si', PluginRpTicketActions::creerLivraison($t, 2, false, true) && $tasks() === 2 && $tasks(['state' => Planning::TODO]) === 1
    && !PluginRpTicketActions::livraisonFaite($t), $tasks());

// RP remis en service : une validation faite pendant son arrêt ne lui a pas été signalée.
if (PluginRpDepart::actif()) {
    include_once dirname(__DIR__, 2) . '/hook.php';
    [$ouvert, $clos] = [$ticket('<p>Livraison en attente</p>'), $ticket('<p>Livraison en attente, ticket clos</p>')];
    foreach ([$ouvert, $clos] as $id) {
        PluginRpPreparation::saveForTicket($id, ['livraison' => PluginRpPreparation::LIVRAISON_ATTENDUE, 'livraison_users_id' => 2]);
    }
    $DB->update('glpi_tickets', ['status' => CommonITILObject::CLOSED], ['id' => $clos]);
    plugin_rp_activate();
    plugin_rp_activate();
    $livraison = static fn(int $id): array => [(int) PluginRpPreparation::getForTicket($id)['livraison'], countElementsInTable('glpi_tickettasks', ['tickets_id' => $id, 'groups_id_tech' => $group])];
    $check('RP réactivé : la livraison qui n\'attend plus rien est créée, une fois', $livraison($ouvert) === [PluginRpPreparation::LIVRAISON_FAITE, 1], $livraison($ouvert));
    $check('… pas sur un ticket clos', $livraison($clos) === [PluginRpPreparation::LIVRAISON_ATTENDUE, 0], $livraison($clos));
}

// Tâche corrigée depuis le rapport par le demandeur du ticket : un ticket résolu le reste.
$t    = $ticket('<p>Ticket résolu</p>');
$task = $DB->insert('glpi_tickettasks', ['tickets_id' => $t, 'users_id' => 2, 'content' => 'avant', 'state' => Planning::DONE]) ? $DB->insertId() : 0;
$DB->insert('glpi_tickets_users', ['tickets_id' => $t, 'users_id' => (int) Session::getLoginUserID(), 'type' => CommonITILActor::REQUESTER]);
$DB->delete('glpi_tickets_users', ['tickets_id' => $t, 'type' => CommonITILActor::ASSIGN]);
$statut = static function (array $more) use ($DB, $t, $task): int {
    $DB->update('glpi_tickets', ['status' => CommonITILObject::SOLVED], ['id' => $t]);
    (new TicketTask())->update(['id' => $task, 'tickets_id' => $t, 'content' => uniqid('après ')] + $more);
    return (int) (Ticket::getById($t)->fields['status']);
};
// Sans l'aide de RP, GLPI 12.0.0 le rouvre ; GLPI 12.0.1 ne le fait plus. Seul le résultat compte ici.
$apres = $statut(PluginRpTicketActions::sansReouverture($t));
$check('tâche corrigée depuis le rapport : le ticket reste résolu', $apres === CommonITILObject::SOLVED, $apres);
$DB->update('glpi_tickets', ['status' => CommonITILObject::WAITING], ['id' => $t]);
$check('… un ticket en attente garde la règle de GLPI', PluginRpTicketActions::sansReouverture($t) === []);

// Pour Contrôle départ : quels tickets portent ce numéro ?
$t = $ticket('<p>Numéro tapé avec une espace</p>');
$DB->insert('glpi_plugin_rp_materiels', ['tickets_id' => $t, 'serial' => '5CG 0000ZX9']);
$u = $ticket('<p>Le même, sans espace</p>');
PluginRpMateriel::saveForTicket($u, PluginRpMateriel::cleanList(['5CG0000ZX9', 'AUTRE00001']));
$check('ticketsDuNumero() : avec ou sans espace, le plus récent d\'abord', PluginRpMateriel::ticketsDuNumero('5cg0000zx9') === [$u, $t]
    && PluginRpMateriel::ticketsDuNumero(' 5CG 0000ZX9 ') === [$u, $t], PluginRpMateriel::ticketsDuNumero('5CG0000ZX9'));
$check('ticketsDuNumero() : le numéro entier, jamais une partie', PluginRpMateriel::ticketsDuNumero('5CG0000ZX') === [] && PluginRpMateriel::ticketsDuNumero('%') === []
    && PluginRpMateriel::ticketsDuNumero('') === []);

// --- API --------------------------------------------------------------------------------------------------------
[$rows, $error] = PluginRpMateriel::fromApi(['ABC1234', ['numero_serie' => 'DEF5678', 'marque' => 'HP', 'modele' => 'ProBook']]);
$check('API : numéros et objets acceptés', $error === '' && $serials($rows) === ['ABC1234', 'DEF5678'] && $rows[1]['modele'] === 'ProBook', $rows);
foreach (['texte' => 'ABC1234', 'objet au lieu d\'une liste' => ['a' => 'ABC1234'], 'numéro manquant' => [['marque' => 'HP']],
          'valeur illisible' => [['numero_serie' => ['x']]], 'trop long' => [str_repeat('A1', 200)],
          'trop de lignes' => array_fill(0, 101, 'ABC1234'), 'liste vide' => []] as $label => $input) {
    [, $error] = PluginRpMateriel::fromApi($input);
    $check("API : refus ($label)", $error !== '');
}

// --- Mise à jour depuis une version à un seul numéro ----------------------------------------------------------------
$t = $ticket('<p>Ancien ticket</p>');
PluginRpPreparation::saveForTicket($t, ['serial' => 'ANCIEN001', 'marque' => 'Dell']);
$check('ancien ticket : son numéro est lu', $serials(PluginRpMateriel::getForTicket($t)) === ['ANCIEN001']);
include_once "$plugin/install/update_3310_340.php";
update_3310_340();
update_3310_340();
$two = $ticket('<p>Ancien ticket à deux PC</p>');
PluginRpPreparation::saveForTicket($two, ['serial' => '5CG1234ABC / PF2ABCDE', 'marque' => 'HP / Lenovo']);
$check('ancien ticket « A / B » : deux PC lus', $serials(PluginRpMateriel::getForTicket($two)) === ['5CG1234ABC', 'PF2ABCDE']);
update_3310_340();
update_3310_340();
$check('mise à jour : « A / B » donne deux lignes, une seule fois', array_map(static fn($r) => $r['serial'] . '/' . $r['marque'], PluginRpMateriel::getForTicket($two))
    === ['5CG1234ABC/HP', 'PF2ABCDE/Lenovo'], PluginRpMateriel::getForTicket($two));
$check('mise à jour rejouée : une seule ligne', countElementsInTable('glpi_plugin_rp_materiels', ['tickets_id' => $t]) === 1);

$DB->rollBack();
echo $failures === 0 ? "\nTout est bon.\n" : "\n$failures échec(s).\n";
exit($failures === 0 ? 0 : 1);
