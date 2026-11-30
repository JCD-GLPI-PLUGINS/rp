<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access directly to this file");
}

/**
 * Pièce jointe du mail d'un rapport.
 *
 * La file d'attente de GLPI joint TOUS les documents rattachés à un objet. Le PDF du rapport est donc rattaché à cet
 * objet-ci (même table, même identifiant que le rapport), et lui seul : les documents liés au rapport
 * (PluginRpLinkeddoc) restent sur le rapport et ne partent jamais au client.
 *
 * Jamais affiché ni proposé nulle part : canView() rend toujours faux.
 */
class PluginRpMailDocument extends CommonDBTM
{
   public static function getTable($classname = null)
   {
      return 'glpi_plugin_rp_cridetails';
   }

   static function getTypeName($nb = 0)
   {
      return __('Pièce jointe du mail', 'rp');
   }

   static function canView(): bool
   {
      return false;
   }
}
