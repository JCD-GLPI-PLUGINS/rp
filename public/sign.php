<?php
/**
 * Page de signature à distance : ouverte par le client depuis le lien reçu par e-mail, sans compte GLPI.
 *
 * Aucun droit GLPI n'est donné ici. Tout le contrôle est dans PluginRpProof::publicPage() : jeton du
 * lien (256 bits, gardé haché), code à 6 chiffres reçu par e-mail, puis témoin propre à la demande.
 */
define('NOLOGIN', 1);
define('NOHEADER', 1);
define('NOTOKENRENEWAL', 1);
require GLPI_ROOT . '/inc/includes.php';
PluginRpProof::publicPage();
