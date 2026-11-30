<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access directly to this file");
}

/**
 * Documents liés à un rapport : onglet « Documents liés », bouton « Document lié » de la fiche, et rappel dans la fiche d'un
 * document GLPI.
 *
 * Les liens sont ceux de GLPI (glpi_documents_items, type PluginRpCriDetail déclaré dans `document_types`) : un lien posé depuis
 * l'onglet se voit dans GLPI → Documents → « Éléments rattachés », et l'inverse.
 *
 * Le PDF du rapport lui-même n'est pas un document lié : il a déjà son bouton sur la fiche (`id_documents`). La fiche de ce
 * document dit à qui il appartient (documentNote()), sans lien à tenir à jour.
 *
 * Droits : voir = lecture de la liste, et lecture des documents de GLPI ; ajouter, associer, dissocier = modification de
 * la liste (PluginRpCriDetail::canAddItem()).
 */
class PluginRpLinkeddoc extends CommonGLPI
{
   static function getTypeName($nb = 0)
   {
      return _n('Document lié', 'Documents liés', $nb, 'rp');
   }

   static function getIcon()
   {
      return 'ti ti-paperclip';
   }

   /**
    * Documents liés de la fiche, visibles de l'utilisateur, sans son propre PDF.
    *
    * @return array identifiant du lien (glpi_documents_items) => document
    */
   public static function links(CommonDBTM $item): array
   {
      global $DB;

      if ($item->isNewItem() || !Document::canView()) {
         return [];
      }
      $criteria            = Document_Item::getDocumentForItemRequest($item, ['assocdate DESC']);
      $criteria['WHERE'][] = ['NOT' => ['glpi_documents.id' => (int)($item->fields['id_documents'] ?? 0)]];
      $criteria['WHERE'][] = ['glpi_documents.is_deleted' => 0];
      $out = [];
      foreach ($DB->request($criteria) as $row) {
         $out[(int)$row['assocID']] = $row;
      }
      return $out;
   }

   /** Bouton de la fiche : rien sans document lié ; le document s'il n'y en a qu'un, sinon l'onglet. */
   public static function button(CommonDBTM $item): string
   {
      global $CFG_GLPI;

      $links = self::links($item);
      if ($links === []) {
         return '';
      }
      $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
      $doc = reset($links);
      if (count($links) > 1) {
         $url   = $item::getFormURLWithID((int)$item->getID()) . '&forcetab=' . urlencode(self::class . '$1');
         $label = sprintf(__('Documents liés (%d)', 'rp'), count($links));
         $extra = '';
      } else {
         $url = (string)($doc['filename'] ?? '') !== ''
            ? $CFG_GLPI['root_doc'] . '/front/document.send.php?docid=' . (int)$doc['id']
            : ((string)($doc['link'] ?? '') !== ''
               ? Toolbox::formatOutputWebLink((string)$doc['link'])
               : Document::getFormURLWithID((int)$doc['id']));
         $label = __('Document lié', 'rp');
         $extra = " target='_blank' rel='noopener' title='" . $esc($doc['name']) . "'";
      }
      return "&nbsp;<a class='btn btn-outline-secondary my-1' data-linked-docs='" . count($links) . "' href='" . $esc($url) . "'" . $extra
         . "><i class='ti ti-paperclip me-1'></i>" . $esc($label) . "</a>";
   }

   function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
   {
      if (!$item instanceof PluginRpCriDetail || $item->isNewItem() || !$item->canViewItem() || !Document::canView()) {
         return '';
      }
      $nb = !empty($_SESSION['glpishow_count_on_tabs']) ? count(self::links($item)) : 0;
      return self::createTabEntry(self::getTypeName(2), $nb, $item::class, self::getIcon());
   }

   static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
   {
      if (!$item instanceof PluginRpCriDetail || !$item->canViewItem() || !Document::canView()) {
         return false;
      }
      // Ajouter un fichier, ou associer un document de GLPI : le formulaire natif.
      Document_Item::showAddFormForItem($item, 0, ['rand' => mt_rand()]);
      self::showList($item);
      return true;
   }

   /** La liste native (nom, fichier, lien, rubrique, entité, date, « Dissocier » en action de masse), sans le PDF de la fiche. */
   private static function showList(CommonDBTM $item): void
   {
      $canedit  = $item->canAddItem('Document');
      $document = new Document();
      $headings = [];
      $entries  = [];
      foreach (self::links($item) as $assoc_id => $data) {
         $name = $download = htmlspecialchars(NOT_AVAILABLE, ENT_QUOTES, 'UTF-8');
         if ($document->getFromDB((int)$data['id'])) {
            $name     = $document->getLink();
            $download = $document->getDownloadLink($item);
         }
         Session::addToNavigateListItems(Document::class, (int)$data['id']);
         $category             = (int)$data['documentcategories_id'];
         $headings[$category] ??= Dropdown::getDropdownName('glpi_documentcategories', $category);
         $entries[] = [
            'itemtype'  => Document_Item::class,
            'id'        => $assoc_id,
            'name'      => $name,
            'filename'  => $download,
            'link'      => !empty($data['link'])
               ? "<a target='_blank' rel='noopener' href='" . htmlspecialchars(Toolbox::formatOutputWebLink((string)$data['link']), ENT_QUOTES, 'UTF-8') . "'>"
                  . htmlspecialchars((string)$data['link'], ENT_QUOTES, 'UTF-8') . '</a>'
               : '',
            'headings'  => $headings[$category],
            'entity'    => $data['entity'],
            'assocdate' => $data['assocdate'],
         ];
      }
      \Glpi\Application\View\TemplateRenderer::getInstance()->display('components/datatable.html.twig', [
         'is_tab'              => true,
         'nofilter'            => true,
         'columns'             => [
            'name'      => __('Name'),
            'filename'  => __('File'),
            'link'      => __('Web link'),
            'headings'  => __('Heading'),
            'entity'    => Entity::getTypeName(1),
            'assocdate' => _n('Date', 'Dates', 1),
         ],
         'formatters'          => ['name' => 'raw_html', 'filename' => 'raw_html', 'link' => 'raw_html', 'assocdate' => 'datetime'],
         'entries'             => $entries,
         'total_number'        => count($entries),
         'filtered_number'     => count($entries),
         'showmassiveactions'  => $canedit,
         'massiveactionparams' => ['num_displayed' => count($entries), 'container' => 'mass' . self::class . mt_rand()],
      ]);
   }

   /** Fiche d'un document GLPI, « Éléments rattachés » : de quel rapport il est le PDF. */
   public static function documentNote(array $params): void
   {
      global $DB;

      $item    = $params['item'] ?? null;
      $options = $params['options'] ?? [];
      if (!$item instanceof Document || $item->isNewItem()
         || ($options['itemtype'] ?? '') !== Document_Item::class || (int)($options['tabnum'] ?? 0) !== 1
         || !PluginRpCriDetail::canView()) {
         return;
      }
      $links = [];
      foreach ($DB->request([
         'SELECT' => ['id'],
         'FROM'   => PluginRpCriDetail::getTable(),
         'WHERE'  => ['id_documents' => (int)$item->getID()],
         'ORDER'  => ['id DESC'],
         'LIMIT'  => 20,
      ]) as $row) {
         $owner = new PluginRpCriDetail();
         if ($owner->getFromDB((int)$row['id']) && $owner->canViewItem()) {
            $links[] = $owner->getLink();
         }
      }
      if ($links !== []) {
         echo "<div class='alert alert-info d-flex align-items-center mb-3'><i class='ti ti-file-check me-2'></i><span>"
            . htmlspecialchars(count($links) > 1 ? __('PDF des rapports', 'rp') : __('PDF du rapport', 'rp'), ENT_QUOTES, 'UTF-8')
            . ' ' . implode(', ', $links) . '</span></div>';
      }
   }

   /** Lien refusé à qui ne peut pas modifier la fiche, d'où qu'il le pose (onglet, GLPI → Documents, action de masse). */
   public static function beforeAdd(CommonDBTM $link): void
   {
      if (!is_array($link->input) || ($link->input['itemtype'] ?? '') !== PluginRpCriDetail::class
         || !Session::getLoginUserID(false) || Session::isCron() || Session::haveRight(PluginRpCriDetail::$rightname, UPDATE)) {
         return;
      }
      Session::addMessageAfterRedirect(htmlspecialchars(__('Lier un document demande le droit de modifier les rapports.', 'rp'), ENT_QUOTES, 'UTF-8'), true, ERROR);
      $link->input = false;
   }

   /** Même règle pour dissocier ou modifier un lien existant (Hooks::ITEM_CAN). */
   public static function beforeChange(CommonDBTM $link): void
   {
      if (in_array((int)($link->right ?? 0), [UPDATE, DELETE, PURGE], true) && ($link->fields['itemtype'] ?? '') === PluginRpCriDetail::class
         && !Session::haveRight(PluginRpCriDetail::$rightname, UPDATE)) {
         $link->right = 0;
      }
   }

   /** Ce document est-il lié, en document lié, à une autre fiche que celle qu'on supprime ? */
   public static function isLinkedElsewhere(int $documents_id, int $except_id): bool
   {
      return $documents_id > 0 && countElementsInTable(Document_Item::getTable(), [
         'documents_id' => $documents_id,
         'OR'           => [
            ['itemtype' => 'PluginGestionSurvey'],
            ['itemtype' => PluginRpCriDetail::class, 'NOT' => ['items_id' => $except_id]],
         ],
      ]) > 0;
   }
}
