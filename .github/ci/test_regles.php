<?php
/**
 * Règles du plugin RP vérifiées sur un vrai GLPI (base jetable de la CI, plugin installé et activé).
 *
 *  - configuration : chaque requête écrite en dur dans l'écran de configuration ne cite que des colonnes qui
 *    existent (une colonne inconnue faisait planter la page dès que « Permettre la sélection » valait Non) ;
 *  - installation neuve : pied de page vide, sans les coordonnées d'une société ;
 *  - nom du client prérempli depuis le commentaire de l'entité : les retours à la ligne deviennent des espaces ;
 *  - fiche de prise en charge : le mot de passe de session reste sur le PDF signé, jamais dans la tâche publique ;
 *  - fiche de prise en charge en vrai HTML : plus de balises en toutes lettres dans le PDF ni dans la tâche ;
 *  - personne en charge du matériel lue dans le texte du ticket (dont celui de l'app Technicien) ;
 *  - aucune écriture dans GLPI passée par addslashes() (barres obliques visibles : « l'accueil »).
 *  - libellés de la configuration sans coquilles ; aucune adresse de serveur interne dans le code.
 *
 * Usage : php test_regles.php <dossier GLPI>
 */

$glpi = rtrim($argv[1], '/');
chdir($glpi);
require "$glpi/vendor/autoload.php";
$kernel = new \Glpi\Kernel\Kernel();
$kernel->boot();

/** @var DBmysql $DB */
global $DB;

$failures = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$failures): void {
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . ($ok || $detail === '' ? '' : " — $detail") . "\n";
    if (!$ok) {
        $failures++;
    }
};
$plugin = "$glpi/plugins/rp";
$config = (string) file_get_contents("$plugin/inc/config.class.php");

// --- Requêtes de l'écran de configuration ---------------------------------------------------------------------
preg_match_all('/UPDATE glpi_plugin_rp_configs SET (.+?) WHERE id = 1/', $config, $m);
$check('configuration : requêtes trouvées', count($m[1]) >= 4, (string) count($m[1]));
foreach ($m[1] as $set) {
    preg_match_all('/(\w+)\s*=/', $set, $cols);
    foreach ($cols[1] as $col) {
        $check("configuration : colonne « $col » existante", $DB->fieldExists('glpi_plugin_rp_configs', $col));
    }
}
// L'écran de configuration exécute réellement ces requêtes : on les joue sur la base de la CI.
foreach ($m[0] as $sql) {
    try {
        $DB->doQuery($sql);
        $ok = true;
        $err = '';
    } catch (Throwable $e) {
        $ok = false;
        $err = $e->getMessage();
    }
    $check('configuration : « ' . substr($sql, 0, 70) . ' » passe', $ok, $err);
}

// --- Installation neuve : pied de page vide ---------------------------------------------------------------------
$hook = (string) file_get_contents("$plugin/hook.php");
$check('installation : pas d\'adresse de société par défaut', !str_contains($hook, '193 rue') && !str_contains($hook, '03 87 18'));

// --- Nom du client prérempli ------------------------------------------------------------------------------------
$cri = (string) file_get_contents("$plugin/inc/cri.class.php");
$check('nom du client : une seule ligne', str_contains($cri, "\$society = trim(preg_replace('/\\s*\\R\\s*/u', ' ', (string)\$result->comment));"));
$one = trim(preg_replace('/\s*\R\s*/u', ' ', "HOTEL DE VILLE\r\nMairie d'Exempleville"));
$check('nom du client : retours à la ligne remplacés', $one === "HOTEL DE VILLE Mairie d'Exempleville", $one);

// --- Mot de passe de session : sur la fiche PDF signée, jamais dans la tâche publique ------------------------------
if (!function_exists('pluginRpMaskSessionPassword')) {
    include_once "$plugin/setup.php";
}
$check('fiche : fonction de masquage disponible', function_exists('pluginRpMaskSessionPassword'));
if (function_exists('pluginRpMaskSessionPassword')) {
    $samples = [
        'fiche actuelle' => "<div><strong>3) Nom de session : </strong>accueil</div>\n"
            . "<div><strong>4) Mot de passe : </strong>Secret&amp;CI</div>",
        'ancienne fiche' => "&#60;div&#62;&#60;strong&#62;3) Nom de session : &#60;/strong&#62;accueil&#60;/div&#62;"
            . "&#60;div&#62;&#60;strong&#62;4) Mot de passe : &#60;/strong&#62;Secret&amp;CI&#60;/div&#62;",
    ];
    foreach ($samples as $label => $sample) {
        $masked = pluginRpMaskSessionPassword($sample);
        $check("fiche ($label) : mot de passe absent de la tâche", !str_contains($masked, 'Secret'), $masked);
        $check("fiche ($label) : reste de la tâche intact", str_contains($masked, 'accueil') && str_contains($masked, 'voir la fiche PDF'));
    }
}
$pdfform = (string) file_get_contents("$plugin/front/cripdf.form.php");
$check('fiche : création et mise à jour de la tâche masquent le mot de passe',
    substr_count($pdfform, "=> pluginRpMaskSessionPassword(\$content)") === 2);

// --- Fiche de prise en charge : du vrai HTML, plus de balises en toutes lettres dans le PDF ni dans la tâche -----
$check('fiche : plus de balises encodées dans son contenu', !str_contains($pdfform, '&#60;h1&#62;Prise en charge'));
$check('fiche : vraies balises, valeurs échappées', str_contains($pdfform, '"<h1>Prise en charge du matériel le "')
    && str_contains($pdfform, "htmlspecialchars(trim((string)\$value), ENT_QUOTES, 'UTF-8')"));

// --- Personne en charge du matériel lue dans le texte du ticket ------------------------------------------------
// L'app Technicien écrit « Contact: » puis « Nom: » et « Prénom: » à la ligne : le libellé « Nom » était pris pour le
// nom. Les autres écritures doivent donner le même résultat qu'avant.
if (!class_exists('PluginRpTicketInfo')) {
    include_once "$plugin/inc/ticketinfo.class.php";
}
$fill = new ReflectionMethod('PluginRpTicketInfo', 'fillFromText');
$contacts = [
    'app Technicien'        => ["Demande:\nEcran noir\n\nContact:\nNom: Martin\nPrénom: Claire\nTéléphone: 06 00 00 00 01"
                                . "\n\nConnexion:\nUtilisateur: cmartin\nMot de passe: -", 'Claire Martin'],
    'app Technicien (HTML)' => ['<p>Contact:</p><p>Nom: Petit</p><p>Prénom: Lucie</p>', 'Lucie Petit'],
    'contact sur la ligne'  => ["Contact : Jean Dupont\nTél : 06 11 22 33 44", 'Jean Dupont'],
    'contact à la ligne'    => ["Contact :\nSophie Bernard\n03 87 11 22 33", 'Sophie Bernard'],
    'utilisateur'           => ["Bonjour,\nUtilisateur: Paul Durand\nPC portable HS", 'Paul Durand'],
    'sans contact'          => ['Le PC ne démarre plus.', ''],
    // Une fiche déjà faite : sa tâche redonne la personne en charge ; ses libellés ne sont pas des noms.
    'fiche déjà faite'      => ["<h1>Prise en charge du matériel le 08-11-2026 à 20:26</h1>\n"
                                . "<div><strong>3) Nom de session : </strong>accueil</div>\n"
                                . "<div><strong>5) Nom de la personne en charge du matériel : </strong>Claire Exemple</div>\n"
                                . "<div><strong>6) Téléphone / Mail de la personne en charge du matériel : </strong>01 23 45 67 82</div>\n"
                                . "<div><strong>7) L'utilisateur du matériel est différent de la personne l'ayant pris en charge : </strong>Non</div>",
                                'Claire Exemple'],
    'libellé de la fiche'   => ["<div><strong>7) L'utilisateur du matériel est différent de la personne l'ayant pris en charge : </strong>Non</div>", ''],
    'utilisateur du matériel' => ["<div><strong>8) Nom de l'utilisateur du matériel : </strong>Paul Durand</div>", ''],
];
foreach ($contacts as $label => [$content, $expected]) {
    $now = date('Y-m-d H:i:s');
    $DB->insert('glpi_tickets', ['name' => 'Test CI', 'content' => $content, 'entities_id' => 0, 'date' => $now,
                                 'date_creation' => $now, 'date_mod' => $now, 'status' => 1]);
    $tid  = (int) $DB->insertId();
    $info = ['serial' => '', 'marque' => '', 'modele' => '', 'materiel' => '', 'contact_name' => '',
             'contact_coord' => '', 'email' => '', 'phone' => ''];
    $args = [$tid, &$info];
    $fill->invokeArgs(null, $args);
    $DB->delete('glpi_tickets', ['id' => $tid]);
    $check("fiche : personne en charge (« $label »)", $info['contact_name'] === $expected, $info['contact_name']);
    if ($label === 'fiche déjà faite') {
        $check('fiche : coordonnées reprises de la fiche déjà faite', $info['contact_coord'] === '01 23 45 67 82', $info['contact_coord']);
    }
}

// --- Écritures dans GLPI : pas d'addslashes (GLPI 11 et 12 échappent eux-mêmes ; sinon « l\'accueil ») ----------
foreach (['front/cripdf.form.php', 'front/export.massive.php', 'inc/common.class.php'] as $rel) {
    $code = preg_replace('~//[^\n]*~', '', (string) file_get_contents("$plugin/$rel"));
    $check("$rel : aucun addslashes() dans les écritures", !preg_match('/\baddslashes\s*\(/', $code));
}

// --- Libellés et adresses internes ------------------------------------------------------------------------------
foreach (['prisent en charge', 'séléction', 'Possiblité', 'tâches publics', 'tâches privés', 'Seul les', 'Massives Actions'] as $typo) {
    $check("libellés : plus de « $typo »", !str_contains($config, $typo));
}
$internal = [];
$needle = 'zero' . 'bug'; // en deux morceaux : le test ne doit pas se trouver lui-même
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $path = $file->getPathname();
    if (preg_match('#[\\\\/](vendor|\.git|\.github)[\\\\/]#', $path) || !preg_match('/\.(php|js|twig|css)$/', $path)) {
        continue;
    }
    if (str_contains((string) file_get_contents($path), $needle)) {
        $internal[] = substr($path, strlen($plugin) + 1);
    }
}
$check('code : aucune adresse de serveur interne', $internal === [], implode(', ', $internal));

echo $failures === 0 ? "\nToutes les règles sont respectées.\n" : "\n$failures règle(s) en échec.\n";
exit($failures === 0 ? 0 : 1);
