<?php

include('../../../inc/includes.php');
Session::checkLoginUser();

// Point d'entrée désactivé (sécurité) : aucun appelant dans le plugin (PHP, JS, gabarits, mails).
// Il servait tout fichier de GLPI_DOC_DIR/_plugins/<plugin>/ à tout utilisateur connecté, sans droit
// ni contrôle d'entité, et la branche « seefile » appelait PluginRpCri::send(), qui n'existe pas.
// Les rapports s'ouvrent par front/document.send.php?docid=… (droits natifs de GLPI).
throw new \Glpi\Exception\Http\AccessDeniedHttpException();
