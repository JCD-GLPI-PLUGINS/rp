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
 *  - libellés de la configuration sans coquilles ; aucune adresse de serveur interne dans le code ;
 *  - carte « Signature déportée » de Gestion (3.3.8) : règle de Gestion, appelée derrière method_exists ;
 *  - script de Gestion (scripts_gestion.js, window.GLPI_PLUG_RP) dans la fenêtre RP (3.3.8) : seulement si Gestion
 *    est utilisable (pluginRpGestionUsable()), pas dès que Gestion est actif ;
 *  - Scanner / Rechercher (3.3.8) : un bon trouvé par son numéro n'est montré que s'il est accessible (règle de
 *    Gestion : son ticket lisible, sinon son entité) ;
 *  - rapports hotline à générer (3.3.12) : crédit et catégories réglables, repris à la mise à jour, vides à l'installation ;
 *  - aucune fonction déclarée dans une fonction sans garde function_exists() (« Cannot redeclare »).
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

// --- Carte « Signature déportée » de Gestion dans la fenêtre RP (3.3.8) --------------------------------------------
// Le code est lu sans ses commentaires : ils racontent l'historique et ne comptent pas.
$codeOf = static function (string $source): string {
    $out = '';
    foreach (token_get_all($source) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $out .= is_array($t) ? $t[1] : $t;
    }
    return $out;
};
if (!class_exists('PluginRpCri')) {
    include_once "$plugin/inc/cri.class.php";
}
$card = new ReflectionMethod('PluginRpCri', 'canShowGestionRemoteCard');
$lines = file((string) $card->getFileName());
$body = $codeOf("<?php\n" . implode('', array_slice($lines, $card->getStartLine() - 1, $card->getEndLine() - $card->getStartLine() + 1)));
$guard = strpos($body, "method_exists('PluginGestionRemoteSign', 'canTrigger')");
$call  = strpos($body, 'PluginGestionRemoteSign::canTrigger()');
$check('carte tablette : règle de Gestion (Gestion utilisable, puis canTrigger() derrière method_exists)',
    str_contains($body, 'pluginRpGestionUsable()') && $guard !== false && $call !== false && $guard < $call);
$criCode = $codeOf($cri);
$check('carte tablette : la fenêtre ne l\'affiche que par canShowGestionRemoteCard()',
    str_contains($criCode, 'if (self::canShowGestionRemoteCard())') && substr_count($criCode, "'RemoteSignatureOn'") === 1);
if (!function_exists('pluginRpGestionUsable')) {
    include_once "$plugin/setup.php";
}
try {
    $shown = $card->invoke(null);
    $err = '';
} catch (Throwable $e) {
    $shown = true;
    $err = $e->getMessage();
}
$check('carte tablette : sans utilisateur connecté, cachée, sans erreur', $shown === false, $err);

// --- Script de Gestion dans la fenêtre RP (3.3.8) --------------------------------------------------------------------
// Module « Bons de livraison » coupé, Gestion ne charge pas scripts_gestion.js. La fenêtre RP le chargeait encore dès
// que Gestion était actif (Plugin::isPluginActive) : le script lançait à l'ouverture d'un ticket un appel à
// auto_associate_bl.php, refusé (403). Chaque mention de ce script et de window.GLPI_PLUG_RP dans le code de la fenêtre
// (hors commentaires) doit être dans un bloc dont la condition appelle pluginRpGestionUsable().
$ifCondition = static function (string $before): string {   // condition du « if (…) » qui finit $before, sinon ''
    $s = rtrim($before);
    if ($s === '' || substr($s, -1) !== ')') {
        return '';
    }
    for ($i = strlen($s) - 1, $depth = 0; $i >= 0; $i--) {
        if ($s[$i] === ')') {
            $depth++;
        } elseif ($s[$i] === '(' && --$depth === 0) {
            break;
        }
    }
    return $i >= 0 && preg_match('/\b(else)?if\s*$/', substr($s, 0, $i)) === 1 ? substr($s, $i + 1, -1) : '';
};
$guarded = static function (string $source, array $needles) use ($ifCondition): array {
    $found = [];
    $stack = [];   // condition du « if » qui ouvre chaque accolade encore ouverte ('' si ce n'est pas un if)
    $prefix = '';
    foreach (token_get_all($source) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $text = is_array($t) ? $t[1] : $t;
        if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $stack[] = $ifCondition(substr($prefix, -2000));
        } elseif ($t === '}') {
            array_pop($stack);
        } else {
            foreach ($needles as $needle) {
                if (str_contains($text, $needle)) {
                    $found[] = ['what' => $needle, 'line' => is_array($t) ? $t[2] : 0,
                        'ok' => array_filter($stack, static fn (string $c): bool => str_contains($c, 'pluginRpGestionUsable()')) !== []];
                }
            }
        }
        $prefix .= $text;
    }
    return $found;
};
$uses = $guarded($cri, ['scripts_gestion.js', 'GLPI_PLUG_RP']);
$bad  = array_map(static fn (array $u): string => "{$u['what']} ligne {$u['line']}", array_filter($uses, static fn (array $u): bool => !$u['ok']));
$check('script de Gestion : la fenêtre RP ne le charge que si pluginRpGestionUsable() (module « Bons de livraison » allumé)',
    count(array_unique(array_column($uses, 'what'))) === 2 && $bad === [], $bad === [] ? count($uses) . ' mention(s)' : implode(', ', $bad));

// --- Scanner / Rechercher (3.3.8) : un bon trouvé par son numéro n'est montré que s'il est accessible -------------
// Règle de Gestion (PluginGestionCri::canAccessBl : ticket lisible, sinon entité du bon), reprise par
// rp_scan_bl_visible() pour un Gestion qui ne l'a pas. Avant : tout bon, quel que soit son client (nom, état, ticket).
$scan = $codeOf((string) file_get_contents("$plugin/ajax/scan.php"));
$check('scanner : chaque bon trouvé par son numéro passe rp_scan_bl_visible() avant d\'être montré',
    substr_count($scan, 'rp_scan_bl_result($row,') === 2
    && preg_match_all('/if \(!rp_scan_bl_visible\(\$row\)\) \{.{0,160}?continue;\s*\}\s*\$results\[\] = rp_scan_bl_result\(\$row,/s', $scan) === 2
    && preg_match_all("/'SELECT'\s*=>\s*\['id', 'bl', 'bl_number', 'signed', 'tickets_id', 'entities_id'\]/", $scan) === 2);
$check('scanner : rp_scan_bl_visible() suit PluginGestionCri::canAccessBl() quand Gestion l\'a',
    preg_match('/function rp_scan_bl_visible\(array \$row\): bool \{\s*if \(class_exists\(\'PluginGestionCri\'\) && method_exists\(\'PluginGestionCri\', \'canAccessBl\'\)\) \{\s*return PluginGestionCri::canAccessBl\(\$row\);/', $scan) === 1);

// --- Fonctions déclarées dans une fonction : « Cannot redeclare » au second appel dans la même requête ------------
$nested = static function (string $source): array {
    $found = [];
    $tokens = token_get_all($source);
    $prefix = '';
    $depth = 0;
    $bodies = [];   // profondeur d'accolade de chaque corps de fonction ouvert
    $pending = false;
    foreach ($tokens as $i => $t) {
        $text = is_array($t) ? $t[1] : $t;
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        if (is_array($t) && $t[0] === T_FUNCTION) {
            $j = $i + 1;
            while (isset($tokens[$j]) && (is_array($tokens[$j]) ? $tokens[$j][0] === T_WHITESPACE : $tokens[$j] === '&')) {
                $j++;
            }
            if ($bodies !== [] && isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                $name = $tokens[$j][1];
                $guarded = preg_match('/function_exists\(\s*[\'"]' . preg_quote($name, '/') . '[\'"]\s*\)/i', substr($prefix, -400)) === 1;
                $found[] = ['name' => $name, 'line' => $t[2], 'guarded' => $guarded];
            }
            $pending = true;
        } elseif (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
            $depth++;
        } elseif ($t === ';' && $pending) {
            $pending = false;
        } elseif ($t === '{') {
            $depth++;
            if ($pending) {
                $bodies[] = $depth;
                $pending = false;
            }
        } elseif ($t === '}') {
            if ($bodies !== [] && end($bodies) === $depth) {
                array_pop($bodies);
            }
            $depth--;
        }
        $prefix .= $text;
    }
    return $found;
};
$redeclared = [];
$unguarded  = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if (preg_match('#/(vendor|node_modules|\.git|\.github)/#', $path) || !str_ends_with($path, '.php')) {
        continue;
    }
    $rel    = substr($path, strlen(str_replace('\\', '/', $plugin)) + 1);
    $source = (string) file_get_contents($path);
    if (preg_match('/\bfunction\s+isCurrentUserAuthorized\b/i', $codeOf($source))) {
        $redeclared[] = $rel;
    }
    foreach ($nested($source) as $f) {
        if (!$f['guarded']) {
            $unguarded[] = "$rel:{$f['line']} {$f['name']}()";
        }
    }
}
$check('fonctions : isCurrentUserAuthorized() n\'est plus déclarée', $redeclared === [], implode(', ', $redeclared));
$check('fonctions : toute fonction déclarée dans une fonction est gardée par function_exists()', $unguarded === [],
    implode(', ', $unguarded));

// --- Contrôle départ (3.3.12) -------------------------------------------------------------------------------------
// Un PC pas validé ne part pas : le rapport demande avant de produire quoi que ce soit. Et rien ne dépend des tables de
// l'autre plugin, qui reste facultatif.
$cri = $codeOf((string) file_get_contents("$plugin/front/cripdf.form.php"));
$ask = strpos($cri, 'PluginRpDepart::controlerEnvoi(');
$pdf = strpos($cri, 'new PluginRpCriPDF(');
$check('Contrôle départ : cripdf.form.php demande avant de produire le PDF', $ask !== false && $pdf !== false && $ask < $pdf);
$direct = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if (!preg_match('#/(vendor|\.git|\.github|docs)/#', $path) && str_ends_with($path, '.php') && !str_ends_with($path, '/inc/depart.class.php')
        && preg_match('/glpi_plugin_controledepart|PluginControledepart/', $codeOf((string) file_get_contents($path)))) {
        $direct[] = basename($path);
    }
}
$check('Contrôle départ : seule PluginRpDepart l\'appelle, et jamais ses tables', $direct === []
    && !str_contains($codeOf((string) file_get_contents("$plugin/inc/depart.class.php")), 'glpi_plugin_controledepart'), implode(', ', $direct));

// --- Rapports hotline : critères réglables (3.3.12) -----------------------------------------------------------------
require_once "$plugin/install/update_3311_3312.php";
$reglages = static fn(): array => $DB->request(['SELECT' => ['hotline_credit', 'hotline_entite'], 'FROM' => 'glpi_plugin_rp_configs', 'WHERE' => ['id' => 1]])->current() ?? [];
$sansColonnes = static function () use ($DB): void {
    $DB->doQuery('ALTER TABLE `glpi_plugin_rp_configs` DROP `hotline_credit`, DROP `hotline_entite`');
};
$avant = $reglages();
$DB->insert('glpi_entities', ['name' => 'Essai EASI Support', 'completename' => 'Entité racine > Essai EASI Support', 'entities_id' => 0, 'level' => 2]);
$entite = (int) $DB->insertId();
$sansColonnes();
update_3311_3312();
$check('rapports hotline : une mise à jour garde le critère du crédit', ($reglages()['hotline_credit'] ?? null) === 'à Mettre en facturation');
$check('rapports hotline : une entité sans catégorie n\'est pas reprise', (int) ($reglages()['hotline_entite'] ?? 0) === -1);
$DB->insert('glpi_itilcategories', ['name' => 'Essai', 'completename' => 'Essai', 'entities_id' => $entite]);
$categorie = (int) $DB->insertId();
$sansColonnes();
update_3311_3312();
$check('rapports hotline : une mise à jour garde les catégories d\'avant', (int) ($reglages()['hotline_entite'] ?? 0) === $entite, json_encode($reglages()));
$DB->update('glpi_plugin_rp_configs', ['hotline_credit' => '', 'hotline_entite' => -1], ['id' => 1]);
update_3311_3312();
$check('rapports hotline : rejouée, la mise à jour ne revient pas sur un réglage', $reglages() == ['hotline_credit' => '', 'hotline_entite' => -1]);
$sansColonnes();
update_3311_3312(true);
$check('rapports hotline : installation neuve sans critère', $reglages() == ['hotline_credit' => '', 'hotline_entite' => -1]);
$criteres = static function (string $credit, int $entity): array {
    PluginRpConfig::getInstance()->fields = ['hotline_credit' => $credit, 'hotline_entite' => $entity] + PluginRpConfig::getInstance()->fields;
    return array_column(PluginRpHotlinetogenerate::getDefaultSearchRequest()['criteria'], 'value', 'field');
};
$check('rapports hotline : sans réglage, un seul critère', count($criteres('', -1)) === 1);
$check('rapports hotline : le crédit choisi est un critère', in_array('Crédit essai', $criteres('Crédit essai', -1), true));
$check('rapports hotline : une entité que la personne ne voit pas n\'est pas un critère', count($criteres('', 99999999)) === 1);
$DB->delete('glpi_itilcategories', ['id' => $categorie]);
$DB->delete('glpi_entities', ['id' => $entite]);
$DB->update('glpi_plugin_rp_configs', $avant, ['id' => 1]);
$propre = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if (preg_match('/\.(php|twig|js)$/', $path) && !preg_match('#/(vendor|\.git|\.github|docs|lib)/#', $path) && !str_ends_with($path, '/install/update_3311_3312.php')
        && preg_match('/easi ?support|mettre en facturation/i', (string) file_get_contents($path))) {
        $propre[] = basename($path);
    }
}
// GLPI 12 : une photo marquée « Privé » ne s'imprime pas dans le rapport du client.
foreach (['front/cripdf.form.php', 'front/export.massive.php', 'inc/preparation.class.php', 'inc/cri.class.php'] as $rel) {
    $check("photos du ticket : $rel laisse les documents privés", preg_match('/glpi_documents_items.{0,700}?is_private\W+0/s', (string) file_get_contents("$plugin/$rel")) === 1);
}
$check('rapports hotline : plus aucun nom propre à une installation dans le code', $propre === [], implode(', ', $propre));

echo $failures === 0 ? "\nToutes les règles sont respectées.\n" : "\n$failures règle(s) en échec.\n";
exit($failures === 0 ? 0 : 1);
