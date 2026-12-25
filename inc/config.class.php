<?php
if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access directly to this file");
}

class PluginRpConfig extends CommonDBTM {

   /** Modèle GLPI du mail au client : retrouvé par ce nom et ce commentaire. */
   private const MAIL_TEMPLATE = 'Rapport PDF';
   private const MAIL_COMMENT  = 'Created by the plugin RP';

   private static $instance;

   function showConfigForm() {

      global $DB, $CFG_GLPI;
      $api_hl_enabled = Config::isHlApiEnabled();
      $api_legacy_enabled = !empty($CFG_GLPI['enable_api']);
      $api_glpi_enabled = $api_hl_enabled || $api_legacy_enabled;
      $api_rootdoc = rtrim((string)($CFG_GLPI['root_doc'] ?? '/glpi'), '/');
      $api_base_url = rtrim((string)($CFG_GLPI['url_base'] ?? ''), '/');
      if ($api_base_url === '') {
         $api_base_url = $api_rootdoc;
      }
      $api_prepare_endpoint = $api_rootdoc . '/plugins/rp/api/ticket_prepare.php';
      $api_generate_endpoint = $api_rootdoc . '/plugins/rp/api/ticket_generate.php';
      $api_sign_endpoint = $api_rootdoc . '/plugins/rp/api/ticket_sign.php';
      $api_token_endpoint = $api_rootdoc . '/api.php/v2.2/token';
      $api_legacy_init_session_endpoint = $api_rootdoc . '/api.php/v1/initSession';
      ob_start();
      if (class_exists('PluginRpHub')) {
         PluginRpHub::showConfig();
      }
      $modules = ob_get_clean();

      $signature = class_exists('PluginRpProof') && PluginRpProof::ready() ? [
         'link_days' => PluginRpProof::linkDays(),
         'remind_count' => PluginRpProof::remindCount(),
         'remind_every' => PluginRpProof::remindEvery(),
         'mail_exclude' => (string)PluginRpProof::cfg('mail_exclude'),
         'tpl_request' => (int)PluginRpProof::cfg('tpl_request'),
         'tpl_code' => (int)PluginRpProof::cfg('tpl_code'),
         'tpl_copy' => (int)PluginRpProof::cfg('tpl_copy'),
         'tpl_notice' => (int)PluginRpProof::cfg('tpl_notice'),
      ] : null;

      if ($this->fields['multi_doc'] == 1) {
         if ($this->fields['multi_display'] == 0) {
            $DB->doQuery("UPDATE glpi_plugin_rp_configs SET multi_display = 5 WHERE id = 1");
            $this->fields['multi_display'] = 5;
         }
      } else {
         $DB->doQuery("UPDATE glpi_plugin_rp_configs SET multi_display = 0 WHERE id = 1");
      }

      if ($this->fields['choice'] != 1) {
         $DB->doQuery("UPDATE glpi_plugin_rp_configs SET check_public_task = 0, check_private_task = 0 WHERE id = 1");
         $DB->doQuery("UPDATE glpi_plugin_rp_configs SET check_public_suivi = 0, check_private_suivi = 0 WHERE id = 1");
      } elseif ($this->fields['use_publictask'] != 0) {
         $DB->doQuery("UPDATE glpi_plugin_rp_configs SET check_private_task = 0 WHERE id = 1");
         $DB->doQuery("UPDATE glpi_plugin_rp_configs SET check_private_suivi = 0 WHERE id = 1");
      }

      $access_rules = [];
      foreach (PluginRpAccess::getPerUserFeatures() as $feature => $data) {
         $rule = PluginRpAccess::getRule($feature) ?? ['mode' => PluginRpAccess::MODE_PROFILE, 'users' => []];
         $access_rules[$feature] = ['label' => $data['label'], 'mode' => $rule['mode'], 'users' => $rule['users']];
      }

      \Glpi\Application\View\TemplateRenderer::getInstance()->display('@rp/config_general.html.twig', [
         'action' => Toolbox::getItemTypeFormURL('PluginRpConfig'),
         'mail_card' => PluginRpMailtemplate::card(self::allMailDefs(), Toolbox::getItemTypeFormURL('PluginRpConfig')),
         'current' => $this->fields,
         'modules' => $modules,
         'signature' => $signature,
         'rapports_hotline' => PluginRpHotlinetogenerate::isAvailable(),
         'access_rules' => $access_rules,
         'access_modes' => [
            PluginRpAccess::MODE_PROFILE => __('Droits du profil GLPI (par défaut)', 'rp'),
            PluginRpAccess::MODE_ALLOW => __('Autoriser les utilisateurs sélectionnés', 'rp'),
            PluginRpAccess::MODE_DENY => __('Refuser les utilisateurs sélectionnés', 'rp'),
         ],
         'tags' => [
            '##document.weblink##' => 'Document : Lien web (PDF)',
            '##ticket.id##' => 'ticket : ID',
            '##ticket.url##' => 'ticket : URL',
            '##ticket.creationdate##' => 'ticket : Date d\'ouverture',
            '##ticket.closedate##' => 'ticket : Date de clôture',
            '##task.time##' => 'Tâche  : Durée des tâches sélectionnées pour le rapport',
            '##ticket.description##' => 'Ticket : Description',
            '##ticket.entity.address##' => 'Entité (Adresse)',
            '##ticket.entity##' => 'Entité (Nom complet)',
            '##ticket.category##' => 'ticket : Catégorie',
            '##ticket.time##' => 'ticket : Durée totale',
            '##ticket.title##' => 'ticket : Titre',
            '##rapport.type.titel##' => 'rapport : Type(Titre)',
            '##rapport.type##' => 'rapport : Type',
            '##rapport.date.creation##' => 'rapport : date de création du rapport',
         ],
         'api_label' => __('API v2 active', 'rp'),
         'api_hl' => $api_hl_enabled,
         'api_legacy' => $api_legacy_enabled,
         'api_docs' => $api_rootdoc . '/plugins/rp/front/api_docs.php',
         'csrf_token' => Session::getNewCSRFToken(true),
      ]);

      if ($api_glpi_enabled): ?>
      <div class="modal fade" id="rpApiDocModal" tabindex="-1" aria-labelledby="rpApiDocModalLabel" aria-hidden="true">
         <div class="modal-dialog modal-lg">
            <div class="modal-content">
               <div class="modal-header">
                  <h5 class="modal-title" id="rpApiDocModalLabel"><?php echo __('Documentation API du plugin RP', 'rp'); ?></h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo __('Fermer', 'rp'); ?>"></button>
               </div>
               <div class="modal-body">
                  <p class="mb-2"><strong><?php echo __('Pré-requis', 'rp'); ?></strong></p>
                  <ul class="mb-3">
                     <li><?php echo __('Activer au moins une API GLPI : v2 (High-Level) ou legacy.', 'rp'); ?></li>
                     <li><?php echo __('Ces endpoints RP acceptent les deux méthodes d authentification.', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Méthode 1 : OAuth v2 (recommandée)', 'rp'); ?></strong></p>
                  <pre class="bg-light p-2 rounded"><code>Authorization: Bearer &lt;access_token_oauth&gt;</code></pre>
                  <ul class="mb-3">
                     <li><?php echo __('Le token OAuth doit etre lie a un utilisateur.', 'rp'); ?></li>
                     <li><?php echo __('En v2.2, utiliser grant_type=password (login + mot de passe GLPI) ou authorization_code.', 'rp'); ?></li>
                     <li><?php echo __('client_credentials seul renverra user_context_required.', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Endpoint OAuth token (GLPI v2.2)', 'rp'); ?></strong></p>
                  <pre class="bg-light p-2 rounded"><code>POST <?php echo htmlspecialchars($api_token_endpoint, ENT_QUOTES, 'UTF-8'); ?></code></pre>

                  <p class="mb-2 mt-3"><strong><?php echo __('Méthode 2 : Legacy v1 (jeton utilisateur)', 'rp'); ?></strong></p>
                  <pre class="bg-light p-2 rounded"><code>App-Token: &lt;app_token_glpi&gt;
Authorization: user_token &lt;user_token_preferences&gt;</code></pre>
                  <p class="mb-2"><strong><?php echo __('Alternative legacy (session)', 'rp'); ?></strong></p>
                  <pre class="bg-light p-2 rounded"><code>POST <?php echo htmlspecialchars($api_legacy_init_session_endpoint, ENT_QUOTES, 'UTF-8'); ?></code></pre>

                  <p class="mb-2"><strong><?php echo __('Rôle des APIs', 'rp'); ?></strong></p>
                  <ul class="mb-3">
                     <li><?php echo __('API GLPI core: lecture complete des tickets (titre, description, etc.).', 'rp'); ?></li>
                     <li><?php echo __('API RP: preparation et generation des PDF (rapport intervention/hotline, fiche prise en charge).', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Endpoints RP', 'rp'); ?></strong></p>
                  <div class="mb-2">
                     <div><code>GET <?php echo htmlspecialchars($api_prepare_endpoint, ENT_QUOTES, 'UTF-8'); ?>?ticket_id=123&document_type=intervention_report</code></div>
                     <small class="text-muted"><?php echo __('Vérifie le ticket, le contexte et les contraintes de génération. Renvoie aussi ticket_name et ticket_description.', 'rp'); ?></small>
                  </div>
                  <div class="mb-3">
                     <div><code>POST <?php echo htmlspecialchars($api_generate_endpoint, ENT_QUOTES, 'UTF-8'); ?></code></div>
                     <small class="text-muted"><?php echo __('Génère un PDF RP (rapport / fiche) depuis un ticket.', 'rp'); ?></small>
                  </div>
                  <div class="mb-3">
                     <div><code>POST <?php echo htmlspecialchars($api_sign_endpoint, ENT_QUOTES, 'UTF-8'); ?></code></div>
                     <small class="text-muted"><?php echo __('Endpoint principal recommande pour la signature rapport. Controle si un BL associe existe et peut lancer BL + rapport selon le mode.', 'rp'); ?></small>
                  </div>

                  <p class="mb-2"><strong><?php echo __('Champs de génération', 'rp'); ?></strong></p>
                  <ul class="mb-3">
                     <li><code>mode</code> : <?php echo __('optionnel (auto|report|both). Defaut: auto.', 'rp'); ?></li>
                     <li><code>ticket_id</code> : <?php echo __('obligatoire.', 'rp'); ?></li>
                     <li><code>document_type</code> : <?php echo __('obligatoire (intervention_report, hotline_report, charge_sheet).', 'rp'); ?></li>
                     <li><code>task_ids</code> : <?php echo __('optionnel, mais au moins une tâche est obligatoire pour intervention_report/hotline_report.', 'rp'); ?></li>
                     <li><code>signer_name</code>, <code>signer_email</code>, <code>mail_to_client</code>, <code>signature</code> : <?php echo __('optionnels.', 'rp'); ?></li>
                     <li><code>followup_ids</code>, <code>description</code>, <code>entity_group</code> : <?php echo __('optionnels.', 'rp'); ?></li>
                     <li><code>include_followups</code>, <code>show_total_time</code>, <code>include_task_images</code>, <code>include_followup_images</code> : <?php echo __('optionnels.', 'rp'); ?></li>
                     <li><code>bl</code> ou <code>survey_id</code> : <?php echo __('optionnels. Utiles en mode both/auto pour signer aussi le BL associe.', 'rp'); ?></li>
                     <li><code>comment</code>, <code>counter_invoice_client</code> : <?php echo __('optionnels. Transmis au flux BL si celui-ci est lance.', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Comportement selon la configuration RP', 'rp'); ?></strong></p>
                  <ul class="mb-3">
                     <li><code>use_publictask=1</code> : <?php echo __('les tâches/suivis privés sont exclus.', 'rp'); ?></li>
                     <li><code>choice=1</code> : <?php echo __('la sélection par défaut suit check_public_task/check_private_task/check_public_suivi/check_private_suivi.', 'rp'); ?></li>
                     <li><?php echo __('Si task_ids/followup_ids sont fournis, ils priorisent la sélection par défaut.', 'rp'); ?></li>
                     <li><?php echo __('Si description n est pas fournie, la description réelle du ticket est utilisée automatiquement.', 'rp'); ?></li>
                     <li><?php echo __('Si include_task_images/include_followup_images ne sont pas fournis, les valeurs ImgTasks/ImgSuivis de la config sont utilisées.', 'rp'); ?></li>
                     <li><?php echo __('En mode auto (ticket_sign), si un BL associe existe et que le plugin Gestion est actif, le flux tente BL + rapport.', 'rp'); ?></li>
                     <li><?php echo __('En mode both, ticket et BL doivent etre associes.', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Ordre des flux conseillés', 'rp'); ?></strong></p>
                  <ul class="mb-3">
                     <li><?php echo __('Cas principal: partir de ticket_sign (plugin RP) pour signer/generer le rapport, puis ajouter la signature BL si association ticket-BL trouvee.', 'rp'); ?></li>
                     <li><?php echo __('Cas inverse (plus rare): partir d un BL via l endpoint Gestion combine_sign en mode auto/both pour lancer aussi la generation rapport si le ticket associe est trouve.', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Erreurs utiles de génération', 'rp'); ?></strong></p>
                  <ul class="mb-3">
                     <li><code>tasks_required</code> : <?php echo __('aucune tâche sélectionnée pour un rapport qui en exige.', 'rp'); ?></li>
                     <li><code>generate_call_failed</code> : <?php echo __('échec du traitement interne RP. Les champs generate_http et generate_response aident au diagnostic.', 'rp'); ?></li>
                  </ul>

                  <p class="mb-2"><strong><?php echo __('Exemple JSON', 'rp'); ?></strong></p>
                  <pre class="bg-light p-2 rounded mb-0"><code>{
  "mode": "auto",
  "ticket_id": 123,
  "document_type": "intervention_report",
  "signer_name": "Client Nom",
  "signer_email": "",
  "mail_to_client": 0,
  "signature": "data:image/png;base64,...",
  "bl": "BL202852",
  "include_followups": 1,
  "show_total_time": 1,
  "include_task_images": 0,
  "include_followup_images": 0
}</code></pre>
               </div>
               <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Fermer', 'rp'); ?></button>
               </div>
            </div>
         </div>
      </div>

      <div class="modal fade" id="rpApiTesterModal" tabindex="-1" aria-labelledby="rpApiTesterModalLabel" aria-hidden="true">
         <div class="modal-dialog modal-xl">
            <div class="modal-content">
               <div class="modal-header">
                  <h5 class="modal-title" id="rpApiTesterModalLabel"><?php echo __('Test API / Authentification RP', 'rp'); ?></h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo __('Fermer', 'rp'); ?>"></button>
               </div>
               <div class="modal-body">
                  <div class="row g-3">
                     <div class="col-md-4">
                        <label for="rpApiTestMode" class="form-label"><?php echo __('Mode de test', 'rp'); ?></label>
                        <select id="rpApiTestMode" class="form-select">
                           <option value="v2_password"><?php echo __('OAuth v2.2 (grant password)', 'rp'); ?></option>
                           <option value="v1_user_token"><?php echo __('Legacy v1 (App-Token + user_token)', 'rp'); ?></option>
                        </select>
                     </div>
                     <div class="col-md-8">
                        <label for="rpApiTestBaseUrl" class="form-label"><?php echo __('Base URL GLPI', 'rp'); ?></label>
                        <input id="rpApiTestBaseUrl"
                               class="form-control"
                               value="<?php echo htmlspecialchars($api_base_url, ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="https://example.tld/glpi">
                     </div>
                     <div class="col-md-4">
                        <label for="rpApiTestTicketId" class="form-label"><?php echo __('Ticket ID de test', 'rp'); ?></label>
                        <input id="rpApiTestTicketId" class="form-control" value="1" placeholder="123">
                     </div>
                     <div class="col-md-4">
                        <label for="rpApiTestDocType" class="form-label"><?php echo __('Type de document', 'rp'); ?></label>
                        <select id="rpApiTestDocType" class="form-select">
                           <option value="intervention_report">intervention_report</option>
                           <option value="hotline_report">hotline_report</option>
                           <option value="charge_sheet">charge_sheet</option>
                        </select>
                     </div>
                  </div>

                  <div id="rpApiTestV2Fields" class="row g-3 mt-1">
                     <div class="col-md-6">
                        <label for="rpApiClientId" class="form-label"><?php echo __('Client ID OAuth', 'rp'); ?></label>
                        <input id="rpApiClientId" class="form-control" placeholder="client_id">
                     </div>
                     <div class="col-md-6">
                        <label for="rpApiClientSecret" class="form-label"><?php echo __('Client secret OAuth', 'rp'); ?></label>
                        <input id="rpApiClientSecret" type="password" class="form-control" placeholder="client_secret">
                     </div>
                     <div class="col-md-6">
                        <label for="rpApiUsername" class="form-label"><?php echo __('Login GLPI', 'rp'); ?></label>
                        <input id="rpApiUsername" class="form-control" placeholder="login">
                     </div>
                     <div class="col-md-6">
                        <label for="rpApiPassword" class="form-label"><?php echo __('Mot de passe GLPI', 'rp'); ?></label>
                        <input id="rpApiPassword" type="password" class="form-control" placeholder="mot de passe">
                     </div>
                  </div>

                  <div id="rpApiTestV1Fields" class="row g-3 mt-1" style="display:none;">
                     <div class="col-md-6">
                        <label for="rpApiAppToken" class="form-label"><?php echo __('App-Token', 'rp'); ?></label>
                        <input id="rpApiAppToken" class="form-control" placeholder="app_token">
                     </div>
                     <div class="col-md-6">
                        <label for="rpApiUserToken" class="form-label"><?php echo __('User token (préférences GLPI)', 'rp'); ?></label>
                        <input id="rpApiUserToken" class="form-control" placeholder="user_token">
                     </div>
                  </div>

                  <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                     <button type="button" class="btn btn-primary" id="rpApiRunTestBtn"><?php echo __('Tester l API', 'rp'); ?></button>
                     <button type="button" class="btn btn-outline-secondary" id="rpApiBuildPsBtn"><?php echo __('Générer script PowerShell', 'rp'); ?></button>
                     <button type="button" class="btn btn-outline-secondary" id="rpApiCopyPsBtn"><?php echo __('Copier le script', 'rp'); ?></button>
                     <button type="button" class="btn btn-outline-secondary" id="rpApiPopupPsBtn"><?php echo __('Ouvrir dans une fenêtre', 'rp'); ?></button>
                  </div>

                  <div class="mt-3">
                     <label for="rpApiPsScript" class="form-label"><?php echo __('Script PowerShell généré', 'rp'); ?></label>
                     <textarea id="rpApiPsScript" class="form-control font-monospace" rows="12"></textarea>
                  </div>

                  <div class="mt-3">
                     <label for="rpApiTestResult" class="form-label"><?php echo __('Résultat du test HTTP', 'rp'); ?></label>
                     <pre id="rpApiTestResult" class="bg-light p-2 rounded small mb-0"></pre>
                  </div>
               </div>
               <div class="modal-footer">
                  <a class="btn btn-secondary" target="_blank" rel="noopener" href="<?php echo htmlescape($api_rootdoc . '/plugins/rp/front/api_docs.php'); ?>"><?php echo __('Voir doc API', 'rp'); ?></a>
                  <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Fermer', 'rp'); ?></button>
               </div>
            </div>
         </div>
      </div>

      <script>
      (function () {
         if (window.rpApiTesterInit) {
            return;
         }
         window.rpApiTesterInit = true;

         const get = (id) => document.getElementById(id);
         const modeEl = get('rpApiTestMode');
         const resultEl = get('rpApiTestResult');
         const scriptEl = get('rpApiPsScript');

         const fields = {
            baseUrl: get('rpApiTestBaseUrl'),
            ticketId: get('rpApiTestTicketId'),
            docType: get('rpApiTestDocType'),
            clientId: get('rpApiClientId'),
            clientSecret: get('rpApiClientSecret'),
            username: get('rpApiUsername'),
            password: get('rpApiPassword'),
            appToken: get('rpApiAppToken'),
            userToken: get('rpApiUserToken'),
            v2Box: get('rpApiTestV2Fields'),
            v1Box: get('rpApiTestV1Fields')
         };

         const escPs = (value) => String(value ?? '').replace(/'/g, "''");
         const normalizeBase = (txt) => String(txt ?? '').trim().replace(/\/+$/, '');
         const absolutizeBase = (txt) => {
            const base = normalizeBase(txt);
            if (base.startsWith('/')) {
               return window.location.origin + base;
            }
            return base;
         };
         const setResult = (txt) => {
            resultEl.textContent = String(txt ?? '');
         };
         const setMode = () => {
            const v2 = modeEl.value === 'v2_password';
            fields.v2Box.style.display = v2 ? '' : 'none';
            fields.v1Box.style.display = v2 ? 'none' : '';
         };
         const readBody = async (res) => {
            const txt = await res.text();
            try {
               return JSON.stringify(JSON.parse(txt), null, 2);
            } catch (e) {
               return txt;
            }
         };
         const clip = async (text) => {
            if (navigator.clipboard && window.isSecureContext) {
               await navigator.clipboard.writeText(text);
               return;
            }
            scriptEl.focus();
            scriptEl.select();
            document.execCommand('copy');
         };

         const buildScript = () => {
            const mode = modeEl.value;
            const base = absolutizeBase(fields.baseUrl.value);
            const ticketId = fields.ticketId.value.trim();
            const docType = fields.docType.value;

            if (mode === 'v2_password') {
               return [
                  "$BaseUrl = '" + escPs(base) + "'",
                  "$TicketId = '" + escPs(ticketId) + "'",
                  "$DocType = '" + escPs(docType) + "'",
                  "$ClientId = '" + escPs(fields.clientId.value) + "'",
                  "$ClientSecret = '" + escPs(fields.clientSecret.value) + "'",
                  "$Username = '" + escPs(fields.username.value) + "'",
                  "$Password = '" + escPs(fields.password.value) + "'",
                  "",
                  "$token = Invoke-RestMethod -Method POST -Uri \"$BaseUrl/api.php/v2.2/token\" -ContentType \"application/x-www-form-urlencoded\" -Body @{",
                  "    grant_type    = 'password'",
                  "    client_id     = $ClientId",
                  "    client_secret = $ClientSecret",
                  "    username      = $Username",
                  "    password      = $Password",
                  "    scope         = 'api user'",
                  "}",
                  "",
                  "$headers = @{ Authorization = \"Bearer $($token.access_token)\"; Accept = 'application/json' }",
                  "$prepare = Invoke-WebRequest -Method GET -Uri \"$BaseUrl/plugins/rp/api/ticket_prepare.php?ticket_id=$TicketId&document_type=$DocType\" -Headers $headers -TimeoutSec 180",
                  "$prepare.Content",
                  "",
                  "$genHeaders = @{ Authorization = \"Bearer $($token.access_token)\"; Accept = 'application/json'; 'Content-Type' = 'application/json' }",
                  "$payload = @{",
                  "    mode = 'auto'",
                  "    ticket_id = [int]$TicketId",
                  "    document_type = $DocType",
                  "    signer_name = $Username",
                  "    signer_email = ''",
                  "    signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='",
                  "    mail_to_client = 0",
                  "    include_followups = 1",
                  "    show_total_time = 1",
                  "    include_task_images = 0",
                  "    include_followup_images = 0",
                  "} | ConvertTo-Json -Depth 10",
                  "Invoke-WebRequest -Method POST -Uri \"$BaseUrl/plugins/rp/api/ticket_sign.php\" -Headers $genHeaders -Body $payload -ContentType 'application/json' -TimeoutSec 180"
               ].join("\n");
            }

            return [
               "$BaseUrl = '" + escPs(base) + "'",
               "$TicketId = '" + escPs(ticketId) + "'",
               "$DocType = '" + escPs(docType) + "'",
               "$AppToken = '" + escPs(fields.appToken.value) + "'",
               "$UserToken = '" + escPs(fields.userToken.value) + "'",
               "",
               "$headers = @{",
               "    'App-Token'     = $AppToken",
               "    'Authorization' = \"user_token $UserToken\"",
               "    'Accept'        = 'application/json'",
               "}",
               "$prepare = Invoke-WebRequest -Method GET -Uri \"$BaseUrl/plugins/rp/api/ticket_prepare.php?ticket_id=$TicketId&document_type=$DocType\" -Headers $headers -TimeoutSec 180",
               "$prepare.Content",
               "",
               "$genHeaders = @{",
               "    'App-Token'     = $AppToken",
               "    'Authorization' = \"user_token $UserToken\"",
               "    'Accept'        = 'application/json'",
               "    'Content-Type'  = 'application/json'",
               "}",
               "$payload = @{",
               "    mode = 'auto'",
               "    ticket_id = [int]$TicketId",
               "    document_type = $DocType",
               "    signer_name = 'API Legacy'",
               "    signer_email = ''",
               "    signature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='",
               "    mail_to_client = 0",
               "    include_followups = 1",
               "    show_total_time = 1",
               "    include_task_images = 0",
               "    include_followup_images = 0",
               "} | ConvertTo-Json -Depth 10",
               "Invoke-WebRequest -Method POST -Uri \"$BaseUrl/plugins/rp/api/ticket_sign.php\" -Headers $genHeaders -Body $payload -ContentType 'application/json' -TimeoutSec 180"
            ].join("\n");
         };

         const runTest = async () => {
            const base = normalizeBase(fields.baseUrl.value);
            const ticketId = fields.ticketId.value.trim();
            const docType = fields.docType.value;
            if (!base || !ticketId) {
               setResult("Base URL et ticket_id sont obligatoires.");
               return;
            }

            setResult("Test en cours...");
            try {
               if (modeEl.value === 'v2_password') {
                  const tokenForm = new URLSearchParams();
                  tokenForm.set('grant_type', 'password');
                  tokenForm.set('client_id', fields.clientId.value.trim());
                  tokenForm.set('client_secret', fields.clientSecret.value);
                  tokenForm.set('username', fields.username.value.trim());
                  tokenForm.set('password', fields.password.value);
                  tokenForm.set('scope', 'api user');

                  const tokenRes = await fetch(base + '/api.php/v2.2/token', {
                     method: 'POST',
                     headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                     body: tokenForm
                  });
                  const tokenRaw = await tokenRes.text();
                  let tokenBody = {};
                  try {
                     tokenBody = JSON.parse(tokenRaw);
                  } catch (e) {
                     tokenBody = {};
                  }
                  if (!tokenRes.ok || !tokenBody.access_token) {
                     setResult("OAuth token KO (HTTP " + tokenRes.status + ")\n" + tokenRaw);
                     return;
                  }

                  const prepareRes = await fetch(base + '/plugins/rp/api/ticket_prepare.php?ticket_id=' + encodeURIComponent(ticketId) + '&document_type=' + encodeURIComponent(docType), {
                     headers: { 'Authorization': 'Bearer ' + tokenBody.access_token, 'Accept': 'application/json' }
                  });
                  setResult("Token OK (HTTP " + tokenRes.status + ")\n\nPrepare HTTP " + prepareRes.status + "\n" + (await readBody(prepareRes)));
                  return;
               }

               const prepareRes = await fetch(base + '/plugins/rp/api/ticket_prepare.php?ticket_id=' + encodeURIComponent(ticketId) + '&document_type=' + encodeURIComponent(docType), {
                  headers: {
                     'App-Token': fields.appToken.value.trim(),
                     'Authorization': 'user_token ' + fields.userToken.value.trim(),
                     'Accept': 'application/json'
                  }
               });
               setResult("Prepare HTTP " + prepareRes.status + "\n" + (await readBody(prepareRes)));
            } catch (e) {
               setResult("Erreur JS: " + e.message);
            }
         };

         get('rpApiRunTestBtn').addEventListener('click', runTest);
         get('rpApiBuildPsBtn').addEventListener('click', function () {
            scriptEl.value = buildScript();
         });
         get('rpApiCopyPsBtn').addEventListener('click', async function () {
            scriptEl.value = buildScript();
            await clip(scriptEl.value);
            setResult("Script copié dans le presse-papiers.");
         });
         get('rpApiPopupPsBtn').addEventListener('click', function () {
            scriptEl.value = buildScript();
            const popup = window.open('', '_blank', 'width=980,height=760');
            if (!popup) {
               setResult("Popup bloquée par le navigateur.");
               return;
            }
            const escaped = scriptEl.value
               .replace(/&/g, '&amp;')
               .replace(/</g, '&lt;')
               .replace(/>/g, '&gt;');
            popup.document.write('<!doctype html><html><head><meta charset=\"utf-8\"><title>Script PowerShell API RP</title></head><body style=\"font-family:monospace;padding:12px;\"><h3>Script PowerShell</h3><pre style=\"white-space:pre-wrap;word-break:break-word;\">' + escaped + '</pre></body></html>');
            popup.document.close();
         });

         modeEl.addEventListener('change', function () {
            setMode();
            scriptEl.value = buildScript();
         });

         setMode();
         scriptEl.value = buildScript();
      })();
      </script>
      <?php endif;

   /*
    * Chartes de rapport : logo, couleurs et bas de page réunis, en nombre
    * libre. Rendu ICI, après Html::closeForm(), parce que la liste contient
    * ses propres formulaires (envoi de logo, suppression) et que des
    * formulaires imbriqués ne sont pas valides.
    */
   PluginRpCharte::showConfigList();

   }

   static function getTypeName($nb = 0) {
      return __('Rapport', 'rp');
   }

   function getTabNameForItem(CommonGLPI $item, $withtemplate = 0) {
      if ($item->getType() === 'Config') {
         return __('<span class="d-flex align-items-center"><i class="fa-solid fa-file me-2"></i>Rapport / Prise en charge</span>', 'rp');
      }

      return '';
   }

   static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0) {
      if ($item->getType() === 'Config') {
         $config = self::getInstance();
         $config->showConfigForm();
      }

      return true;
   }

   /**
    * Modèle du mail au client, tel que le plugin le livre. `id` : celui de la configuration s'il vient du plugin, sinon
    * le premier créé par le plugin (0 : aucun).
    *
    * @return array<string,array>
    */
   static function mailDefs(): array {
      $html = PluginRpMailtemplate::frame(
         '##rapport.type.titel##',
         PluginRpMailtemplate::p('Bonjour,')
         . PluginRpMailtemplate::p('Voici ##rapport.type##, en pièce jointe.')
         . PluginRpMailtemplate::rows([
            ['Ticket', '##ticket.id##'],
            ['Sujet', '##ticket.title##'],
            ['Date', '##rapport.date.creation##'],
         ])
         . PluginRpMailtemplate::p('Cordialement,'),
         'Avec un compte GLPI : ##ticket.url## &nbsp; ##document.weblink##'
      );
      $ids     = self::mailTemplateIds();
      $current = (int)(self::getInstance()->fields['gabarit'] ?? 0);

      return [
         'report' => [
            'id'       => in_array($current, $ids, true) ? $current : ($ids[0] ?? 0),
            'label'    => self::MAIL_TEMPLATE,
            'subject'  => '[GLPI ###ticket.id##] | ##rapport.type.titel##',
            'html'     => $html,
            'text'     => PluginRpMailtemplate::text($html),
            'previous' => [
               '3113390b47081f504094711f8811e04c06c1799b', // 3.0.2 à 3.3.9
               'd81ef06e73bf7dbcdff6522676a2d1e8cde87b09', // 3.0.0 et 3.0.1
               'bb16df1336cb9bdaee8b467b94a1de05fb306aa2', // fichier SQL de la 3.3.8
            ],
         ],
      ];
   }

   /** Tous les modèles de mails réglables depuis RP, ceux de la signature à distance compris. */
   static function allMailDefs(): array {
      return self::mailDefs() + (method_exists('PluginRpProof', 'mailDefs') ? PluginRpProof::mailDefs() : []);
   }

   /**
    * Modèles créés par le plugin (d'anciennes versions en ont créé plusieurs), y compris celui de la configuration s'il a
    * été renommé. @return int[]
    */
   private static function mailTemplateIds(): array {
      global $DB;
      $current = (int)(self::getInstance()->fields['gabarit'] ?? 0);
      $ids     = [];
      foreach ($DB->request([
         'SELECT' => ['id'],
         'FROM'   => 'glpi_notificationtemplates',
         'WHERE'  => ['comment' => self::MAIL_COMMENT, 'OR' => [['name' => self::MAIL_TEMPLATE], ['id' => $current]]],
         'ORDER'  => 'id ASC',
      ]) as $row) {
         $ids[] = (int)$row['id'];
      }
      return $ids;
   }

   /**
    * Installation et mise à jour : crée le modèle s'il manque, met au texte actuel ceux qui n'ont jamais été modifiés,
    * et choisit le modèle dans la configuration quand il n'y en a pas (ou plus). Rejouable.
    */
   static function installMailTemplates(): void {
      global $DB;

      $def = self::mailDefs()['report'];
      $ids = self::mailTemplateIds();
      if ($ids === []) {
         $id  = PluginRpMailtemplate::create(self::MAIL_TEMPLATE, 'Ticket', self::MAIL_COMMENT, $def);
         $ids = $id > 0 ? [$id] : [];
      }
      PluginRpMailtemplate::upgrade(array_map(static fn(int $id): array => ['id' => $id] + $def, $ids));

      if ($ids !== [] && $DB->fieldExists('glpi_plugin_rp_configs', 'gabarit', false)) {
         $row     = $DB->request(['SELECT' => ['gabarit'], 'FROM' => 'glpi_plugin_rp_configs', 'WHERE' => ['id' => 1]])->current();
         $current = (int)($row['gabarit'] ?? 0);
         if ($current <= 0 || countElementsInTable('glpi_notificationtemplates', ['id' => $current]) === 0) {
            $DB->update('glpi_plugin_rp_configs', ['gabarit' => $ids[0]], ['id' => 1]);
         }
      }
   }

   public static function getInstance() {
      if (!isset(self::$instance)) {
         $temp = new PluginRpConfig();
         $temp->getFromDB('1');
         self::$instance = $temp;
      }

      return self::$instance;
   }
}
