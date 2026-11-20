<?php
/**
 * Accueil du plugin en modules (même présentation que l'accueil de Print Gestion) : en haut les compteurs de ce qui
 * attend, puis une carte par module avec ses pages. Chaque page d'un module porte une barre « Accueil » suivie des
 * pages de ce module.
 *
 * Trois modules, chacun allumé ou coupé dans les réglages (carte « Activation des modules », comme Print Gestion) :
 * « Rapports » (Tous les rapports), « Rapports à générer », « Signature à distance ». Un module coupé disparaît
 * partout : carte, menu, pages (refusées même par leur adresse), boutons, tâches ; ses lignes de droits sont grisées
 * dans les profils. Un module allumé s'affiche si le profil a le droit d'au moins une de ses pages. L'entrée du menu
 * GLPI (fil d'Ariane, boutons du haut) est construite ici, à partir des mêmes modules.
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginRpHub {

   /** Clés des pages dans le menu du plugin (5e paramètre de Html::header()). */
   const OPT_LIST   = 'rp_list';
   const OPT_REMOTE = 'rp_remote';

   /** Adresse de l'accueil dans le dossier du plugin. */
   const HUB_PATH = '/front/index.php';

   /** Révision de l'entrée du menu : à monter quand ses options changent, les menus gardés en session sont refaits. */
   const MENU_REV = '3';

   /** Interrupteur du module « Rapports » (glpi_configs, contexte « plugin:rp ») ; allumé par défaut. */
   const CFG_REPORTS = 'module_reports';

   /** Les trois modules, dans l'ordre de l'accueil et des réglages. */
   const MODULES = ['reports', 'togenerate', 'remote'];

   /** Libellé d'un module (réglages, onglet du profil). */
   static function moduleLabel(string $key): string {
      switch ($key) {
         case 'reports':
            return __('Rapports', 'rp');
         case 'togenerate':
            return __('Rapports à générer', 'rp');
         case 'remote':
            return __('Signature à distance', 'rp');
      }
      return $key;
   }

   /** Le module est-il allumé dans les réglages ? Un module inconnu est coupé. */
   static function moduleOn(string $key): bool {
      switch ($key) {
         case 'reports':
            static $reports = null;
            if ($reports === null) {
               try {
                  $reports = (string)(Config::getConfigurationValues('plugin:rp', [self::CFG_REPORTS])[self::CFG_REPORTS] ?? '1') !== '0';
               } catch (\Throwable $e) {
                  $reports = true;
               }
            }
            return $reports;
         case 'togenerate':
            return class_exists('PluginRpTogenerate') && PluginRpTogenerate::moduleOn();
         case 'remote':
            return class_exists('PluginRpProof') && PluginRpProof::ready() && PluginRpProof::remoteSwitch();
      }
      return false;
   }

   /** Page d'un module coupé : refusée, quels que soient les droits du profil. */
   static function checkModule(string $key): void {
      if (!self::moduleOn($key)) {
         throw new \Glpi\Exception\Http\AccessDeniedHttpException(
            sprintf(__('Le module « %s » est coupé dans les réglages du plugin.', 'rp'), self::moduleLabel($key))
         );
      }
   }

   // ------------------------------------------------------------------
   // Modules
   // ------------------------------------------------------------------

   /**
    * Les modules, dans l'ordre de l'accueil. Une page : clé (option du menu), libellé, icône, adresse dans le dossier
    * du plugin, droit déjà calculé ; « crumb » : libellé court du fil d'Ariane (GLPI le coupe à 17 caractères) ;
    * « tab » => false pour un geste qui n'est pas une page (il figure sur la carte, ni dans la barre ni dans le menu).
    */
   static function modules(): array {
      // Signature à distance : interrupteur commun aux plugins RP et Gestion, droit « Signature à distance » du profil.
      $remote = class_exists('PluginRpProof') && PluginRpProof::ready()
         && PluginRpProof::remoteSwitch() && PluginRpProof::canFollow();
      $modules = [];
      $modules['reports'] = [
         'label' => __('Rapports', 'rp'),
         'icon'  => 'ti ti-file-text',
         'tabs'  => [[
            'key'     => self::OPT_LIST,
            'label'   => __('Tous les rapports', 'rp'),
            'icon'    => 'ti ti-list',
            'path'    => '/front/cridetail.php',
            'allowed' => self::moduleOn('reports') && Session::haveRight('plugin_rp_liste', READ),
         ]],
      ];
      $togen = [];
      if (class_exists('PluginRpTogenerate')) {
         foreach (PluginRpTogenerate::lists() as $class) {
            if (!class_exists($class)) {
               continue;
            }
            // Les deux listes partagent une entrée du menu, « À générer » (elle ouvre la première permise) : le fil
            // d'Ariane et « Chercher dans le menu » ne montrent pas deux « À générer » ; la barre du module dit laquelle.
            $togen[] = [
               'key'         => $class::tabKey(),
               'label'       => $class::tabLabel(),
               'option'      => PluginRpTogenerate::MENU_OPTION,
               'option_path' => '/front/togenerate.php',
               'option_icon' => 'ti ti-file-plus',
               'crumb'       => __('À générer', 'rp'),
               'icon'        => $class::getIcon(),
               'path'        => $class::pagePath(),
               'class'       => $class,
               'allowed'     => $class::canView(),
            ];
         }
      }
      $modules['togenerate'] = [
         'label' => __('Rapports à générer', 'rp'),
         'icon'  => 'ti ti-file-plus',
         'tabs'  => $togen,
      ];
      $modules['remote'] = [
         'label' => __('Signature à distance', 'rp'),
         'icon'  => 'ti ti-send',
         'tabs'  => [[
            'key'     => self::OPT_REMOTE,
            'label'   => __('Demandes envoyées', 'rp'),
            'icon'    => 'ti ti-mail-forward',
            'path'    => '/front/signrequest.php',
            'allowed' => $remote,
         ]],
      ];
      return $modules;
   }

   /** Modules que ce profil voit, réduits aux pages qu'il peut ouvrir (calculés une fois par page). */
   static function visibleModules(): array {
      static $visible = null;
      if ($visible === null) {
         $visible = [];
         foreach (self::modules() as $key => $module) {
            $module['tabs'] = array_values(array_filter($module['tabs'], static fn(array $t): bool => !empty($t['allowed'])));
            if ($module['tabs'] !== []) {
               $visible[$key] = $module;
            }
         }
      }
      return $visible;
   }

   /** L'accueil s'ouvre-t-il pour ce profil ? (au moins une page d'un module) */
   static function canView(): bool {
      return self::visibleModules() !== [];
   }

   /** Le module visible qui contient cette page, ou null. */
   private static function moduleOf(string $key): ?array {
      foreach (self::visibleModules() as $module) {
         foreach ($module['tabs'] as $t) {
            if ($t['key'] === $key) {
               return $module;
            }
         }
      }
      return null;
   }

   // ------------------------------------------------------------------
   // Menu GLPI
   // ------------------------------------------------------------------

   /** Nom de l'entrée du plugin dans le menu « Gestion ». */
   static function title(): string {
      return __("Rapports d'intervention", 'rp');
   }

   /** Boutons du haut, communs à toutes les pages du plugin. */
   private static function menuLinks(): array {
      $links = [];
      return $links;
   }

   /**
    * Entrée du menu : l'accueil, et une option par page (fil d'Ariane « … / <entrée> / <page> »). Vide sans aucune
    * page permise : l'entrée disparaît du menu.
    */
   static function menuContent(): array {
      $modules = self::visibleModules();
      if ($modules === []) {
         return [];
      }
      $base = PLUGIN_RP_NOTFULL_WEBDIR;
      $menu = [
         'title' => self::title(),
         'page'  => $base . self::HUB_PATH,
         'icon'  => PluginRpCriDetail::getIcon(),
         'links' => self::menuLinks(),
         // Lu par refreshMenu() seulement ; GLPI ignore cette clé.
         'plugin_rp_hub' => self::MENU_REV,
      ];
      foreach ($modules as $module) {
         foreach ($module['tabs'] as $t) {
            $option = $t['option'] ?? $t['key'];
            if (($t['tab'] ?? true) === false || isset($menu['options'][$option])) {
               continue;
            }
            $menu['options'][$option] = [
               'title' => $t['crumb'] ?? $t['label'],
               'page'  => $base . ($t['option_path'] ?? $t['path']),
               'icon'  => $t['option_icon'] ?? $t['icon'],
            ];
         }
      }
      return $menu;
   }

   /**
    * Option du menu à passer à Html::header() pour une page : le fil d'Ariane va jusqu'à la page. Gestion : aucune,
    * le fil s'arrête à « Bons de livraison » — avec un cran de plus, « + Ajouter » et « Signature BL » ne tiennent plus
    * sur la ligne du haut ; la barre du module dit sur quelle page on est.
    */
   static function headerOption(string $option): string {
      return $option;
   }

   /**
    * GLPI garde le menu en session : celui d'avant l'accueil à modules, ou d'une révision plus ancienne, est refait
    * une fois. À appeler avant Html::header().
    */
   static function refreshMenu(): void {
      $entry = $_SESSION['glpimenu']['management']['content'][strtolower('PluginRpCriDetail')] ?? null;
      if (is_array($entry) && ($entry['plugin_rp_hub'] ?? null) !== self::MENU_REV) {
         unset($_SESSION['glpimenu']);
      }
   }

   // ------------------------------------------------------------------
   // Écrans
   // ------------------------------------------------------------------

   /**
    * Barre du module, en haut de chacune de ses pages : « Accueil », puis les pages du module que ce profil peut
    * ouvrir (même présentation que les modules de Print Gestion).
    */
   static function showTabBar(string $active): void {
      $base   = PLUGIN_RP_WEBDIR;
      $module = self::moduleOf($active);
      echo "<style>
.nav.plugin-rp-tabs .nav-link { color: var(--tblr-secondary, #6c757d); padding-left: .75rem; padding-right: .75rem; }
.nav.plugin-rp-tabs .nav-item + .nav-item { margin-left: 0; }
.nav.plugin-rp-tabs .nav-link:hover, .nav.plugin-rp-tabs .nav-link:focus { color: var(--tblr-body-color); }
.nav.plugin-rp-tabs .nav-link.active { color: var(--tblr-body-color); font-weight: 600; }
</style>";
      echo "<div class='card mb-2'><div class='card-body py-2 px-3'>"
         . "<ul class='nav nav-tabs nav-bordered plugin-rp-tabs border-0 flex-wrap mb-0'>";
      echo "<li class='nav-item'><a class='nav-link' href='" . htmlescape($base . self::HUB_PATH) . "'>"
         . "<i class='ti ti-home me-1'></i>" . htmlescape(__('Accueil', 'rp')) . '</a></li>';
      foreach ($module['tabs'] ?? [] as $t) {
         if (($t['tab'] ?? true) === false) {
            continue;
         }
         echo "<li class='nav-item'><a class='nav-link" . ($t['key'] === $active ? ' active' : '') . "' href='"
            . htmlescape($base . $t['path']) . "'><i class='" . htmlescape($t['icon']) . " me-1'></i>"
            . htmlescape($t['label']) . '</a></li>';
      }
      echo '</ul></div></div>';
   }

   /** Compteurs de l'accueil : ce qui attend, chacun ouvre sa liste. Un compteur en échec vaut 0, l'accueil reste. */
   private static function statCards(): array {
      $modules = self::visibleModules();
      $cards   = [];
      if (isset($modules['reports'])) {
         try {
            $table = 'glpi_plugin_rp_cridetails';
            $count = countElementsInTable($table, getEntitiesRestrictCriteria($table));
         } catch (\Throwable $e) {
            Toolbox::logInFile('plugin-rp', 'Accueil (Tous les rapports) : ' . $e->getMessage() . "\n");
            $count = 0;
         }
         $cards[] = ['url' => PLUGIN_RP_WEBDIR . '/front/cridetail.php?reset=reset', 'label' => __('Tous les rapports', 'rp'),
            'count' => $count, 'color' => 'primary', 'icon' => 'ti ti-list'];
      }
      foreach ($modules['togenerate']['tabs'] ?? [] as $t) {
         $class   = $t['class'];
         $cards[] = [
            'url'     => PLUGIN_RP_WEBDIR . $t['path'] . '?reset=reset',
            'label'   => sprintf(__('%s à générer', 'rp'), $class::tabLabel()),
            'tooltip' => __("Tickets terminés qui n'ont pas encore ce rapport (liste telle qu'elle s'ouvre)", 'rp'),
            'count'   => $class::pendingCount(),
            'color'   => $class::reportType() === 2 ? 'warning' : 'success',
            'icon'    => $class::getIcon(),
         ];
      }
      if (isset($modules['remote']) && ($card = PluginRpProof::statCard()) !== null) {
         $cards[] = $card;
      }
      return $cards;
   }

   /** L'accueil : compteurs, puis une carte par module (ses pages, et ses gestes). */
   static function showHub(): void {
      $cards = self::statCards();
      if ($cards !== []) {
         echo "<div class='card mb-3' id='pluginrpHubStats'><div class='card-body py-2 px-3 d-flex flex-wrap align-items-center'>";
         foreach ($cards as $i => $c) {
            $title = trim((string)($c['tooltip'] ?? '')) !== '' ? $c['tooltip'] : $c['label'];
            echo ($i > 0 ? "<div class='vr mx-3 my-1'></div>" : '')
               . "<a href='" . htmlescape($c['url']) . "' class='d-flex align-items-center gap-2 text-decoration-none text-reset py-1' title='" . htmlescape($title) . "'>"
               . "<span class='avatar avatar-sm bg-" . htmlescape($c['color']) . "-lt'><i class='" . htmlescape($c['icon']) . "'></i></span>"
               . "<span class='d-flex flex-column lh-sm'><span class='h2 fw-bold mb-0'>" . (int)$c['count'] . '</span>'
               . "<span class='text-muted small'>" . htmlescape($c['label']) . '</span></span></a>';
         }
         echo '</div></div>';
      }

      $base = PLUGIN_RP_WEBDIR;
      echo "<h4 class='mb-2'>" . htmlescape(__('Modules', 'rp')) . '</h4>';
      echo "<div class='row g-3'>";
      foreach (self::visibleModules() as $key => $module) {
         echo "<div class='col-md-6 col-xl-4' data-module='" . htmlescape($key) . "'><div class='card h-100'>"
            . "<div class='card-header d-flex align-items-center'><i class='" . htmlescape($module['icon']) . " me-2 fs-2 text-secondary'></i>"
            . "<h3 class='card-title mb-0'>" . htmlescape($module['label']) . '</h3></div>'
            . "<div class='list-group list-group-flush'>";
         foreach ($module['tabs'] as $t) {
            echo "<a href='" . htmlescape($base . $t['path']) . "' class='list-group-item list-group-item-action d-flex align-items-center'>"
               . "<i class='" . htmlescape($t['icon']) . " me-2 text-muted'></i>" . htmlescape($t['label'])
               . "<i class='ti ti-chevron-right ms-auto text-muted'></i></a>";
         }
         echo '</div></div></div>';
      }
      echo '</div>';
   }

   // ------------------------------------------------------------------
   // Configuration : carte « Activation des modules »
   // ------------------------------------------------------------------

   /** Ce qui disparaît quand le module est coupé (bulle d'aide des réglages). */
   private static function moduleHelp(string $key): string {
      switch ($key) {
         case 'reports':
            return __("Tableau « Tous les rapports » : les rapports produits, leur renvoi par mail, leur suppression et la supervision des rapports en attente. Coupé : le tableau, son entrée de menu et sa carte d'accueil disparaissent ; les rapports se produisent toujours depuis le ticket.", 'rp');
         case 'togenerate':
            return __("Listes « Rapports hotline » et « Rapports d'intervention » à générer, avec la génération en masse. Coupé : les listes, leur entrée de menu et leurs cartes d'accueil disparaissent.", 'rp');
         case 'remote':
            return __("Signature d'un rapport seul par le client, à distance, par mail. Coupé : le bouton « Faire signer à distance », la liste des demandes, sa carte, l'envoi groupé et les relances disparaissent ; les demandes en attente sont annulées (le lien du client ne fonctionne plus).", 'rp');
      }
      return '';
   }

   /** Carte « Activation des modules » de la configuration du plugin : un interrupteur par module. */
   static function showConfig(): void {
      $pending = (self::moduleOn('remote') && class_exists('PluginRpProof')) ? PluginRpProof::pendingTotal() : 0;
      echo "<div class='card mb-3 rp-config-card'>"
         . "<div class='card-header rp-config-card-header bg-blue-lt'><h3 class='card-title text-blue mb-0'>"
         . htmlescape(__('Activation des modules', 'rp')) . '</h3></div>'
         . "<div class='card-body'><p class='text-muted mb-3'>"
         . htmlescape(__("Allumez seulement ce que vous utilisez. Un module coupé disparaît partout (menu, accueil, pages, boutons, tâches) et ses lignes de droits sont grisées dans les profils ; ses données restent.", 'rp'))
         . "</p><div class='row g-3'>";
      foreach (self::MODULES as $key) {
         $id    = 'rp_module_' . $key;
         $on    = self::moduleOn($key);
         $extra = $key === 'remote' ? " data-pending='" . (int)$pending . "' data-was-on='" . ($on ? 1 : 0) . "'" : '';
         echo "<div class='col-md-4'><div class='form-check form-switch'>"
            . "<input type='hidden' name='" . $id . "' value='0'>"
            . "<input type='checkbox' class='form-check-input' id='" . $id . "' name='" . $id . "' value='1'" . ($on ? ' checked' : '') . $extra . '>'
            . "<label class='form-check-label' for='" . $id . "'>" . htmlescape(self::moduleLabel($key))
            . " <i class='fa-solid fa-circle-info text-secondary ms-1' data-bs-toggle='tooltip' data-bs-placement='top' title=\"" . htmlescape(self::moduleHelp($key)) . "\"></i>"
            . '</label></div></div>';
      }
      echo '</div></div></div>';
      // Couper la signature à distance annule les demandes en attente : confirmation, avec leur nombre.
      $question = __("%d demande(s) de signature à distance attendent la réponse du client. Couper le module les annule : le lien envoyé au client ne fonctionnera plus. Continuer ?", 'rp');
      echo "<script>
(function () {
   var box = document.getElementById('rp_module_remote');
   if (!box || !box.form) { return; }
   box.form.addEventListener('submit', function (e) {
      var pending = parseInt(box.getAttribute('data-pending') || '0', 10);
      if (box.getAttribute('data-was-on') === '1' && !box.checked && pending > 0
          && !window.confirm(" . json_encode($question) . ".replace('%d', pending))) {
         e.preventDefault();
         box.checked = true;
      }
   });
})();
</script>";
   }

   /** Enregistre les interrupteurs postés par la page de configuration ; le menu de la session est refait. */
   static function saveConfig(array $post): void {
      try {
         if (isset($post['rp_module_reports'])) {
            Config::setConfigurationValues('plugin:rp', [self::CFG_REPORTS => (int)$post['rp_module_reports'] === 1 ? 1 : 0]);
         }
         if (isset($post['rp_module_togenerate']) && class_exists('PluginRpTogenerate')) {
            Config::setConfigurationValues('plugin:rp', [PluginRpTogenerate::CFG_MODULE => (int)$post['rp_module_togenerate'] === 1 ? 1 : 0]);
         }
         if (isset($post['rp_module_remote']) && class_exists('PluginRpProof') && PluginRpProof::ready()) {
            $cancelled = PluginRpProof::setRemoteSwitch((int)$post['rp_module_remote'] === 1);
            if ($cancelled > 0) {
               Session::addMessageAfterRedirect(htmlescape(sprintf(
                  __('Signature à distance coupée : %d demande(s) en attente annulée(s).', 'rp'), $cancelled
               )), false, INFO);
            }
         }
         unset($_SESSION['glpimenu']);
      } catch (\Throwable $e) {
         Toolbox::logInFile('plugin-rp', 'Configuration (modules) : ' . $e->getMessage() . "\n");
      }
   }
}
